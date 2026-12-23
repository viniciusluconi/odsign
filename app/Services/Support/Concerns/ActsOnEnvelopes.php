<?php

namespace App\Services\Support\Concerns;

use App\Jobs\CompleteEnvelope;
use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Services\ContactBook;
use App\Services\EnvelopeService;
use App\Services\Sms\SmsService;
use App\Services\Support\SupportToolDenied;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Dates;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Envelopes pelo atendimento: lembrar, corrigir, anular, enviar o rascunho, destravar e excluir. Os mesmos serviços e as mesmas
 * travas das telas (EnvelopeService); o que muda, avisa alguém ou não tem volta passa antes pela prévia.
 */
trait ActsOnEnvelopes
{
    /** Formas de autenticação que o assistente pode escolher, com o nome que a pessoa conhece. A pelo WhatsApp, só em Preparar. */
    protected const SUPPORT_AUTH = ['link', 'signature', 'email', 'sms', 'whatsapp', 'document', 'selfie'];

    /** @return array<string, mixed> */
    protected function remind(User $user, Envelope $e, string $recipientId): array
    {
        $this->mustManage($user, $e);
        $r = $this->recipient($e, $recipientId);
        $held = app(EnvelopeService::class)->remind($e, $r);

        return ['feito' => true, 'orientacao' => $held ?? "Lembrete enviado a {$r->name} por {$r->channelLabel()}. O link que a pessoa já tem continua valendo."];
    }

    /**
     * Corrige o rascunho ou o envelope em curso, com o que mudou na trilha, e manda as correções na mesma hora: ninguém fica
     * com o envelope parado "em correção".
     *
     * @param  array<string, string>  $in
     * @return array<string, mixed>
     */
    protected function correctEnvelope(User $user, Envelope $e, array $in, string $preview, string $conversation): array
    {
        $this->mustManage($user, $e);
        $this->mustSend($user);
        if (! $e->isDraft() && ! $e->isInProgress()) {
            throw new SupportToolDenied('Este envelope já terminou ('.mb_strtolower($e->statusLabel()).') e não muda mais. Dá para criar uma cópia no app, em '.route('envelopes.show', $e->id).', corrigir nela e enviar.');
        }
        $e->load('recipients');
        [$items, $people] = $this->correctedRecipients($e, $in);
        [$fields, $texts] = $this->correctedFields($e, $in);
        $changes = [...$people, ...$texts];
        if ($changes === []) {
            throw new SupportToolDenied('Com estes dados nada muda no envelope. Confira com a pessoa o que ela quer corrigir.');
        }
        $draft = $e->isDraft();
        $open = $e->status === 'correct';
        unset($in['codigo_da_previa']);
        ksort($in);
        if ($preview === '') {
            return $this->preview($conversation, 'odsign_corrigir_envelope', $user, $in, [
                'envelope' => $e->subject,
                'mudancas' => $changes,
                'depois' => $draft ? 'O rascunho fica salvo, sem ser enviado.' : 'As correções saem na hora: quem está na vez de assinar recebe o convite de novo, quem já assinou continua assinado e o prazo recomeça a contar.',
                'atencao' => $open ? 'O envelope já estava em correção no app: o que foi mudado lá também sai agora.' : null,
            ]);
        }
        $this->consume($conversation, 'odsign_corrigir_envelope', $user, $in, $preview);
        $service = app(EnvelopeService::class);
        try {
            DB::transaction(function () use ($service, $e, $draft, $open, $items, $fields) {
                if (! $draft && ! $open) {
                    $service->correct($e);
                }
                $service->assertCorrectionLimit($e);
                $service->logEnvelopeCorrection($e, $fields);
                if ($items !== null) {
                    $service->syncRecipients($e, $items, (bool) $e->signing_order_enabled);
                }
                if ($fields !== []) {
                    $e->update($fields);
                }
                if (! $draft && $errors = $service->sendErrors($e->fresh())) {
                    throw ValidationException::withMessages(['envelope' => $errors]);
                }
            });
        } catch (ValidationException $ex) {
            throw new SupportToolDenied('Nada foi alterado. '.$this->reasons($ex));
        }
        if (! $draft) {
            $this->sendNow($user, $e);
        }
        ActivityLog::record('support_action', $e, ['changes' => $changes], 'Envelope corrigido pelo atendimento, a pedido de '.$user->name);

        return ['feito' => true, 'mudancas' => $changes, 'situacao' => $e->fresh()->statusLabel(), 'link_no_app' => route('envelopes.show', $e->id)];
    }

