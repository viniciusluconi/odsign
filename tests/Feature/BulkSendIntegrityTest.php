<?php

namespace Tests\Feature;

use App\Jobs\SendEnvelopeBatch;
use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\BulkSend;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Support\Queues;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesSms;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * Envio em massa: um envelope só por linha, também quando a fila para no meio; cada pessoa na função que foi conferida; o que o
 * envio recusaria aparece na conferência; e quem começou um envio sempre consegue acompanhar e parar.
 */
class BulkSendIntegrityTest extends TestCase
{
    use FakesSms, SendsEnvelopes;

    /** @param  list<array<string, mixed>>  $roles */
    private function template(User $sender, array $roles = [['role_name' => 'Cliente']], bool $order = false): Envelope
    {
        $this->actingAs($sender);
        Tenant::set($sender->account_id);
        $template = app(EnvelopeService::class)->createDraft($sender, template: true);
        $template->update(['template_name' => 'Contrato', 'subject' => 'Contrato']);
        app(EnvelopeService::class)->addDocument($template, $this->fixturePdf());
        app(EnvelopeService::class)->syncRecipients($template, array_map(fn ($r) => $r + ['type' => 'signer', 'channel' => 'email', 'auth_method' => 'link'], $roles), $order);
        Tenant::clear();

        return $template->fresh();
    }

    private function check(Envelope $template, string $csv): TestResponse
    {
        return $this->post(route('batches.preview', $template), ['file' => UploadedFile::fake()->createWithContent('clientes.csv', $csv)], ['Accept' => 'application/json']);
    }

    private function start(Envelope $template, string $csv): EnvelopeBatch
    {
        $this->post(route('batches.store', $template), ['token' => $this->check($template, $csv)->assertOk()->json('token')])->assertSessionHasNoErrors()->assertRedirect();

        return EnvelopeBatch::latest('id')->firstOrFail();
    }

    /** @return array<string, int> envelopes enviados a cada pessoa */
    private function received(EnvelopeBatch $batch): array
    {
        return Envelope::withoutGlobalScopes()->where('batch_id', $batch->id)->whereNotNull('sent_at')->with('recipients')->get()
            ->flatMap(fn (Envelope $e) => $e->recipients->pluck('email'))->countBy()->sortKeys()->all();
    }

    // ---------------------------------------------------------------- a fila que para no meio

    public function test_an_interrupted_block_sends_one_envelope_per_line(): void
    {
        Queue::fake([SendEnvelopeBatch::class]);
        $sender = User::factory()->create();
        $template = $this->template($sender);
        $batch = $this->start($template, "Nome;E-mail\nAna;ana@teste.test\nBia;bia@teste.test\nCaio;caio@teste.test\n");
        $bulk = app(BulkSend::class);
        // A linha guarda o envelope antes de ele sair: é por ela que a retomada sabe o que houve.
        $linked = [];
        Envelope::updated(function (Envelope $e) use (&$linked, $batch) {
            if ($e->batch_id && $e->wasChanged('sent_at')) {
                $linked[] = $batch->rows()->where('envelope_id', $e->id)->where('status', 'pending')->exists();
            }
        });
        $bulk->process($batch->id, 1);
        $this->assertSame([true], $linked);

        // Parou depois do convite da Ana, antes de marcar a linha, e com o rascunho da Bia pela metade.
        [$ana, $bia] = $batch->rows()->get()->all();
        $ana->update(['status' => 'pending']);
        $batch->update(['sent' => 0]);
        Tenant::set($sender->account_id);
        $draft = app(EnvelopeService::class)->duplicate($template, $sender, fromTemplate: true);
        Tenant::clear();
        $draft->forceFill(['batch_id' => $batch->id])->save();
        $bia->update(['envelope_id' => $draft->id]);

        $this->assertFalse($bulk->process($batch->id));

        $this->assertSame(['ana@teste.test' => 1, 'bia@teste.test' => 1, 'caio@teste.test' => 1], $this->received($batch));
        $this->assertNull(Envelope::withoutGlobalScopes()->find($draft->id), 'o rascunho pela metade não fica');
        $this->assertSame(['done', 3, 0], [$batch->fresh()->status, $batch->fresh()->sent, $batch->fresh()->failed]);
        $this->assertSame(1, $this->mailsTo('ana@teste.test')->count(), 'um convite só');
    }

