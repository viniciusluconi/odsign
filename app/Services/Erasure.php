<?php

namespace App\Services;

use App\Jobs\CancelAsaasSubscription;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\DeletedEnvelopeSend;
use App\Models\Envelope;
use App\Models\Folder;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Storage\DocumentStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Exclusão definitiva (02/12/2026): nada vai para a lixeira nem pode ser desfeito. Envelope, usuário e conta saem do
 * banco e do armazenamento; os envios já feitos continuam contando no limite do mês (DeletedEnvelopeSend). Também a mudança
 * de conta de uma pessoa, que deixa os envelopes dela na conta pela mesma regra.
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
        DB::transaction(function () use ($user, $heir) {
            $this->handOver($user, $heir, ['user' => 'Este usuário tem envelopes e a conta não tem outro administrador para recebê-los.']);
            $user->delete();
        });
        if ($user->avatar_path) {
            $this->storage->delete($user->avatar_path);
        }
    }

    /**
     * Muda a pessoa de conta: ela leva só o próprio acesso. Os envelopes, modelos e pastas ficam na conta, com quem continua
     * nela (heirFor), e os tokens da API que ela criou deixam de valer. Com envelopes e sem ninguém para recebê-los, ela não
     * sai. Quem chama encerra as sessões (UserSessions). Devolve quem recebeu (null: não havia o que passar).
     */
    public function moveUser(User $user, Account $to): ?User
    {
        $from = $user->account;

        return DB::transaction(function () use ($user, $from, $to) {
            $heir = $this->handOver($user, $this->heirFor($user), ['account_id' => "{$user->name} tem envelopes, e a conta {$from?->name} não tem outra pessoa para ficar com eles. Crie outro usuário nela antes."], $to->id);
            // Antes da mudança: o registro fica no histórico da conta de onde a pessoa sai.
            ActivityLog::record('user_moved', $user, array_filter(['de' => $from?->name, 'para' => $to->name, 'envelopes ficam com' => $heir?->name]), "{$user->name}, de ".($from?->name ?? 'sem conta')." para {$to->name}");
            ApiToken::personal()->where('user_id', $user->id)->get()->each->delete();
            $user->update(['account_id' => $to->id]);

            return $heir;
        });
    }

    /**
     * Passa os envelopes, modelos e pastas da pessoa a quem fica, em cada conta onde ela os tem (menos $except), e nunca a
     * alguém de outra conta. $heir recebe os da conta atual dela; nas outras (de onde ela já saiu), o administrador de lá.
     * Sem ninguém para receber envelopes, recusa com $refusal.
     *
     * @param  array<string, string>  $refusal
     */
    protected function handOver(User $user, ?User $heir, array $refusal, ?int $except = null): ?User
    {
        $envelopes = fn () => Envelope::withoutGlobalScopes()->where('sender_id', $user->id);
        $folders = fn () => Folder::withoutGlobalScopes()->where('user_id', $user->id);
        $received = null;
        foreach ($envelopes()->distinct()->pluck('account_id')->merge($folders()->distinct()->pluck('account_id'))->unique()->reject(fn ($id) => (int) $id === $except) as $account) {
            $to = (int) $account === (int) $user->account_id ? $heir : $this->heirIn((int) $account, $user);
            if (! $to && $envelopes()->where('account_id', $account)->exists()) {
                throw ValidationException::withMessages($refusal);
            }
            if (! $to) {
                $folders()->where('account_id', $account)->delete(); // sem envelopes dela na conta, estão vazias

                continue;
            }
            $envelopes()->where('account_id', $account)->update(['sender_id' => $to->id]);
            $folders()->where('account_id', $account)->update(['user_id' => $to->id]);
            $received = $to === $heir ? $heir : $received;
        }

        return $received;
    }

    /** Quem recebe os envelopes de quem sai da conta pelo Superadmin (excluído ou movido): o administrador ativo dela (o dono). */
    public function heirFor(User $user): ?User
    {
        return $user->account_id ? $this->heirIn((int) $user->account_id, $user) : null;
    }

    protected function heirIn(int $account, User $leaving): ?User
    {
        return User::where('account_id', $account)->whereKeyNot($leaving->id)->where('is_superadmin', false)
            ->orderByRaw("case when role = 'admin' and status = 'active' then 0 when role = 'admin' then 1 else 2 end")->orderBy('id')->first();
    }

    /**
     * Conta inteira: envelopes e modelos (com os arquivos), usuários, contatos, pastas, assinaturas e cobranças. A
     * assinatura no Asaas é cancelada pela fila (uma falha lá nunca impede a exclusão).
     */
    public function account(Account $account): void
    {
        if (User::where('account_id', $account->id)->where('is_superadmin', true)->exists()) {
            throw ValidationException::withMessages(['account' => 'A conta tem superadmins: mova-os para outra conta antes de excluí-la.']);
        }
        $users = User::where('account_id', $account->id)->get();
        $asaas = Subscription::where('account_id', $account->id)->whereNotIn('status', ['canceled'])->whereNotNull('asaas_subscription_id')->pluck('asaas_subscription_id');
        DB::transaction(function () use ($account, $users) {
            Envelope::withoutGlobalScopes()->where('account_id', $account->id)->delete();
            $users->each(function (User $u) use ($account) {
                // O que ela deixou em outra conta fica com quem está lá.
                $this->handOver($u, null, ['account' => "{$u->name}, desta conta, tem envelopes em outra conta sem ninguém para ficar com eles."], $account->id);
                $u->delete();
            });
            $account->delete();
        });
        $asaas->each(fn ($id) => CancelAsaasSubscription::dispatch($id));
        $users->pluck('avatar_path')->filter()->each(fn ($path) => $this->storage->delete($path));
        $this->deleteDirectory("envelopes/{$account->id}");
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
