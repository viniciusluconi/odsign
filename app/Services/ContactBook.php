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
        // O contato escolhido só vale se ainda é a mesma pessoa (a regra do match): a ligação que veio de um modelo ou de
        // uma cópia, com outro nome no destinatário (envio em massa), não pode levar o e-mail, o celular nem o CPF de
        // outra pessoa para o contato.
        $contact = $r->contact_id ? Contact::query()->where('account_id', $envelope->account_id)->find($r->contact_id) : null;
        if ($contact && ! $this->samePerson($contact, $name, $email, $phone)) {
            $contact = null;
        }
        $contact ??= $this->match($envelope->account_id, $name, $email, $phone);
        if (! $contact) {
            if ($r->contact_id) {
                $r->forceFill(['contact_id' => null])->saveQuietly();
            }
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
        $same = fn (Contact $c) => ($email !== null && Contact::normalizedEmail($c->email) === $email) || ($phone !== null && $c->phone === $phone);

        // O banco já filtra pelas palavras do nome, em ordem e com qualquer espaço entre elas, sem diferença de maiúsculas;
        // as letras que podem ter acento (e o ç, o ñ e o apóstrofo, que o celular troca por ’) viram "_" (um caractere
        // qualquer), porque o PostgreSQL e o SQLite não ignoram acentos no like. O PHP confere o nome inteiro com nameKey.
        $pattern = collect(explode(' ', Str::squish(Str::ascii($name))))
            ->map(fn (string $w) => (string) preg_replace('/[aeiouycn\']/i', '_', addcslashes($w, '%_\\')))->implode('%');

        return Contact::query()->where('account_id', $accountId)
            ->whereLike('name', $pattern)
            ->orderBy('id')->limit(50)->get()
            ->filter(fn (Contact $c) => $this->samePerson($c, $name, $email, $phone))
            ->sortByDesc(fn (Contact $c) => $same($c) ? 1 : 0)
            ->first();
    }

    /**
     * Contato da conta com o CPF ou CNPJ (Preencher com IA: a IA acha o CPF no documento, a agenda completa e-mail e
     * celular). Só com o número válido e um contato só com ele; com mais de um, nenhum (não dá para saber qual).
     */
    public function byTaxId(int $accountId, ?string $taxId): ?Contact
    {
        if (! TaxId::valid($taxId)) {
            return null;
        }
        $found = Contact::query()->where('account_id', $accountId)->where('tax_id', TaxId::normalize($taxId))->limit(2)->get();

        return $found->count() === 1 ? $found->first() : null;
    }

    /**
     * O contato é a pessoa do destinatário: o mesmo nome (nameKey) e nenhum e-mail ou celular diferente do dele (o que
     * falta de um lado não conta). A mesma regra do "linked" de Preparar. O celular chega como os dois guardam (dígitos
     * com o DDI): normalizar de novo perderia os números de outros países.
     */
    public function samePerson(Contact $c, ?string $name, ?string $email, ?string $phone): bool
    {
        $differs = fn (?string $mine, ?string $theirs) => $mine !== null && $theirs !== null && $mine !== $theirs;
        $key = Contact::nameKey($name);

        return $key !== '' && Contact::nameKey($c->name) === $key
            && ! $differs(Contact::normalizedEmail($email), Contact::normalizedEmail($c->email))
            && ! $differs($phone ?: null, $c->phone ?: null);
    }

    /** Depois da assinatura: o CPF ou CNPJ digitado vai para o contato ligado que ainda não tem um número válido. */
    public function signed(Recipient $r): void
    {
        try {
            if (! $r->contact_id || ! $r->requiresTaxId() || ! TaxId::valid($r->tax_id)) {
                return;
            }
            $contact = Contact::query()->whereKey($r->contact_id)->where('account_id', $r->envelope?->account_id)->first();
            // Só no contato que ainda é a pessoa que assinou (nunca o CPF de alguém num contato de mesmo vínculo e outro nome).
            if (! $contact || TaxId::valid($contact->tax_id) || ! $this->samePerson($contact, $r->name, $r->email, $r->phone)) {
                return;
            }
            $contact->forceFill(['tax_id' => TaxId::normalize($r->tax_id), 'tax_id_from_signature' => true])->saveQuietly();
            // Ação do sistema (quem assina não entra no app): no log de atividades da conta, com o número oculto.
            ActivityLog::record('updated', $contact, ['tax_id' => TaxId::mask($contact->tax_id)], system: true);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