    public function test_an_envelope_that_left_without_the_invitation_is_invited_when_the_queue_comes_back(): void
    {
        Queue::fake([SendEnvelopeBatch::class]);
        $batch = $this->start($this->template(User::factory()->create()), "Nome;E-mail\nAna;ana@teste.test\nBia;bia@teste.test\n");
        app(BulkSend::class)->process($batch->id, 1);
        // Parou entre a troca da situação e o convite, e o que faltava foi cancelado nesse meio-tempo.
        $row = $batch->rows()->first();
        $row->envelope->recipients()->update(['status' => 'created', 'sent_at' => null, 'token_hash' => null]);
        $row->update(['status' => 'canceled']);
        $batch->update(['status' => 'canceled', 'sent' => 0]);

        $this->assertFalse(app(BulkSend::class)->process($batch->id));

        $this->assertSame(['sent', 'pending'], $batch->rows()->pluck('status')->all(), 'cancelado: a linha que já tinha saído aparece como enviada, e nenhuma outra sai');
        $this->assertSame('canceled', $batch->fresh()->status);
        $this->assertSame(1, $batch->fresh()->sent);
        $this->assertSame('sent', $row->envelope->recipients()->first()->status);
        $this->assertSame(2, $this->mailsTo('ana@teste.test')->count(), 'o da primeira vez e o da retomada');
    }

    public function test_a_batch_the_queue_gave_up_on_ends_with_the_reason_and_the_alert(): void
    {
        config(['queue.default' => 'database']);
        $sender = User::factory()->create();
        $batch = $this->start($this->template($sender), "Nome;E-mail\nAna;ana@teste.test\nBia;bia@teste.test\n");
        app(BulkSend::class)->process($batch->id, 1);

        // O job volta à fila com as tentativas esgotadas, no worker de verdade.
        $this->assertSame(1, DB::table('jobs')->where('queue', Queues::SLOW)->update(['attempts' => 5]));
        Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--queue' => Queues::SLOW]);

        $this->assertSame(0, DB::table('jobs')->where('queue', Queues::SLOW)->count());
        $this->assertSame(['done', 1, 1], [$batch->fresh()->status, $batch->fresh()->sent, $batch->fresh()->failed]);
        $this->assertSame('O envio foi interrompido antes desta linha. Envie uma planilha só com as linhas que faltaram.', $batch->rows()->where('status', 'failed')->sole()->error);
        $this->assertSame(1, UserNotification::withoutGlobalScopes()->where('user_id', $sender->id)->where('type', 'envelope.batch_done')->count());
    }

    public function test_a_slow_block_stops_in_time_and_the_next_one_continues(): void
    {
        Queue::fake([SendEnvelopeBatch::class]);
        $batch = $this->start($this->template(User::factory()->create()), "Nome;E-mail\nAna;ana@teste.test\nBia;bia@teste.test\n");
        Envelope::created(fn () => $this->travel(BulkSend::BLOCK_SECONDS + 1)->seconds());

        $this->assertTrue(app(BulkSend::class)->process($batch->id));
        $this->assertSame(['ana@teste.test' => 1], $this->received($batch));
        $this->assertFalse(app(BulkSend::class)->process($batch->id));
        $this->assertSame(['ana@teste.test' => 1, 'bia@teste.test' => 1], $this->received($batch));
    }

    // ---------------------------------------------------------------- o modelo que muda depois da conferência

