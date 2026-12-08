<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Envelope;
use App\Models\Payment;
use App\Models\Webhook;
use App\Services\FeatureManager;
use Database\Seeders\DemoSeeder;
use Tests\TestCase;

/**
 * Dados fictícios do desenvolvimento (docs/instalacao.md › Modo desenvolvimento e dados de teste): os dois comandos rodam
 * até o fim com o catálogo de planos e os serviços atuais, e os logins de lá entram. Uma execução só, com tudo conferido
 * nela: o seeder gera os PDFs de verdade e leva alguns segundos.
 */
class DemoSeederTest extends TestCase
{
    public function test_seeds_the_documented_accounts_logins_envelopes_and_billing(): void
    {
        $this->seed();
        $this->seed(DemoSeeder::class);

        $accounts = Account::with('plan')->orderBy('id')->get()->keyBy('name');
        $this->assertSame([
            'ODSign Plataforma' => ['Interno', 'active'],
            'Demo Consultoria Ltda' => ['Business', 'active'],
            'Acme Advocacia' => ['Team', 'active'],
            'Inadimplente Comércio ME' => ['Team', 'suspended'],
            'Grupo Horizonte S.A.' => ['Corporate', 'active'],
        ], $accounts->map(fn (Account $a) => [$a->plan->name, $a->status])->all());

        $demo = $accounts['Demo Consultoria Ltda'];
        $envelopes = fn (Account $a) => Envelope::envelopes()->where('account_id', $a->id)->get()->countBy('status')->sortKeys()->all();
        $this->assertSame(['completed' => 7, 'created' => 2, 'declined' => 1, 'delivered' => 2, 'sent' => 4, 'voided' => 1], $envelopes($demo));
        $this->assertSame(['completed' => 1, 'sent' => 1], $envelopes($accounts['Acme Advocacia']));
        $this->assertSame(3, Envelope::templates()->where('account_id', $demo->id)->count());
        $this->assertSame(0, Envelope::where('status', 'completed')->where(fn ($q) => $q->whereNull('final_sha256')->orWhereNull('certificate_path'))->count());
        $this->assertSame(1, Webhook::where('account_id', $demo->id)->count());
        $this->assertTrue(app(FeatureManager::class)->enabledForAccount('webhooks', $demo), 'sem a funcionalidade, o webhook não aparece na tela');

        // Cobrança pelo preço do plano da conta, com a data de acordo com a situação em qualquer dia do mês.
        $this->assertSame(9, Payment::count());
        foreach (Payment::with('account.plan')->get() as $p) {
            $this->assertSame($p->account->plan->effectivePrice(), (float) $p->value, $p->account->name);
            $this->assertSame($p->status === 'pending', $p->due_date->isFuture(), "{$p->account->name}: {$p->status} em {$p->due_date->toDateString()}");
        }

        foreach (['superadmin@odsign.test', 'admin@demo.test', 'remetente@demo.test', 'leitor@demo.test', 'admin@acme.test'] as $email) {
            $this->post(route('login'), ['email' => $email, 'password' => 'password'])->assertRedirect(route('home'));
            $this->assertSame($email, auth()->user()?->email);
            $this->post(route('logout'));
        }
    }
}
