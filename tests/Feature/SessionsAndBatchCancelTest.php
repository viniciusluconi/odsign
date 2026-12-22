<?php

namespace Tests\Feature;

use App\Models\EnvelopeBatch;
use App\Models\User;
use App\Services\Mobile\DeviceSessions;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Encerrar as sessões de um usuário pelo Superadmin (UserSessions: os navegadores e os apps do celular) e cancelar um envio
 * em massa em andamento (batches.cancel), com quem pode e quem não pode.
 */
class SessionsAndBatchCancelTest extends TestCase
{
    public function test_superadmin_ends_all_sessions_of_a_user(): void
    {
        $user = User::factory()->create(['remember_token' => 'lembrar-antigo']);
        $other = User::factory()->create();
        foreach ([[$user, 'sessao-1'], [$user, 'sessao-2'], [$other, 'sessao-3']] as [$owner, $id]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner->id, 'ip_address' => '203.0.113.9', 'user_agent' => 'teste', 'payload' => '', 'last_activity' => now()->timestamp]);
        }

        // Quem não é do Superadmin não chega à rota.
        $this->actingAs($other)->post(route('superadmin.users.sessions', $user))->assertForbidden();
        $this->assertSame(2, DB::table('sessions')->where('user_id', $user->id)->count());

        $this->actingAs(User::factory()->superadmin()->create())->post(route('superadmin.users.sessions', $user))->assertSessionHas('success');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count(), 'as sessões da pessoa caem');
        $this->assertSame(1, DB::table('sessions')->where('user_id', $other->id)->count(), 'as dos outros ficam');
        $this->assertNotSame('lembrar-antigo', $user->fresh()->remember_token, 'o "lembrar de mim" deixa de valer');
    }

    /** Situação do pedido do app do celular com o token do aparelho. */
    protected function phone(string $token): int
    {
        auth()->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.$token])->getJson('/api/app/me')->getStatusCode();
    }

    /** Volta a ser a equipe, no navegador. */
    protected function asTeam(User $sa): static
    {
        auth()->forgetGuards();

        return $this->withHeaders(['Authorization' => ''])->actingAs($sa);
    }

    public function test_ending_sessions_and_a_new_password_also_disconnect_the_phone_apps(): void
    {
        $user = User::factory()->create();
        $sa = User::factory()->superadmin()->create();
        $connect = fn () => app(DeviceSessions::class)->open($user, 'password', ['platform' => 'android', 'name' => 'Celular da Bia'])['token'];
        $browser = fn () => DB::table('sessions')->insert(['id' => 'site', 'user_id' => $user->id, 'ip_address' => '203.0.113.9', 'user_agent' => 'teste', 'payload' => '', 'last_activity' => now()->subHour()->timestamp]);
        $token = $connect();
        $browser();

        // A página do usuário lista os navegadores e os aparelhos dos apps.
        $this->asTeam($sa)->get(route('superadmin.users.show', $user))->assertInertia(fn ($p) => $p->where('stats.sessions', 2)->has('sessions', 2)
            ->where('sessions.0.app', 'App do Android')->where('sessions.0.agent', 'Celular da Bia')->where('sessions.1.app', null)->where('sessions.1.ip', '203.0.113.9'));

        $this->assertSame(200, $this->phone($token));
        $this->asTeam($sa)->post(route('superadmin.users.sessions', $user))->assertSessionHas('success', 'Sessões encerradas.');
        $this->assertSame(401, $this->phone($token), 'o app do celular entra de novo');
        $this->asTeam($sa)->get(route('superadmin.users.show', $user))->assertInertia(fn ($p) => $p->where('stats.sessions', 0)->has('sessions', 0));

        // Em lote e quando a equipe define uma senha nova, também.
        $token = $connect();
        $this->asTeam($sa)->post(route('superadmin.users.bulk'), ['action' => 'logout', 'ids' => [$user->id]])->assertSessionHas('success');
        $this->assertSame(401, $this->phone($token));
        $token = $connect();
        $browser();
        $data = ['name' => $user->name, 'email' => $user->email, 'account_id' => $user->account_id, 'role' => 'admin', 'status' => 'active'];
        $this->asTeam($sa)->put(route('superadmin.users.update', $user), $data)->assertSessionHas('success');
        $this->assertSame(200, $this->phone($token), 'editar sem trocar a senha não desconecta ninguém');
        $this->asTeam($sa)->put(route('superadmin.users.update', $user), $data + ['password' => 'senha-nova'])->assertSessionHas('success');
        $this->assertSame(401, $this->phone($token));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
    }

    public function test_a_blocked_person_leaves_the_site_and_the_app_waits_for_the_unblock(): void
    {
        $user = User::factory()->create();
        $sa = User::factory()->superadmin()->create();
        $token = app(DeviceSessions::class)->open($user, 'password', ['platform' => 'ios', 'name' => 'iPhone'])['token'];
        DB::table('sessions')->insert(['id' => 'site', 'user_id' => $user->id, 'ip_address' => '203.0.113.9', 'user_agent' => 'teste', 'payload' => '', 'last_activity' => now()->timestamp]);

        $this->asTeam($sa)->post(route('superadmin.users.bulk'), ['action' => 'block', 'ids' => [$user->id]]);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(403, $this->phone($token), 'o app mostra que o acesso está suspenso');
        $this->asTeam($sa)->post(route('superadmin.users.bulk'), ['action' => 'unblock', 'ids' => [$user->id]]);
        $this->assertSame(200, $this->phone($token));
    }

    public function test_cancel_stops_the_rows_not_sent_and_only_for_who_can(): void
    {
        $admin = User::factory()->create();
        $sender = User::factory()->create(['account_id' => $admin->account_id, 'role' => 'sender']);
        $colleague = User::factory()->create(['account_id' => $admin->account_id, 'role' => 'sender']);
        Tenant::set($admin->account_id);
        $batch = EnvelopeBatch::create(['user_id' => $sender->id, 'name' => 'Lote de teste', 'status' => 'processing', 'total' => 3, 'sent' => 1]);
        $batch->rows()->createMany([
            ['line' => 2, 'status' => 'sent', 'data' => []],
            ['line' => 3, 'status' => 'pending', 'data' => []],
            ['line' => 4, 'status' => 'pending', 'data' => []],
        ]);
        Tenant::clear();

        // Outro remetente da conta não cancela o envio de quem começou.
        $this->actingAs($colleague)->post(route('batches.cancel', $batch))->assertForbidden();
        $this->assertSame('processing', $batch->fresh()->status);

        $this->actingAs($sender)->post(route('batches.cancel', $batch))->assertSessionHas('success', '2 envelopes que faltavam foram cancelados. Os já enviados seguem; para pará-los, anule.');
        $this->assertSame('canceled', $batch->fresh()->status);
        $this->assertNotNull($batch->fresh()->finished_at);
        $this->assertSame(['sent', 'canceled', 'canceled'], $batch->rows()->orderBy('line')->pluck('status')->all());

        // Envio que já terminou não cancela de novo.
        $this->actingAs($admin)->post(route('batches.cancel', $batch))->assertStatus(422);
    }
}