    public function test_each_person_keeps_the_role_that_was_checked(): void
    {
        Queue::fake([SendEnvelopeBatch::class]);
        $sender = User::factory()->create();
        $template = $this->template($sender, [['role_name' => 'Contratante'], ['role_name' => 'Contratada']]);
        $csv = "Contratante - Nome;Contratante - E-mail;Contratada - Nome;Contratada - E-mail\nAna;ana@teste.test;Bruno;bruno@teste.test\nCarla;carla@teste.test;Davi;davi@teste.test\n";
        $batch = $this->start($template, $csv);
        $save = function (array $roles) use ($template) {
            $ids = $template->recipients()->pluck('id', 'role_name');
            $this->put(route('envelopes.update', $template), ['signing_order_enabled' => true, 'recipients' => array_map(fn ($name, $i) => ['id' => $ids[$name] ?? null, 'type' => 'signer', 'role_name' => $name, 'routing_order' => $i + 1, 'channel' => 'email', 'auth_method' => 'link'], $roles, array_keys($roles))])->assertSessionHasNoErrors();
        };
        $sent = fn (int $line) => $batch->rows()->where('line', $line)->first()->envelope?->recipients()->pluck('name', 'role_name')->all();

        // Um colega liga a ordem de assinatura, com a Contratada primeiro: cada um segue na função dele.
        $save(['Contratada', 'Contratante']);
        app(BulkSend::class)->process($batch->id, 1);
        $this->assertEquals(['Contratante' => 'Ana', 'Contratada' => 'Bruno'], $sent(2));

        // Uma função trocada por outra: a planilha não diz quem é, e a linha não sai.
        $save(['Contratada', 'Fiador']);
        app(BulkSend::class)->process($batch->id, 1);
        $this->assertNull($sent(3));
        $this->assertSame(BulkSend::TEMPLATE_CHANGED, $batch->rows()->where('line', 3)->first()->error);
        $this->assertSame(1, Envelope::withoutGlobalScopes()->where('batch_id', $batch->id)->count(), 'sem rascunho pela metade');
        $this->assertSame(['Carla', 'Davi'], array_column($batch->rows()->where('line', 3)->first()->data['people'], 'name'), 'a linha que falhou ainda diz de quem é');

        // Mudou antes da confirmação: nada entra na fila.
        $token = $this->check($template, "Contratada - Nome;Contratada - E-mail;Fiador - Nome;Fiador - E-mail\nAna;ana@teste.test;Bruno;bruno@teste.test\n")->assertOk()->json('token');
        $save(['Contratada', 'Contratante']);
        $this->post(route('batches.store', $template), ['token' => $token])->assertSessionHasErrors(['token' => BulkSend::TEMPLATE_CHANGED]);
        $this->assertSame(1, EnvelopeBatch::count());
    }

    // ---------------------------------------------------------------- a conferência e o envio com as mesmas regras

    /** @return array<string, array{array<string, mixed>}> */
    public static function roles(): array
    {
        return [
            'link pessoal por e-mail' => [['auth_method' => 'link']],
            'link pessoal pelo WhatsApp' => [['auth_method' => 'link', 'channel' => 'whatsapp']],
            'assinatura e código pelo WhatsApp' => [['auth_methods' => ['signature', 'whatsapp']]],
            'assinatura e código por e-mail' => [['auth_methods' => ['signature', 'email']]],
            'código por e-mail, WhatsApp como envio' => [['auth_methods' => ['email'], 'channel' => 'whatsapp']],
        ];
    }

    #[DataProvider('roles')]
    public function test_the_check_accepts_exactly_the_lines_the_sending_accepts(array $role): void
    {
        $this->whatsappReady();
        $sender = User::factory()->create();
        $template = $this->template($sender, [['role_name' => 'Cliente'] + $role]);
        $bulk = app(BulkSend::class);
        Tenant::set($sender->account_id);
        $preview = $bulk->parse($template, "Nome;E-mail;Celular\nAna;ana@teste.test;\nBia;;11987654321\nCaio;caio@teste.test;11987654322\n", $sender->account);
        $checked = array_map(fn ($r) => $r['errors'] === [], $preview['rows']);

        // As mesmas linhas, enviadas sem a conferência.
        $batch = $bulk->create($template, $sender, $bulk->remember($template, $sender, ['rows' => array_map(fn ($r) => ['errors' => []] + $r, $preview['rows'])]));

        $this->assertSame($checked, $batch->rows()->get()->map(fn ($r) => $r->status === 'sent')->all(), json_encode([$preview['rows'], $batch->rows()->pluck('error')], JSON_UNESCAPED_UNICODE));
        $this->assertContains(true, $checked);
    }

