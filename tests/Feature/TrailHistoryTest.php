<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Services\EnvelopeService;
use App\Services\Storage\DocumentStorage;
use App\Support\Presenter;
use App\Support\Trail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ComparesPdfPages;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * O histórico conta o que aconteceu (22/12/2026): quem assina pelo link é o destinatário, com o IP dele; cada linha diz o que
 * valia na hora, mesmo depois de uma correção; celular sempre parcialmente oculto; e tudo tem nome em português.
 */
class TrailHistoryTest extends TestCase
{
    use ComparesPdfPages, SendsEnvelopes;

    /** @return Collection<int, string> linhas do histórico como a trilha as imprime */
    protected function history(Envelope $env): Collection
    {
        $env = $env->fresh(['recipients', 'auditEvents', 'sender']);

        return $env->auditEvents->map(fn (AuditEvent $a) => Trail::describe($a, $env, false));
    }

    // ---------------------------------------------------------------- quem agiu

    #[DataProvider('sessions')]
    public function test_who_signs_by_the_link_is_the_recipient_whatever_session_is_open(string $session): void
    {
        $sender = User::factory()->create(['name' => 'Rita Remetente', 'email' => 'rita@empresa-a.test']);
        $other = User::factory()->create(['account_id' => Account::factory()->create()->id, 'name' => 'Login Particular', 'email' => 'particular@empresa-b.test']);
        $env = $this->sent($sender, [$this->person('Maria', 'maria@teste.test')]);
        $t = $this->tokenFrom($this->mailsTo('maria@teste.test')->last());
        auth()->logout();
        if ($session !== 'nenhuma') {
            $this->actingAs($session === 'remetente' ? $sender : $other);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77']);
        $this->get(route('signing.show', $t))->assertOk();
        $this->post(route('signing.consent', $t));
        $this->post(route('signing.finish', $t))->assertSessionHasNoErrors();
        auth()->logout();

        $env = $env->fresh(['recipients', 'auditEvents', 'sender']);
        $this->assertSame('completed', $env->status);
        foreach (['opened', 'consented', 'signed'] as $action) {
            $event = $env->auditEvents->firstWhere('action', $action);
            $this->assertSame([null, 'Maria', 'maria@teste.test'], [$event->user_id, $event->actor_name, $event->actor_email], $action);
            $this->assertSame('198.51.100.77', Trail::ip($event, $env), "IP na trilha: {$action}");
        }
        $this->assertSame('Sistema', $env->auditEvents->firstWhere('action', 'completed')->actor_name);
        $screen = $this->actingAs($sender)->get(route('envelopes.show', $env))->assertOk()->viewData('page')['props']['audit'];
        $this->assertStringNotContainsString('particular', mb_strtolower((string) json_encode($screen)));
    }

    /** @return array<string, array{0: string}> */
    public static function sessions(): array
    {
        return ['sem sessão' => ['nenhuma'], 'o próprio remetente' => ['remetente'], 'alguém de outra conta' => ['outra conta']];
    }

    /** Registros de antes, com a sessão que estava aberta: a tela e a API mostram o destinatário, e a trilha, o IP. */
    public function test_records_made_with_the_open_session_are_shown_as_the_recipient(): void
    {
        $env = $this->sent(User::factory()->create(), [$this->person('Maria', 'maria@teste.test')]);
        $other = User::factory()->create(['account_id' => Account::factory()->create()->id, 'name' => 'Login Particular', 'email' => 'particular@empresa-b.test']);
        $event = AuditEvent::create(['envelope_id' => $env->id, 'recipient_id' => $env->recipients->first()->id, 'user_id' => $other->id, 'action' => 'signed', 'description' => 'Maria assinou o envelope (link pessoal)',
            'actor_name' => $other->name, 'actor_email' => $other->email, 'source' => 'web', 'ip' => '198.51.100.77', 'envelope_status' => 'sent', 'created_at' => now()]);
        $shown = Presenter::audit($event);
        $this->assertSame(['Maria', 'maria@teste.test'], [$shown['actor_name'], $shown['actor_email']]);
        $this->assertSame('198.51.100.77', Trail::ip($event, $env));
        // O que o remetente faz continua com o nome dele.
        $sent = Presenter::audit($env->auditEvents()->where('action', 'sent')->whereNotNull('recipient_id')->firstOrFail());
        $this->assertSame($env->sender->name, $sent['actor_name']);
    }

    /** Um envelope com muita gente passa de mil linhas: abrir o histórico não pode custar uma consulta por linha. */
    public function test_a_long_history_opens_with_the_same_queries(): void
    {
        $sender = User::factory()->create();
        $env = $this->sent($sender, [$this->person('Maria', 'maria@teste.test')]);
        $opened = fn (int $times) => AuditEvent::insert(array_fill(0, $times, ['envelope_id' => $env->id, 'recipient_id' => $env->recipients->first()->id, 'user_id' => $sender->id,
            'action' => 'opened', 'description' => 'Maria abriu o envelope', 'actor_name' => $sender->name, 'source' => 'web', 'envelope_status' => 'sent', 'created_at' => now()]));
        [, $api] = ApiToken::issue($sender, 'teste');
        [, $device] = ApiToken::issue($sender, 'App', 'device');
        $queries = function () use ($env, $sender, $api, $device) {
            $count = 0;
            DB::listen(function () use (&$count) {
                $count++;
            });
            $this->actingAs($sender)->get(route('envelopes.show', $env))->assertOk();
            auth()->forgetGuards();
            $this->getJson(route('api.envelopes.audit', $env), ['Authorization' => "Bearer {$api}"])->assertOk();
            auth()->forgetGuards();
            $this->getJson(route('mobile.envelopes.audit', $env), ['Authorization' => "Bearer {$device}"])->assertOk();

            return $count;
        };
        $opened(1);
        $this->freezeTime(); // o token grava a hora do último uso: virar o segundo não conta
        $queries(); // a primeira visita também enche o cache
        $short = $queries();
        $opened(60);
        $this->assertSame($short, $queries());
    }

    // ---------------------------------------------------------------- o que valia na hora

    public function test_after_a_correction_each_line_says_what_was_valid_then(): void
    {
        $this->requireGhostscript();
        $this->whatsappReady();
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromScreen($env, [
            $this->person('Ana Locadora', 'ana@teste.test'),
            $this->person('Bruno Fiador', null, '11 98765-4321'),
            $this->person('Carla Retirada', null, '21 97777-6666', ['type' => 'viewer', 'auth_method' => null, 'auth_methods' => null]),
        ], ['expire_enabled' => true, 'expire_after_days' => 10])->assertSessionHasNoErrors();
        $first = $env->fresh()->expires_at;

        // Ana passa a receber pelo WhatsApp e a desenhar a assinatura; Bruno troca de número; Carla sai; e o prazo muda.
        $this->post(route('envelopes.correct', $env));
        [$ana, $bruno, $carla] = $env->recipients()->orderBy('id')->get()->all();
        $people = $this->screenPayload($env, [
            $ana->id => ['channel' => 'whatsapp', 'email' => null, 'phone' => '11 91111-1111', 'auth_method' => 'signature', 'auth_methods' => ['signature']],
            $bruno->id => ['phone' => '11 92222-2222'],
        ]);
        $this->sendFromScreen($env, collect($people)->reject(fn ($p) => $p['id'] === $carla->id)->values()->all(), ['expire_enabled' => true, 'expire_after_days' => 40])->assertSessionHasNoErrors();
        $second = $env->fresh()->expires_at;
        $day = fn ($d) => $d->copy()->timezone('America/Sao_Paulo')->format('d/m/Y');
        $this->assertNotSame($day($first), $day($second));

        $expected = [
            'O envelope foi enviado para assinatura. Data limite para assinatura: '.$day($first).'.',
            'Convite enviado a Ana Locadora [ana@teste.test] para assinar, via e-mail. Forma de autenticação: Link pessoal.',
            'Convite enviado a Bruno Fiador [+55 11 •••••-4321] para assinar, via WhatsApp. Forma de autenticação: Link pessoal.',
            'Convite enviado a Carla Retirada [+55 21 •••••-6666] para visualizar, via WhatsApp.',
            'O envelope foi corrigido e reenviado. Data limite para assinatura: '.$day($second).'.',
            'Convite enviado a Ana Locadora [+55 11 •••••-1111] para assinar, via WhatsApp. Forma de autenticação: Assinatura na tela.',
            'Convite enviado a Bruno Fiador [+55 11 •••••-2222] para assinar, via WhatsApp. Forma de autenticação: Link pessoal.',
        ];
        $history = $this->history($env);
        $this->assertSame($expected, $history->filter(fn ($line) => preg_match('/^(O envelope foi (enviado|corrigido)|Convite enviado a )/', $line))->values()->all());

        // No documento assinado, nenhum celular inteiro: nem o de agora, nem o de antes, nem o de quem saiu.
        $env->recipients()->update(['status' => 'signed', 'signed_at' => now()]);
        app(EnvelopeService::class)->activateRoutingOrder($env->fresh());
        $printed = $this->words(app(DocumentStorage::class)->get($env->fresh()->final_document_path));
        $this->assertStringContainsString('Carla Retirada', $printed);
        foreach (['98765', '97777', '91111', '92222'] as $digits) {
            $this->assertStringNotContainsString($digits, $printed);
        }
    }

    /** Registros de antes não guardam o que valia: o convite só é completado se a pessoa não foi corrigida depois. */
    public function test_older_records_never_get_details_that_changed_later(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromScreen($env, [$this->person('Ana', 'ana@teste.test'), $this->person('Bruno', 'bruno@teste.test')], ['expire_enabled' => true, 'expire_after_days' => 10])->assertSessionHasNoErrors();
        AuditEvent::where('envelope_id', $env->id)->update(['meta' => null]);
        $limit = 'Data limite para assinatura';
        $this->assertStringContainsString($limit, $this->history($env)[1]);
        $this->assertContains('Convite enviado a Ana [ana@teste.test] para assinar, via e-mail. Forma de autenticação: Link pessoal.', $this->history($env));

        $this->post(route('envelopes.correct', $env));
        $ana = $env->recipients()->where('name', 'Ana')->firstOrFail();
        $this->sendFromScreen($env, $this->screenPayload($env, [$ana->id => ['auth_method' => 'signature', 'auth_methods' => ['signature']]]), ['expire_enabled' => true, 'expire_after_days' => 40])->assertSessionHasNoErrors();
        AuditEvent::where('envelope_id', $env->id)->update(['meta' => null]);
        $history = $this->history($env);
        $this->assertSame('O envelope foi enviado para assinatura.', $history[1], 'o prazo daquele envio não é conhecido');
        $this->assertStringContainsString($limit, $history->first(fn ($line) => str_contains($line, 'corrigido e reenviado')));
        $invites = $history->filter(fn ($line) => str_starts_with($line, 'Convite enviado a'))->values();
        $this->assertSame('Convite enviado a Ana [ana@teste.test].', $invites[0]);
        $this->assertSame('Convite enviado a Bruno [bruno@teste.test] para assinar, via e-mail. Forma de autenticação: Link pessoal.', $invites[1]);
        $this->assertStringContainsString('Forma de autenticação: Assinatura na tela', $invites[2]);
    }

    /** Pela API, a mesma pessoa pode ter e-mail e celular: a forma de envio é a do contato que a linha mostra. */
    public function test_the_channel_is_the_one_of_the_contact_in_the_line(): void
    {
        $this->whatsappReady();
        [, $token] = ApiToken::issue(User::factory()->create(), 'teste');
        $id = $this->withToken($token)->post('/api/v1/envelopes', ['subject' => 'Contrato', 'files' => [$this->fixturePdf()], 'send' => 1,
            'recipients' => [['name' => 'Maria', 'email' => 'maria@teste.test', 'phone' => '11 98765-4321', 'channel' => 'whatsapp', 'auth_method' => 'link']]], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $history = $this->history(Envelope::withoutGlobalScopes()->findOrFail($id));
        $this->assertContains('Convite enviado a Maria [maria@teste.test] para assinar, via e-mail. Forma de autenticação: Link pessoal.', $history);
        $this->assertCount(1, $history->filter(fn ($line) => str_contains($line, 'WhatsApp') && str_contains($line, 'Maria')), 'a mensagem do celular tem a linha dela');
    }

    public function test_only_phone_numbers_are_hidden(): void
    {
        $env = $this->sent(User::factory()->create(), [$this->person('Ana', 'ana@teste.test')])->load('auditEvents');
        $line = fn (string $text) => Trail::describe(new AuditEvent(['action' => 'resent', 'description' => $text]), $env, false);
        $this->assertSame('Convite reenviado a Ana [+55 11 ••••-4321].', $line('Convite reenviado a Ana [+55 11 3876-4321]'));
        $this->assertSame('Convite reenviado a João [+35 ••••••5678].', $line('Convite reenviado a João [+351912345678]'));
        foreach (['Convite reenviado a Ana [ana+5511987654321@teste.test].', 'Motivo: cláusula 12+123456789012345678 e R$ 1.234,56.'] as $text) {
            $this->assertSame($text, $line($text));
        }
    }

    // ---------------------------------------------------------------- nomes e downloads

    /** Toda ação que o código grava tem nome em português na tela, na API e no contrato. */
    public function test_every_action_has_a_name(): void
    {
        $actions = collect(File::allFiles(app_path()))->flatMap(function ($file) {
            preg_match_all("/(?:audit|AuditLogger::class\\))->log\\(\\s*\\\$[\\w>\\-]+,\\s*(?:\\\$\\w+ \\? )?'([a-z_]+)'(?: : '([a-z_]+)')?/", $file->getContents(), $m);

            return [...$m[1], ...array_filter($m[2])];
        })->merge(collect(array_keys(Recipient::TOKEN_METHODS))->flatMap(fn ($method) => ["{$method}_code_sent", "{$method}_code_failed"]))->unique()->values();
        $this->assertGreaterThan(35, $actions->count());
        $this->assertContains('whatsapp_signing_clicked', $actions);
        $this->assertContains('corrected', $actions);
        $this->assertSame([], $actions->reject(fn ($action) => isset(AuditEvent::ACTION_LABELS[$action]))->values()->all());
        foreach (AuditEvent::ACTION_LABELS as $action => $label) {
            $this->assertNotSame($action, $label);
        }
    }

    public function test_downloads_are_in_the_history_by_every_way(): void
    {
        $sender = User::factory()->create(['name' => 'Rita']);
        $env = $this->sent($sender, [$this->person('Ana', 'ana@teste.test')]);
        $this->signAs($t = $this->tokenFrom($this->mailsTo('ana@teste.test')->last()));
        auth()->logout();
        $this->get(route('signing.download', [$t, 'signed']))->assertOk();
        $this->actingAs($sender)->get(route('envelopes.download', [$env, 'package']))->assertOk();
        auth()->logout();
        [, $api] = ApiToken::issue($sender, 'teste');
        $this->withToken($api)->get("/api/v1/envelopes/{$env->id}/documents/certificate")->assertOk();
        app('auth')->forgetGuards();
        [, $device] = ApiToken::issue($sender, 'App', 'device');
        $this->withToken($device)->get("/api/app/envelopes/{$env->id}/files/original")->assertOk();
        app('auth')->forgetGuards();

        $rows = collect($this->withToken($api)->getJson("/api/v1/envelopes/{$env->id}/audit-events")->assertOk()->json('data'))->where('action', 'downloaded')
            ->map(fn ($a) => [$a['source'], $a['description']])->values()->all();
        $this->assertSame([
            ['web', 'Ana transferiu o documento (documento assinado)'],
            ['web', 'Rita transferiu o documento (trilha completa em ZIP)'],
            ['api', 'Rita transferiu o documento (comprovante de conclusão)'],
            ['api', 'Rita transferiu o documento (documento original)'],
        ], $rows);
    }

    public function test_the_role_of_who_signed_comes_before_the_envelope_also_in_older_records(): void
    {
        $env = new Envelope;
        $line = function (string $text, string $action = 'signed') use ($env) {
            $env->setRelation('recipients', collect())->setRelation('auditEvents', collect());

            return (string) Trail::emphasize(Trail::describe(new AuditEvent(['action' => $action, 'description' => $text]), $env, false), ['Ana'], $action === 'signed');
        };
        foreach ([
            'Ana assinou o envelope (link pessoal)' => '<b>Ana </b>assinou o envelope (link pessoal).',
            'Ana assinou como vendedor o envelope (selfie com documento)' => '<b>Ana </b>assinou como <b>vendedor </b>o envelope (selfie com documento).',
            'Ana assinou o envelope como vendedor (selfie com documento)' => '<b>Ana </b>assinou como <b>vendedor </b>o envelope (selfie com documento).',
            'Ana assinou o envelope como prestador(a) de serviços' => '<b>Ana </b>assinou como <b>prestador(a) de serviços </b>o envelope.',
            'Ana assinou o envelope como síndico (bloco b) (link pessoal)' => '<b>Ana </b>assinou como <b>síndico (bloco b) </b>o envelope (link pessoal).',
            'Ana assinou como <i>sócio</i> o envelope' => '<b>Ana </b>assinou como <b>&lt;i&gt;sócio&lt;/i&gt; </b>o envelope.',
        ] as $text => $expected) {
            $this->assertSame($expected, $line($text));
        }
        $this->assertSame('Lembrete: assinou como vendedor o envelope.', $line('Lembrete: assinou como vendedor o envelope', 'reminded'));
    }

    /** Trilha enxuta (23/12/2026): as etapas da assinatura numa linha, sem perder nenhuma; o que foi refeito ou falhou fica na própria linha. */
    public function test_the_trail_folds_the_steps_of_a_signature_and_loses_none(): void
    {
        $env = (new Envelope)->forceFill(['id' => (string) Str::uuid()]);
        $people = collect([1, 2])->map(fn (int $id) => (new Recipient)->forceFill(['id' => $id, 'name' => "Pessoa {$id}", 'type' => 'signer']));
        $rows = [
            ['23:50:00', 'sent', 'Convite enviado a Pessoa 1', 1, null], ['23:50:01', 'sent', 'Convite enviado a Pessoa 2', 2, null],
            ['23:50:05', 'whatsapp_sent', 'Convite enviado por WhatsApp a Pessoa 1', 1, null], ['23:51:00', 'whatsapp_sent', 'Lembrete enviado por WhatsApp a Pessoa 1', 1, null],
            ['23:52:00', 'opened', 'Pessoa 1 abriu o envelope', 1, 'A'], ['23:52:10', 'consented', 'Pessoa 1 aceitou o termo', 1, 'A'],
            ['23:53:00', 'identity_document_captured', 'Frente do documento', 1, 'A'], ['23:53:10', 'sms_code_failed', 'Código errado', 1, 'A'],
            ['23:54:00', 'identity_document_captured', 'Frente do documento', 1, 'B'], ['23:55:00', 'consented', 'Pessoa 2 aceitou o termo', 2, 'C'],
            ['24:01:00', 'tax_id_informed', 'Pessoa 1 informou o CPF', 1, 'B'], ['24:02:00', 'signed', 'Pessoa 1 assinou o envelope', 1, 'B'],
        ];
        $events = collect($rows)->map(fn (array $r, int $i) => (new AuditEvent)->forceFill(['id' => $i + 1, 'action' => $r[1], 'description' => $r[2], 'recipient_id' => $r[3], 'ip' => $r[4],
            'created_at' => now()->startOfDay()->setTimezone('UTC')->addSeconds((int) substr($r[0], 0, 2) * 3600 + (int) substr($r[0], 3, 2) * 60 + (int) substr($r[0], 6, 2))]));
        $env->setRelation('recipients', $people)->setRelation('auditEvents', $events);

        $day = $events[0]->created_at->format('d/m/Y');
        $trail = Trail::history($env, 'UTC', true);
        $this->assertSame([
            ['Convite enviado a Pessoa 1', ['WhatsApp enviado 23:50:05']], ['Convite enviado a Pessoa 2', []], ['Lembrete enviado por WhatsApp a Pessoa 1', []], ['Pessoa 1 abriu o envelope', []],
            ['Frente do documento', []], ['Código errado', []], ['Pessoa 2 aceitou o termo', []],
            ['Pessoa 1 assinou o envelope', ["Aceite do termo {$day} 23:52:10 (IP A)", "Frente do documento {$day} 23:54:00", 'CPF informado 00:01:00']],
        ], $trail->map(fn (array $r) => [explode(' para assinar', rtrim(explode(', via', $r['text'])[0], '.'))[0], $r['steps']])->all());
        $this->assertSame($events->count(), $trail->count() + $trail->sum(fn (array $r) => count($r['steps'])), 'nenhum registro se perde');
        $this->assertCount($events->count(), Trail::history($env, 'UTC', false), 'no comprovante, um por linha');
    }
}
