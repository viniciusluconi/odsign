<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Envelope;
use App\Models\Setting;
use App\Models\SmsAction;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WhatsappAction;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifier;
use App\Services\Sms\SmsActions;
use App\Services\Sms\SmsService;
use App\Services\WhatsApp\PlainTexts;
use App\Services\WhatsApp\WhatsAppActions;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesSms;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** Textos dos avisos: cabem num SMS, pedem o que cada pessoa faz, cumprimentam pelo nome e usam as palavras de hoje. */
class NoticeTextsTest extends TestCase
{
    use FakesSms, SendsEnvelopes;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    // ---------------------------------------------------------------- tamanho do SMS

    public function test_sms_always_fits_and_keeps_the_link_and_who_sent_it(): void
    {
        $this->smsReady(['signing_invite', 'signing_reminder', 'envelope_completed']);
        config(['app.url' => 'https://app.odsign.com.br']);
        $sms = app(SmsService::class);
        $link = 'https://app.odsign.com.br/s/k3J9xQ2mWvR';
        $long = ['documento' => 'Contrato de prestação de serviços de contabilidade, assessoria fiscal e folha de pagamento de 2026 [1]', 'remetente' => 'Maria Aparecida do Nascimento Albuquerque de Vasconcelos '.str_repeat('Cavalcanti ', 8)];
        foreach (['assinar', 'visualizar', 'confirmar o recebimento'] as $ask) {
            foreach (['Ana', 'Prof. Dr. Maximilianovitch'] as $name) {
                foreach (['signing_invite', 'signing_reminder', 'envelope_completed'] as $action) {
                    [$text, $stored] = $sms->compose($action, $long + ['nome' => SmsService::firstName($name), 'empresa' => 'Escritório', 'acao' => $ask, 'link' => $link]);
                    $this->assertLessThanOrEqual(160, mb_strlen($text), $text);
                    $this->assertStringEndsWith(': '.$link, $text);
                    $this->assertStringContainsString('"Contrato', $text);
                    $this->assertStringContainsString('...', $text);
                    if ($action !== 'envelope_completed') {
                        $this->assertStringContainsString('Maria Aparecida', $text, 'quem enviou continua reconhecível');
                    }
                    $this->assertSame(str_replace('k3J9xQ2mWvR', 'k3J...', $text), $stored, 'o histórico guarda o mesmo texto');
                }
            }
        }
        // O que cabe não muda.
        $this->assertSame('ODSign: Ola, Ana. Joao Silva enviou o documento "Contrato de locacao" para voce assinar: '.$link,
            $sms->compose('signing_invite', ['nome' => 'Ana', 'remetente' => 'João Silva', 'documento' => 'Contrato de locação', 'acao' => 'assinar', 'link' => $link])[0]);
        // Com acentos ligados, o limite segue o que a SMS Mais aceita.
        Setting::put('sms.strip_accents', '0');
        $text = $sms->compose('signing_invite', $long + ['nome' => 'Conceição', 'acao' => 'assinar', 'link' => $link])[0];
        $this->assertLessThanOrEqual(160, mb_strlen($text));
        $this->assertStringContainsString('Olá, Conceição.', $text);
        $this->assertStringEndsWith($link, $text);
    }

    public function test_invite_with_a_long_subject_leaves_by_sms(): void
    {
        $this->smsReady(['signing_invite']);
        $sender = User::factory()->create(['name' => 'Maria Aparecida do Nascimento']);
        $this->sent($sender, [$this->person('Bia', null, '(11) 98765-4321', ['channel' => 'sms'])], ['subject' => 'Contrato de prestação de serviços de contabilidade, assessoria fiscal e folha de pagamento em 2026']);
        $this->assertSame('accepted', SmsMessage::first()->status);
        $this->assertNotSame('', $this->tokenFromText($this->smsTexts()[0]));
    }