    /**
     * Envelope parado em correção: manda o que foi mudado ou, se nada mudou, desiste e ele volta a correr.
     *
     * @return array<string, mixed>
     */
    protected function finishCorrection(User $user, Envelope $e, string $action, string $preview, string $conversation): array
    {
        $this->mustManage($user, $e);
        if ($e->status !== 'correct') {
            throw new SupportToolDenied('Este envelope não está em correção.');
        }
        $service = app(EnvelopeService::class);
        if ($action === 'desistir') {
            $service->cancelCorrection($e);

            return ['feito' => true, 'orientacao' => 'A correção foi desfeita e os destinatários podem assinar de novo, com os mesmos links.'];
        }
        if ($action !== 'enviar') {
            throw new SupportToolDenied('Escolha enviar ou desistir.');
        }
        $this->mustSend($user);
        $this->mustBeReady($e);
        if ($preview === '') {
            return $this->preview($conversation, 'odsign_concluir_correcao', $user, ['envelope' => $e->id], [
                'envelope' => $e->subject,
                'depois' => 'As mudanças feitas no app saem agora e quem está na vez de assinar recebe o convite de novo.',
                'da_para_desistir' => $service->canCancelCorrection($e) ? 'Nada foi mudado ainda: também dá para desistir da correção, sem avisar ninguém.' : null,
            ]);
        }
        $this->consume($conversation, 'odsign_concluir_correcao', $user, ['envelope' => $e->id], $preview);
        $this->sendNow($user, $e);

        return ['feito' => true, 'situacao' => $e->fresh()->statusLabel()];
    }

    /** @return array<string, mixed> */
    protected function sendDraft(User $user, Envelope $e, string $preview, string $conversation): array
    {
        $this->mustManage($user, $e);
        $this->mustSend($user);
        if (! $e->isDraft()) {
            throw new SupportToolDenied('Este envelope já foi enviado.');
        }
        $this->mustBeReady($e);
        $e->load(['recipients', 'documents']);
        $people = $e->recipients->map(fn (Recipient $r) => $this->personLine($r))->values()->all();
        // Quem confirmou viu estas pessoas: se o rascunho mudar no app nesse meio tempo, a prévia não vale mais.
        $data = ['envelope' => $e->id, 'pessoas' => $people, 'documentos' => $e->documents->count(), 'assunto' => $e->subject];
        if ($preview === '') {
            return $this->preview($conversation, 'odsign_enviar_rascunho', $user, $data, [
                'envelope' => $e->subject,
                'documentos' => $e->documents->count(),
                'destinatarios' => $people,
                'prazo' => $e->expire_enabled ? $e->expire_after_days.' dias' : 'sem prazo',
                'limite' => 'Conta como um envelope no limite do mês.',
            ]);
        }
        $this->consume($conversation, 'odsign_enviar_rascunho', $user, $data, $preview);
        $this->sendNow($user, $e);
        ActivityLog::record('support_action', $e, [], 'Rascunho enviado pelo atendimento, a pedido de '.$user->name);

        return ['feito' => true, 'situacao' => $e->fresh()->statusLabel(), 'link_no_app' => route('envelopes.show', $e->id)];
    }

