<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Envelope;
use App\Models\User;
use App\Services\EnvelopeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** As travas de linha do PostgreSQL (o SQLite não trava linha): quem grava algo ligado à conta não segura os colegas. */
class RowLockTest extends TestCase
{
    /** Copiar um modelo lê e grava os arquivos com a transação aberta: enviar, avisar no sino e cobrar não esperam por ela. */
    public function test_a_colleague_copying_a_template_holds_nobody(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('O SQLite não trava linha.');
        }
        // A outra pessoa, em outra conexão. A conta precisa estar gravada para as duas a verem.
        config(['database.connections.colega' => config('database.connections.pgsql')]);
        $colleague = DB::connection('colega');
        $account = $colleague->table('accounts')->insertGetId(['name' => 'Conta da trava', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $person = fn (string $name) => $colleague->table('users')->insertGetId(['account_id' => $account, 'name' => $name, 'email' => Str::random(12).'@teste.test', 'password' => 'x', 'role' => 'admin', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        [$sender, $copying] = [$person('Remetente'), $person('Colega')];
        try {
            $this->actingAs(User::findOrFail($sender))->post(route('envelopes.store'));
            $envelope = Envelope::where('sender_id', $sender)->sole();
            $service = app(EnvelopeService::class);
            $service->addDocument($envelope, $this->fixturePdf());
            $service->syncRecipients($envelope, [['type' => 'signer', 'name' => 'Ana', 'email' => 'ana@teste.test', 'auth_method' => 'link']], false);

            // O começo da cópia: o envelope novo já gravado, com o remetente e a conta, e os arquivos ainda a caminho.
            $colleague->beginTransaction();
            foreach ([$copying, $sender] as $id) {
                $colleague->table('envelopes')->insert(['id' => (string) Str::uuid7(), 'account_id' => $account, 'sender_id' => $id, 'status' => 'created', 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::statement("set local lock_timeout = '2s'");
            $service->send($envelope->fresh());
            $this->assertSame('sent', $envelope->fresh()->status);
            auth()->logout();
            $this->get(route('signing.show', $envelope->recipients()->sole()->issueToken()))->assertOk();
            $this->assertSame('delivered', $envelope->fresh()->status);
            Account::lockForBilling($account);
        } finally {
            while ($colleague->transactionLevel() > 0) {
                $colleague->rollBack();
            }
            DB::rollBack();
            $colleague->table('users')->where('account_id', $account)->delete();
            $colleague->table('accounts')->where('id', $account)->delete();
            DB::beginTransaction();
        }
    }
}
