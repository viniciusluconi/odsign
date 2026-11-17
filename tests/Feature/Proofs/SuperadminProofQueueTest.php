<?php

namespace Tests\Feature\Proofs;

use App\Models\ActivityLog;
use App\Models\User;
use App\Models\UserNotification;
use Tests\TestCase;

/** Provas que falharam de vez: aviso no sino do módulo Sistema, lista em Configurações › Sistema e Reemitir. */
class SuperadminProofQueueTest extends TestCase
{
    use InteractsWithProofs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProofs();
    }

    public function test_failed_timestamp_is_listed_notified_and_reissued_from_system_settings(): void
    {
        config(['proofs.freetsa.tries' => 1]);
        $admin = $this->enableProofIntegrations(seal: false);
        $this->tsaDown = true;
        $env = $this->completedEnvelope();
        $proof = $env->proof('timestamp');
        $this->assertSame('failed', $proof->status);
        // O aviso vai para a equipe com o módulo Sistema (quem habilitou as integrações é Superadmin).
        $this->assertTrue(UserNotification::where('user_id', $admin->id)->where('type', 'platform.proof_failed')->exists());

        $this->actingAs($admin)->get(route('superadmin.settings.system'))->assertInertia(fn ($p) => $p
            ->where('proofs.total', 1)->where('proofs.items.0.id', $proof->id)->where('proofs.items.0.status', 'failed')
            ->where('proofs.items.0.account.id', $env->account_id)->where('proofs.items.0.envelope', substr($env->id, 0, 8)));

        $this->tsaDown = false;
        $this->post(route('superadmin.system.proofs.retry', $proof->id))->assertSessionHas('success');
        $this->assertSame('issued', $proof->fresh()->status);
        $this->assertTrue(ActivityLog::where('action', 'proof_reissued')->where('account_id', $env->account_id)->exists());
        $this->post(route('superadmin.system.proofs.retry', $proof->id))->assertSessionHas('error');

        // Sem o módulo Sistema, não.
        $client = User::factory()->create();
        $this->actingAs($client)->post(route('superadmin.system.proofs.retry', $proof->id))->assertForbidden();
    }
}
