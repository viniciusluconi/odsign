<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\User;
use App\Services\EnvelopeService;
use App\Support\Tenant;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Mensagem de validação diz o nome do campo como está na tela e a posição da pessoa ou do campo, nunca o nome interno. */
class ValidationMessagesTest extends TestCase
{
    /** @return array<string, array{array<string, mixed>, string}> */
    public static function screenCases(): array
    {
        $person = fn (array $over) => ['recipients' => [['type' => 'signer', 'name' => 'Ana', 'email' => 'ana@teste.test'], $over + ['type' => 'signer', 'name' => 'Bia', 'email' => 'bia@teste.test']]];

        return [
            'prazo' => [['expire_after_days' => 400], 'Informe em “Expira após (dias)” um valor de no máximo 365.'],
            'aviso do prazo' => [['expire_warn_days' => 61], 'Informe em “Avisar antes (dias)” um valor de no máximo 60.'],
            'primeiro lembrete' => [['reminder_delay_days' => 0], 'Informe em “Primeiro após (dias)” um valor de ao menos 1.'],
            'intervalo dos lembretes' => [['reminder_frequency_days' => null], 'Informe um número inteiro em “Repetir a cada (dias)”.'],
            'categoria' => [['category' => str_repeat('a', 101)], 'O campo categoria pode ter no máximo 100 caracteres.'],
            'nome' => [$person(['name' => str_repeat('a', 151)]), 'O campo nome do destinatário 2 pode ter no máximo 150 caracteres.'],
            'e-mail' => [$person(['email' => 'bia arroba']), 'O e-mail do destinatário 2 não é válido.'],
            'função' => [$person(['role_name' => str_repeat('a', 101)]), 'O campo função do destinatário 2 pode ter no máximo 100 caracteres.'],
            'ordem' => [$person(['routing_order' => 51]), 'Informe em ordem do destinatário 2 um valor de no máximo 50.'],
            'documento pedido' => [$person(['attachment_requests' => [['name' => 'RG'], ['name' => 'CNH'], ['name' => str_repeat('a', 81)]]]), 'O campo nome do documento 3 pedido ao destinatário 2 pode ter no máximo 80 caracteres.'],
        ];
    }

    #[DataProvider('screenCases')]
    public function test_preparar_names_the_field_as_the_screen_does(array $data, string $message): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $envelope = Envelope::sole();

        $this->put(route('envelopes.update', $envelope), $data + ['subject' => 'Contrato'])->assertSessionHasErrors();

        // A primeira é a que a tela mostra.
        $this->assertSame($message, session('errors')->first());
    }

    public function test_the_api_and_the_apps_say_which_person_and_which_field(): void
    {
        $user = User::factory()->create();
        Tenant::set($user->account_id);
        $template = app(EnvelopeService::class)->createDraft($user, template: true);
        app(EnvelopeService::class)->addDocument($template, $this->fixturePdf());
        app(EnvelopeService::class)->syncRecipients($template, [['type' => 'signer', 'role_name' => 'Cliente'], ['type' => 'signer', 'role_name' => 'Fiador']], false);
        Tenant::clear();
        $messages = function (string $url, array $data, string $kind = 'personal') use ($user) {
            $this->app['auth']->forgetGuards();
            [, $token] = ApiToken::issue($user, 'Teste', $kind);

            return collect($this->post($url, $data, ['Accept' => 'application/json', 'Authorization' => "Bearer {$token}"])->assertStatus(422)->json('errors'))->flatten()->all();
        };
        $people = [['name' => 'Ana', 'email' => 'ana@teste.test'], ['name' => str_repeat('a', 151), 'email' => 'bia arroba']];
        $wrong = ['O campo nome do destinatário 2 pode ter no máximo 150 caracteres.', 'O e-mail do destinatário 2 não é válido.'];

        $this->assertEqualsCanonicalizing([...$wrong, 'Informe em página do campo 1 um valor de ao menos 1.', 'Preencha o campo x do campo 1.'], $messages('/api/v1/envelopes', ['files' => [$this->fixturePdf()], 'recipients' => $people, 'fields' => [['recipient_index' => 0, 'type' => 'text', 'page' => 0, 'y' => 10]]]));
        $this->assertEqualsCanonicalizing($wrong, $messages('/api/app/envelopes', ['subject' => 'Contrato', 'files' => [$this->fixturePdf()], 'recipients' => $people], 'device'));
        $this->assertEqualsCanonicalizing($wrong, $messages("/api/v1/templates/{$template->id}/envelopes", ['recipients' => $people]));
        $this->assertEqualsCanonicalizing($wrong, $messages("/api/app/templates/{$template->id}/use", ['recipients' => $people], 'device'));
        $this->assertSame(1, Envelope::withoutGlobalScopes()->count(), 'só o modelo');
    }
}
