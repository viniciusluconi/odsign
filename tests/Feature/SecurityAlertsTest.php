<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserNotification;
use App\Services\Erasure;
use Tests\TestCase;

class SecurityAlertsTest extends TestCase
{
    public function test_repeated_password_failures_and_new_admins_alert_the_system_team(): void
    {
        $team = User::factory()->superadmin()->create();
        $member = User::factory()->role('sender')->create();
        $notices = fn () => UserNotification::where('user_id', $team->id)->where('type', 'platform.security')->get();
        $this->assertCount(0, $notices());
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $member->email, 'password' => 'incorreta']);
        }
        $this->assertTrue($notices()->contains(fn ($n) => $n->data['event'] === 'login'));
        $member->update(['role' => 'admin']);
        $admin = fn () => $notices()->contains(fn ($n) => $n->data['event'] === 'admin' && $n->data['user_id'] === $member->id);
        $this->assertTrue($admin());
        $this->assertFalse(UserNotification::where('user_id', $member->id)->where('type', 'platform.security')->exists());

        // O alerta só diz o número do usuário: excluí-lo não tira o alerta da equipe.
        app(Erasure::class)->user($member, null);
        $this->assertTrue($admin());
    }
}
