<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Contact;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Support\TaxId;
use Illuminate\Support\Str;
use Throwable;

/**
 * Agenda de contatos da conta ligada aos envelopes (funcionalidade contacts):
 *
 * - No envio pela tela Preparar (remember): cada destinatário fica ligado ao contato escolhido nas sugestões ou, sem
 *   escolha, ao contato da conta com o mesmo nome (match); sem nenhum e com "Adicionar aos contatos" marcado, a pessoa
 *   entra nos contatos. O contato ligado ganha o e-mail e o celular que ainda não tinha (nada já cadastrado é trocado).
 * - Na assinatura (signed): o CPF ou CNPJ que a pessoa digitou vai para o contato ligado que ainda não tem número.
 *
 * Falha aqui nunca interrompe o envio nem a assinatura.
 */
class ContactBook
{
    public function remember(Envelope $envelope, User $user): void
    {
        if ($envelope->is_template || ! $envelope->account_id || ! feature('contacts', $user)) {
            return;
        }
        foreach ($envelope->recipients()->get() as $recipient) {
            try {
                $this->rememberOne($envelope, $recipient, $user);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    protected function rememberOne(Envelope $envelope, Recipient $r, User $user): void
    {
        $name = Str::squish((string) $r->name);
        if ($name === '') {
            return;
        }
        $email = Contact::normalizedEmail($r->email);
        $phone = $r->phone ?: null;
        $contact = $r->contact_id ? Contact::query()->where('account_id', $envelope->account_id)->find($r->contact_id) : null;
        $contact ??= $this->match($envelope->account_id, $name, $email, $phone);
        if (! $contact) {
            // Sem "Adicionar aos contatos", ou a própria pessoa que envia ("Sou o único signatário"): nada é cadastrado.
            if (! $r->save_contact || Notifier::sameEmail($email, $user->email)) {
                return;
            }
            $contact = Contact::create(['account_id' => $envelope->account_id, 'user_id' => $user->id, 'name' => $name, 'email' => $email, 'phone' => $phone]);
        } elseif ($missing = array_filter(['email' => $contact->email ? null : $email, 'phone' => $contact->phone ? null : $phone])) {
            $contact->update($missing);
        }
        if ($r->contact_id !== $contact->id) {
            // Sem eventos do destinatário: a ligação com a agenda não mexe no envio (link, situação, convite).
            $r->forceFill(['contact_id' => $contact->id])->saveQuietly();
        }
    }

    /**
     * Contato da conta que é a mesma pessoa: o mesmo nome (sem diferença de acentos, maiúsculas e espaços) e nenhum
     * e-mail ou celular diferente do informado. O que tem o mesmo e-mail ou celular vem antes; entre iguais, o mais antigo.
     */
    public function match(int $accountId, string $name, ?string $email, ?string $phone): ?Contact
    {
        $key = Contact::nameKey($name);
        if ($key === '') {
            return null;
        }
        $email = Contact::normalizedEmail($email);
        $differs = fn (?string $mine, ?string $theirs) => $mine !== null && $theirs !== null && $mine !== $theirs;
        $same = fn (Contact $c) => ($email !== null && Contact::normalizedEmail($c->email) === $email) || ($phone !== null && $c->phone === $phone);

        // O banco já filtra pelas palavras do nome, em ordem e com qualquer espaço entre elas (no MySQL, sem diferença de
        // maiúsculas e acentos); o PHP confere o nome inteiro com nameKey.
        $pattern = collect(explode(' ', Str::squish($name)))->map(fn (string $w) => addcslashes($w, '%_\\'))->implode('%');

        return Contact::query()->where('account_id', $accountId)
            ->where('name', 'like', $pattern)
            ->orderBy('id')->limit(50)->get()
            ->filter(fn (Contact $c) => Contact::nameKey($c->name) === $key
                && ! $differs($email, Contact::normalizedEmail($c->email)) && ! $differs($phone, $c->phone))
            ->sortByDesc(fn (Contact $c) => $same($c) ? 1 : 0)
            ->first();
    }

    /** Depois da assinatura: o CPF ou CNPJ digitado vai para o contato ligado que ainda não tem um número válido. */
    public function signed(Recipient $r): void
    {
        try {
            if (! $r->contact_id || ! $r->requiresTaxId() || ! TaxId::valid($r->tax_id)) {
                return;
            }
            $contact = Contact::query()->whereKey($r->contact_id)->where('account_id', $r->envelope?->account_id)->first();
            if (! $contact || TaxId::valid($contact->tax_id)) {
                return;
            }
            $contact->forceFill(['tax_id' => TaxId::normalize($r->tax_id)])->saveQuietly();
            // Ação do sistema (quem assina não entra no app): no log de atividades da conta, com o número oculto.
            ActivityLog::record('updated', $contact, ['tax_id' => TaxId::mask($contact->tax_id)], system: true);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
