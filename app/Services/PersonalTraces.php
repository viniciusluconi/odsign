<?php

namespace App\Services;

use App\Jobs\ForgetWebhookDeliveries;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\AppLogin;
use App\Models\EmailCode;
use App\Models\Envelope;
use App\Models\EnvelopeBatchRow;
use App\Models\OauthConnection;
use App\Models\Recipient;
use App\Models\ShortUrl;
use App\Models\Signup;
use App\Models\SmsCode;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Models\WhatsappCode;
use App\Models\WhatsappMessage;
use App\Models\WhatsappSigning;
use App\Services\Links\ShortUrls;
use App\Services\WhatsApp\Qr\QrSender;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

/**
 * O que um envelope, uma pessoa ou uma conta deixa em tabelas que a exclusão do registro não alcança: celular, e-mail, nome,
 * assunto e texto nas mensagens, códigos, entregas de webhook, linhas do envio em massa, avisos do sino, cadastro e sessões.
 * Erasure chama dentro da transação, antes de excluir. O que o log de atividades guarda sai em ActivityLog::forget.
 *
 * A lista do que pode continuar está no ErasureLeftoversTest, que procura os dados em todas as tabelas.
 */
class PersonalTraces
{
    /** @var list<class-string<Model>> */
    public const CODES = [EmailCode::class, SmsCode::class, WhatsappCode::class];

    /**
     * Do histórico de mensagens fica a linha, que conta no limite do mês e nos limites do número, sem estas colunas (e com
     * `to` vazio). O ID da Meta (wamid) leva o celular dentro, e o motivo da falha pode citá-lo.
     *
     * @var array<class-string<Model>, list<string>>
     */
    public const MESSAGES = [
        WhatsappMessage::class => ['wa_id', 'wamid', 'error'],
        SmsMessage::class => ['body', 'reply', 'replied_at', 'attempts', 'request_id', 'provider_message_id', 'status_detail', 'error'],
    ];

    public function envelope(Envelope $e): void
    {
        $this->codes('recipient', $e->recipients()->select('id')->reorder());
        $this->signings([$e->id]);
        $this->messages(fn (Builder $q) => $q->where('envelope_id', $e->id));
        // Só a linha que saiu: o rascunho apagado de uma linha que ainda vai sair, ou que falhou, não leva os dados dela.
        EnvelopeBatchRow::where('envelope_id', $e->id)->where('status', 'sent')->update(['data' => '[]']);
        UserNotification::where('subject_type', 'envelope')->where('subject_id', $e->id)->delete();
        $this->deliveries($e);
    }

    public function user(User $u): void
    {
        $this->codes('user', [$u->id]);
        // As mensagens dos envelopes que a pessoa enviou são dos envelopes, que continuam na conta.
        $this->messages(fn (Builder $q) => $q->where('user_id', $u->id)->whereNull('envelope_id'));
        $this->signups(fn (Builder $q) => $q->where('user_id', $u->id)->orWhere(fn (Builder $w) => $w->whereNull('user_id')->where('email', $u->email)));
        AppLogin::where('user_id', $u->id)->delete();
        DB::table('sessions')->where('user_id', $u->id)->delete();
        DB::table('password_reset_tokens')->where('email', $u->email)->delete();
        // O alerta de segurança da equipe fica: ele só diz o número do usuário.
        UserNotification::where('subject_type', 'user')->where('subject_id', (string) $u->id)->where('type', '!=', 'platform.security')->delete();
        // No log: o endereço de onde a pessoa agiu e o nome dos aparelhos dela.
        ActivityLog::where('user_id', $u->id)->update(['ip' => null]);
        ActivityLog::where('target_type', class_basename(ApiToken::class))
            ->where(fn (Builder $q) => $q->where('user_id', $u->id)->orWhereIn('target_id', ApiToken::where('user_id', $u->id)->pluck('id')->map(fn ($id) => (string) $id)))
            ->update(['description' => null]);
        $this->keepOpposition($u);
    }

    /** @param  Collection<int, User>  $users  todos os da conta */
    public function account(Account $a, Collection $users): void
    {
        $envelopes = Envelope::withoutGlobalScopes()->where('account_id', $a->id)->select('id');
        $this->codes('recipient', Recipient::whereIn('envelope_id', $envelopes)->select('id'));
        $this->signings($envelopes);
        $this->messages(fn (Builder $q) => $q->where('account_id', $a->id));
        $users->each(fn (User $u) => $this->user($u));
        // Os links curtos saem com a conta; os códigos, só como hash, ficam fora do alcance de todos.
        ShortUrls::retire(ShortUrl::withoutGlobalScopes()->where('account_id', $a->id), null);
        UserNotification::where('subject_type', 'account')->where('subject_id', (string) $a->id)->delete();
        ActivityLog::where('account_id', $a->id)->update(['description' => null, 'changes' => null]);
        ActivityLog::where('account_id', $a->id)->whereNull('user_id')->update(['ip' => null]);
        // Indique e ganhe: o registro da outra conta diz o nome desta.
        ActivityLog::whereLike('action', 'referral_%')->where(fn (Builder $q) => $q->where('changes->referrer', $a->id)->orWhere('changes->referred', $a->id))
            ->update(['description' => null]);
    }