    /** @return array<string, mixed> */
    protected function voidEnvelope(User $user, Envelope $e, string $reason, string $preview, string $conversation): array
    {
        $this->mustManage($user, $e);
        if (! $e->isInProgress()) {
            throw new SupportToolDenied('Só dá para anular envelope em curso, e este está '.mb_strtolower($e->statusLabel()).'.');
        }
        if ($reason === '') {
            throw new SupportToolDenied('Pergunte o motivo da anulação: ele aparece para os destinatários.');
        }
        $reason = mb_substr($reason, 0, 200);
        $data = ['envelope' => $e->id, 'motivo' => $reason];
        if ($preview === '') {
            $signed = $e->recipients()->whereIn('status', ['signed', 'completed'])->pluck('name')->all();

            return $this->preview($conversation, 'odsign_anular_envelope', $user, $data, [
                'envelope' => $e->subject,
                'motivo' => $reason,
                'ja_assinaram' => $signed ?: null,
                'depois' => 'Ninguém mais assina este envelope e quem já recebeu é avisado, com o motivo. Não dá para desfazer.',
            ]);
        }
        $this->consume($conversation, 'odsign_anular_envelope', $user, $data, $preview);
        app(EnvelopeService::class)->void($e, $reason);
        ActivityLog::record('support_action', $e, ['reason' => $reason], 'Envelope anulado pelo atendimento, a pedido de '.$user->name);

        return ['feito' => true, 'situacao' => $e->fresh()->statusLabel()];
    }

    /** @return array<string, mixed> */
    protected function deleteEnvelope(User $user, Envelope $e, string $preview, string $conversation): array
    {
        $this->mustManage($user, $e);
        if ($e->isInProgress()) {
            throw new SupportToolDenied('Envelope em curso não é excluído: anule antes (odsign_anular_envelope), se a pessoa quiser.');
        }
        $data = ['envelope' => $e->id, 'situacao' => $e->status];
        if ($preview === '') {
            return $this->preview($conversation, 'odsign_excluir_envelope', $user, $data, [
                'envelope' => $e->subject ?: '(sem assunto)',
                'situacao' => $e->statusLabel(),
                'depois' => $e->isDraft() ? 'O rascunho e os arquivos somem. Não dá para recuperar.' : 'O documento, a trilha de assinaturas e os arquivos somem para sempre, e ninguém consegue recuperar. O envio continua contando no limite do mês.',
                'antes_de_excluir' => $e->status === 'completed' ? 'Baixe o documento assinado, com a trilha, em '.route('envelopes.show', $e->id).'.' : null,
            ]);
        }
        $this->consume($conversation, 'odsign_excluir_envelope', $user, $data, $preview);
        app(EnvelopeService::class)->destroy($e);
        ActivityLog::record('support_action', $user->account, [], 'Envelope '.ActivityLog::numberOf($e->id).' excluído pelo atendimento, a pedido de '.$user->name);

        return ['feito' => true];
    }

    /**
     * Todos assinaram e o documento final não saiu, ou alguém da vez nunca foi chamado: retoma de onde parou.
     *
     * @return array<string, mixed>
     */
    protected function unstick(User $user, Envelope $e): array
    {
        $this->mustManage($user, $e);
        if ($e->status === 'correct') {
            return ['feito' => false, 'orientacao' => 'O envelope está em correção, e ninguém assina até ela terminar. Use odsign_concluir_correcao.'];
        }
        if (! in_array($e->status, Envelope::SIGNABLE, true)) {
            return ['feito' => false, 'orientacao' => 'O envelope não está em curso: a situação é '.mb_strtolower($e->statusLabel()).'.'];
        }
        if ($e->recipients()->get()->every(fn (Recipient $r) => ! $r->needsAction() || $r->isDone())) {
            CompleteEnvelope::dispatch($e->id);

            return ['feito' => true, 'orientacao' => 'Todos já assinaram. A montagem do documento final foi para a fila e costuma terminar em poucos minutos; o aviso chega por e-mail.'];
        }
        if (app(EnvelopeService::class)->resumeOrder($e)) {
            return ['feito' => true, 'orientacao' => 'Havia gente da vez atual sem o convite: ele acabou de sair.'];
        }

        return ['feito' => false, 'orientacao' => 'O envelope não está travado: só espera quem falta assinar. Se a pessoa não recebeu, confira a entrega em odsign_ver_envelope, corrija o contato ou reenvie.'];
    }

