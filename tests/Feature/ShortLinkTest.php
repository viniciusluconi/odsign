<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Services\Notifier;
use App\Services\WhatsApp\WhatsAppActions;
use App\Support\ShortLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Links curtos da assinatura no domínio próprio (ods.li): token de 11 caracteres e código de verificação. */
class ShortLinkTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $attributes */
    protected function envelope(array $attributes = []): Envelope
    {
        $sender = User::factory()->create();

        return Envelope::withoutGlobalScopes()->forceCreate(['account_id' => $sender->account_id, 'sender_id' => $sender->id, 'subject' => 'Contrato'] + $attributes);
    }

    protected function recipient(): Recipient
    {
        return Recipient::create(['envelope_id' => $this->envelope()->id, 'name' => 'Maria', 'email' => 'maria@teste.test']);
    }

    public function test_token_is_short_random_and_only_stored_as_hash(): void
    {
        $r = $this->recipient();
        $tokens = collect(range(1, 50))->map(fn () => $r->issueToken());

        $tokens->each(fn ($t) => $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{11}$/', $t));
        $this->assertCount(50, $tokens->unique());
        $this->assertSame(hash('sha256', $tokens->last()), $r->fresh()->token_hash);
        $this->assertTrue($r->fresh()->is(Recipient::findByToken($tokens->last())));
        $this->assertNull(Recipient::findByToken($tokens->first()), 'o link anterior deixa de valer');
    }

    public function test_short_domain_redirects_to_the_signing_page(): void
    {
        $token = $this->recipient()->issueToken();

        $this->assertSame("https://ods.li/{$token}", ShortLink::signing($token));
        $this->get("https://ods.li/{$token}")
            ->assertRedirect(Notifier::url('signing.show', $token))
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertCookieMissing(config('session.cookie'));
        // Tokens antigos (40 caracteres) continuam abrindo até expirar.
        $this->get('https://ods.li/'.str_repeat('a', 40))->assertRedirect(Notifier::url('signing.show', str_repeat('a', 40)));
        $this->get('https://ods.li/curto')->assertNotFound();
        $this->get('https://ods.li/login')->assertNotFound('nenhuma rota do app responde no domínio curto');
        $this->get('https://ods.li/')->assertRedirect('https://'.config('site.domain'));
        $this->get('https://ods.li/robots.txt')->assertOk()->assertSee('Disallow: /');
    }

    public function test_without_short_domain_links_use_the_app_url(): void
    {
        config(['site.short_domain' => '']);
        $sha = hash('sha256', 'contrato');

        $this->assertSame(Notifier::url('signing.short', 'k3J9xQ2mWvR'), ShortLink::signing('k3J9xQ2mWvR'));
        $this->assertSame(Notifier::url('verify.show', $sha), ShortLink::verify($sha));
    }

    public function test_verification_code_round_trips_and_opens_the_verification(): void
    {
        foreach ([str_repeat('0', 64), str_repeat('f', 64), hash('sha256', 'a'), hash('sha256', 'b')] as $sha) {
            $code = ShortLink::verifyCode($sha);
            $this->assertMatchesRegularExpression('/^[0-9A-Za-z]{11}$/', $code);
            $this->assertSame(substr($sha, 0, 15), ShortLink::verifyPrefix($code));
        }
        $this->assertNull(ShortLink::verifyPrefix('ZZZZZZZZZZZ'), 'acima de 60 bits');
        $this->assertNull(ShortLink::verifyPrefix('curto'));

        $sha = hash('sha256', 'contrato final');
        $this->envelope(['status' => 'completed', 'final_sha256' => $sha]);
        $code = ShortLink::verifyCode($sha);

        $this->assertSame("https://ods.li/v/{$code}", ShortLink::verify($sha));
        $this->get("https://ods.li/v/{$code}")->assertRedirect(Notifier::url('verify.show', $code));
        $this->get(Notifier::url('verify.show', $code))->assertInertia(fn ($p) => $p->where('hash', $sha)->where('result.match', 'contract'));
    }

    public function test_whatsapp_buttons_accept_the_short_domain(): void
    {
        $this->assertSame('link', WhatsAppActions::buttonVariable('https://ods.li/{{1}}'));
        $this->assertSame('link', WhatsAppActions::buttonVariable(rtrim(config('app.url'), '/').'/s/{{1}}'));
    }
}
