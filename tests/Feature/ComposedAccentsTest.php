<?php

namespace Tests\Feature;

use App\Http\Middleware\ComposeAccents;
use App\Models\ApiToken;
use App\Models\Contact;
use App\Models\Envelope;
use App\Models\User;
use App\Services\SignerAttachments;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * Acento separado da letra (nome de arquivo do Mac, texto colado de um PDF) vira uma letra só em tudo o que chega: tela, API,
 * planilha e nome de arquivo (22/12/2026). Separado, ele sai como um quadradinho na trilha, e a busca não acha o nome.
 */
class ComposedAccentsTest extends TestCase
{
    use SendsEnvelopes;

    protected static function apart(string $text): string
    {
        return (string) \Normalizer::normalize($text, \Normalizer::FORM_D);
    }

    public function test_names_from_the_screen_and_the_api(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender, name: self::apart('Contrato de Locação – Ênio às três.pdf'));
        $this->assertSame('Contrato de Locação – Ênio às três', $env->fresh()->subject, 'o nome sugerido');
        $this->sendFromScreen($env, [$this->person(self::apart('João Conceição'), 'joao@teste.test', extra: ['sign_as' => ['other'], 'sign_as_label' => self::apart('Síndico'), 'save_contact' => true])],
            ['subject' => self::apart('Locação')])->assertSessionHasNoErrors();
        $r = $env->recipients()->firstOrFail();
        $this->assertSame(['Contrato de Locação – Ênio às três.pdf', 'Locação', 'João Conceição', 'Síndico'], [$env->documents()->value('name'), $env->fresh()->subject, $r->name, $r->sign_as_label]);
        $this->assertSame('João Conceição', Contact::sole()->name);
        $this->assertSame(1, Contact::query()->search('joao conceicao')->count(), 'a busca acha o nome');

        [, $api] = ApiToken::issue($sender, 'teste');
        $id = $this->withToken($api)->post('/api/v1/envelopes', ['subject' => self::apart('Procuração'), 'files' => [$this->fixturePdf(self::apart('Procuração.pdf'))],
            'recipients' => [['name' => self::apart('Ângela'), 'email' => 'angela@teste.test', 'auth_method' => 'link']]], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $made = Envelope::withoutGlobalScopes()->findOrFail($id);
        $this->assertSame(['Procuração', 'Procuração.pdf', 'Ângela'], [$made->subject, $made->documents()->value('name'), $made->recipients()->value('name')]);
    }

    public function test_names_of_files_and_of_the_bulk_sheet(): void
    {
        $this->assertSame('Certidão.pdf', SignerAttachments::fileName(self::apart('Certidão.PDF'), 'pdf'));

        $this->actingAs(User::factory()->create())->post(route('templates.store'));
        $template = Envelope::templates()->latest()->latest('id')->firstOrFail();
        $this->postJson(route('documents.store', $template), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $template), ['template_name' => 'Modelo', 'subject' => 'Contrato', 'close' => true, 'recipients' => [
            ['type' => 'signer', 'role_name' => 'Locatário', 'name' => null, 'email' => null, 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'link', 'require_tax_id' => false],
        ]])->assertSessionHasNoErrors();
        $sheet = UploadedFile::fake()->createWithContent('pessoas.csv', self::apart("Locatário - Nome;Locatário - E-mail\nJosé Araújo;jose@teste.test\n"));
        $res = $this->post(route('batches.preview', $template), ['file' => $sheet], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame([1, 'José Araújo'], [$res->json('valid'), $res->json('rows.0.people.0.name')]);
    }

    /** A senha é comparada byte a byte: fica como foi digitada. */
    public function test_passwords_are_not_touched(): void
    {
        $typed = self::apart('ação');
        $request = Request::create('/', 'POST', ['name' => $typed, 'password' => $typed, 'current_password' => $typed, 'recipients' => [['name' => $typed]], 'n' => 1]);
        (new ComposeAccents)->handle($request, fn (Request $r) => $r);
        $this->assertSame(['name' => 'ação', 'password' => $typed, 'current_password' => $typed, 'recipients' => [['name' => 'ação']], 'n' => 1], $request->all());
    }
}
