<?php

namespace Tests\Feature;

use App\Models\User;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** Configurações › Dados da empresa: o CPF ou CNPJ que vai na cobrança é conferido ao salvar e guardado com a pontuação. */
class CompanySettingsTest extends TestCase
{
    #[TestWith(['123', 'Informe o CPF com 11 números ou o CNPJ com 14 caracteres.'])]
    #[TestWith(['529.982.247-26', 'CPF inválido. Confira os números.'])]
    #[TestWith(['11.222.333/0001-80', 'CNPJ inválido. Confira os números.'])]
    public function test_a_wrong_document_is_refused(string $typed, string $message): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->put(route('settings.account.update'), ['name' => 'Empresa', 'document' => $typed])->assertSessionHasErrors(['document' => $message]);
        $this->put(route('settings.account.update'), ['name' => 'Empresa', 'document' => [$typed]])->assertSessionHasErrors('document');
        $this->assertNull($admin->account->fresh()->document);
    }

    #[TestWith(['52998224725', '529.982.247-25'])]
    #[TestWith(['11.222.333/0001-81', '11.222.333/0001-81'])]
    #[TestWith(['12abc34501de35', '12.ABC.345/01DE-35'])]
    #[TestWith(['', null])]
    public function test_a_right_document_is_saved_with_its_punctuation(string $typed, ?string $saved): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->put(route('settings.account.update'), ['name' => 'Empresa', 'document' => $typed])->assertSessionHasNoErrors();
        $this->assertSame($saved, $admin->account->fresh()->document);
    }
}
