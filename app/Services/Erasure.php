<?php

namespace App\Services;

use App\Jobs\CancelAsaasPayment;
use App\Jobs\CancelAsaasSubscription;
use App\Jobs\DeleteStoredFiles;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\DeletedEnvelopeSend;
use App\Models\Envelope;
use App\Models\ErasedDocument;
use App\Models\ErasedPayment;
use App\Models\Folder;
use App\Models\Payment;
use App\Models\ShortUrlRecord;
use App\Models\Subscription;
use App\Models\UsagePrice;
use App\Models\UsageRecord;
use App\Models\User;
use App\Services\Billing\UsageBilling;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\StorageError;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Exclusão definitiva (02/12/2026): nada vai para a lixeira nem pode ser desfeito. Envelope, usuário e conta saem do
 * banco e do armazenamento, com o que há deles nas outras tabelas (PersonalTraces). Ficam só a contagem dos limites do mês
 * (DeletedEnvelopeSend e o histórico de mensagens), o SHA-256 e a data do documento concluído, para a verificação pública
 * (ErasedDocument), no log de atividades, quem excluiu e quando e, da conta, o que ela pagou (ErasedPayment), por 5 anos. Também a mudança de conta
 * de uma pessoa, que deixa os envelopes dela na conta pela mesma regra.
 */
class Erasure
{
    /** Motivo da anulação que quem ia assinar lê quando a conta é excluída. */
    public const ACCOUNT_CLOSED = 'A conta que enviou o documento foi encerrada.';

    /** O armazenamento não respondeu a esta instância (deleteFiles). */
    protected bool $storageDown = false;

