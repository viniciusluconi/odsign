<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Credenciais das integrações: o que a tela mostra, o que uma troca grava e o que ela faz com o teste anterior. */
class IntegrationCredentialsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->actingAs(User::factory()->superadmin()->create());
    }

    protected function save(string $type, array $credentials): TestResponse
    {
        return $type === 'whatsapp_qr'
            ? $this->put(route('superadmin.whatsapp.qr.update'), $credentials)
            : $this->put(route('superadmin.integrations.update', $type), ['active' => false, 'credentials' => $credentials]);
    }

    protected function stored(string $type): Integration
    {
        return Integration::where('type', $type)->sole();
    }

    public function test_a_credential_pasted_next_to_the_mask_is_refused_and_the_mask_alone_keeps_the_saved_one(): void
    {
        $secrets = [
            'asaas' => ['api_key', 'aact_CHAVEANTIGA1234', '••••1234', 'credentials.api_key'],
            'mail' => ['password', 'curta', '••••', 'credentials.password'],
            'whatsapp' => ['app_secret', 'SEGREDODOAPP9012', '••••9012', 'credentials.app_secret'],
            'whatsapp_qr' => ['api_key', 'CHAVEDOWAHA3456', '••••3456', 'api_key'],
        ];
        foreach ($secrets as $type => [$field, $old, $mask, $error]) {
            $this->save($type, [$field => $old])->assertSessionHasNoErrors();

            foreach ([$mask.'CHAVENOVA9999', 'CHAVENOVA9999'.$mask, '•••'] as $mixed) {
                $this->save($type, [$field => $mixed])->assertSessionHasErrors([$error => 'Apague o campo inteiro e cole a credencial nova. Se você não mexeu nele, recarregue a página.']);
                $this->assertSame($old, $this->stored($type)->credential($field), $type);
            }
            $this->save($type, [$field => $mask])->assertSessionHasNoErrors();
            $this->assertSame($old, $this->stored($type)->credential($field), $type);
            $this->save($type, [$field => 'CHAVENOVA9999'])->assertSessionHasNoErrors();
            $this->assertSame('CHAVENOVA9999', $this->stored($type)->credential($field), $type);
        }
    }

    public function test_the_screens_show_the_end_only_of_long_secrets(): void
    {
        foreach (['abcd' => '••••', '12345678' => '••••', 'aact_CHAVE1234' => '••••1234', 'uma senha com atenção!' => '••••ção!'] as $password => $shown) {
            $this->save('mail', ['driver' => 'smtp', 'host' => 'smtp.exemplo.test', 'password' => (string) $password]);
            $this->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->where('integrations.mail.credentials.password', $shown));
        }
    }

    public function test_changing_a_credential_asks_for_a_new_test_and_the_other_settings_do_not(): void
    {
        $cases = [
            'asaas' => [['api_key' => 'aact_CHAVE1234', 'environment' => 'production'], ['overdue_days' => 9], ['api_key' => 'aact_OUTRA5678']],
            'whatsapp_qr' => [['api_url' => 'http://waha:3000', 'api_key' => 'CHAVEDOWAHA3456'], ['hourly_limit' => 40], ['api_key' => 'OUTRACHAVE7890']],
        ];
        foreach ($cases as $type => [$first, $setting, $credential]) {
            $this->save($type, $first)->assertSessionHasNoErrors();
            $this->stored($type)->forceFill(['last_tested_at' => now()->subDays(2), 'last_test_ok' => true])->save();

            $this->save($type, $setting)->assertSessionHasNoErrors();
            $this->assertTrue($this->stored($type)->last_test_ok, "{$type}: o ajuste não muda a conexão testada");
            $this->save($type, $credential)->assertSessionHasNoErrors();
            $this->assertSame([null, null], [$this->stored($type)->last_test_ok, $this->stored($type)->last_tested_at], "{$type}: o teste era da credencial anterior");
        }
    }
}