    // ---------------------------------------------------------------- apoio

    protected function mustSend(User $user): void
    {
        if (! $user->can('send')) {
            throw new SupportToolDenied('O perfil desta pessoa não envia envelopes. Um administrador da conta pode mudar o perfil dela.');
        }
    }

    /** O que falta para o envelope sair, dito antes da prévia: a pessoa não confirma o que não vai funcionar. */
    protected function mustBeReady(Envelope $e): void
    {
        if ($errors = app(EnvelopeService::class)->sendErrors($e)) {
            throw new SupportToolDenied('Ainda não dá para enviar: '.implode(' ', $errors));
        }
    }

    protected function sendNow(User $user, Envelope $e): void
    {
        try {
            app(EnvelopeService::class)->send($e->fresh());
        } catch (ValidationException $ex) {
            throw new SupportToolDenied($this->reasons($ex).($e->fresh()->status === 'correct' ? ' O envelope ficou em correção, com as mudanças salvas, e ninguém assina até ela sair: resolva e use odsign_concluir_correcao.' : ''));
        }
        app(ContactBook::class)->remember($e->fresh(), $user);
    }

    protected function reasons(ValidationException $ex): string
    {
        return collect($ex->errors())->flatten()->unique()->implode(' ');
    }

    protected function recipient(Envelope $e, string $id): Recipient
    {
        $r = ctype_digit($id) ? $e->recipients()->whereKey((int) $id)->first() : null;

        return $r ?? throw new SupportToolDenied('Destinatário não encontrado neste envelope. Use odsign_ver_envelope para ver os ids.');
    }

    protected function personLine(Recipient $r): string
    {
        $contact = $r->channel() === 'email' ? $r->email : Phone::mask($r->phone);

        return $r->name.' ('.Recipient::CHANNELS[$r->channel()].': '.$contact.($r->authLabel() ? '; '.$r->authLabel() : '').')';
    }

    /**
     * A lista inteira de destinatários, como Preparar manda, com a mudança pedida, e a mudança em palavras.
     *
     * @param  array<string, string>  $in
     * @return array{0: list<array<string, mixed>>|null, 1: list<string>}
     */
    protected function correctedRecipients(Envelope $e, array $in): array
    {
        $action = trim($in['acao'] ?? '') ?: 'corrigir';
        if (! in_array($action, ['corrigir', 'incluir', 'retirar'], true)) {
            throw new SupportToolDenied('A ação precisa ser corrigir, incluir ou retirar.');
        }
        $given = array_filter(array_intersect_key($in, array_flip(['nome', 'email', 'celular', 'forma_de_envio', 'autenticacao'])), fn (string $v) => trim($v) !== '');
        $id = trim($in['destinatario_id'] ?? '');
        if ($action !== 'incluir' && $id === '') {
            if ($given !== [] || $action === 'retirar') {
                throw new SupportToolDenied('Informe o destinatario_id, que odsign_ver_envelope devolve.');
            }

            return [null, []];
        }
        $items = $e->recipients->mapWithKeys(fn (Recipient $r) => [$r->id => [
            'id' => $r->id, 'type' => $r->type, 'name' => $r->name, 'email' => $r->email, 'role_name' => $r->role_name, 'routing_order' => (int) $r->routing_order,
        ]])->all();
        if ($action === 'incluir') {
            if (! isset($given['nome']) || (! isset($given['email']) && ! isset($given['celular']))) {
                throw new SupportToolDenied('Para incluir alguém, peça o nome e o e-mail ou o celular.');
            }
            $new = new Recipient(['type' => 'signer', 'channel' => isset($given['email']) ? 'email' : 'whatsapp', 'auth_method' => 'link', 'routing_order' => (int) $e->recipients->max('routing_order') + ($e->signing_order_enabled ? 1 : 0)]);
            [$item] = $this->personChange($e, $new, $given);
            $new->fill(array_intersect_key($item, array_flip(['name', 'email', 'phone', 'channel', 'auth_methods'])));

            return [[...array_values($items), $item + ['auth_method' => 'link']], ['incluir '.$this->personLine($new)]];
        }
        $r = $this->recipient($e, $id);
        if ($r->isDone()) {
            throw new SupportToolDenied("{$r->name} já concluiu a parte dela neste envelope e não pode mais ser alterada nem retirada.");
        }
        if ($action === 'retirar') {
            unset($items[$r->id]);
            if (! $e->recipients->contains(fn (Recipient $o) => $o->id !== $r->id && $o->signs())) {
                throw new SupportToolDenied('Sem esta pessoa, ninguém assinaria o envelope. Corrija os dados dela ou anule o envelope.');
            }

            return [array_values($items), ["retirar {$r->name}"]];
        }
        if ($given === []) {
            return [null, []];
        }
        [$items[$r->id], $changes] = $this->personChange($e, $r, $given);

        return [$changes === [] ? null : array_values($items), $changes];
    }

