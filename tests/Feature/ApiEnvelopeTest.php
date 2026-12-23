<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\EnvelopeApiController;
use App\Http\Middleware\CompleteForm;
use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\EnvelopeService;
use App\Services\Storage\DocumentStorage;
use App\Support\Tenant;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ComparesPdfPages;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** POST /api/v1/envelopes: cada campo com a pessoa certa, nada que prenda quem assina e nada pela metade. */
class ApiEnvelopeTest extends TestCase
{
    use ComparesPdfPages, SendsEnvelopes;

    protected const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function api(User $user, string $kind = 'personal'): static
    {
        [, $token] = ApiToken::issue($user, 'ERP', $kind);

        return $this->withToken($token)->withHeader('Accept', 'application/json');
    }

    /** @param  array<string, mixed>  $extra */
    protected function payload(array $extra = []): array
    {
        return $extra + ['subject' => 'Contrato', 'files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Ana', 'email' => 'ana@teste.test', 'auth_method' => 'link']]];
    }

    protected function drafts(): int
    {
        return Envelope::withoutGlobalScopes()->where('is_template', false)->count();
    }

    /** @return array<string, array{0: string, 1: array<string, ?int>}> signing_order e a ordem de cada pessoa, na ordem da lista do pedido */
    public static function orders(): array
    {
        return [
            'sem ordem de assinatura' => ['0', ['Ana' => 3, 'Bruno' => 1, 'Caio' => 2]],
            'ordem igual à da lista' => ['1', ['Ana' => 1, 'Bruno' => 2, 'Caio' => 3]],
            'lista fora da ordem de assinatura' => ['1', ['Ana' => 3, 'Bruno' => 1, 'Caio' => 2]],
            'duas pessoas na mesma vez' => ['1', ['Ana' => 2, 'Bruno' => 1, 'Caio' => 1]],
            'ordem de assinatura não informada' => ['1', ['Ana' => null, 'Bruno' => null, 'Caio' => null]],
        ];
    }

    /** @param  array<string, ?int>  $people */
    #[DataProvider('orders')]
    public function test_recipient_index_is_the_position_in_the_request(string $signingOrder, array $people): void
    {
        $res = $this->api(User::factory()->create())->post('/api/v1/envelopes', $this->payload([
            'signing_order' => $signingOrder,
            'recipients' => collect($people)->map(fn (?int $order, string $name) => array_filter(['name' => $name, 'email' => strtolower($name).'@teste.test', 'routing_order' => $order]))->values()->all(),
            'fields' => [
                ['recipient_index' => 0, 'type' => 'signature', 'page' => 1, 'x' => 40, 'y' => 600],
                ['recipient_index' => 1, 'type' => 'signature', 'page' => 1, 'x' => 220, 'y' => 600],
                ['recipient_index' => 2, 'type' => 'signature', 'page' => 1, 'x' => 400, 'y' => 600],
            ],
        ]))->assertCreated();

        $names = collect($res->json('data.recipients'))->pluck('name', 'id');
        $this->assertSame([40 => 'Ana', 220 => 'Bruno', 400 => 'Caio'], collect($res->json('data.fields'))->mapWithKeys(fn ($f) => [(int) $f['x'] => $names[$f['recipient_id']]])->sortKeys()->all());
    }

    /** Do pedido ao documento assinado: o nome de cada parte sai na linha dela. */
    public function test_each_party_signs_on_its_own_line_of_the_final_document(): void
    {
        $this->requireGhostscript();
        $res = $this->api(User::factory()->create())->post('/api/v1/envelopes', $this->payload([
            'signing_order' => '1', 'send' => '1',
            'recipients' => [['name' => 'Ana Contratante', 'email' => 'ana@teste.test', 'routing_order' => 2], ['name' => 'Bruno Contratada', 'email' => 'bruno@teste.test', 'routing_order' => 1]],
            'fields' => [
                ['recipient_index' => 0, 'type' => 'signature', 'page' => 1, 'x' => 72, 'y' => 560], ['recipient_index' => 0, 'type' => 'name', 'page' => 1, 'x' => 72, 'y' => 610],
                ['recipient_index' => 1, 'type' => 'signature', 'page' => 1, 'x' => 330, 'y' => 560], ['recipient_index' => 1, 'type' => 'name', 'page' => 1, 'x' => 330, 'y' => 610],
            ],
        ]))->assertCreated();
        $this->app['auth']->forgetGuards();
        $envelope = Envelope::withoutGlobalScopes()->findOrFail($res->json('data.id'));
        foreach (['bruno@teste.test', 'ana@teste.test'] as $email) {
            $token = Recipient::where('envelope_id', $envelope->id)->where('email', $email)->firstOrFail()->issueToken();
            $this->get(route('signing.show', $token))->assertOk();
            $this->post(route('signing.consent', $token));
            $this->postJson(route('signing.adopt', $token), ['type' => 'draw', 'full_name' => $email, 'initials' => 'X', 'signature' => self::PNG, 'initials_image' => self::PNG])->assertOk();
            $this->post(route('signing.finish', $token))->assertSessionHasNoErrors();
        }

        $envelope->refresh();
        $this->assertSame('completed', $envelope->status);
        $page = $this->words(app(DocumentStorage::class)->get($envelope->final_document_path), 1);
        $this->assertMatchesRegularExpression('/Ana Contratante\s+Bruno Contratada/', $page, 'a Ana à esquerda (x=72) e o Bruno à direita (x=330), como no pedido');
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string, 2: string}> o campo, a chave do erro e um trecho da mensagem */
    public static function impossibleFields(): array
    {
        return [
            'pessoa que não está no pedido' => [['recipient_index' => 5], 'fields.0.recipient_index', 'Não há destinatário nessa posição'],
            'documento que não está no pedido' => [['document_index' => 3], 'fields.0.document_index', 'Não há documento nessa posição'],
            'página que o documento não tem' => [['page' => 5], 'fields.0.page', 'o documento contrato.pdf tem 2 páginas'],
            'página acima do inteiro do banco' => [['page' => 3000000000], 'fields.0.page', 'o documento contrato.pdf tem 2 páginas'],
            'à direita da folha' => [['x' => 7200], 'fields.0.x', 'fora da folha'],
            'abaixo da folha' => [['y' => 100000000], 'fields.0.y', 'fora da folha'],
            'maior que o banco guarda' => [['width' => 100000000], 'fields.0.width', '14400'],
            'tipo que precisa de opções' => [['type' => 'dropdown'], 'fields.0.type', 'Tipo de campo não aceito'],
        ];
    }

    /** @param  array<string, mixed>  $field */
    #[DataProvider('impossibleFields')]
    public function test_a_field_nobody_could_fill_is_refused_and_nothing_is_sent(array $field, string $key, string $message): void
    {
        $res = $this->api(User::factory()->create())->post('/api/v1/envelopes', $this->payload([
            'fields' => [$field + ['recipient_index' => 0, 'type' => 'text', 'page' => 1, 'x' => 72, 'y' => 600]], 'send' => '1',
        ]))->assertStatus(422)->assertJsonValidationErrors($key);

        $this->assertStringContainsString($message, $res->json('errors')[$key][0]);
        $this->assertSame(0, $this->drafts());
    }

    public function test_a_field_on_the_last_page_and_at_the_edge_of_the_sheet_is_accepted(): void
    {
        $this->api(User::factory()->create())->post('/api/v1/envelopes', $this->payload(['fields' => [
            ['recipient_index' => 0, 'type' => 'text', 'page' => 2, 'x' => 611, 'y' => 791], ['recipient_index' => 0, 'document_index' => 0, 'type' => 'checkbox', 'page' => 1, 'x' => 0, 'y' => 0],
        ]]))->assertCreated()->assertJsonCount(2, 'data.fields');
    }

    public function test_the_full_envelope_of_the_contract_fits_in_one_request(): void
    {
        $people = collect(range(1, 50))->map(fn (int $i) => ['name' => "Pessoa {$i}", 'email' => "p{$i}@teste.test", 'routing_order' => $i]);
        $fields = collect(range(0, EnvelopeApiController::MAX_FIELDS - 1))->map(fn (int $i) => ['recipient_index' => $i % 50, 'type' => $i < 50 ? 'signature' : 'initials', 'page' => 1 + $i % 2, 'x' => 40, 'y' => 40 + $i]);
        // O PHP da linha de comando lê 1.000 valores por formulário; o do servidor, 10.000 (UploadLimitsTest confere que cabe).
        $this->withoutMiddleware(CompleteForm::class);
        $api = $this->api(User::factory()->create());

        $api->post('/api/v1/envelopes', $this->payload(['signing_order' => '1', 'recipients' => $people->all(), 'fields' => $fields->all()]))
            ->assertCreated()->assertJsonCount(50, 'data.recipients')->assertJsonCount(EnvelopeApiController::MAX_FIELDS, 'data.fields');
        $api->post('/api/v1/envelopes', $this->payload(['recipients' => $people->all(), 'fields' => $fields->push($fields->first())->all()]))
            ->assertStatus(422)->assertJsonValidationErrors('fields');
    }

    /** @return array<string, array{0: string, 1: string}> como a pessoa digita e como fica guardado */
    public static function phones(): array
    {
        return [
            'Brasil, só com o DDD' => ['11987654321', '5511987654321'],
            'Portugal' => ['+351 912 345 678', '351912345678'],
            'Estados Unidos' => ['+1 (415) 555-2671', '14155552671'],
            'Peru, que sem o + pareceria de Porto Alegre' => ['+51 912 345 678', '51912345678'],
            'Dinamarca, que sem o + pareceria do Paraná' => ['+45 32 12 34 56', '4532123456'],
        ];
    }

    #[DataProvider('phones')]
    public function test_the_invite_goes_to_the_phone_of_the_request_in_any_country(string $typed, string $stored): void
    {
        $this->whatsappReady();
        $user = User::factory()->create();
        $id = $this->api($user)->post('/api/v1/envelopes', $this->payload(['send' => '1', 'recipients' => [['name' => 'Ana', 'phone' => $typed, 'channel' => 'whatsapp', 'auth_method' => 'link']]]))
            ->assertCreated()->assertJsonPath('data.recipients.0.phone', $stored)->json('data.id');
        $this->assertSame([$stored], WhatsappMessage::where('envelope_id', $id)->pluck('to')->all());

        // A cópia e o que Preparar salva de novo mantêm o número.
        $this->flushHeaders();
        $this->actingAs($user)->post(route('envelopes.duplicate', $id))->assertRedirect();
        $copy = Envelope::whereKeyNot($id)->sole();
        $this->put(route('envelopes.update', $copy), ['recipients' => $this->screenPayload($copy, [$copy->recipients()->first()->id => ['phone' => '+'.$stored]])])->assertSessionHasNoErrors();
        $this->assertSame($stored, $copy->recipients()->first()->phone);
    }

    /** @return array<string, array{0: string, 1: bool}> o tipo do token e se o envelope parte de um modelo */
    public static function creations(): array
    {
        return ['API' => ['personal', false], 'API, de um modelo' => ['personal', true], 'app' => ['device', false], 'app, de um modelo' => ['device', true]];
    }

    #[DataProvider('creations')]
    public function test_a_failure_leaves_no_draft_behind_and_never_erases_what_was_sent(string $kind, bool $fromTemplate): void
    {
        $user = User::factory()->create();
        $service = app(EnvelopeService::class);
        Tenant::set($user->account_id);
        $template = $service->createDraft($user, template: true);
        $template->update(['subject' => 'Contrato']);
        $service->addDocument($template, $this->fixturePdf());
        $service->syncRecipients($template, [['type' => 'signer', 'role_name' => 'Cliente', 'auth_method' => 'link']], false);
        Tenant::clear();
        $files = Storage::disk('local')->allFiles();
        $sends = false;
        $failing = \Mockery::mock($service)->makePartial();
        $failing->shouldReceive('send')->andReturnUsing(function (Envelope $e) use (&$sends, $service) {
            if ($sends) {
                $service->send($e);
            }
            throw new \RuntimeException('falha interna');
        });
        $this->app->instance(EnvelopeService::class, $failing);
        $url = $kind === 'device' ? ($fromTemplate ? "/api/app/templates/{$template->id}/use" : '/api/app/envelopes') : ($fromTemplate ? "/api/v1/templates/{$template->id}/envelopes" : '/api/v1/envelopes');
        $create = fn () => $this->api($user, $kind)->post($url, $fromTemplate ? ['send' => '1', 'recipients' => [['role_name' => 'Cliente', 'name' => 'Ana', 'email' => 'ana@teste.test']]] : $this->payload(['send' => '1']));

        $create()->assertStatus(500);
        $this->assertSame(0, $this->drafts());
        $this->assertSame($files, Storage::disk('local')->allFiles(), 'nenhum arquivo sem dono');

        // A falha depois do envio (na conclusão, por exemplo) não apaga o envelope que as pessoas já receberam.
        $sends = true;
        $create()->assertStatus(500);
        $this->assertSame(['sent'], Envelope::withoutGlobalScopes()->where('is_template', false)->pluck('status')->all());
    }
}
