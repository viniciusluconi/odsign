<?php

namespace Tests\Feature;

use App\Models\EnvelopeBatch;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Rotas que não tinham teste: encerrar as sessões de um usuário pelo Superadmin (superadmin.users.sessions) e cancelar
 * um envio em massa em andamento (batches.cancel), com quem pode e quem não pode.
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
