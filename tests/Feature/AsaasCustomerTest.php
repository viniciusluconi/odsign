<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BillsWithAsaas;
use Tests\Support\FakeAsaas;
use Tests\TestCase;

/** As cobranças do plano saem no nome, no documento e para o e-mail que a conta tem agora. */
class AsaasCustomerTest extends TestCase
{
    use BillsWithAsaas;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing();
        $this->admin = $this->customer(account: ['name' => 'Empresa Antiga', 'email' => 'antigo@empresa.test']);
    }

    /** Configurações › Empresa. */
    protected function settings(array $data): void
    {
        $this->actingAs($this->admin->fresh())->put(route('settings.account.update'), $data + ['name' => 'Empresa Nova', 'document' => '11.222.333/0001-81', 'email' => 'financeiro@empresa.test'])->assertSessionHas('success');
    }

    /** @return array<string, string> o cliente como está no Asaas */
    protected function remote(): array
    {
        return array_intersect_key(array_values($this->asaas->customers)[0], ['name' => 1, 'cpfCnpj' => 1, 'email' => 1]);
    }

    public function test_the_billing_data_changed_in_settings_reaches_the_asaas(): void
    {
        $this->contract($this->admin, 'Team', 'boleto');
        $this->assertEquals(['name' => 'Empresa Antiga', 'cpfCnpj' => '52998224725', 'email' => 'antigo@empresa.test'], $this->remote());

        $this->settings([]);
        $this->work();
        $this->assertEquals(['name' => 'Empresa Nova', 'cpfCnpj' => '11222333000181', 'email' => 'financeiro@empresa.test'], $this->remote());

        // A equipe também troca pelo Superadmin; o CNPJ com letras vai inteiro, e o campo esvaziado não apaga o de lá.
        $account = $this->admin->account->fresh();
        $this->actingAs(User::factory()->superadmin()->create())->put(route('superadmin.accounts.update', $account), ['name' => 'Empresa Nova Ltda.', 'document' => '12.ABC.345/01DE-35', 'email' => '', 'plan_id' => $account->plan_id])->assertSessionHasNoErrors();
        $this->work();
        $this->assertEquals(['name' => 'Empresa Nova Ltda.', 'cpfCnpj' => '12ABC34501DE35', 'email' => 'financeiro@empresa.test'], $this->remote());
    }

    public function test_saving_never_waits_for_the_asaas_and_the_change_is_retried(): void
    {
        $this->contract($this->admin, 'Team', 'boleto');
        $this->asaas->fail['PUT /customers/{id}'] = [FakeAsaas::DOWN, 500];
        $this->settings([]);
        $this->assertSame(0, $this->asaas->count('PUT /customers/{id}'), 'só pela fila');
        $this->work();
        $this->assertSame('antigo@empresa.test', $this->remote()['email']);

        $this->nextDay(2);
        $this->assertSame('financeiro@empresa.test', $this->remote()['email']);

        // Recusado pelo Asaas (documento que ele não aceita), não fica tentando.
        $this->asaas->fail['PUT /customers/{id}'] = 400;
        $this->settings(['name' => 'Outra']);
        $this->work();
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }

    public function test_an_account_without_a_customer_there_or_without_changes_sends_nothing(): void
    {
        $this->settings([]);
        $this->contract($this->admin, 'Team', 'boleto');
        $this->settings([]);
        $this->work();

        $this->assertSame(0, $this->asaas->count('PUT /customers/{id}'));
        $this->assertSame('financeiro@empresa.test', $this->remote()['email']);
    }
}
