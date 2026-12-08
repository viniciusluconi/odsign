<?php

namespace Tests\Feature;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Rodapé das listas (08/12/2026): toda listagem diz quantos itens cabem na página, para o "1–25 de 120" do paginador. */
class ListPagerTest extends TestCase
{
    public static function lists(): array
    {
        return [
            'envelopes' => ['envelopes.index', [], 'envelopes', false],
            'modelos' => ['templates.index', [], 'templates', false],
            'envios em massa' => ['batches.index', [], 'batches', false],
            'contatos' => ['contacts.index', [], 'contacts', false],
            'contas' => ['superadmin.accounts.index', [], 'accounts', true],
            'usuários' => ['superadmin.users.index', [], 'users', true],
            'faturas' => ['superadmin.billing.index', [], 'payments', true],
            'assinaturas' => ['superadmin.billing.index', ['tab' => 'subscriptions'], 'subscriptions', true],
            'atividades' => ['superadmin.activity', [], 'logs', true],
            'SMS enviados' => ['superadmin.sms.index', ['tab' => 'messages'], 'messages', true],
            'falhas do SMS' => ['superadmin.sms.index', ['tab' => 'falhas'], 'failures', true],
            'falhas do WhatsApp' => ['superadmin.whatsapp.index', ['tab' => 'falhas'], 'failures', true],
        ];
    }

    #[DataProvider('lists')]
    public function test_every_list_says_how_many_items_fit_on_a_page(string $route, array $query, string $prop, bool $superadmin): void
    {
        $this->actingAs($superadmin ? User::factory()->superadmin()->create() : User::factory()->create());

        $meta = $this->get(route($route, $query))->assertOk()->viewData('page')['props'][$prop]['meta'];
        $this->assertGreaterThan(0, $meta['per_page'] ?? 0);
    }
}
