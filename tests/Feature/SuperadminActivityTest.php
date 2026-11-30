<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\User;
use Tests\TestCase;

/** Log de atividades: "Só equipe", filtros por autor (?actor=) e por conta (?account=). */
class SuperadminActivityTest extends TestCase
{
    public function test_team_actor_and_account_filters(): void
    {
        // E-mail fixo: o aleatório podia conter "bia" (fabiana@…) e, com a equipe primeiro, a busca por "Bia" o trazia antes.
        $sa = User::factory()->superadmin()->create(['name' => 'Equipe Ana', 'email' => 'equipe.ana@teste.test']);
        $acc = Account::factory()->create(['name' => 'Conta Filtrada']);
        $client = User::factory()->create(['account_id' => $acc->id, 'name' => 'Cliente Bia']);

        $this->actingAs($client);
        ActivityLog::record('updated', $client, ['name' => 'x']);
        $this->actingAs($sa);
        ActivityLog::record('updated', $acc, ['name' => 'y']);
        ActivityLog::record('feature_toggled', null, [], 'templates');

        $total = fn (array $q) => $this->get(route('superadmin.activity', $q))->viewData('page')['props']['logs']['meta']['total'];
        $this->assertSame(2, $total(['type' => 'team']));
        $this->assertSame(1, $total(['actor' => $client->id]));
        $this->assertSame(1, $total(['user' => $client->id])); // links antigos
        // A conta: o que foi feito sobre ela e pelas pessoas dela (a criação da conta e da pessoa entram também).
        $this->assertSame(4, $total(['account' => $acc->id]));
        $this->assertSame(1, $total(['account' => $acc->id, 'type' => 'team']));

        $this->get(route('superadmin.activity', ['actor' => $client->id, 'account' => $acc->id]))->assertInertia(fn ($p) => $p
            ->where('filters.actor_name', 'Cliente Bia')->where('filters.account_name', 'Conta Filtrada')->where('counts.team', 0)->missing('users'));
        // Filtro Pessoa com busca no servidor (qualquer pessoa, a equipe primeiro).
        $this->getJson(route('superadmin.search.people', ['q' => 'Bia']))->assertJsonPath('0.id', $client->id);
    }
}