    /** Assunto que é nome de arquivo e nome sem espaço: todo texto que os leva pode quebrar, e o e-mail cabe em 390 px. */
    public function test_long_words_wrap_everywhere_in_the_email(): void
    {
        $word = str_repeat('CONTRATO_DE_LOCACAO_', 7);
        $html = (new EnvelopeNotification($word, "{$word} enviou um documento", ["Documento {$word}."], 'Abrir', 'https://exemplo.test/s/abc', lead: $word, fromName: $word,
            fromEmail: "{$word}@teste.test", messages: [['label' => 'Mensagem do remetente', 'text' => $word]], details: [['label' => 'Documento', 'value' => $word]]))->render();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8">'.$html);
        $seen = 0;
        foreach ((new \DOMXPath($dom))->query("//body//text()[contains(., '{$word}')]") as $text) {
            $styles = '';
            for ($node = $text->parentNode; $node instanceof \DOMElement; $node = $node->parentNode) {
                $styles .= $node->getAttribute('style');
            }
            if (str_contains($styles, 'display:none')) {
                continue; // a prévia da caixa de entrada
            }
            $this->assertStringContainsString('overflow-wrap:anywhere', $styles, trim($text->nodeValue));
            $seen++;
        }
        $this->assertSame(8, $seen, 'título, apoio, remetente, e-mail, texto, mensagem, detalhe e rodapé');
    }

    // ---------------------------------------------------------------- o que se pede a cada pessoa

    public function test_each_person_is_asked_for_what_they_do(): void
    {
        $this->whatsappReady();
        $this->smsReady(['signing_invite', 'signing_reminder']);
        $sender = User::factory()->create();
        $roles = ['visualizar' => ['type' => 'viewer'], 'aprovar' => ['sign_as' => ['approve']], 'confirmar o recebimento' => ['sign_as' => ['receipt']], 'assinar' => []];
        foreach ($roles as $verb => $role) {
            $colleague = User::factory()->create(['account_id' => $sender->account_id]);
            $env = $this->sent($sender, [
                $this->person('Ana', null, '(11) 98765-4321', $role),
                $this->person('Bia', null, '(11) 91234-5678', $role + ['channel' => 'sms']),
                $this->person('Caio', $colleague->email, null, $role),
            ]);
            $caio = $env->recipients->firstWhere('name', 'Caio')->setRelation('envelope', $env);
            $this->travel(6)->minutes();
            foreach (['Ana', 'Bia'] as $name) {
                $this->post(route('envelopes.recipients.remind', [$env, $env->recipients->firstWhere('name', $name)]))->assertSessionHasNoErrors();
            }
            app(Notifier::class)->invitation($env, $caio, 'token-de-teste', reminder: true);
            app(Notifier::class)->expiring(tap($env, fn (Envelope $e) => $e->expires_at = now()->addDays(2)), $caio, 'token-de-teste');

            $phone = [...$this->whatsappTexts()->take(-2)->all(), ...array_slice($this->smsTexts(), -2)];
            $mails = $this->mailsTo($colleague->email)->flatMap(fn (EnvelopeNotification $m) => [$m->heading, $m->lead, ...$m->lines, $m->actionText, ...array_column($m->details, 'value')])->all();
            $bell = NotificationCatalog::present(UserNotification::where('user_id', $colleague->id)->latest('id')->first())['title'];
            $this->assertCount(4, $phone);
            foreach ($phone as $text) {
                $this->assertStringContainsString($verb, $text);
            }
            $this->assertStringContainsString("para você {$verb}", $bell);
            $this->assertStringContainsString("para você {$verb}", implode(' ', $mails));
            if ($verb !== 'assinar') {
                $this->assertDoesNotMatchRegularExpression('/\bassin(ar|atura|e)\b/iu', implode(' ', [...$phone, ...$mails, $bell]), $verb);
            }
        }
    }

