<?php

namespace Tests\Feature;

use App\Jobs\ForgetWebhookDeliveries;
use App\Jobs\SendSmsMessage;
use App\Jobs\SendWhatsAppQrMessage;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\AppLogin;
use App\Models\Contact;
use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\ErasedDocument;
use App\Models\Integration;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Signup;
use App\Models\SmsAction;
use App\Models\SmsCode;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\Webhook;
use App\Models\WhatsappCode;
use App\Models\WhatsappMessage;
use App\Services\IntegrationConfigurator;
use App\Services\SignupService;
use App\Services\Sms\SmsActions;
use App\Services\Sms\SmsService;
use App\Services\Storage\DocumentStorage;
use App\Services\Verification\EmailCodes;
use App\Support\EnvelopeQuota;
use App\Support\ShortLink;
use App\Support\SignupOrigin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\MakesShortLinks;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * O que fica depois do Excluir de envelope, usuário e conta. Cada pessoa e cada texto leva uma marca única, e o teste procura
 * as marcas em todas as tabelas, no cache e no armazenamento.
 *
 * Falhou por uma tabela nova? Ou a exclusão passa a levar o dado (App\Services\PersonalTraces), ou ele entra na lista do que
 * pode ficar (MAY_STAY), com o motivo.
 */
class ErasureLeftoversTest extends TestCase
{
    use MakesShortLinks, SendsEnvelopes;