    /** @param  Builder<Model>|iterable<int>  $ids */
    protected function codes(string $type, mixed $ids): void
    {
        foreach (self::CODES as $model) {
            $model::where('subject_type', $type)->whereIn('subject_id', $ids)->delete();
        }
    }

    /**
     * As assinaturas pelo WhatsApp, antes das mensagens: o PostgreSQL confere de novo todos os vínculos da mensagem que já mudou
     * na transação e, com a assinatura saindo junto com o envelope, recusava a exclusão inteira (24/12/2026).
     *
     * @param  Builder<Envelope>|list<string>  $envelopes
     */
    protected function signings(Builder|array $envelopes): void
    {
        WhatsappSigning::whereIn('envelope_id', $envelopes)->delete();
    }

    protected function messages(Closure $which): void
    {
        // A conversa do celular fica 30 dias no cache do WhatsApp por QR Code.
        WhatsappMessage::where($which)->where('to', '!=', '')->distinct()->pluck('to')->each(fn (string $phone) => QrSender::forgetChat($phone));
        foreach (array_keys(self::MESSAGES) as $model) {
            $this->scrub($model, $which);
        }
    }

    /**
     * Tira os dados pessoais das mensagens escolhidas. A que ainda esperava na fila não sai mais: sem o envelope ou a pessoa, o
     * link e o código não valem.
     *
     * @param  class-string<Model>  $model
     */
    public function scrub(string $model, Closure $which): void
    {
        $waiting = "status in ('queued', 'uncertain')";
        $model::where($which)->update([
            ...array_fill_keys(self::MESSAGES[$model], null),
            'to' => '',
            'error' => DB::raw("case when {$waiting} then 'Excluído antes do envio.' end"),
            'status' => DB::raw("case when {$waiting} then 'skipped' else status end"),
        ]);
    }

    /** Cadastros, com os códigos e os SMS de quem se cadastrou quando ele ainda pedia o celular. */
    public function signups(Closure $which): void
    {
        $ids = Signup::where($which)->pluck('id');
        $this->codes('signup', $ids);
        $this->scrub(SmsMessage::class, fn (Builder $q) => $q->whereIn('signup_id', $ids));
        Signup::whereIn('id', $ids)->delete();
    }

    /**
     * Entregas de webhook com nome, e-mail e assunto. A que acabou de nascer e ainda não saiu fica por uma hora: a anulação
     * feita logo antes de excluir ainda precisa chegar ao sistema do cliente.
     */
    protected function deliveries(Envelope $e): void
    {
        $mine = self::deliveriesOf($e->id, (int) $e->account_id);
        $mine?->clone()->where(fn (Builder $q) => $q->whereNotNull('delivered_at')->orWhere('created_at', '<', now()->subHour()))->delete();
        if ($mine?->exists()) {
            $later = (new ForgetWebhookDeliveries($e->id, (int) $e->account_id))->delay(now()->addHour());
            DB::afterCommit(fn () => rescue(fn () => Bus::dispatch($later)));
        }
    }

    /** @return Builder<WebhookDelivery>|null as entregas do envelope, aos webhooks e aos aplicativos conectados da conta (null: ela não tem) */
    public static function deliveriesOf(string $envelopeId, int $accountId): ?Builder
    {
        $webhooks = Webhook::withoutGlobalScopes()->where('account_id', $accountId)->pluck('id');
        $apps = OauthConnection::withoutGlobalScopes()->where('account_id', $accountId)->pluck('id');

        return $webhooks->isEmpty() && $apps->isEmpty() ? null : WebhookDelivery::where('payload->envelope->id', $envelopeId)
            ->where(fn (Builder $q) => $q->whereIn('webhook_id', $webhooks)->orWhereIn('oauth_connection_id', $apps));
    }

    /** A oposição à medição de anúncios vale para a conta e não sai com a pessoa: sem o clique, nada mais vai ao Google Ads. */
    protected function keepOpposition(User $u): void
    {
        $account = $u->ad_tracking_opt_out_at ? $u->account()->first() : null;
        $settings = $account?->settings ?? [];
        if (isset($settings['signup']['origin']['click'])) {
            unset($settings['signup']['origin']['click']);
            $account->forceFill(['settings' => $settings])->saveQuietly();
        }
    }
}
