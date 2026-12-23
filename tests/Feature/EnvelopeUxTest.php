<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\Folder;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\User;
use App\Services\FeatureManager;
use App\Services\SignupService;
use App\Support\ShortLink;
use App\Support\Trail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Melhorias de uso do envio e do acompanhamento (17/11/2026): links, busca, quem falta, correção, pastas e Início. */
class EnvelopeUxTest extends TestCase
{
    /** Envelope enviado sem campos (Preparar › Enviar para assinatura), com link pessoal. */
    protected function sent(User $sender, array $recipients, bool $order = false): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $env), [
            'subject' => 'Contrato de teste',
            'signing_order_enabled' => $order,
            'recipients' => collect($recipients)->map(fn ($r, $i) => $r + ['type' => 'signer', 'routing_order' => $order ? $i + 1 : 1, 'channel' => 'email', 'auth_method' => 'link'])->all(),
            'send' => true,
        ])->assertSessionHasNoErrors();

        return $env->fresh(['recipients']);
    }

    public function test_sign_now_keeps_the_invitation_link_and_is_always_the_same_link(): void
    {
        $user = User::factory()->create();
        $env = $this->sent($user, [['name' => $user->name, 'email' => $user->email], ['name' => 'Outra Pessoa', 'email' => 'outra@teste.test']]);
        $mine = $env->recipients->firstWhere('email', $user->email);
        $invite = $mine->issueToken(); // o link do convite (o e-mail)

        $first = $this->post(route('envelopes.sign-now', $env))->assertRedirect()->headers->get('Location');
        $second = $this->post(route('envelopes.sign-now', $env))->assertRedirect()->headers->get('Location');
        $this->assertSame($first, $second, 'o mesmo link a cada clique');
        $token = Str::afterLast($first, '/');
        $this->assertNotSame($invite, $token);

        $this->get(route('signing.show', $token))->assertOk();
        $this->get(route('signing.show', $invite))->assertOk(); // antes: "Link inválido"
        $this->assertSame($mine->id, Recipient::findByToken($token)?->id);
    }

    public function test_prepare_of_a_sent_envelope_goes_to_the_envelope_page(): void
    {
        $user = User::factory()->create();
        $env = $this->sent($user, [['name' => 'Ana Lima', 'email' => 'ana@teste.test']]);

        // Aberta direto (Voltar do navegador, favorito): antes, erro 500 pelo tipo de retorno.
        $this->get(route('envelopes.prepare', $env))->assertRedirect(route('envelopes.show', $env));
        // Pela navegação do app (Inertia).
        $this->get(route('envelopes.prepare', $env), ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', route('envelopes.show', $env));
    }

    public function test_share_link_for_who_is_missing_and_closed_with_the_envelope(): void
    {
        $sender = User::factory()->create();
        $env = $this->sent($sender, [['name' => 'Ana Lima', 'email' => 'ana@teste.test']]);
        $ana = $env->recipients->first();

        $res = $this->postJson(route('envelopes.recipients.link', [$env, $ana]))->assertOk();
        $url = $res->json('url');
        $this->assertSame($url, $this->postJson(route('envelopes.recipients.link', [$env, $ana]))->json('url'), 'sempre o mesmo link');
        $token = Str::afterLast($url, '/');
        $this->assertSame(ShortLink::signing($token), $url);
        $this->assertSame(2, AuditEvent::where('envelope_id', $env->id)->where('action', 'link_shared')->count());
        $this->get(route('signing.show', $token))->assertOk();

        // Quem não gerencia o envelope não pega o link.
        $other = User::factory()->create(['account_id' => $sender->account_id, 'role' => 'sender']);
        $this->actingAs($other)->postJson(route('envelopes.recipients.link', [$env, $ana]))->assertForbidden();

        // Anulado: o link para compartilhar só diz o que houve, como o do convite.
        $this->actingAs($sender)->post(route('envelopes.void', $env), ['reason' => 'Teste'])->assertRedirect();
        $this->get(route('signing.show', $token))->assertInertia(fn ($p) => $p->where('state', 'voided')->where('documents', []));
    }

    public function test_history_shows_the_envelope_status_in_portuguese(): void
    {
        $sender = User::factory()->create();
        $env = $this->sent($sender, [['name' => 'Ana Lima', 'email' => 'ana@teste.test']]);
        AuditEvent::where('envelope_id', $env->id)->latest('id')->first()->forceFill(['envelope_status' => 'sent'])->saveQuietly();

        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('audit', function ($rows) {
            $labels = collect($rows)->whereNotNull('envelope_status')->mapWithKeys(fn ($r) => [$r['envelope_status'] => $r['envelope_status_label']]);

            return $labels->get('sent') === 'Em curso' && $labels->every(fn ($label, $status) => $label === Envelope::STATUS_LABELS[$status]);
        }));
    }

    public function test_list_search_looks_at_any_date(): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('envelopes.store'));
        $old = Envelope::latest()->latest('id')->first();
        $old->forceFill(['subject' => 'Locação antiga da Rua A', 'updated_at' => now()->subMonths(8)])->saveQuietly();

        $this->get(route('envelopes.index'))->assertInertia(fn ($p) => $p->has('envelopes.data', 0)->where('filters.date', '6m'));
        $this->get(route('envelopes.index', ['q' => 'Rua A']))->assertInertia(fn ($p) => $p->has('envelopes.data', 1)->where('filters.date', 'all'));
        // Com o período escolhido de propósito, ele vale.
        $this->get(route('envelopes.index', ['q' => 'Rua A', 'date' => '6m']))->assertInertia(fn ($p) => $p->has('envelopes.data', 0));
    }

    public function test_custom_period_includes_the_whole_local_day_in_the_list_and_csv(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        foreach ([
            [$user, 'Antes do intervalo', '2026-11-19 02:59:59'],
            [$user, 'Primeiro instante', '2026-11-19 03:00:00'],
            [$user, 'Último instante', '2026-11-20 02:59:59'],
            [$user, 'Dia seguinte', '2026-11-20 03:00:00'],
            [$other, 'Outra conta', '2026-11-19 12:00:00'],
        ] as [$owner, $subject, $updatedAt]) {
            Envelope::forceCreate(['account_id' => $owner->account_id, 'sender_id' => $owner->id, 'subject' => $subject, 'status' => 'created', 'updated_at' => $updatedAt]);
        }
        $filters = ['date' => 'custom', 'from' => '2026-11-19', 'to' => '2026-11-19'];
        $this->actingAs($user)->get(route('envelopes.index', $filters))->assertInertia(fn ($p) => $p
            ->where('envelopes.meta.total', 2)->where('filters.from', $filters['from'])->where('filters.to', $filters['to'])
            ->where('envelopes.data.0.subject', 'Último instante')->where('envelopes.data.1.subject', 'Primeiro instante'));
        $csv = $this->get(route('envelopes.export', $filters))->assertOk()->streamedContent();
        $this->assertStringContainsString('Último instante', $csv);
        $this->assertStringContainsString('Primeiro instante', $csv);
        $this->assertStringNotContainsString('Dia seguinte', $csv);
        $this->assertStringNotContainsString('Outra conta', $csv);
    }

    public function test_custom_period_rejects_missing_impossible_and_reversed_dates(): void
    {
        $this->actingAs(User::factory()->create());
        $this->getJson(route('envelopes.index', ['date' => 'custom']))->assertUnprocessable()->assertInvalid(['from', 'to']);
        $this->getJson(route('envelopes.export', ['date' => 'custom', 'from' => '2026-02-30', 'to' => '2026-03-01']))->assertUnprocessable()->assertInvalid('from');
        $this->getJson(route('envelopes.index', ['date' => 'custom', 'from' => '2026-11-20', 'to' => '2026-11-19']))->assertUnprocessable()->assertInvalid('to');
    }

    public function test_parallel_signer_sees_sign_and_who_is_missing(): void
    {
        $sender = User::factory()->create();
        $second = User::factory()->create(['account_id' => $sender->account_id, 'role' => 'sender']);
        $this->sent($sender, [['name' => 'Ana Lima', 'email' => 'ana@teste.test'], ['name' => $second->name, 'email' => $second->email]]);

        $this->actingAs($second)->get(route('envelopes.index', ['folder' => 'action']))->assertInertia(fn ($p) => $p
            ->has('envelopes.data', 1)
            ->where('envelopes.data.0.waiting_for', 'me')
            ->where('envelopes.data.0.signed_count', 0)
            ->where('envelopes.data.0.total_count', 2)
            ->where('envelopes.data.0.waiting_names', ['Ana Lima', $second->name]));
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('envelopeCounts.action', 1));
    }

    public function test_remind_one_person_and_not_during_correction(): void
    {
        $sender = User::factory()->create();
        $env = $this->sent($sender, [['name' => 'Ana Lima', 'email' => 'ana@teste.test'], ['name' => 'Bruno Reis', 'email' => 'bruno@teste.test']]);
        [$ana, $bruno] = [$env->recipients[0], $env->recipients[1]];

        $this->travel(6)->minutes(); // um aviso por pessoa a cada 5 minutos
        $this->post(route('envelopes.recipients.remind', [$env, $bruno]))->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1, AuditEvent::where('envelope_id', $env->id)->where('action', 'reminder_sent')->where('recipient_id', $bruno->id)->count());
        $this->assertSame(0, AuditEvent::where('envelope_id', $env->id)->where('action', 'reminder_sent')->where('recipient_id', $ana->id)->count());

        $this->post(route('envelopes.correct', $env))->assertRedirect();
        $this->post(route('envelopes.recipients.remind', [$env, $ana]))->assertSessionHasErrors('envelope');
    }

    public function test_cancel_correction_only_while_nothing_changed(): void
    {
        $sender = User::factory()->create();
        $env = $this->sent($sender, [['name' => 'Ana Lima', 'email' => 'ana@teste.test']]);
        $token = $env->recipients->first()->issueToken();

        $this->post(route('envelopes.correct', $env))->assertRedirect(route('envelopes.prepare', $env));
        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('can.cancel_correction', true));
        $this->post(route('envelopes.correct.cancel', $env))->assertRedirect(route('envelopes.show', $env));
        $this->assertSame('sent', $env->fresh()->status);
        $this->get(route('signing.show', $token))->assertInertia(fn ($p) => $p->where('state', 'sign'));
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'correction_canceled')->exists());

        // Depois de mudar algo, só enviando as correções.
        $this->post(route('envelopes.correct', $env))->assertRedirect();
        $this->put(route('envelopes.update', $env), ['subject' => 'Contrato corrigido'])->assertSessionHasNoErrors();
        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('can.cancel_correction', false));
        $this->post(route('envelopes.correct.cancel', $env))->assertSessionHasErrors('envelope');
        $this->assertSame('correct', $env->fresh()->status);
    }

    /** Ação sem campo na tela que o servidor recusa (outra aba, clique atrasado): o motivo sai no aviso do canto. */
    public function test_a_refused_action_says_why(): void
    {
        $sender = User::factory()->create();
        $env = $this->sent($sender, [['name' => 'Ana Lima', 'email' => 'ana@teste.test']]);
        $page = route('envelopes.show', $env);
        $refused = fn (string $method, string $route, string $why, array $data = []) => $this->from($page)->{$method}(route($route, $env), $data)
            ->assertRedirect($page)->assertSessionHas('error', $why)->assertSessionMissing('success');

        $refused('post', 'envelopes.send', 'Este envelope já foi enviado.');
        $refused('post', 'envelopes.correct.cancel', 'Este envelope não está em correção.');
        $refused('delete', 'envelopes.destroy', 'Anule o envelope antes de excluí-lo.');
        $this->post(route('envelopes.void', $env), ['reason' => 'Engano'])->assertSessionHas('success');
        $refused('post', 'envelopes.void', 'Só é possível anular envelopes em curso.', ['reason' => 'Engano']);
        $refused('post', 'envelopes.correct', 'Só é possível corrigir envelopes em curso.');
        // O motivo que falta continua no campo da janela.
        $this->from($page)->post(route('envelopes.void', $env), ['reason' => ''])->assertSessionHasErrors('reason')->assertSessionMissing('error');
    }

    public function test_move_one_envelope_to_a_folder_without_bulk_actions(): void
    {
        $sender = User::factory()->create();
        FeatureOverride::create(['scope' => 'account', 'scope_id' => $sender->account_id, 'feature_key' => 'bulk_actions', 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $env = $this->sent($sender, [['name' => 'Ana Lima', 'email' => 'ana@teste.test']]);
        $folder = Folder::create(['user_id' => $sender->id, 'name' => 'Locações']);
        $foreign = Folder::create(['user_id' => User::factory()->create(['account_id' => $sender->account_id])->id, 'name' => 'De outra pessoa']);

        $this->put(route('envelopes.move', $env), ['folder_id' => $folder->id])->assertRedirect()->assertSessionHas('success');
        $this->assertSame($folder->id, $env->fresh()->folder_id);
        $this->put(route('envelopes.move', $env), ['folder_id' => $foreign->id])->assertSessionHas('error');
        $this->assertSame($folder->id, $env->fresh()->folder_id);
        $this->put(route('envelopes.move', $env), ['folder_id' => null])->assertSessionHas('success');
        $this->assertNull($env->fresh()->folder_id);
    }

    public function test_dropping_a_file_on_home_starts_the_envelope_and_a_blank_draft_is_discarded(): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('envelopes.store'), ['files' => [$this->fixturePdf('locacao.pdf')]])->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();
        $this->assertSame(1, $env->documents()->count());
        $this->assertSame('locacao', $env->subject, 'o nome sugerido é o do documento, sem a extensão');

        // "Enviar documento" e fechar sem fazer nada: o rascunho vazio não fica.
        $this->post(route('envelopes.store'));
        $blank = Envelope::query()->whereKeyNot($env->id)->latest('created_at')->latest('id')->first();
        $this->put(route('envelopes.update', $blank), ['close' => true])->assertRedirect(route('envelopes.index'));
        $this->assertNull(Envelope::query()->find($blank->id));
        $this->assertNotNull($env->fresh());
    }

    public function test_sender_who_signs_first_goes_straight_to_signing(): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('envelopes.store'));
        $env = Envelope::latest()->latest('id')->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        $res = $this->put(route('envelopes.update', $env), [
            'subject' => 'Termo',
            'recipients' => [['type' => 'signer', 'name' => $sender->name, 'email' => $sender->email, 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'link']],
            'send' => true,
        ]);
        $this->assertStringContainsString('/assinar/', (string) $res->headers->get('Location'));
    }

    public function test_home_first_steps_and_plan_line(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('home'))->assertInertia(fn ($p) => $p
            ->where('onboarding.steps.0', ['key' => 'send', 'done' => false])
            ->has('onboarding.steps', 5) // envio, assinatura, equipe, empresa e o "Conte sobre você" (opcional)
            ->where('onboarding.steps.4', ['key' => 'about', 'done' => false])
            ->where('overview.drafts', 0));

        $this->post(route('home.onboarding.dismiss'))->assertRedirect();
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('onboarding', null));
    }

    public function test_home_has_what_waits_for_the_person_and_no_last_envelopes(): void
    {
        // Últimos envelopes saiu do Início do site em 12/12/2026 (os apps seguem com eles pela API): o Início não manda a
        // lista, e o que só recebeu e ainda não assinou continua em "Aguardando você".
        $sender = User::factory()->create();
        $signer = User::factory()->create(['email' => 'bia@teste.test', 'account_id' => $sender->account_id]);
        $this->sent($sender, [['name' => 'Bia Souza', 'email' => 'bia@teste.test']]);

        $this->actingAs($sender)->get(route('home'))->assertInertia(fn ($p) => $p->missing('activity'));
        $this->actingAs($signer)->get(route('home'))->assertInertia(fn ($p) => $p->missing('activity')->has('tasks', 1));
    }

    public function test_who_signed_their_part_downloads_the_original_and_sees_the_signup_invite(): void
    {
        $sender = User::factory()->create();
        $env = $this->sent($sender, [['name' => 'Ana Lima', 'email' => 'ana@teste.test'], ['name' => 'Bruno Reis', 'email' => 'bruno@teste.test']]);
        $token = $env->recipients->first()->issueToken();
        auth()->logout();

        // Na vez da pessoa, o que a página mostra; o assinado, só na conclusão.
        $this->get(route('signing.download', [$token, 'original']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('signing.download', [$token, 'signed']))->assertNotFound();
        $this->post(route('signing.consent', $token))->assertRedirect();
        $this->post(route('signing.finish', $token))->assertRedirect();
        $this->get(route('signing.download', [$token, 'original']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('signing.download', [$token, 'signed']))->assertNotFound(); // o assinado só na conclusão

        // Convite para conhecer o ODSign: só com o cadastro público disponível.
        $this->get(route('signing.show', $token))->assertInertia(fn ($p) => $p->where('state', 'signed')->where('signupUrl', null));
    }

    /** Baixar antes de assinar (23/12/2026): só o que a pessoa já pode ver. */
    public function test_the_document_is_downloaded_before_signing_only_in_their_turn(): void
    {
        $env = $this->sent(User::factory()->create(), [['name' => 'Ana Lima', 'email' => 'ana@teste.test'], ['name' => 'Bruno Reis', 'email' => 'bruno@teste.test', 'routing_order' => 2]], order: true);
        [$ana, $bruno] = $env->recipients->sortBy('routing_order')->values()->map(fn ($r) => $r->issueToken())->all();
        auth()->logout();
        $shown = $this->get(route('signing.document', [$ana, $env->documents->first()]))->assertOk()->getContent();
        $this->assertSame($shown, $this->get(route('signing.download', [$ana, 'original']))->assertOk()->getContent());
        $this->assertStringContainsString('(documento original)', Trail::downloadName((string) $env->auditEvents()->where('action', 'downloaded')->sole()->description));
        $this->get(route('signing.download', [$bruno, 'original']))->assertNotFound(); // ainda não é a vez
        foreach (['correct', 'voided', 'declined', 'expired'] as $status) {
            $env->forceFill(['status' => $status])->save();
            $this->assertContains($this->get(route('signing.download', [$ana, 'original']))->getStatusCode(), [404, 410], $status);
        }
    }

    public function test_locked_features_name_the_cheapest_plan_that_has_them(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $entry = Plan::factory()->create(['name' => 'Entrada', 'price' => 29, 'is_public' => true, 'active' => true, 'purchasable' => true]);
        $office = Plan::factory()->create(['name' => 'Escritório', 'price' => 69, 'is_public' => true, 'active' => true, 'purchasable' => true]);
        $big = Plan::factory()->create(['name' => 'Grande', 'price' => 149, 'is_public' => true, 'active' => true, 'purchasable' => true]);
        // Só esses três à venda (a base de teste também tem o catálogo padrão).
        Plan::query()->whereNotIn('id', [$entry->id, $office->id, $big->id])->update(['is_public' => false]);
        $user->account->update(['plan_id' => $entry->id]);
        FeatureOverride::create(['scope' => 'plan', 'scope_id' => $entry->id, 'feature_key' => 'templates', 'enabled' => false]);
        app(FeatureManager::class)->flush();

        $this->actingAs($user)->get(route('home'))->assertInertia(fn ($p) => $p
            ->where('features.templates', false)
            ->where('locked.templates', 'Escritório')
            ->missing('locked.reports'));

        // Desligado pelo administrador ou pelo Superadmin (ajuste da conta): não é questão de plano, sem cadeado.
        FeatureOverride::create(['scope' => 'account', 'scope_id' => $user->account_id, 'feature_key' => 'reports', 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('features.reports', false)->missing('locked.reports'));
    }

    public function test_signer_without_account_gets_the_invite_on_the_page(): void
    {
        config(['site.domain' => 'odsign.test']);
        $this->partialMock(SignupService::class, fn ($m) => $m->shouldReceive('available')->andReturn(true));
        $sender = User::factory()->create();
        $env = $this->sent($sender, [['name' => 'Ana Lima', 'email' => 'ana@teste.test']]);
        $token = $env->recipients->firstWhere('email', 'ana@teste.test')->issueToken();
        auth()->logout();

        $this->post(route('signing.consent', $token))->assertRedirect();
        $this->post(route('signing.finish', $token))->assertRedirect();
        $this->get(route('signing.show', $token))->assertInertia(fn ($p) => $p->where('signupUrl', 'https://odsign.test/cadastro?utm_source=assinatura&utm_medium=pagina-de-assinatura&utm_campaign=convite'));
    }
}