    /**
     * O que pode continuar com alguma marca depois de cada exclusão.
     *
     * Sem marca nenhuma, ficam também o envio que conta no limite do mês (deleted_envelope_sends), a linha das mensagens, que
     * conta nos limites do plano e do número, e, no log de atividades, quem excluiu, o número do que saiu e quando.
     *
     * Do envelope concluído, fica o SHA-256 do documento assinado, com a data da conclusão (erased_documents, 23/12/2026): quem
     * assinou e leva o PDF verdadeiro à verificação pública lê que ele foi concluído aqui, e não que foi alterado.
     */
    protected const MAY_STAY = [
        'envelope' => [
            // Só o código do envelope, sem ninguém: no log, na contagem do lote e na das mensagens.
            'activity_log.target_id', 'envelope_batch_rows.envelope_id', 'sms_messages.envelope_id', 'whatsapp_messages.envelope_id',
        ],
        'user' => [
            // Os envelopes que a pessoa enviou continuam na conta, com a trilha (a prova do documento) e os convites que saíram.
            'audit_events.actor_email', 'audit_events.actor_name', 'audit_events.description', 'sms_messages.body',
        ],
        'concluído' => ['erased_documents.sha256'],
        'account' => [
            'activity_log.target_id',
            // O CPF ou CNPJ de quem pagou, com o valor e a data, por 5 anos: guarda fiscal, prometida na Política (AccountDeletionTest).
            'erased_payments.payer_document',
            'sms_messages.envelope_id', 'whatsapp_messages.envelope_id',
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([ThrottleRequests::class]);
        $n = 0;
        Http::fake([
            'waha:3000/api/contacts/check-exists*' => fn (HttpRequest $r) => Http::response(['numberExists' => true, 'chatId' => $r['phone'].'@c.us', 'pn' => $r['phone'].'@c.us']),
            'smsmais.com/send' => function (HttpRequest $r) use (&$n) {
                return Http::response([['id' => 1000 + ++$n, 'schedule' => null, 'nome' => '', 'to' => $r['messages'][0]['destinations'][0]['to'], 'msg' => $r['messages'][0]['msg'], 'externalId' => $r['messages'][0]['id']]]);
            },
            'cliente.test/*' => Http::response('ok'),
        ]);
        $this->whatsappReady();
        Integration::create(['type' => 'smsmais', 'active' => true, 'credentials' => ['token' => 't', 'long_sms' => true, 'webhook_token' => str_repeat('a', 40)]]);
        app(IntegrationConfigurator::class)->apply();
        foreach (array_keys(SmsActions::ACTIONS) as $key) {
            SmsAction::create(['action' => $key, 'active' => true]);
        }
        app(SmsService::class)->forget();
    }

    public function test_a_deleted_envelope_takes_everything_about_the_people_in_it(): void
    {
        [, $user] = $this->team();
        [$gone, $marks] = $this->declined($user, 'A', '55119777766');
        [$stays, $others] = $this->declined($user, 'B', '55119888877');
        $this->assertGreaterThan(25, count($this->scan($marks)), 'preparo: as marcas estão em muitas tabelas');
        $before = $this->scan($others);
        $limits = fn () => [WhatsappMessage::count(), SmsMessage::count(), EnvelopeQuota::sentThisMonth($user->account_id)];
        $counted = $limits();

        $this->actingAs($user)->delete(route('envelopes.destroy', $gone))->assertSessionHas('success', 'Envelope excluído.');

        $this->assertModelMissing($gone);
        $this->assertLeftOnly('envelope', $marks);
        $this->assertSame([], $this->files("envelopes/{$gone->account_id}/{$gone->id}"));
        $this->assertSame($counted, $limits(), 'excluir não devolve nada aos limites');
        $this->assertDeletionLogged($user, $gone, '#'.substr($gone->id, 0, 8));
        $this->assertSame($before, $this->scan($others), 'nada do outro envelope mudou');
        $this->assertNotEmpty($this->files("envelopes/{$stays->account_id}/{$stays->id}"));
        $this->get(route('batches.show', EnvelopeBatch::sole()))->assertOk()->assertInertia(fn ($p) => $p
            ->where('rows.data.0.status_label', 'Envelope excluído')->where('rows.data.0.people', [])
            ->where('rows.data.1.people.0.name', 'ZZPRIMEIROBZZ'));
    }

    public function test_a_deleted_user_takes_their_data_and_leaves_the_envelopes_they_sent(): void
    {
        [$admin, $user, $marks] = $this->team();
        [$envelope, $people] = $this->declined($user, 'A', '55119777766');
        $this->assertGreaterThan(15, count($this->scan($marks)), 'preparo: as marcas estão em muitas tabelas');
        UserNotification::where('user_id', $user->id)->update(['user_id' => $admin->id]); // o sino da pessoa sai com ela
        $before = $this->scan($people);

        $this->actingAs($admin)->delete(route('settings.users.destroy', $user))->assertSessionHasNoErrors();

        $this->assertModelMissing($user);
        $this->assertLeftOnly('user', $marks);
        $this->assertSame([], $this->files("users/{$user->id}"));
        $this->assertDeletionLogged($admin, $user, "#{$user->id}");
        $this->assertSame($before, $this->scan($people), 'os envelopes que a pessoa enviou continuam inteiros');
        $this->assertSame($admin->id, $envelope->fresh()->sender_id);
    }

    public function test_a_deleted_account_takes_everything_and_never_touches_another_one(): void
    {
        $sa = User::factory()->superadmin()->create();
        $other = User::factory()->create(['name' => 'ZZOUTRAZZ', 'email' => 'zzoutra@teste.test']);
        [$admin, $user, $marks, $company] = $this->team();
        [$envelope, $people] = $this->declined($user, 'A', '55119777766');
        [$stays, $others] = $this->declined($other, 'B', '55119888877');
        $others += ['outra pessoa' => 'ZZOUTRAZZ', 'e-mail da outra pessoa' => 'zzoutra@teste.test'];
        // Indique e ganhe: o registro da outra conta diz o nome desta.
        ActivityLog::create(['account_id' => $other->account_id, 'action' => 'referral_qualified', 'target_type' => 'Account', 'target_id' => $other->account_id,
            'description' => 'Indicação de ZZEMPRESAZZ qualificada', 'changes' => ['referred' => $admin->account_id], 'created_at' => now()]);
        $before = $this->scan($others);
        $counted = [WhatsappMessage::count(), SmsMessage::count()];
        $account = $admin->account;
        Payment::create(['account_id' => $account->id, 'value' => 29.9, 'due_date' => now(), 'status' => 'received', 'paid_at' => now(), 'description' => 'Treinamento da ZZEMPRESAZZ', 'asaas_payment_id' => 'pay_1']);

        $this->actingAs($sa)->delete(route('superadmin.accounts.destroy', $account))->assertSessionHas('success');

        $this->assertModelMissing($account);
        $this->assertModelMissing($envelope);
        $this->assertLeftOnly('account', $marks + $company + $people);
        $this->assertSame([], [...$this->files("envelopes/{$account->id}"), ...$this->files("users/{$user->id}")]);
        $this->assertSame($counted, [WhatsappMessage::count(), SmsMessage::count()], 'os limites do número contam a plataforma inteira');
        $this->assertDeletionLogged($sa, $account, "#{$account->id}");
        $this->assertSame($before, $this->scan($others), 'nada da outra conta mudou');
        $this->assertNotEmpty($this->files("envelopes/{$stays->account_id}/{$stays->id}"));
    }

    /** Do envelope concluído fica o código do arquivo e a data, sem nome, assunto, envelope nem conta (23/12/2026). */
    #[TestWith([false])]
    #[TestWith([true])]
    public function test_a_deleted_completed_envelope_leaves_only_the_hash_and_the_date(bool $wholeAccount): void
    {
        $sender = User::factory()->create(['timezone' => 'America/Sao_Paulo']);
        $this->travelTo('2026-11-20 01:30:00'); // 22h30 do dia 19 em Brasília, a data da trilha
        [$env, $other] = [$this->completed($sender, 'ZZPESSOAZZ'), $this->completed(User::factory()->create(), 'Outra')];
        $marks = ['código do arquivo' => $env->final_sha256, 'pessoa' => 'ZZPESSOAZZ', 'e-mail' => 'zzpessoazz@fora.test', 'assunto' => 'ZZASSUNTOZZ ZZPESSOAZZ'];
        $bytes = app(DocumentStorage::class)->get($env->final_document_path);
        // Os endereços do app, antes de o teste passar pelo da verificação.
        $destroy = ['envelope' => route('envelopes.destroy', $env), 'account' => route('superadmin.accounts.destroy', $sender->account)];
        $check = fn (string $bytes) => $this->post(route('verify.check'), ['file' => UploadedFile::fake()->createWithContent('contrato-ODSign.pdf', $bytes)])->assertOk()->viewData('page')['props']['result'];
        $this->assertSame('contract', $check($bytes)['match']);

        $wholeAccount
            ? $this->actingAs(User::factory()->superadmin()->create())->delete($destroy['account'])->assertSessionHas('success')
            : $this->actingAs($sender)->delete($destroy['envelope'])->assertSessionHas('success');
        auth()->logout();

        $this->assertModelMissing($env);
        $this->assertLeftOnly('concluído', $marks);
        $this->assertSame([['sha256' => $env->final_sha256, 'completed_on' => '2026-11-19']], DB::table('erased_documents')->get()->map(fn ($row) => (array) $row)->all());
        $answer = ['valid' => false, 'match' => 'erased', 'completed_on' => '19/11/2026', 'live' => ['timestamp' => null, 'seal' => null]];
        $this->assertSame($answer, $check($bytes));
        // Pelo hash e pelo endereço impresso no comprovante, a mesma resposta; o arquivo mudado continua não encontrado.
        foreach ([$env->final_sha256, ShortLink::verifyCode($env->final_sha256)] as $code) {
            $this->get(route('verify.show', $code))->assertInertia(fn ($p) => $p->where('result.match', 'erased')->where('result.completed_on', '19/11/2026'));
        }
        $this->assertNull($check($bytes.' ')['match']);
        // Dez anos da conclusão, como diz a Política de privacidade; depois, a rotina da madrugada apaga.
        $this->assertSame([0, 1], [ErasedDocument::query()->getModel()->prunable()->count(), DB::table('erased_documents')->count()]);
        DB::table('erased_documents')->insert(['sha256' => str_repeat('a', 64), 'completed_on' => now()->subYears(10)->subDay()->toDateString()]);
        $this->artisan('model:prune', ['--model' => [ErasedDocument::class]])->assertExitCode(0);
        $this->assertSame([$env->final_sha256], DB::table('erased_documents')->pluck('sha256')->all());
        $this->get(route('verify.show', $other->final_sha256))->assertInertia(fn ($p) => $p->where('result.match', 'contract'));
    }

    protected function completed(User $sender, string $name): Envelope
    {
        $env = $this->draft($sender);
        $this->sendFromScreen($env, [$this->person($name, strtolower($name).'@fora.test')], ['subject' => "ZZASSUNTOZZ {$name}"])->assertSessionHasNoErrors();
        $this->signAs($this->tokenFrom($this->mailsTo(strtolower($name).'@fora.test')->last()));
        $this->assertSame('completed', $env->fresh()->status);

        return $env->fresh();
    }

    public function test_the_log_forgets_a_deleted_contact_or_partner_and_keeps_who_did_it(): void
    {
        $user = User::factory()->create();
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($user);
        $contact = Contact::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => 'ZZCONTATOZZ', 'email' => 'zzcontato@fora.test']);
        $contact->update(['name' => 'ZZCONTATOZZ Lima', 'phone' => '5511977776666']);
        $partner = Partner::create(['name' => 'ZZPARCEIROZZ', 'code' => 'ZZ', 'active' => true]);