    /**
     * @param  array<string, string>  $given
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    protected function personChange(Envelope $e, Recipient $r, array $given): array
    {
        $item = [
            'id' => $r->id, 'type' => $r->type, 'name' => $r->name, 'email' => $r->email, 'role_name' => $r->role_name, 'routing_order' => (int) $r->routing_order,
            'phone' => $r->phone, 'whatsapp_auth' => (bool) $r->whatsapp_auth, 'sms_auth' => (bool) $r->sms_auth, 'channel' => $r->channel(),
        ];
        $changes = [];
        $change = function (string $key, mixed $value, string $label, ?string $from, string $to) use (&$item, &$changes, $r) {
            if ($item[$key] !== $value) {
                $item[$key] = $value;
                $changes[] = $label.($r->exists ? ' de '.$r->name : '').($from ? ": de {$from} para {$to}" : ": {$to}");
            }
        };
        if (isset($given['nome'])) {
            $name = mb_substr(trim($given['nome']), 0, 150);
            $change('name', $name, 'nome', $r->name, $name);
        }
        if (isset($given['email'])) {
            $email = mb_strtolower(trim($given['email']));
            if (mb_strlen($email) > 190 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new SupportToolDenied('O e-mail do destinatário não é válido. Confira com a pessoa.');
            }
            $change('email', $email, 'e-mail', $r->email, $email);
        }
        if (isset($given['celular'])) {
            $phone = Phone::normalize($given['celular']) ?? throw new SupportToolDenied('O celular do destinatário não é válido. Peça com o DDD.');
            $change('phone', $phone, 'celular', $r->phone ? Phone::format($r->phone) : null, Phone::format($phone));
        }
        if (isset($given['forma_de_envio'])) {
            $channel = $given['forma_de_envio'];
            if (! isset(Recipient::CHANNELS[$channel])) {
                throw new SupportToolDenied('A forma de envio precisa ser email, whatsapp ou sms.');
            }
            $change('channel', $channel, 'forma de envio', $r->exists ? Recipient::CHANNELS[$r->channel()] : null, Recipient::CHANNELS[$channel]);
        }
        $this->mustReach($e, $item);
        if (isset($given['autenticacao'])) {
            if (! $r->signs()) {
                throw new SupportToolDenied("{$r->name} não assina: não há forma de autenticação para mudar.");
            }
            $asked = array_filter(array_map('trim', explode(',', mb_strtolower($given['autenticacao']))));
            $methods = array_diff($asked, self::SUPPORT_AUTH) === [] ? Recipient::normalizeAuth(array_values($asked)) : [];
            if ($methods === []) {
                throw new SupportToolDenied('Forma de autenticação desconhecida. Use: '.implode(', ', self::SUPPORT_AUTH).'.');
            }
            $options = app(EnvelopeService::class)->authOptions($e->account);
            foreach ($methods as $method) {
                if (! $options[$method]['available']) {
                    throw new SupportToolDenied(Recipient::AUTH_METHODS[$method].' está indisponível: '.$options[$method]['reason']);
                }
            }
            if ($methods !== $r->authMethods()) {
                $item['auth_methods'] = $methods;
                $changes[] = 'forma de autenticação'.($r->exists ? ' de '.$r->name : '').': '.implode(' + ', array_map(fn (string $m) => Recipient::AUTH_METHODS[$m], $methods));
            }
        }

        return [$item, $changes];
    }

    /** O canal escolhido tem o contato e está funcionando agora. @param  array<string, mixed>  $item */
    protected function mustReach(Envelope $e, array $item): void
    {
        if ($item['channel'] === 'email') {
            if (! $item['email']) {
                throw new SupportToolDenied('Para enviar por e-mail, peça o e-mail do destinatário.');
            }

            return;
        }
        if (! $item['phone']) {
            throw new SupportToolDenied('Para enviar por '.Recipient::CHANNELS[$item['channel']].', peça o celular do destinatário, com o DDD.');
        }
        $options = app($item['channel'] === 'whatsapp' ? WhatsAppService::class : SmsService::class)->senderOptions($e->account);
        if (! $options['available'] || ! $options['invite'] || $options['remaining'] === 0) {
            throw new SupportToolDenied('O envio por '.Recipient::CHANNELS[$item['channel']].' não está disponível para esta conta agora'.($options['remaining'] === 0 ? ' (o limite do mês acabou)' : '').'. Ofereça o e-mail.');
        }
    }