    /** Texto editado no Superadmin que pede para assinar: quem não assina recebe o texto padrão, com o verbo dele. */
    public function test_edited_text_without_the_verb_is_only_for_who_signs(): void
    {
        $this->whatsappReady();
        $this->smsReady(['signing_invite']);
        WhatsappAction::where('action', 'signing_invite')->update(['options' => ['text' => 'Assine já, {{nome}}: {{link}}']]);
        SmsAction::where('action', 'signing_invite')->update(['body' => 'Assine ja, {{nome}}: {{link}}']);
        app(WhatsAppService::class)->forget();
        app(SmsService::class)->forget();
        foreach (['viewer' => false, 'signer' => true] as $type => $edited) {
            $this->sent(User::factory()->create(), [$this->person('Ana', null, '(11) 98765-4321', ['type' => $type]), $this->person('Bia', null, '(11) 91234-5678', ['type' => $type, 'channel' => 'sms'])]);
            $this->assertSame($edited, str_starts_with($this->whatsappTexts()->last(), 'Assine já, Ana'), $type);
            $this->assertSame($edited, str_starts_with((string) collect($this->smsTexts())->last(), 'Assine ja, Bia'), $type);
        }
        // O aviso de concluído não pede nada: o texto editado vale para todos, como o que leva a variável.
        $this->assertSame('Pronto: '.PlainTexts::link('abc'), PlainTexts::render('envelope_completed', ['acao' => 'visualizar', 'link' => 'abc'], 'Pronto: {{link}}'));
        $this->assertSame('Pronto: abc', app(SmsService::class)->compose('envelope_completed', ['acao' => 'visualizar', 'link' => 'abc'], 'Pronto: {{link}}')[0]);
        $this->assertSame('Ana, falta aprovar: '.PlainTexts::link('abc'), PlainTexts::render('signing_invite', ['nome' => 'Ana', 'acao' => 'aprovar', 'link' => 'abc'], '{{nome}}, falta {{acao}}: {{link}}'));
    }

    public function test_greeting_keeps_the_title_with_the_name(): void
    {
        $names = ['Dr. João Silva' => 'Dr. João', 'Sra. Maria' => 'Sra. Maria', 'Prof. Dr. Caio Lima' => 'Prof. Dr. Caio', 'Ana Paula' => 'Ana', 'J. Silva' => 'J. Silva', 'Dr.' => 'Dr', '  Bia  ' => 'Bia', '' => ''];
        foreach ($names as $name => $first) {
            $this->assertSame($first, SmsService::firstName($name));
            $text = PlainTexts::render('signing_invite', ['nome' => $name, 'documento' => 'Contrato', 'link' => 'abc']);
            $this->assertStringStartsWith($first === '' ? 'Olá. Você' : "Olá, {$first}. Você", $text);
        }
    }

    // ---------------------------------------------------------------- palavras de hoje

    public function test_notices_do_not_use_retired_terms(): void
    {
        $texts = [];
        foreach (PlainTexts::SUPPORTED as $action) {
            $texts["WhatsApp {$action}"] = (string) PlainTexts::default($action);
        }
        foreach (SmsActions::ACTIONS as $action => $def) {
            $texts["SMS {$action}"] = $def['default'].' '.$def['description'];
        }
        foreach (WhatsAppActions::ACTIONS as $action => $def) {
            $texts["ação {$action}"] = $def['description'];
        }
        foreach (NotificationCatalog::CATEGORIES + NotificationCatalog::TYPES as $key => $def) {
            $texts["sino {$key}"] = $def['label'].' '.$def['description'];
        }
        foreach (array_keys(NotificationCatalog::TYPES) as $type) {
            $n = NotificationCatalog::present(new UserNotification(['type' => $type, 'category' => 'action', 'data' => ['status' => 'failed', 'ids' => [], 'error' => 'x']]));
            $texts["aviso {$type}"] = $n['title'].' '.$n['body'];
        }
        $env = $this->sent(User::factory()->create(), [$this->person('Ana', 'ana@teste.test')]);
        $this->signAs($this->tokenFrom($this->mailsTo('ana@teste.test')->last()));
        foreach ($this->mailsTo('ana@teste.test') as $i => $m) {
            $texts["e-mail {$i}"] = implode(' ', [$m->heading, $m->lead, ...$m->lines, $m->note]);
        }
        $this->assertSame('completed', $env->fresh()->status);
        $this->assertCount(2, $this->mailsTo('ana@teste.test'));

        foreach ($texts as $where => $text) {
            $this->assertDoesNotMatchRegularExpression('/certificado de conclus|e o certificado|painel ajuda|dashboard|links? anterior(es)? (deix|substit)|novo link|lixeira|arquivar|\beliminar\b/iu', $text, $where);
        }
    }
}
