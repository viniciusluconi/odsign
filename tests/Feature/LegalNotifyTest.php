<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\Feature;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Ai\AiReadings;
use App\Services\Mobile\ReviewAccount;
use App\Support\LegalInfo;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Textos legais (2.17 em 11/12/2026, 2.18 em 16/12/2026, 2.18.1 em 24/12/2026, 2.18.3 a 2.18.5 em 25/12/2026, 2.18.6 em 26/12/2026, docs/legal): o aviso aos administradores (e-mail e sino, uma
 * vez por pessoa) e o que a migração da publicação liga.
 */
class LegalNotifyTest extends TestCase
{
    public function test_admins_get_the_notice_once_by_email_and_bell(): void
    {
        $account = Account::factory()->create();
        $admin = User::factory()->create(['account_id' => $account->id, 'role' => 'admin']);
        $sender = User::factory()->create(['account_id' => $account->id, 'role' => 'sender']);
        $review = User::factory()->create(['account_id' => Account::factory()->create()->id, 'role' => 'admin', 'email' => ReviewAccount::EMAIL]);

        $this->artisan('legal:notify', ['--dry-run' => true])->expectsOutputToContain('Receberiam')->assertSuccessful();
        Mail::assertNothingQueued();

        $this->artisan('legal:notify')->assertSuccessful();
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($admin->email) && str_contains($m->mailSubject, 'Política de privacidade'));
        Mail::assertNotQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($sender->email) || $m->hasTo($review->email));
        $this->assertSame(1, UserNotification::where('user_id', $admin->id)->where('type', 'account.legal_changed')->where('group_key', 'legal:'.LegalInfo::VERSION)->count());

        // De novo: nem e-mail nem sino repetidos.
        $this->artisan('legal:notify')->expectsOutputToContain('Avisados: 0')->assertSuccessful();
        Mail::assertQueued(EnvelopeNotification::class, 1);
        $this->assertSame(1, UserNotification::where('user_id', $admin->id)->where('type', 'account.legal_changed')->count());
    }

    public function test_publication_turns_on_ai_and_whatsapp_signing_and_sets_the_free_plan_to_five(): void
    {
        $this->assertSame('2.18.6', LegalInfo::VERSION);
        $this->assertTrue((bool) Feature::where('key', 'envelopes.ai_recipients')->value('default_enabled'));
        $this->assertTrue((bool) Feature::where('key', 'whatsapp_signing')->value('default_enabled'));
        $this->assertSame(5, Plan::where('name', 'Starter')->value('max_envelopes_month'));

        // Ligadas, mas sem a integração nada aparece: a IA depende da chave da Anthropic.
        $user = User::factory()->create(['role' => 'admin']);
        $this->assertTrue(feature('envelopes.ai_recipients', $user));
        $this->assertFalse(app(AiReadings::class)->shown($user));
    }
}
