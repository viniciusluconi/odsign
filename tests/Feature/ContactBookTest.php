<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Contact;
use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\Recipient;
use App\Models\User;
use Tests\TestCase;

/**
 * Agenda de contatos da conta (14/11/2026): só o nome é obrigatório, com celular e CPF ou CNPJ; em Preparar, o
 * destinatário escolhido nas sugestões (ou de mesmo nome) fica ligado ao contato e, com "Adicionar aos contatos", quem
 * não está entra no envio; o CPF ou CNPJ digitado ao assinar vai para o contato que ainda não tem.
 */
class ContactBookTest extends TestCase
{
    protected function draft(User $sender): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest('id')->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();

        return $env;
    }

    protected function sendFromPrepare(Envelope $env, array $recipients)
    {
        return $this->put(route('envelopes.update', $env), ['subject' => 'Contrato de teste', 'recipients' => $recipients, 'send' => true]);
    }

    protected function signer(array $extra = []): array
    {
        return array_replace(['type' => 'signer', 'name' => 'Maria Teste', 'email' => 'maria@teste.test', 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'link', 'require_tax_id' => true, 'save_contact' => true], $extra);
    }

    protected function contact(User $owner, array $data): Contact
    {
        return Contact::create(['account_id' => $owner->account_id, 'user_id' => $owner->id] + $data);
    }

    public function test_only_the_name_is_required_and_phone_and_tax_id_are_kept_without_punctuation(): void
    {
        $user = User::factory()->role('sender')->create();
        $this->actingAs($user)->post(route('contacts.store'), ['name' => '  Ana   Souza ', 'email' => '', 'phone' => '', 'tax_id' => '', 'company' => ''])->assertSessionHasNoErrors();
        $ana = Contact::firstWhere('name', 'Ana Souza');
        $this->assertNotNull($ana, 'nome sem espaços sobrando');
        $this->assertNull($ana->email);
        $this->assertNull($ana->phone);
        $this->assertNull($ana->tax_id);
        $this->assertNull($ana->company);

        $this->put(route('contacts.update', $ana), ['name' => 'Ana Souza', 'email' => 'Ana@Exemplo.test', 'phone' => '(11) 99234-5678', 'tax_id' => '123.456.789-09', 'company' => 'Exemplo'])->assertSessionHasNoErrors();
        $ana->refresh();
        $this->assertSame(['ana@exemplo.test', '5511992345678', '12345678909'], [$ana->email, $ana->phone, $ana->tax_id]);
        $this->get(route('contacts.index'))->assertInertia(fn ($p) => $p->where('contacts.data.0.tax_id', '123.456.789-09')->where('contacts.data.0.phone', '5511992345678'));

        // CNPJ (também o alfanumérico) vale; número errado, incompleto ou celular inválido, não.
        $this->put(route('contacts.update', $ana), ['name' => 'Ana Souza', 'tax_id' => '12.abc.345/01de-35'])->assertSessionHasNoErrors();
        $this->assertSame('12ABC34501DE35', $ana->fresh()->tax_id);
        $this->put(route('contacts.update', $ana), ['name' => 'Ana Souza', 'tax_id' => '123.456.789-00'])->assertSessionHasErrors(['tax_id' => 'CPF inválido. Confira os números.']);
        $this->put(route('contacts.update', $ana), ['name' => 'Ana Souza', 'tax_id' => '1234'])->assertSessionHasErrors(['tax_id' => 'Informe o CPF com 11 números ou o CNPJ com 14 caracteres.']);
        $this->put(route('contacts.update', $ana), ['name' => 'Ana Souza', 'phone' => '123'])->assertSessionHasErrors('phone');
        $this->put(route('contacts.update', $ana), ['name' => '', 'email' => 'x@x.test'])->assertSessionHasErrors('name');
    }

    public function test_activity_log_keeps_the_tax_id_partly_hidden(): void
    {
        $user = User::factory()->create();
        $c = $this->contact($user, ['name' => 'Bruno']);
        $this->actingAs($user)->put(route('contacts.update', $c), ['name' => 'Bruno', 'tax_id' => '529.982.247-25'])->assertSessionHasNoErrors();

        $log = ActivityLog::where('target_type', 'Contact')->where('target_id', $c->id)->where('action', 'updated')->latest('id')->first();
        $this->assertSame('•••.982.247-••', $log->changes['tax_id']);
        $this->assertStringNotContainsString('52998224725', json_encode($log->changes));
    }

    public function test_search_finds_by_phone_and_tax_id_and_suggestions_bring_contacts_without_email(): void
    {
        $user = User::factory()->create();
        $carla = $this->contact($user, ['name' => 'Carla Dias', 'phone' => '5511987654321', 'tax_id' => '11144477735']);
        $this->contact($user, ['name' => 'Carlos Lima', 'email' => 'carlos@x.test']);
        $this->actingAs($user);

        $names = fn (string $q) => collect($this->get(route('contacts.index', ['q' => $q]))->viewData('page')['props']['contacts']['data'])->pluck('name')->all();
        $this->assertSame(['Carla Dias'], $names('98765'));
        $this->assertSame(['Carla Dias'], $names('(11) 98765-4321'));
        $this->assertSame(['Carla Dias'], $names('111.444'));
        // Os números de um e-mail (ou de um nome) não procuram no celular: "carlos876" não traz a Carla (…876…).
        $this->assertSame([], $names('carlos876'));

        // Destinatário recente com o mesmo e-mail de um contato aparece uma vez (o contato, que liga o destinatário).
        $env = $this->draft($user);
        $env->recipients()->create(['type' => 'signer', 'name' => 'Carlos L.', 'email' => 'carlos@x.test', 'routing_order' => 1]);
        $env->recipients()->create(['type' => 'signer', 'name' => 'Carolina', 'email' => 'carol@x.test', 'routing_order' => 1]);
        $this->getJson(route('contacts.search', ['q' => 'Car']))->assertOk()->assertExactJson([
            ['contact_id' => $carla->id, 'name' => 'Carla Dias', 'email' => null, 'phone' => '5511987654321'],
            ['contact_id' => Contact::firstWhere('name', 'Carlos Lima')->id, 'name' => 'Carlos Lima', 'email' => 'carlos@x.test', 'phone' => null],
            ['contact_id' => null, 'name' => 'Carolina', 'email' => 'carol@x.test', 'phone' => null],
        ]);
    }

    public function test_suggestions_match_the_name_without_accents_in_any_order_and_only_in_the_account(): void
    {
        $user = User::factory()->create();
        $jose = $this->contact($user, ['name' => 'José Antônio da Conceição', 'phone' => '5511981112233']);
        $this->contact($user, ['name' => 'Maria José Lima', 'email' => 'mj@x.test']);
        $this->contact($user, ['name' => 'Ângela Prado', 'email' => 'conceicao@x.test']);
        $this->contact(User::factory()->create(), ['name' => 'José de Outra Conta', 'email' => 'jose@outra.test']);
        $this->actingAs($user);
        $names = fn (string $q) => array_column($this->getJson(route('contacts.search', ['q' => $q]))->assertOk()->json(), 'name');

        // Quem começa com o texto vem antes de quem só tem a palavra no meio; nunca o contato de outra conta.
        $this->assertSame(['José Antônio da Conceição', 'Maria José Lima'], $names('jose'));
        $this->assertSame(['José Antônio da Conceição', 'Maria José Lima'], $names('JOSÉ'));
        // Sem o nome do meio, fora de ordem, com espaço a mais e com acento a mais.
        foreach (['jose conceicao', 'Conceição José', 'josé  antonio', 'Jôse Antonio'] as $q) {
            $this->assertSame(['José Antônio da Conceição'], $names($q), $q);
        }
        $this->assertSame(['Ângela Prado'], $names('ANGELA'));
        // Só letras: vale o nome, não o e-mail de outra pessoa. Com "@", ponto ou números, também o e-mail e o celular.
        $this->assertSame(['José Antônio da Conceição'], $names('conceicao'));
        $this->assertSame(['Ângela Prado'], $names('conceicao@'));
        $this->assertSame(['José Antônio da Conceição'], $names('98111'));
        // Sem contato com o nome, nada aparece; "%", "!" e "_" são texto.
        foreach (['Zuleica', 'jose zuleica', '%', '!', 'j_se', "d'Ávila"] as $q) {
            $this->assertSame([], $names($q), $q);
        }
        // O apóstrofo do teclado acha o tipográfico, e o contrário.
        $this->contact($user, ['name' => 'Caio D’Ávila']);
        $this->assertSame(['Caio D’Ávila'], $names("d'avila"));
        $this->assertSame(['Caio D’Ávila'], $names('D’Ávila'));
        // A lista de Contatos acha do mesmo jeito.
        $this->get(route('contacts.index', ['q' => 'jose conceicao']))->assertInertia(fn ($p) => $p->has('contacts.data', 1)->where('contacts.data.0.id', $jose->id));
    }

    public function test_suggestions_keep_contacts_that_share_an_email_and_recent_people_without_accents(): void
    {
        $user = User::factory()->create();
        $this->contact($user, ['name' => 'João Batista', 'email' => 'familia@x.test']);
        $this->contact($user, ['name' => 'Joana Batista', 'email' => 'familia@x.test']);
        $env = $this->draft($user);
        $env->recipients()->create(['type' => 'signer', 'name' => 'J. Batista', 'email' => 'Familia@x.test', 'routing_order' => 1]);
        $env->recipients()->create(['type' => 'signer', 'name' => 'Batista Araújo', 'email' => 'araujo@x.test', 'routing_order' => 1]);

        $this->assertSame(['Joana Batista', 'João Batista', 'Batista Araújo'], array_column($this->getJson(route('contacts.search', ['q' => 'batista']))->assertOk()->json(), 'name'));
        $this->assertSame(['Batista Araújo'], array_column($this->getJson(route('contacts.search', ['q' => 'araujo']))->assertOk()->json(), 'name'));
    }

    public function test_suggestions_bring_people_who_already_received_envelopes_also_only_by_phone(): void
    {
        $admin = User::factory()->create();
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        $people = function (User $user, array $rows, array $envelope = []): void {
            $env = Envelope::forceCreate(['account_id' => $user->account_id, 'sender_id' => $user->id, 'subject' => 'Enviado pela API', 'status' => 'completed'] + $envelope);
            foreach ($rows as $row) {
                $env->recipients()->create(['type' => 'signer', 'routing_order' => 1] + $row);
            }
        };
        $people($admin, [
            ['name' => 'Célia Ramos', 'phone' => '5511981110001', 'channel' => 'whatsapp'],
            ['name' => 'Celia Ramos', 'email' => 'celia@x.test'],
            ['name' => 'Célia Ramos', 'phone' => '5511981110002', 'channel' => 'whatsapp'],
            ['name' => 'Célio Contato', 'phone' => '5511981110003', 'channel' => 'whatsapp'],
        ]);
        $people($sender, [['name' => 'Celina Prado', 'phone' => '5511981110004', 'channel' => 'whatsapp']]);
        $people($admin, [['name' => 'Celso Teste', 'phone' => '5511981110005']], ['test_link' => true]);
        $people($admin, [['name' => 'Celso Modelo', 'phone' => '5511981110006']], ['is_template' => true]);
        $people(User::factory()->create(), [['name' => 'Celso de Outra Conta', 'phone' => '5511981110007']]);
        $contact = $this->contact($admin, ['name' => 'Celio Contato', 'phone' => '5511981110003']);
        $search = fn (User $user, string $q) => $this->actingAs($user)->getJson(route('contacts.search', ['q' => $q]))->assertOk()->json();

        // O contato vem antes e não se repete; a mesma pessoa junta o e-mail e o celular; outro celular é outra pessoa.
        $this->assertSame([
            ['contact_id' => $contact->id, 'name' => 'Celio Contato', 'email' => null, 'phone' => '5511981110003'],
            ['contact_id' => null, 'name' => 'Celina Prado', 'email' => null, 'phone' => '5511981110004'],
            ['contact_id' => null, 'name' => 'Célia Ramos', 'email' => 'celia@x.test', 'phone' => '5511981110002'],
            ['contact_id' => null, 'name' => 'Célia Ramos', 'email' => null, 'phone' => '5511981110001'],
        ], $search($admin, 'cel'));
        $this->assertSame(['Celina Prado'], array_column($search($admin, '1110004'), 'name'));
        // Quem não é administrador só vê as pessoas dos próprios envios (e os contatos, que são da conta).
        $this->assertSame(['Celio Contato', 'Celina Prado'], array_column($search($sender, 'cel'), 'name'));
        $this->assertSame([], $search($admin, 'celso'));

        // Contato de mesmo nome sem o celular do envio: os dois aparecem, para o número não se perder.
        $contact->update(['email' => 'celio@x.test', 'phone' => null]);
        $this->assertSame([null, '5511981110003'], array_column($search($admin, 'celio'), 'phone'));
    }

    public function test_sending_with_add_to_contacts_creates_the_contact_and_links_the_recipient(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [
            $this->signer(['phone' => '(21) 99876-5432']),
            $this->signer(['name' => 'Sem Agenda', 'email' => 'sem@teste.test', 'save_contact' => false]),
            // A própria pessoa que envia ("Sou o único signatário" ou não) nunca entra sozinha nos contatos.
            $this->signer(['name' => $sender->name, 'email' => strtoupper($sender->email)]),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(1, Contact::count());
        $maria = Contact::first();
        $this->assertSame(['Maria Teste', 'maria@teste.test', '5521998765432', $sender->id], [$maria->name, $maria->email, $maria->phone, $maria->user_id]);
        $this->assertSame([$maria->id, null, null], $env->recipients()->orderBy('id')->pluck('contact_id')->all());
        $this->assertSame('sent', $env->fresh()->status, 'o envio segue normal');
    }

    public function test_sending_uses_the_existing_contact_with_the_same_name_without_duplicating_and_fills_what_is_missing(): void
    {
        $sender = User::factory()->create();
        $colleague = User::factory()->create(['account_id' => $sender->account_id]);
        // Cadastrado por outra pessoa da conta, só com o nome e o CPF: é a mesma Maria (nome igual, sem e-mail diferente).
        $maria = $this->contact($colleague, ['name' => 'maria  teste', 'tax_id' => '52998224725']);
        // Mesmo nome com outro e-mail é outra pessoa: não é usado.
        $other = $this->contact($colleague, ['name' => 'Bruno Alves', 'email' => 'bruno@antigo.test']);
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [
            $this->signer(['save_contact' => false, 'phone' => '11992345678']),
            $this->signer(['name' => 'Bruno Alves', 'email' => 'bruno@novo.test']),
        ])->assertSessionHasNoErrors();

        $this->assertSame(3, Contact::count(), 'Maria não duplica; o novo Bruno entra');
        $maria->refresh();
        $this->assertSame(['maria  teste', 'maria@teste.test', '5511992345678', '52998224725'], [$maria->name, $maria->email, $maria->phone, $maria->tax_id], 'só completa o que faltava');
        $newBruno = Contact::where('email', 'bruno@novo.test')->first();
        $this->assertSame([$maria->id, $newBruno->id], $env->recipients()->orderBy('id')->pluck('contact_id')->all());
        $this->assertSame('bruno@antigo.test', $other->fresh()->email);
    }

    public function test_the_same_name_without_accents_or_in_capitals_is_the_same_contact(): void
    {
        $sender = User::factory()->create();
        $jose = $this->contact($sender, ['name' => 'José Conceição']);
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['name' => 'JOSE  conceicao', 'email' => 'jose@teste.test'])])->assertSessionHasNoErrors();

        $this->assertSame(1, Contact::count(), 'sem duplicar por causa dos acentos (o banco não os ignora)');
        $this->assertSame([$jose->id, 'jose@teste.test'], [$env->recipients()->sole()->contact_id, $jose->fresh()->email]);
    }

    public function test_chosen_contact_is_linked_and_a_contact_of_another_account_is_ignored(): void
    {
        $sender = User::factory()->create();
        $outsider = User::factory()->create();
        $chosen = $this->contact($sender, ['name' => 'Maria Teste', 'email' => 'maria@empresa.test']);
        $foreign = $this->contact($outsider, ['name' => 'Joana', 'email' => 'joana@teste.test']);
        $carlos = $this->contact($sender, ['name' => 'Carlos Prado', 'phone' => '5511992345678']);
        $env = $this->draft($sender);
        $this->put(route('envelopes.update', $env), ['subject' => 'Contrato', 'recipients' => [
            $this->signer(['contact_id' => $chosen->id, 'save_contact' => false]),
            $this->signer(['name' => 'Joana', 'email' => 'joana@teste.test', 'contact_id' => $foreign->id, 'save_contact' => false]),
            // Digitado sem escolher a sugestão: o mesmo nome de um contato sem e-mail.
            $this->signer(['name' => 'carlos  prado', 'email' => 'carlos@teste.test']),
        ], 'close' => true])->assertSessionHasNoErrors();
        $this->assertSame([$chosen->id, null, null], $env->recipients()->orderBy('id')->pluck('contact_id')->all(), 'o rascunho já guarda a escolha');

        // Preparar mostra a ligação (com o nome do destinatário e o e-mail e o celular do contato), também a do contato
        // de mesmo nome que o envio usaria, e a opção gravada.
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p
            ->where('envelope.recipients.0.contact_id', $chosen->id)->where('envelope.recipients.0.contact_name', 'Maria Teste')
            ->where('envelope.recipients.0.contact_email', 'maria@empresa.test')->where('envelope.recipients.0.save_contact', false)
            ->where('envelope.recipients.1.contact_id', null)
            ->where('envelope.recipients.2.contact_id', $carlos->id)->where('envelope.recipients.2.contact_name', 'carlos  prado')
            ->where('envelope.recipients.2.contact_email', null)->where('envelope.recipients.2.contact_phone', '5511992345678')->where('envelope.recipients.2.save_contact', true));

        $first = $env->recipients()->orderBy('id')->first()->id;
        $this->sendFromPrepare($env, [
            // O contato escolhido, com o e-mail dele: fica ligado.
            $this->signer(['id' => $first, 'email' => 'maria@empresa.test', 'contact_id' => $chosen->id, 'save_contact' => false]),
            // A mesma ligação com outro e-mail (o que Preparar nunca manda): é outra pessoa, a ligação cai.
            $this->signer(['email' => 'outra.maria@teste.test', 'contact_id' => $chosen->id, 'save_contact' => false]),
        ])->assertSessionHasNoErrors();
        $this->assertSame('maria@empresa.test', $chosen->fresh()->email, 'o e-mail do contato não é trocado pelo do envelope');
        $this->assertSame([$chosen->id, null], $env->recipients()->orderBy('id')->pluck('contact_id')->all());
        $this->assertSame(2, Contact::where('account_id', $sender->account_id)->count(), 'nada novo: Maria já estava');
        $this->assertSame('joana@teste.test', $foreign->fresh()->email);
    }

    public function test_a_link_copied_from_a_template_never_moves_another_persons_data_into_the_contact(): void
    {
        $sender = User::factory()->create();
        $maria = $this->contact($sender, ['name' => 'Maria Teste', 'email' => 'maria@teste.test']);
        $env = $this->draft($sender);
        // Ligação que ficou no destinatário (vinda de um modelo ou de uma cópia), agora com outra pessoa.
        $this->put(route('envelopes.update', $env), ['subject' => 'Contrato', 'recipients' => [
            $this->signer(['name' => 'João Prado', 'email' => 'joao@teste.test', 'contact_id' => $maria->id, 'save_contact' => false]),
        ], 'close' => true])->assertSessionHasNoErrors();
        $this->assertSame($maria->id, $env->recipients()->sole()->contact_id);
        $this->put(route('envelopes.update', $env), ['subject' => 'Contrato', 'send' => true])->assertSessionHasNoErrors();

        $r = $env->recipients()->sole();
        $this->assertNull($r->contact_id, 'a ligação com a Maria cai no envio');
        $this->assertSame(['Maria Teste', 'maria@teste.test', null], [$maria->fresh()->name, $maria->fresh()->email, $maria->fresh()->phone]);

        // Mesmo que a ligação ficasse (envio sem a agenda), o CPF de quem assina não vai para o contato de outra pessoa.
        $r->forceFill(['contact_id' => $maria->id])->saveQuietly();
        $t = $r->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $t));
        $this->postJson(route('signing.tax-id', $t), ['tax_id' => '123.456.789-09'])->assertOk();
        $this->post(route('signing.finish', $t))->assertSessionHasNoErrors();
        $this->assertNull($maria->fresh()->tax_id);
    }

    public function test_without_the_contacts_feature_nothing_is_saved(): void
    {
        $sender = User::factory()->create();
        FeatureOverride::create(['feature_key' => 'contacts', 'scope' => 'account', 'scope_id' => $sender->account_id, 'enabled' => false]);
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer()])->assertSessionHasNoErrors();
        $this->assertSame(0, Contact::count());
    }

    public function test_cpf_typed_when_signing_fills_the_contact_that_has_none_and_never_replaces_it(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer()])->assertSessionHasNoErrors();
        $contact = Contact::firstOrFail();
        $t = $env->recipients()->first()->issueToken();
        auth()->logout();

        $this->post(route('signing.consent', $t));
        $this->postJson(route('signing.tax-id', $t), ['tax_id' => '123.456.789-09'])->assertOk();
        $this->assertNull($contact->fresh()->tax_id, 'só depois de assinar');
        $this->post(route('signing.finish', $t))->assertSessionHasNoErrors();
        $this->assertSame('12345678909', $contact->fresh()->tax_id);
        $log = ActivityLog::where('target_type', 'Contact')->where('target_id', $contact->id)->where('action', 'updated')->latest('id')->first();
        $this->assertNull($log->user_id, 'ação do sistema');
        $this->assertSame(['tax_id' => '•••.456.789-••'], $log->changes);

        // Outro envelope para a mesma pessoa, que digita outro número: o do contato fica.
        $env2 = $this->draft($sender);
        $this->sendFromPrepare($env2, [$this->signer(['contact_id' => $contact->id])])->assertSessionHasNoErrors();
        $t2 = $env2->recipients()->first()->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $t2));
        $this->postJson(route('signing.tax-id', $t2), ['tax_id' => '529.982.247-25'])->assertOk();
        $this->post(route('signing.finish', $t2))->assertSessionHasNoErrors();
        $this->assertSame('12345678909', $contact->fresh()->tax_id);
        $this->assertSame('52998224725', $env2->recipients()->first()->tax_id, 'na trilha vale o que a pessoa digitou');
    }

    /** De onde veio o CPF: da própria pessoa, ao assinar, ou de alguém da conta, também nos contatos de antes. */
    public function test_contact_knows_when_the_tax_id_came_from_a_signature(): void
    {
        $user = User::factory()->create();
        [$signed, $changed, $typed] = [$this->contact($user, ['name' => 'Ana', 'tax_id' => '52998224725']), $this->contact($user, ['name' => 'Bia', 'tax_id' => '52998224725']), $this->contact($user, ['name' => 'Caio', 'tax_id' => '11144477735'])];
        ActivityLog::record('updated', $signed, ['tax_id' => '•••'], system: true);
        ActivityLog::record('updated', $changed, ['tax_id' => '•••'], system: true);
        $env = $this->draft($user);
        foreach ([$signed, $changed] as $contact) {
            $env->recipients()->create(['type' => 'signer', 'name' => $contact->name, 'routing_order' => 1, 'contact_id' => $contact->id])->forceFill(['tax_id' => '52998224725', 'status' => 'signed', 'signed_at' => now()])->save();
        }
        // Digitado por quem depois foi excluído da conta: o registro fica sem autor, como os do sistema.
        ActivityLog::record('updated', $typed, ['tax_id' => '•••'], system: true);
        $this->actingAs($user)->put(route('contacts.update', $changed), ['name' => 'Bia', 'tax_id' => '111.444.777-35'])->assertSessionHasNoErrors();
        $this->put(route('contacts.update', $signed), ['name' => 'Ana', 'company' => 'Exemplo', 'tax_id' => '529.982.247-25'])->assertSessionHasNoErrors();
        $migration = require database_path('migrations/2026_12_23_300002_mark_contact_tax_id_from_signature.php');
        $migration->down();
        $migration->up();
        $this->assertSame([true, false, false], array_map(fn (Contact $c) => $c->fresh()->tax_id_from_signature, [$signed, $changed, $typed]));

        $this->put(route('contacts.update', $signed), ['name' => 'Ana', 'tax_id' => '111.444.777-35'])->assertSessionHasNoErrors();
        $this->assertFalse($signed->fresh()->tax_id_from_signature, 'trocado por alguém da conta');
        $changes = ActivityLog::where('target_type', 'Contact')->latest('id')->first()->changes;
        $this->assertSame('•••.444.777-••', $changes['tax_id']);
        $this->assertArrayNotHasKey('tax_id_from_signature', $changes, 'só a mudança que a pessoa fez');
    }

    public function test_copy_keeps_the_contact_link(): void
    {
        $sender = User::factory()->create();
        $contact = $this->contact($sender, ['name' => 'Maria Teste', 'email' => 'maria@teste.test']);
        $env = $this->draft($sender);
        $this->put(route('envelopes.update', $env), ['subject' => 'Contrato', 'recipients' => [$this->signer(['contact_id' => $contact->id, 'save_contact' => false])], 'close' => true])->assertSessionHasNoErrors();

        $this->post(route('envelopes.duplicate', $env))->assertRedirect();
        $copy = Envelope::latest('id')->first();
        $this->assertNotSame($env->id, $copy->id);
        $r = $copy->recipients()->first();
        $this->assertInstanceOf(Recipient::class, $r);
        $this->assertSame([$contact->id, false], [$r->contact_id, $r->save_contact]);
    }
}