    /**
     * @param  array<string, string>  $in
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    protected function correctedFields(Envelope $e, array $in): array
    {
        [$fields, $changes] = [[], []];
        $subject = trim($in['assunto'] ?? '');
        if ($subject !== '' && $subject !== (string) $e->subject) {
            $fields['subject'] = mb_substr($subject, 0, 100);
            $changes[] = 'assunto: “'.$fields['subject'].'”';
        }
        $message = trim($in['mensagem'] ?? '');
        if ($message !== '' && $message !== trim((string) $e->message)) {
            $fields['message'] = $message;
            $changes[] = 'mensagem: “'.$message.'”';
        }
        if (($days = $this->days($in, 'prazo_em_dias', 365)) !== null) {
            $fields += ['expire_enabled' => true, 'expire_after_days' => $days];
            $changes[] = 'prazo: '.$days.($days === 1 ? ' dia' : ' dias').', até '.Dates::date(Dates::local(now()->addDays($days))->toDateString());
        }
        if (($every = $this->days($in, 'lembrete_a_cada_dias', 60, zero: true)) !== null) {
            $fields += $every === 0 ? ['reminder_enabled' => false] : ['reminder_enabled' => true, 'reminder_frequency_days' => $every];
            $changes[] = $every === 0 ? 'lembretes automáticos desligados' : 'lembrete automático a cada '.$every.($every === 1 ? ' dia' : ' dias');
        }

        return [$fields, $changes];
    }

    /** @param  array<string, string>  $in */
    protected function days(array $in, string $key, int $max, bool $zero = false): ?int
    {
        $value = trim($in[$key] ?? '');
        if ($value === '') {
            return null;
        }
        if (! ctype_digit($value) || (int) $value > $max || (int) $value < ($zero ? 0 : 1)) {
            throw new SupportToolDenied("{$key} precisa ser um número de ".($zero ? 0 : 1)." a {$max}.");
        }

        return (int) $value;
    }
}
