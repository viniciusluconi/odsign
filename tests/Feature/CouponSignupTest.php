<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesAuthDomain;
use Tests\TestCase;

/**
 * O cupom de um link de contratação (/contratar/{plano}?cupom=) ou de parceiro não se perde no cadastro de quem ainda não
 * tem conta: segue na origem até a conta e chega à página do plano e à de pagamento, até a conta usá-lo.
 */
class CouponSignupTest extends TestCase
{
    use UsesAuthDomain;

    public function test_coupon_from_the_checkout_link_survives_a_new_signup(): void
    {
        Carbon::setTestNow('2026-11-20 15:00:00');
        $this->signupReady();
        config(['services.asaas.key' => 'chave-de-teste', 'services.asaas.environment' => 'sandbox']);
        $paid = Plan::factory()->create(['name' => 'Team', 'price' => 29.9, 'active' => true, 'is_public' => true, 'purchasable' => true]);
        $coupon = Coupon::create(['code' => 'CONTAB-ABC', 'discount_pct' => 20, 'active' => true]);

        $entry = $this->get($this->appUrl('/contratar/'.$paid->id, ['cupom' => 'contab-abc']))->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('cupom=CONTAB-ABC', $entry);
        $secure = $this->get($entry)->assertRedirect()->headers->get('Location');
        $this->get($secure)->assertOk();
        $this->inertiaPost(route('signup.start'), ['email' => 'nova@contab.test']);
        $this->inertiaPost(route('signup.details'), ['first_name' => 'Nova', 'last_name' => 'Cliente', 'company' => 'Contabilidade ABC', 'phone' => '(11) 98765-4339', 'password' => '123456']);
        $done = $this->inertiaPost(route('signup.verify'), ['code' => $this->lastSmsCode()])->assertStatus(409);
        $back = $this->get($this->handoffUrl($done))->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('/configuracoes/plano', $back);
        $this->assertStringContainsString('cupom=CONTAB-ABC', $back, 'a página do plano abre com o cupom');

        $user = User::where('email', 'nova@contab.test')->sole();
        $this->assertSame('CONTAB-ABC', $user->account->settings['signup']['origin']['coupon']);
        // Sem o ?cupom= no endereço, a página de pagamento ainda oferece o cupom da origem da conta...
        $this->actingAs($user)->get($this->appUrl('/configuracoes/plano/pagamento', ['plano' => $paid->id]))
            ->assertInertia(fn (Assert $p) => $p->component('Settings/Checkout')->where('couponCode', 'CONTAB-ABC'));
        // ...até a conta usá-lo.
        CouponRedemption::create(['coupon_id' => $coupon->id, 'account_id' => $user->account_id, 'plan_id' => $paid->id, 'discount' => 5.98, 'value' => 23.92, 'redeemed_at' => now()]);
        $this->get($this->appUrl('/configuracoes/plano/pagamento', ['plano' => $paid->id]))->assertInertia(fn (Assert $p) => $p->where('couponCode', null));
    }
}