        $this->delete(route('contacts.destroy', $contact))->assertSessionHasNoErrors();
        $this->actingAs($sa);
        $partner->delete();

        $this->assertSame([], $this->scan(['contato' => 'ZZCONTATOZZ', 'e-mail' => 'zzcontato@fora.test', 'celular' => '5511977776666', 'parceiro' => 'ZZPARCEIROZZ']));
        $this->assertDeletionLogged($user, $contact, "#{$contact->id}");
        $this->assertDeletionLogged($sa, $partner, "#{$partner->id}");
        $this->assertSame(['created', 'updated', 'deleted'], ActivityLog::where('target_type', 'Contact')->orderBy('id')->pluck('action')->all());
    }

    /** O aviso ao sistema do cliente que ainda estava saindo chega: a anulação costuma vir logo antes da exclusão. */
    public function test_a_webhook_on_its_way_still_leaves_before_its_copy_is_deleted(): void
    {
        [, $user] = $this->team();
        [$envelope, $marks] = $this->declined($user, 'A', '55119777766');
        $deliveries = Webhook::sole()->deliveries();
        $waiting = $deliveries->latest('id')->first();
        $waiting->forceFill(['delivered_at' => null, 'attempts' => 0])->save();
        Queue::fake();
        $this->freezeSecond();

        $this->actingAs($user)->delete(route('envelopes.destroy', $envelope))->assertSessionHas('success');

        $this->assertSame([$waiting->id], $deliveries->pluck('id')->all(), 'as que já chegaram saem na hora');
        Queue::assertPushed(ForgetWebhookDeliveries::class, fn (ForgetWebhookDeliveries $job) => $job->delay->equalTo(now()->addHour()));
        Queue::pushed(ForgetWebhookDeliveries::class)->sole()->handle();
        $this->assertSame(0, $deliveries->count());
        $this->assertLeftOnly('envelope', $marks);
    }

    /** Mensagem que ainda esperava na fila (o intervalo do número, por exemplo) não sai para um envelope que não existe mais. */
    public function test_a_message_still_in_the_queue_never_leaves_after_the_deletion(): void
    {
        Queue::fake();
        [, $user] = $this->team();
        $env = $this->draft($user);
        $this->sendFromScreen($env, [$this->person('Bia', null, '5511977776601'), $this->person('Caio', null, '5511977776602', ['channel' => 'sms'])])->assertSessionHasNoErrors();
        $jobs = [Queue::pushed(SendWhatsAppQrMessage::class)->sole(), Queue::pushed(SendSmsMessage::class)->sole()];
        $env->forceFill(['status' => 'voided'])->save();
        $this->actingAs($user)->delete(route('envelopes.destroy', $env))->assertSessionHas('success');
        $sent = Http::recorded()->count();

        array_map(fn (object $job) => app()->call([$job, 'handle']), $jobs);

        $this->assertSame($sent, Http::recorded()->count(), 'nada foi pedido a nenhum provedor');
        $this->assertSame([['', 'skipped']], WhatsappMessage::where('envelope_id', $env->id)->get()->map(fn (WhatsappMessage $m) => [$m->to, $m->status])->all());
        $this->assertSame([['', 'skipped', null]], SmsMessage::where('envelope_id', $env->id)->get()->map(fn (SmsMessage $m) => [$m->to, $m->status, $m->body])->all());
    }

    /** O que ficou sem dono de uma exclusão anterior: o comando mostra e, só com a opção, apaga. */
    public function test_the_command_shows_and_only_when_asked_erases_what_has_no_owner(): void
    {
        Setting::put(SignupOrigin::CLICK_IDS_SETTING, '1');
        [$admin, $user, $marks] = $this->team();
        [$gone, $people] = $this->declined($user, 'A', '55119777766');
        [$stays, $others] = $this->declined($admin, 'B', '55119888877');
        $signup = Signup::create(['email' => 'zzusuario@teste.test', 'first_name' => 'ZZUSUARIOZZ', 'password' => 'segredo123', 'ip' => '203.0.113.88']);
        $signup->forceFill(['user_id' => $user->id, 'completed_at' => now()])->save();
        DB::table('envelopes')->where('id', $gone->id)->delete();
        DB::table('users')->where('id', $user->id)->delete();
        // De quem continua: a senha no cadastro, a assinatura trocada e o código de clique que não tem uso.
        $disk = Storage::disk('local');
        Signup::where('user_id', $admin->id)->sole()->forceFill(['password' => 'segredo123', 'ip' => '203.0.113.77'])->save();
        foreach (['antiga' => false, 'nova' => true] as $name => $current) {
            $disk->put("users/{$admin->id}/{$name}.png", 'x');
            $admin->signatures()->create(['full_name' => 'Dona', 'initials' => 'D', 'type' => 'draw', 'is_default' => $current, 'signature_path' => "users/{$admin->id}/{$name}.png"]);
        }
        $admin->account->forceFill(['settings' => ['signup' => ['origin' => ['utm' => ['source' => 'instagram'], 'click' => ['fbclid' => 'ZZCLIQUEZZ']]]]])->saveQuietly();
        $this->travel(2)->days();
        // Envelope que nasce com o comando rodando: os arquivos chegam antes do registro.
        $disk->put($new = "envelopes/{$admin->account_id}/".Str::uuid().'/novo.pdf', '%PDF');
        touch($disk->path($new), now()->getTimestamp());

        $all = $marks + $people + ['clique' => 'ZZCLIQUEZZ'];
        [$left, $kept, $files] = [$this->scan($all), $this->scan($others), $disk->allFiles()];
        $expected = [
            'whatsapp_messages' => 2, 'sms_messages' => 1, 'webhook_deliveries' => 6, 'envelope_batch_rows' => 1, 'activity_log' => 11, 'signups' => 2,
            'password_reset_tokens' => 1, 'user_signatures' => 1, 'accounts' => 1, 'subscriptions' => 0, 'armazenamento' => 2,
        ];

        // Sem opção, só mostra.
        $this->assertSame($expected, $this->leftovers());
        $this->assertSame([$left, $files], [$this->scan($all), $disk->allFiles()]);

        $this->assertSame($expected, $this->leftovers(['--apagar' => true]));
        // O resto sai sozinho: os logins do app num dia, os códigos e o cache em 30, os avisos do sino em 90.
        $this->assertSame([], array_diff(array_keys($this->scan($all)), self::MAY_STAY['envelope'], [
            'app_logins.device_name', 'app_logins.ip', 'cache', 'email_codes.email', 'sessions.ip_address', 'sessions.user_agent', 'sms_codes.phone', 'whatsapp_codes.phone',
        ]));
        $this->assertSame(['utm' => ['source' => 'instagram'], 'click' => ['platform' => 'meta']], $admin->account->fresh()->setting('signup.origin'));
        $this->assertSame(["users/{$admin->id}/antiga.png"], array_values(array_diff($files, $disk->allFiles())), 'os arquivos sem dono pedem a opção deles');

        $this->assertSame(['armazenamento' => 2], array_filter($this->leftovers(['--apagar' => true, '--arquivos' => true])));
        $this->assertSame([], [...$this->files("envelopes/{$gone->account_id}/{$gone->id}"), ...$this->files("users/{$user->id}")]);
        // O que tem dono fica como estava.
        $this->assertSame($kept, $this->scan($others));
        $this->assertNotEmpty($this->files("envelopes/{$stays->account_id}/{$stays->id}"));
        $disk->assertExists([$new, "users/{$admin->id}/nova.png"]);
        $this->assertSame([], array_filter($this->leftovers()));
    }

    /** @return array<string, int> o que o comando mostra, somado por tabela */
    protected function leftovers(array $options = []): array
    {
        $this->assertSame(0, Artisan::call('erasure:leftovers', $options));
        preg_match_all('/^\| .+? \| ([a-z_]+)(?: \(local\))? +\| (\d+)/m', $output = Artisan::output(), $rows, PREG_SET_ORDER);
        $this->assertStringContainsString(isset($options['--apagar']) ? 'Apagado do banco.' : 'Nada foi apagado.', $output);

        return collect($rows)->groupBy(1)->map(fn ($table) => (int) $table->sum(2))->all();
    }

    protected function assertLeftOnly(string $deleted, array $marks): void
    {
        $found = $this->scan($marks);
        $this->assertSame(self::MAY_STAY[$deleted], array_keys($found), json_encode($found, JSON_UNESCAPED_UNICODE));
    }

    /** No log de atividades: quem excluiu, o quê e quando, sem o nome do que saiu. */
    protected function assertDeletionLogged(User $by, Model $target, string $number): void
    {
        $log = ActivityLog::where('action', 'deleted')->where('target_type', class_basename($target))->sole();
        $this->assertSame([$by->id, (string) $target->getKey(), $number, null], [$log->user_id, $log->target_id, $log->description, $log->changes]);
        $this->assertTrue($log->created_at->isToday());
    }

    /**
     * Conta nascida no cadastro público, com quem envia: assinatura guardada, sessões, aparelho, códigos e um sistema ligado pelo
     * webhook.
     *
     * @return array{0: User, 1: User, 2: array<string, string>, 3: array<string, string>} o administrador, quem envia e as marcas de quem envia e da conta
     */
    protected function team(): array
    {
        Setting::put('signup.enabled', '1');
        $signup = Signup::create(['email' => 'zzdona@teste.test', 'first_name' => 'ZZDONAZZ', 'last_name' => 'Silva', 'company' => 'ZZEMPRESAZZ', 'password' => 'segredo123', 'ip' => '203.0.113.77', 'user_agent' => 'Navegador']);
        request()->server->set('REMOTE_ADDR', '203.0.113.77');
        $admin = app(SignupService::class)->complete($signup);
        // Sem plano, todos os canais.
        $admin->account->update(['plan_id' => null, 'document' => '11222333000181', 'phone' => '551133334444']);
        Webhook::create(['account_id' => $admin->account_id, 'url' => 'https://cliente.test/x', 'events' => Webhook::EVENTS, 'secret' => 'x', 'active' => true]);
        $user = User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'name' => 'ZZUSUARIOZZ', 'email' => 'zzusuario@teste.test', 'phone' => '5531955554444', 'phone_verified_at' => now()]);

        $this->actingAs($user);
        $image = 'data:image/png;base64,'.base64_encode($this->png());
        $this->post(route('settings.signature.save'), ['type' => 'draw', 'full_name' => 'ZZUSUARIOZZ', 'initials' => 'ZZ', 'signature' => $image, 'initials_image' => $image])->assertSessionHasNoErrors();
        $user->update(['name' => 'ZZUSUARIOZZ Souza']);
        auth()->logout();
        ActivityLog::where('user_id', $user->id)->update(['ip' => '203.0.113.88']);
        $this->post(route('password.whatsapp'), ['email' => 'zzusuario@teste.test']);
        ApiToken::issue($user, 'App do celular (ZZAPARELHOZZ)', 'device');
        $this->linksOn();
        $this->short($user, 'https://exemplo.com.br/zzdestinozz', 'zzfinalzz');
        AppLogin::forceCreate(['user_id' => $user->id, 'state_hash' => Str::random(64), 'challenge' => 'x', 'device_name' => 'ZZAPARELHOZZ', 'ip' => '203.0.113.88', 'expires_at' => now()]);
        DB::table('password_reset_tokens')->insert(['email' => 'zzusuario@teste.test', 'token' => 'x', 'created_at' => now()]);
        DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'ip_address' => '203.0.113.88', 'user_agent' => 'ZZNAVEGADORZZ', 'payload' => 'x', 'last_activity' => now()->timestamp]);

        return [$admin->fresh(), $user->fresh(), [
            'pessoa' => 'ZZUSUARIOZZ', 'e-mail da pessoa' => 'zzusuario@teste.test', 'celular da pessoa' => '5531955554444', 'IP da pessoa' => '203.0.113.88', 'navegador' => 'ZZNAVEGADORZZ', 'aparelho' => 'ZZAPARELHOZZ',
        ], [
            'dona' => 'ZZDONAZZ', 'e-mail da dona' => 'zzdona@teste.test', 'senha da dona' => $admin->fresh()->getAttributes()['password'], 'IP da dona' => '203.0.113.77',
            'empresa' => 'ZZEMPRESAZZ', 'CNPJ' => '11222333000181', 'telefone' => '551133334444', 'final do link' => 'zzfinalzz', 'destino do link' => 'zzdestinozz',
        ]];
    }

    /**
     * Envelope enviado por e-mail, WhatsApp e SMS e recusado por um dos destinatários, numa linha do envio em massa, com os
     * códigos pedidos por eles.
     *
     * @return array{0: Envelope, 1: array<string, string>} o envelope e as marcas dele
     */
    protected function declined(User $sender, string $mark, string $phone): array
    {
        $env = $this->draft($sender, 1, "ZZARQUIVO{$mark}ZZ.pdf");
        $env->update(['subject' => "ZZANTIGO{$mark}ZZ"]);
        $this->sendFromScreen($env, [
            $this->person("ZZPRIMEIRO{$mark}ZZ", 'zz'.strtolower($mark).'@fora.test', null, ['require_tax_id' => true, 'tax_id' => $mark === 'A' ? '52998224725' : '11144477735']),
            $this->person("ZZSEGUNDO{$mark}ZZ", null, "{$phone}01"),
            $this->person("ZZTERCEIRO{$mark}ZZ", null, "{$phone}02", ['channel' => 'sms']),
        ], ['subject' => "ZZASSUNTO{$mark}ZZ", 'message' => "ZZMENSAGEM{$mark}ZZ"])->assertSessionHasNoErrors();
        $batch = EnvelopeBatch::firstOrCreate(['account_id' => $sender->account_id, 'user_id' => $sender->id, 'name' => 'Lote'], ['status' => 'done', 'total' => 2, 'sent' => 2]);
        $batch->rows()->create(['line' => $batch->rows()->count() + 2, 'status' => 'sent', 'envelope_id' => $env->id, 'data' => ['people' => [
            ['role' => 'Cliente', 'name' => "ZZPRIMEIRO{$mark}ZZ", 'channel' => 'email', 'email' => 'zz'.strtolower($mark).'@fora.test'],
        ]]]);
        [$first, $second, $third] = $env->recipients()->orderBy('id')->get();
        app(EmailCodes::class)->send('signing', $first, $first->email, ['envelope_id' => $env->id], ['documento' => $env->subject]);
        SmsCode::create(['purpose' => 'signing', 'subject_type' => 'recipient', 'subject_id' => $third->id, 'phone' => $third->phone, 'code_hash' => 'x', 'expires_at' => now()]);
        WhatsappCode::create(['purpose' => 'signing', 'subject_type' => 'recipient', 'subject_id' => $second->id, 'phone' => $second->phone, 'code_hash' => 'x', 'expires_at' => now()]);
        SmsMessage::where('to', $third->phone)->first()->update(['reply' => "ZZRESPOSTA{$mark}ZZ"]);
        $token = $second->issueToken(now()->addDays(30));
        auth()->logout();
        $ip = $mark === 'A' ? '198.51.100.11' : '198.51.100.22';
        $this->post(route('signing.consent', $token));
        $this->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('signing.decline', $token), ['reason' => "ZZMOTIVO{$mark}ZZ"])->assertSessionHasNoErrors();
        $this->withServerVariables([]);
        $this->assertSame('declined', $env->fresh()->status);

        return [$env->fresh(), [
            "assunto {$mark}" => "ZZASSUNTO{$mark}ZZ", "assunto antigo {$mark}" => "ZZANTIGO{$mark}ZZ", "mensagem {$mark}" => "ZZMENSAGEM{$mark}ZZ", "arquivo {$mark}" => "ZZARQUIVO{$mark}ZZ",
            "primeiro {$mark}" => "ZZPRIMEIRO{$mark}ZZ", "segundo {$mark}" => "ZZSEGUNDO{$mark}ZZ", "terceiro {$mark}" => "ZZTERCEIRO{$mark}ZZ", "e-mail {$mark}" => 'zz'.strtolower($mark).'@fora.test',
            "CPF {$mark}" => $mark === 'A' ? '52998224725' : '11144477735', "celular 1 {$mark}" => "{$phone}01", "celular 2 {$mark}" => "{$phone}02",
            "motivo {$mark}" => "ZZMOTIVO{$mark}ZZ", "resposta {$mark}" => "ZZRESPOSTA{$mark}ZZ", "IP {$mark}" => $ip, "código {$mark}" => $env->id,
        ]];
    }

    protected function png(): string
    {
        $image = imagecreatetruecolor(120, 60);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /** @return list<string> */
    protected function files(string $folder): array
    {
        return Storage::disk('local')->allFiles($folder);
    }

    /**
     * Procura as marcas em todas as tabelas e no cache.
     *
     * @param  array<string, string>  $marks
     * @return array<string, array<string, int>> tabela.coluna => marcas encontradas
     */
    protected function scan(array $marks): array
    {
        $found = [];
        $look = function (string $where, string $value) use (&$found, $marks) {
            $plain = json_validate($value) ? json_encode(json_decode($value, true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $value;
            foreach ($marks as $name => $mark) {
                if (str_contains($plain, $mark)) {
                    $found[$where][$name] = ($found[$where][$name] ?? 0) + 1;
                }
            }
        };
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            foreach (DB::table($table)->get() as $row) {
                foreach (array_filter((array) $row, is_string(...)) as $column => $value) {
                    $look("{$table}.{$column}", $value);
                }
            }
        }
        foreach (Cache::store('array')->getStore()->all() as $key => $item) {
            $look('cache', $key.' '.serialize($item['value'] ?? null));
        }

        return Arr::sortRecursive($found);
    }
}
