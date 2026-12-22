<?php

namespace App\Services;

use App\Jobs\CancelAsaasPayment;
use App\Jobs\CancelAsaasSubscription;
use App\Models\Account;
use App\Models\DeletedEnvelopeSend;
use App\Models\Envelope;
use App\Models\Folder;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Storage\DocumentStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Exclusão definitiva (02/12/2026): nada vai para a lixeira nem pode ser desfeito. Envelope, usuário e conta saem do
 * banco e do armazenamento; os envios já feitos continuam contando no limite do mês (DeletedEnvelopeSend).
 */
class Erasure
{
    public function __construct(protected DocumentStorage $storage) {}

    /**
     * Envelope ou modelo, com documentos, destinatários, campos, trilha, provas e todos os arquivos. Em curso não sai:
     * quem assina ainda está com o link (anule antes).
     */
    public function envelope(Envelope $envelope): void
    {
        if (! $envelope->is_template && $envelope->isInProgress()) {
            throw ValidationException::withMessages(['envelope' => 'Anule o envelope antes de excluí-lo.']);
        }
        DB::transaction(function () use ($envelope) {
            if (! $envelope->is_template && $envelope->sent_at) {
                DeletedEnvelopeSend::create(['account_id' => $envelope->account_id, 'sent_at' => $envelope->sent_at]);
            }
            $envelope->delete();
            $this->assertGone($envelope);
        });
        $this->deleteDirectory("envelopes/{$envelope->account_id}/{$envelope->id}");
    }

    /**
     * Usuário: os envelopes, modelos e pastas dele ficam na conta e passam para `$heir` (quem excluiu ou, no Superadmin,
     * o dono da conta). Sem herdeiro na conta, só sai quem não tem envelopes.
     */
    public function user(User $user, ?User $heir): void
    {
        $heir = $heir && $heir->id !== $user->id && $heir->account_id === $user->account_id ? $heir : null;
        $owns = Envelope::withoutGlobalScopes()->where('sender_id', $user->id)->exists();
        if ($owns && ! $heir) {
            throw ValidationException::withMessages(['user' => 'Este usuário tem envelopes e a conta não tem outro administrador para recebê-los.']);
        }
        DB::transaction(function () use ($user, $heir) {
            if ($heir) {
                Envelope::withoutGlobalScopes()->where('sender_id', $user->id)->update(['sender_id' => $heir->id]);
                Folder::withoutGlobalScopes()->where('user_id', $user->id)->update(['user_id' => $heir->id]);
            }
            $user->delete();
        });
        if ($user->avatar_path) {
            $this->storage->delete($user->avatar_path);
        }
    }

    /** Quem recebe os envelopes de um usuário excluído pelo Superadmin: o administrador ativo da conta (o dono). */
    public function heirFor(User $user): ?User
    {
        if (! $user->account_id) {
            return null;
        }

        return User::where('account_id', $user->account_id)->whereKeyNot($user->id)->where('is_superadmin', false)
            ->orderByRaw("case when role = 'admin' and status = 'active' then 0 when role = 'admin' then 1 else 2 end")->orderBy('id')->first();
    }

    /**
     * Conta inteira: envelopes e modelos (com os arquivos), usuários, contatos, pastas, assinaturas e cobranças. Só depois
     * que ela saiu mesmo do banco os arquivos são apagados e a assinatura e as cobranças em aberto saem do Asaas, pela fila
     * (uma falha lá nunca impede a exclusão).
     */
    public function account(Account $account): void
    {
        if (User::where('account_id', $account->id)->where('is_superadmin', true)->exists()) {
            throw ValidationException::withMessages(['account' => 'A conta tem superadmins: mova-os para outra conta antes de excluí-la.']);
        }
        $users = User::where('account_id', $account->id)->get();
        // Também as já canceladas aqui: a remoção delas no Asaas pode ainda estar na fila, e depois não resta quem confira.
        $subscriptions = Subscription::where('account_id', $account->id)->whereNotNull('asaas_subscription_id')->pluck('asaas_subscription_id');
        $payments = Payment::where('account_id', $account->id)->whereIn('status', ['pending', 'overdue'])->whereNotNull('asaas_payment_id')->pluck('asaas_payment_id');
        DB::transaction(function () use ($account, $users) {
            Envelope::withoutGlobalScopes()->where('account_id', $account->id)->delete();
            $users->each(fn (User $u) => $u->delete());
            $account->delete();
            $this->assertGone($account);
        });
        // Daqui em diante a conta já saiu: uma falha vai para o log e o resto continua.
        foreach ([...$subscriptions->map(fn (string $id) => new CancelAsaasSubscription($id)), ...$payments->map(fn (string $id) => new CancelAsaasPayment($id))] as $job) {
            rescue(fn () => Bus::dispatch($job));
        }
        $users->pluck('avatar_path')->filter()->each(fn (string $path) => rescue(fn () => $this->storage->delete($path)));
        $this->deleteDirectory("envelopes/{$account->id}");
    }

    /**
     * Última consulta da transação: o registro saiu mesmo? Senão, tudo volta. O que vem depois (apagar os arquivos, parar a
     * cobrança) não tem volta, e no PostgreSQL uma falha engolida no meio desfaria a exclusão sem nenhum erro.
     */
    protected function assertGone(Model $model): void
    {
        if ($model->newQueryWithoutScopes()->whereKey($model->getKey())->exists()) {
            throw new RuntimeException('Não foi possível excluir agora. Nada foi apagado: tente de novo em alguns minutos.');
        }
    }

    protected function deleteDirectory(string $path): void
    {
        try {
            $this->storage->disk()->deleteDirectory($path);
        } catch (\Throwable $e) {
            Log::warning('Armazenamento de documentos: falha ao apagar a pasta.', ['path' => $path, 'reason' => $e->getMessage()]);
        }
    }
}