    public function test_the_check_says_what_is_missing_in_the_line_and_what_is_wrong_in_the_template(): void
    {
        $this->whatsappReady();
        $sender = User::factory()->create();
        $long = str_repeat('a', 151);
        $errors = $this->check($this->template($sender, [['role_name' => 'Cliente', 'auth_methods' => ['signature', 'whatsapp']]]), "Nome;E-mail;Celular\nAna;ana@teste.test;\n{$long};bia@teste.test;11987654321\n")->assertOk()->json('rows.*.errors');
        $this->assertSame([['Cliente: informe o celular, que recebe o código pelo WhatsApp.'], ['Cliente: o nome pode ter no máximo 150 caracteres.']], $errors);

        // O SMS e a assinatura pelo WhatsApp não estão ligados: nenhuma linha sairia, e o motivo vem uma vez só.
        foreach (['sms' => 'O código por SMS está indisponível:', 'whatsapp_sign' => 'A assinatura pelo WhatsApp está indisponível:'] as $method => $reason) {
            $template = $this->template($sender, [['role_name' => 'Cliente', 'auth_method' => $method, 'channel' => $method === 'sms' ? 'email' : 'whatsapp']]);
            $message = $this->check($template, "Nome;E-mail;Celular\nAna;ana@teste.test;11987654321\n")->assertStatus(422)->json('errors.file.0');
            $this->assertStringContainsString($reason, $message);
            $this->assertStringEndsWith('Edite o modelo e envie a planilha de novo.', $message);
        }
    }

    public function test_the_subject_may_come_from_the_sheet_when_the_template_has_none(): void
    {
        $template = $this->template(User::factory()->create());
        $template->update(['template_name' => null, 'subject' => null]);

        $errors = $this->check($template, "Nome;E-mail;Assunto\nAna;ana@teste.test;Contrato da Ana\nBia;bia@teste.test;\n")->assertOk()->json('rows.*.errors');

        $this->assertSame([[], ['Informe o assunto.']], $errors);
    }

    public function test_lines_beyond_the_monthly_quota_are_refused_in_the_check(): void
    {
        $this->whatsappReady();
        $sender = User::factory()->create();
        $sender->account->update(['plan_id' => Plan::factory()->create(['max_whatsapp_month' => 2])->id]);
        app(FeatureManager::class)->flush();
        $template = $this->template($sender->fresh());
        $csv = "Nome;E-mail;Celular\nAna;;11987654321\nBia;bia@teste.test;\nCaio;;11987654322\nDavi;;11987654323\nEva;eva@teste.test;\n";

        $res = $this->check($template, $csv)->assertOk();
        $this->assertSame([[], [], [], ['O limite mensal de mensagens por WhatsApp do seu plano não comporta os convites desta linha. Use o e-mail ou envie menos linhas.'], []], $res->json('rows.*.errors'));
        $batch = $this->start($template, $csv);
        $this->assertSame([4, 4, 0], [$batch->total, $batch->sent, $batch->failed]);
    }

    /** Uma mensagem por canal no saldo, e o fiador do modelo recebe por SMS: a linha 3, que o SMS recusa, não gasta o WhatsApp da 4. */
    public function test_a_refused_line_does_not_use_the_quota_of_the_next_ones(): void
    {
        $this->whatsappReady();
        $this->smsReady(['signing_invite']);
        $sender = User::factory()->create();
        $sender->account->update(['plan_id' => Plan::factory()->create(['max_whatsapp_month' => 1, 'max_sms_month' => 1])->id]);
        app(FeatureManager::class)->flush();
        $template = $this->template($sender->fresh(), [['role_name' => 'Cliente'], ['role_name' => 'Fiador', 'name' => 'Bia', 'phone' => '11987654321', 'channel' => 'sms']]);
        $csv = "Cliente - Nome;Cliente - E-mail;Cliente - Celular;Fiador - Nome;Fiador - E-mail\nAna;ana@teste.test;;;\nCaio;;11987654322;;\nEva;;11987654324;Fabio;fabio@teste.test\n";

        $rows = $this->check($template, $csv)->assertOk()->json('rows');
        $this->assertSame([['email', 'sms'], ['whatsapp', 'sms'], ['whatsapp', 'email']], array_map(fn ($r) => array_column($r['people'], 'channel'), $rows));
        $this->assertSame([[], ['O limite mensal de SMS do seu plano não comporta os convites desta linha. Use o e-mail ou envie menos linhas.'], []], array_column($rows, 'errors'));
        $batch = $this->start($template, $csv);
        $this->assertSame([2, 2, 0], [$batch->total, $batch->sent, $batch->failed]);
    }