    public function __construct(protected DocumentStorage $storage, protected PersonalTraces $traces) {}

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
            ErasedDocument::remember(Envelope::withoutGlobalScopes()->whereKey($envelope->id));
            $this->traces->envelope($envelope);
            $envelope->delete();
            $this->assertGone($envelope);
        });
        $this->deleteFiles("envelopes/{$envelope->account_id}/{$envelope->id}");
    }

    /**
     * Usuário: os envelopes, modelos e pastas dele ficam na conta e passam para `$heir` (quem excluiu ou, no Superadmin,
     * o dono da conta). Sem herdeiro na conta, só sai quem não tem envelopes.
     */
    public function user(User $user, ?User $heir): void
    {
        $heir = $heir && $heir->id !== $user->id && $heir->account_id === $user->account_id ? $heir : null;
        DB::transaction(function () use ($user, $heir) {
            $this->handOver($user, $heir, 'user');
            $this->traces->user($user);
            $user->delete();
        });
        // A foto de perfil e a assinatura guardada.
        $this->deleteFiles("users/{$user->id}");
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
            $heir = $this->handOver($user, $this->heirFor($user), 'account_id', $to->id);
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
     * Sem ninguém para receber envelopes, recusa, com o motivo no campo $field.
     */
    protected function handOver(User $user, ?User $heir, string $field, ?int $except = null): ?User
    {
        $envelopes = fn () => Envelope::withoutGlobalScopes()->where('sender_id', $user->id);
        $folders = fn () => Folder::withoutGlobalScopes()->where('user_id', $user->id);
        $received = null;
        foreach ($envelopes()->distinct()->pluck('account_id')->merge($folders()->distinct()->pluck('account_id'))->unique()->reject(fn ($id) => (int) $id === $except) as $account) {
            $to = (int) $account === (int) $user->account_id ? $heir : $this->heirIn((int) $account, $user);
            if (! $to && $envelopes()->where('account_id', $account)->exists()) {
                $name = Account::whereKey($account)->value('name');
                throw ValidationException::withMessages([$field => "{$user->name} tem envelopes, e a conta {$name} não tem outra pessoa para ficar com eles. Crie outro usuário nela antes."]);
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
     * Conta inteira: envelopes e modelos (com os arquivos), usuários, contatos, pastas, assinaturas e cobranças. O envelope em
     * curso é anulado antes, com o aviso de sempre: quem ia assinar não fica procurando um convite que não existe mais. Só depois
     * que ela saiu mesmo do banco os arquivos são apagados e a assinatura e as cobranças em aberto saem do Asaas, pela fila
     * (uma falha lá nunca impede a exclusão).
     *
     * Com uso ainda não cobrado (Pague pelo uso ou excedente), a equipe cobra antes ou dispensa ($forgiveUsage); o que não chega ao
     * mínimo de uma cobrança é dispensado sozinho.
     */
    public function account(Account $account, bool $forgiveUsage = false): void
    {
        if (User::where('account_id', $account->id)->where('is_superadmin', true)->exists()) {
            throw ValidationException::withMessages(['account' => 'A conta tem superadmins: mova-os para outra conta antes de excluí-la.']);
        }
        $forgiven = $this->usageToForgive($account, $forgiveUsage);
        $users = User::where('account_id', $account->id)->get();
        // O que sai do Asaas. Também as assinaturas já canceladas aqui: a remoção delas lá pode ainda estar na fila, e
        // depois não resta quem confira.
        $charges = [
            ...Subscription::where('account_id', $account->id)->get()->map(fn (Subscription $s) => CancelAsaasSubscription::of($s, $account->asaas_customer_id)),
            ...Payment::where('account_id', $account->id)->whereIn('status', ['pending', 'overdue'])->get()->map(fn (Payment $p) => CancelAsaasPayment::of($p, $account->asaas_customer_id)),
        ];
        DB::transaction(function () use ($account, $users) {
            // Dentro da transação, como os avisos na fila: se a exclusão não terminar, nenhum envelope fica anulado.
            Envelope::withoutGlobalScopes()->where('account_id', $account->id)->where('is_template', false)->whereIn('status', Envelope::IN_PROGRESS)->orderBy('id')->get()
                ->each(fn (Envelope $e) => app(EnvelopeService::class)->void($e, self::ACCOUNT_CLOSED));
            ErasedPayment::keep($account);
            $this->traces->account($account, $users);
            ErasedDocument::remember(Envelope::withoutGlobalScopes()->where('account_id', $account->id));
            Envelope::withoutGlobalScopes()->where('account_id', $account->id)->delete();
            $users->each(function (User $u) use ($account) {
                // O que ela deixou em outra conta fica com quem está lá.
                $this->handOver($u, null, 'account', $account->id);
                $u->delete();
            });
            $account->delete();
            $this->assertGone($account);
        });
        // Daqui em diante a conta já saiu: uma falha vai para o log e o resto continua.
        if ($forgiven > 0) {
            ActivityLog::record('usage_forgiven', null, ['account' => $account->id, 'total' => $forgiven], 'Uso não cobrado dispensado na exclusão da conta: '.self::money($forgiven));
        }
        foreach (array_filter($charges) as $job) {
            rescue(fn () => Bus::dispatch($job));
        }
        $this->deleteFiles("envelopes/{$account->id}");
        $users->each(fn (User $u) => $this->deleteFiles("users/{$u->id}"));
    }

    /** O uso não cobrado que se dispensa ao excluir a conta. @throws ValidationException há o que cobrar, e a equipe não dispensou */
    protected function usageToForgive(Account $account, bool $forgiven): float
    {
        $used = UsageBilling::installed() && (UsageRecord::where('account_id', $account->id)->exists() || ShortUrlRecord::where('account_id', $account->id)->where('charged', true)->exists());
        $owed = $used ? app(UsageBilling::class)->balance($account)['total'] : 0.0;
        if (! $forgiven && $owed > 0 && $owed >= (float) UsagePrice::forMonth(UsageBilling::monthOf(now()))->minimum) {
            throw ValidationException::withMessages(['usage' => 'Ela tem '.self::money($owed).' de uso ainda não cobrado: cobre ou dispense antes de excluir.']);
        }

        return $owed;
    }

    protected static function money(float $value): string
    {
        return 'R$ '.number_format($value, 2, ',', '.');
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

    /**
     * Apaga a pasta agora ou, com o armazenamento fora do ar, pela fila, que tenta de novo. Depois da primeira falha, as
     * seguintes vão direto para a fila: num lote, cada uma esperaria o tempo limite do armazenamento.
     */
    protected function deleteFiles(string $directory): void
    {
        $job = new DeleteStoredFiles($directory);
        if (! $this->storageDown) {
            try {
                $job->handle($this->storage);

                return;
            } catch (\Throwable $e) {
                $this->storageDown = true;
                Log::warning('Armazenamento de documentos: a pasta não foi apagada agora e fica com a fila.', ['path' => $directory, 'reason' => StorageError::describe($e)]);
            }
        }
        rescue(fn () => Bus::dispatch($job->delay(now()->addMinute())));
    }
}
