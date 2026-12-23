<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AuditEvent;
use App\Models\Document;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Services\Pdf\PdfFont;
use App\Services\Pdf\PdfService;
use App\Services\Storage\DocumentStorage;
use App\Support\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ComparesPdfPages;
use Tests\TestCase;

/**
 * A trilha e o comprovante com muita gente, muitos eventos e textos nos extremos (22/12/2026): todos aparecem com o nome inteiro,
 * nada sai da página e nenhum título fica sozinho no pé. TRAIL_LAYOUT_OUT=<pasta> grava os PDFs para conferir com os olhos.
 */
class TrailLayoutTest extends TestCase
{
    use ComparesPdfPages;

    /** Endereço da rede móvel, o mais comprido que aparece na coluna do IP. */
    protected const IPV6 = '2804:14c:5bb4:8d2f:a1b2:c3d4:e5f6:7890';

    /** Bordas do conteúdo na folha A4, em pontos (margens de 72 px), com um ponto de folga do arredondamento. */
    protected const LEFT = 53;

    protected const RIGHT = 543;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireGhostscript();
    }

    /**
     * Envelope concluído montado direto no banco: cada pessoa recebe o convite, abre, aceita o termo e assina.
     *
     * @param  list<array<string, mixed>>  $people
     * @param  list<string>  $documents
     * @param  int  $events  total de registros (o que faltar entra como código reenviado)
     */
    protected function envelope(array $people, array $documents = ['Contrato de prestação de serviços.pdf'], int $events = 0, array $extra = [], array $sender = [], string $account = 'Horizonte Engenharia Ltda.'): Envelope
    {
        $user = User::factory()->create(['account_id' => Account::factory()->create(['name' => $account])->id, 'timezone' => 'America/Sao_Paulo', ...$sender]);
        $env = Envelope::withoutGlobalScopes()->forceCreate([...['account_id' => $user->account_id, 'sender_id' => $user->id, 'subject' => 'Contrato', 'status' => 'sent', 'original_sha256' => hash('sha256', 'original')], ...$extra]);
        foreach ($documents as $i => $name) {
            Document::create(['envelope_id' => $env->id, 'order' => $i + 1, 'name' => $name, 'original_path' => 'x', 'pdf_path' => 'x', 'mime' => 'application/pdf', 'size' => 1, 'pages' => 2, 'sha256' => hash('sha256', $name)]);
        }
        $rows = [];
        $log = function (string $action, string $text, ?Recipient $r = null, ?string $ip = null) use (&$rows, $env, $user) {
            $rows[] = ['envelope_id' => $env->id, 'recipient_id' => $r?->id, 'user_id' => $ip ? null : $user->id, 'action' => $action, 'description' => $text, 'actor_name' => $ip ? $r?->name : $user->name, 'actor_email' => $user->email,
                'source' => 'web', 'ip' => $ip ?? '203.0.113.10', 'envelope_status' => 'sent', 'created_at' => now()->addSeconds(count($rows))->format('Y-m-d H:i:s')];
        };
        $log('created', "O envelope foi criado por {$user->name}");
        $log('sent', 'O envelope foi enviado');
        $image = app(DocumentStorage::class)->put('assinatura.png', $this->signature());
        $all = [];
        foreach ($people as $i => $p) {
            $all[] = $r = Recipient::create($p + ['envelope_id' => $env->id, 'type' => 'signer', 'email' => "pessoa{$i}@example.com", 'channel' => 'email', 'auth_method' => 'signature', 'routing_order' => 1, 'status' => 'signed',
                'signed_at' => now()->addMinutes($i), 'signed_ip' => self::IPV6, 'signature_hash' => 'ABCDEF123456', 'signature_type' => 'draw', 'signature_path' => $image,
                'signed_user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36']);
            $log('sent', "Convite enviado a {$r->name} [{$r->contactLabel()}]", $r);
            $log('opened', "{$r->name} abriu o envelope [documentos: ".implode(', ', $documents).']', $r, self::IPV6);
            $log('consented', "{$r->name} aceitou o termo de uso de assinatura eletrônica", $r, self::IPV6);
            $log('signed', "{$r->name} {$r->signedSentence()} (assinatura na tela)", $r, self::IPV6);
        }
        while (count($rows) < $events) {
            $r = $all[count($rows) % count($all)];
            $log('email_code_sent', "Código de assinatura enviado por e-mail a {$r->name} [".Recipient::maskEmail($r->email).']', $r, self::IPV6);
        }
        foreach (array_chunk($rows, 60) as $chunk) {
            AuditEvent::insert($chunk);
        }

        return $env->fresh();
    }

    protected function signature(): string
    {
        $image = imagecreatetruecolor(300, 90);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imageline($image, 10, 80, 290, 10, imagecolorallocate($image, 14, 19, 47));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /** @return array{0: string, 1: list<array{page: int, left: int, right: int, y: int, text: string}>} texto sem espaços e as letras */
    protected function render(Envelope $env, bool $certificate = false): array
    {
        if ($certificate) {
            $env->forceFill(['status' => 'completed', 'completed_at' => now(), 'final_sha256' => hash('sha256', 'final')])->save();
        }
        $pdf = $certificate ? app(PdfService::class)->certificate($env->fresh()) : app(PdfService::class)->trail($env->fresh(), now());
        if ($out = getenv('TRAIL_LAYOUT_OUT')) {
            file_put_contents("{$out}/".preg_replace('/\W+/u', '-', $this->nameWithDataSet()).($certificate ? '-comprovante' : '').'.pdf', $pdf);
        }
        $letters = array_values(array_filter($this->letters($pdf), fn ($l) => trim($l['text'], " \u{A0}") !== ''));
        $outside = array_filter($letters, fn ($l) => $l['left'] < self::LEFT || $l['right'] > self::RIGHT || $l['y'] < 20 || $l['y'] > 830);
        $this->assertSame([], array_slice(array_values($outside), 0, 5), 'letras fora da página');

        return [implode('', array_column($letters, 'text')), $letters];
    }

    protected static function packed(string $text): string
    {
        return (string) preg_replace('/\s+/u', '', $text);
    }

    // ---------------------------------------------------------------- quem participou

    #[DataProvider('sizes')]
    public function test_everyone_appears_with_the_whole_name_and_nothing_leaves_the_page(int $people, int $events): void
    {
        $names = ['X', str_repeat('Associacaodosmoradoreseamigosdobairro', 4).'da', "Maria D'Ávila e Conceição", 'João Pedro de Albuquerque Neto'];
        $list = array_map(fn (int $i) => ['name' => mb_strlen($names[$i % 4]) === 150 ? substr_replace($names[1], str_pad((string) $i, 3, '0', STR_PAD_LEFT), 0, 3) : $names[$i % 4]], range(0, $people - 1));
        $this->assertSame([1, 150], [mb_strlen($list[0]['name']), mb_strlen($list[1]['name'] ?? $names[1])]);
        $env = $this->envelope($list, events: $events);
        foreach ($people > 10 ? [false] : [false, true] as $certificate) {
            [$text, $letters] = $this->render($env, $certificate);
            foreach ($list as $i => $p) {
                $this->assertStringContainsString(self::packed("{$p['name']} · pessoa{$i}@example.com"), $text, "participante {$i}");
            }
            // O IP inteiro no bloco de cada pessoa e em cada linha do histórico que é dela (na trilha, o aceite vai na linha da assinatura).
            $own = $env->auditEvents()->whereNotIn('action', ['created', 'sent', ...($certificate ? [] : ['consented'])])->count();
            $this->assertSame($people + $own, substr_count($text, self::IPV6));
            $pages = max(array_column($letters, 'page'));
            foreach (range(1, $pages) as $page) {
                $this->assertStringContainsString("Página{$page}de{$pages}", $text);
            }
        }
    }

    /** @return array<string, array{0: int, 1: int}> */
    public static function sizes(): array
    {
        return ['1 pessoa' => [1, 0], '10 pessoas' => [10, 0], '32 pessoas e 320 eventos' => [32, 320], '50 pessoas e 1.000 eventos' => [50, 1000]];
    }

    public function test_each_signature_says_the_role(): void
    {
        [$text] = $this->render($this->envelope([
            ['name' => 'Ana', 'sign_as' => ['lessor']],
            ['name' => 'Bruno', 'sign_as' => ['party', 'surety']],
            ['name' => 'Carla', 'sign_as' => ['witness'], 'tax_id' => '52998224725'],
            ['name' => 'Davi', 'sign_as' => ['other'], 'sign_as_label' => 'Síndico do condomínio'],
            ['name' => 'Elis', 'sign_as' => ['approve']],
            ['name' => 'Fábio'],
        ]));
        $block = mb_substr($text, mb_strpos($text, 'Assinaturas6de6'), mb_strpos($text, 'Histórico') - mb_strpos($text, 'Assinaturas6de6'));
        foreach (['AssinoucomoLocadorem', 'AssinoucomoParteefiadorem', 'AssinoucomoTestemunhaem', 'AssinoucomoSíndicodocondomínioem', 'Aprovouodocumento'] as $role) {
            $this->assertSame(1, substr_count($block, $role), $role);
        }
        $this->assertSame(4, substr_count($block, 'Assinoucomo'), 'sem papel, nada a mais');
        $this->assertSame(2, substr_count($block, 'Assinouem'), 'sem papel ou com ação, só a data');
    }

    // ---------------------------------------------------------------- textos compridos

    /** Palavra comprida quebra: nem o título, nem o IP, nem o QR Code saem do lugar. */
    public function test_long_words_break_inside_the_page(): void
    {
        $word = fn (int $size) => mb_substr(str_repeat('Contrato_de_prestacao_de_servicos_', 8), 0, $size);
        $name = $word(200).'.pdf';
        $env = $this->envelope([
            ['name' => $word(150), 'role_name' => $word(100), 'email' => mb_substr($word(200), 0, 64).'@'.str_repeat('subdominiocorporativo', 5).'.com.br', 'sign_as' => ['other'], 'sign_as_label' => $word(60)],
            ['name' => 'Maria da Silva'],
        ], [$name], extra: ['subject' => 'Assunto_'.$word(92)], sender: ['name' => $word(120)], account: $word(150));
        [$text, $letters] = $this->render($env);
        $this->assertStringContainsString("{$name}Concluído", $text, 'o título inteiro');
        $this->assertSame(2 + 4, substr_count($text, self::IPV6));
        $this->render($env, certificate: true);
    }

    /** Nome que quebra de linha no histórico não gruda na palavra seguinte. */
    public function test_a_name_that_wraps_keeps_the_space_after_it(): void
    {
        $env = $this->envelope([['name' => 'Maria Aparecida de Oliveira Santos Albuquerque de Mendonça e Vasconcelos Figueiredo da Conceição'], ['name' => str_repeat('Associacaobeneficente', 7)]]);
        $words = $this->words(app(PdfService::class)->trail($env, now()));
        foreach (['Conceição', 'beneficente'] as $end) {
            foreach (['abriu o', 'assinou o'] as $next) {
                $this->assertStringContainsString("{$end} {$next}", $words);
            }
        }
    }

    /** Dez documentos de nome comprido: o título é o assunto, e a lista vem em letra pequena, uma vez só. */
    public function test_many_long_documents_are_a_list_and_not_the_title(): void
    {
        $documents = array_map(fn (int $i) => "Anexo {$i} - Laudo de vistoria do imóvel com fotos e memorial descritivo das benfeitorias realizadas em 2026.pdf", range(1, 10));
        [$text, $letters] = $this->render($this->envelope([['name' => 'Ana'], ['name' => 'Bruno']], $documents, extra: ['subject' => 'Locação do galpão']));
        $this->assertStringStartsWith('LocaçãodogalpãoConcluído', mb_substr($text, mb_strpos($text, 'Locaçãodogalpão')));
        foreach ($documents as $i => $name) {
            $this->assertSame(1, substr_count($text, self::packed($name)), "documento {$i}");
        }
        $this->assertSame(2, substr_count($text, 'abriuoenvelope[10documentos]'));
        $heading = mb_strpos($text, 'Assinaturas2de2');
        $this->assertSame(1, $letters[$heading]['page']);
        $this->assertLessThan(842 / 2, $letters[$heading]['y'], 'as assinaturas começam na metade de cima da primeira página');

        // Poucos documentos: os nomes continuam no título e no histórico.
        [$text] = $this->render($this->envelope([['name' => 'Ana']], ['Contrato.pdf', 'Anexo I.pdf']));
        $this->assertStringContainsString('Contrato.pdf,AnexoI.pdfConcluído', $text);
        $this->assertStringContainsString('abriuoenvelope[documentos:Contrato.pdf,AnexoI.pdf]', $text);
    }

    public function test_no_title_is_alone_at_the_foot_of_the_page(): void
    {
        $titles = ['Assinaturas', 'Histórico', 'Provasdeintegridade', 'Validadejurídica', 'Anexosdeautenticação', 'Imagensregistradasnaautenticação'];
        foreach (range(8, 17) as $events) {
            $env = $this->envelope([['name' => 'Pessoa Fictícia 1'], ['name' => 'Pessoa Fictícia 2']], events: $events);
            foreach ([false, true] as $certificate) {
                [, $letters] = $this->render($env, $certificate);
                $pages = collect($letters)->filter(fn ($l) => $l['y'] < 780)->groupBy('page');
                foreach ($pages->slice(0, -1) as $page => $all) {
                    $last = $all->where('y', $all->max('y'))->sortBy('left')->pluck('text')->implode('');
                    $this->assertSame([], array_values(array_filter($titles, fn ($title) => str_starts_with($last, $title))), "{$events} eventos, página {$page}".($certificate ? ' do comprovante' : ''));
                }
            }
        }
    }

    // ---------------------------------------------------------------- acentos

    /** O que foi gravado com o acento separado da letra (texto vindo do Mac) sai certo: a Arial não desenha o acento sozinho. */
    /** Emoji e letra que a Arial não tem saíam como um quadradinho (23/12/2026): ficam de fora só no PDF. */
    public function test_what_the_font_cannot_draw_never_becomes_a_box(): void
    {
        $env = $this->envelope([['name' => 'Ana 👩‍💻 Souza ❤️'], ['name' => '東京'], ['name' => '山田', 'email' => null, 'phone' => '5511977776666'], ['name' => 'Łukasz Çelik']], extra: ['subject' => 'Contrato 🚀 da sede']);
        foreach ([false, true] as $certificate) {
            [$text] = $this->render($env, $certificate);
            $this->assertDoesNotMatchRegularExpression('/[^\x{0}-\x{24F}\x{2000}-\x{22FF}]/u', $text);
            foreach (['Ana Souza · pessoa0@example.com', 'Ana Souza assinou o envelope', 'Łukasz Çelik · pessoa3@example.com'] as $expected) {
                $this->assertStringContainsString(self::packed($expected), $text);
            }
            // Nenhuma letra do nome serve: a pessoa aparece pelo e-mail ou pelo celular.
            $this->assertStringContainsString(self::packed('pessoa1@example.com assinou o envelope'), $text);
            $this->assertStringContainsString(self::packed(Phone::mask('5511977776666').' assinou o envelope'), $text);
        }
        $this->assertSame('Ana 👩‍💻 Souza ❤️', $env->recipients()->orderBy('id')->first()->name, 'o nome guardado não muda');
        $this->assertSame(['Ana', '—', '—', 'Łukasz'], $env->recipients()->orderBy('id')->get()->map->initialsText()->all());

        // Preparar avisa pelo mesmo conjunto de letras.
        preg_match_all('/\\\\u\{([0-9a-f]+)\}(?:-\\\\u\{([0-9a-f]+)\})?/', PdfFont::pattern(), $runs, PREG_SET_ORDER);
        $drawn = fn (string $char) => collect($runs)->contains(fn (array $run) => mb_ord($char) >= hexdec($run[1]) && mb_ord($char) <= hexdec($run[2] ?? $run[1]));
        $this->assertSame([true, true, true, false, false], array_map($drawn, ['A', 'ç', 'Ł', '東', '🚀']));
        $this->actingAs($env->sender);
        $env->forceFill(['status' => 'created'])->save();
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('pdfLetters', PdfFont::pattern()));
    }

    public function test_accents_stored_apart_are_printed_as_one_letter(): void
    {
        $apart = fn (string $text) => (string) \Normalizer::normalize($text, \Normalizer::FORM_D);
        [$text] = $this->render($this->envelope([['name' => $apart('Mônica Conceição')]], [$apart('Avaliação.pdf')]));
        $this->assertStringContainsString('MônicaConceição·pessoa0@example.com', $text);
        $this->assertStringContainsString('Avaliação.pdfConcluído', $text);
        $this->assertSame(0, preg_match('/\p{M}/u', $text));
    }
}