    /** @return array<string, array{\Closure(string): string}> */
    public static function formats(): array
    {
        return [
            'CSV UTF-8' => [fn (string $t) => "\xEF\xBB\xBF".$t],
            'CSV do Windows' => [fn (string $t) => mb_convert_encoding(str_replace("\n", "\r\n", $t), 'Windows-1252', 'UTF-8')],
            'CSV do Mac antigo' => [fn (string $t) => iconv('UTF-8', 'MACINTOSH', str_replace("\n", "\r", $t))],
            'Texto Unicode' => [fn (string $t) => "\xFF\xFE".mb_convert_encoding(str_replace(["\n", ';'], ["\r\n", "\t"], $t), 'UTF-16LE', 'UTF-8')],
            'Texto Unicode (big endian)' => [fn (string $t) => "\xFE\xFF".mb_convert_encoding($t, 'UTF-16BE', 'UTF-8')],
            'com a linha sep=' => [fn (string $t) => "sep=;\r\n".str_replace("\n", "\r\n", $t)],
        ];
    }

    #[DataProvider('formats')]
    public function test_the_sheet_is_read_in_the_formats_excel_saves(\Closure $save): void
    {
        $res = $this->check($this->template(User::factory()->create()), $save("Nome;E-mail\nJoão Ávila;joao@teste.test\nBia Conceição;bia@teste.test\n"))->assertOk();

        $this->assertSame([], $res->json('warnings'));
        $this->assertSame([[2, 'João Ávila'], [3, 'Bia Conceição']], array_map(fn ($r) => [$r['line'], $r['people'][0]['name']], $res->json('rows')));
    }

    public function test_repeated_lines_are_counted_at_the_top_of_the_check(): void
    {
        $lines = implode('', array_map(fn ($i) => "Pessoa {$i};p{$i}@teste.test\n", range(1, 120)));
        $res = $this->check($this->template(User::factory()->create()), "Nome;E-mail\n{$lines}Pessoa 1;p1@teste.test\n")->assertOk();

        $this->assertSame([121, 0, 1], [$res->json('valid'), $res->json('invalid'), $res->json('flagged')]);
        $this->assertSame(['Linha igual à linha 2: o mesmo envelope sairia duas vezes.'], $res->json('rows.120.warnings'));
    }

    // ---------------------------------------------------------------- quem começou acompanha e para

    public function test_whoever_started_a_batch_can_follow_and_stop_it_without_the_plan(): void
    {
        Queue::fake([SendEnvelopeBatch::class]);
        $sender = User::factory()->create();
        $template = $this->template($sender);
        $batch = $this->start($template, "Nome;E-mail\nAna;ana@teste.test\nBia;bia@teste.test\n");
        $colleague = User::factory()->role('sender')->create(['account_id' => $sender->account_id]);
        FeatureOverride::create(['scope' => 'account', 'scope_id' => $sender->account_id, 'feature_key' => 'bulk_send', 'enabled' => false]);
        app(FeatureManager::class)->flush();

        $this->get(route('batches.index'))->assertOk()->assertInertia(fn ($p) => $p->where('canCreate', false)->has('batches.data', 1));
        $this->getJson(route('batches.templates'))->assertForbidden();
        $this->get(route('batches.show', $batch))->assertOk();
        $this->get(route('batches.report', $batch))->assertOk();
        $this->actingAs($colleague)->get(route('batches.show', $batch))->assertForbidden();
        $this->post(route('batches.cancel', $batch))->assertForbidden();
        $this->actingAs($sender)->post(route('batches.cancel', $batch))->assertRedirect();
        $this->assertSame(['canceled', 'canceled'], $batch->rows()->pluck('status')->all());
        $this->post(route('batches.void', $batch), ['reason' => 'Mudou o plano'])->assertRedirect();

        // Começar outro continua pedindo o plano.
        $this->get(route('batches.create', $template))->assertForbidden();
        $this->get(route('batches.sample', $template))->assertForbidden();
        $this->check($template, "Nome;E-mail\nAna;ana@teste.test\n")->assertForbidden();
        $this->post(route('batches.store', $template), ['token' => str_repeat('a', 32)])->assertForbidden();
    }
}
