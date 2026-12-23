<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\User;
use App\Services\Notifier;
use App\Support\ShortLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Verificação pública no subdomínio próprio (verificar.odsign.com.br, routes/verify.php) e os endereços antigos do app. */
class VerifyDomainTest extends TestCase
{
    use RefreshDatabase;

    protected function completed(string $sha): Envelope
    {
        $sender = User::factory()->create();

        return Envelope::withoutGlobalScopes()->forceCreate(['account_id' => $sender->account_id, 'sender_id' => $sender->id, 'subject' => 'Contrato', 'status' => 'completed', 'final_sha256' => $sha]);
    }

    public function test_links_point_to_the_verification_subdomain(): void
    {
        $sha = hash('sha256', 'contrato final');
        $base = (parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https').'://verificar.odsign.com.br';

        $this->assertSame("{$base}/{$sha}", Notifier::url('verify.show', $sha));
        $this->assertSame("{$base}/", Notifier::url('verify.show'));
        $this->assertSame('verificar.odsign.com.br', parse_url(route('verify.show', $sha), PHP_URL_HOST));
        $this->assertSame("{$base}/{$sha}", ShortLink::verify($sha));
        $this->getJson('/api/public/site')->assertJsonPath('links.verify_url', $base);
    }

    public function test_verification_page_answers_on_the_subdomain(): void
    {
        $sha = hash('sha256', 'contrato final');
        $this->completed($sha);

        $this->get('https://verificar.odsign.com.br/')->assertOk()->assertInertia(fn ($p) => $p->component('Verify')->where('result', null))
            ->assertHeaderMissing('X-Robots-Tag');
        $this->get("https://verificar.odsign.com.br/{$sha}")->assertInertia(fn ($p) => $p->where('result.valid', true)->where('result.match', 'contract'))
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('https://verificar.odsign.com.br/'.ShortLink::verifyCode($sha))->assertInertia(fn ($p) => $p->where('hash', $sha));
        $this->get('https://verificar.odsign.com.br/robots.txt')->assertOk()->assertSee('Allow: /');
    }

    public function test_old_app_addresses_redirect_to_the_subdomain(): void
    {
        $sha = hash('sha256', 'contrato final');
        $code = ShortLink::verifyCode($sha);

        $this->get("/verificar/{$sha}")->assertStatus(301)->assertRedirect(Notifier::url('verify.show', $sha));
        $this->get("/verificar/{$code}")->assertStatus(301)->assertRedirect(Notifier::url('verify.show', $code));
        $this->get('/verificar')->assertStatus(301)->assertRedirect(Notifier::url('verify.show'));
        $this->get('/robots.txt')->assertDontSee('/verificar');
    }

    public function test_no_other_app_page_opens_on_the_subdomain(): void
    {
        $app = rtrim((string) config('app.url'), '/');

        $this->get('https://verificar.odsign.com.br/login')->assertRedirect("{$app}/login");
        $this->get('https://verificar.odsign.com.br/marca/favicon?v=1')->assertRedirect("{$app}/marca/favicon?v=1");
        $this->get('https://verificar.odsign.com.br/login', ['X-Inertia' => 'true', 'X-Inertia-Version' => $this->screenVersion()])->assertStatus(409)->assertHeader('X-Inertia-Location', "{$app}/login");
    }
}
