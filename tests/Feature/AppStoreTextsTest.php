<?php

namespace Tests\Feature;

use App\Support\MobileApp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** O que os apps e as páginas deles nas lojas dizem (docs/estrategia-app-ios.md). */
class AppStoreTextsTest extends TestCase
{
    /** O app do iPhone não fala em plano, preço ou compra (regra 3.1.3 da App Store, 23/12/2026). */
    public function test_the_iphone_app_never_mentions_a_plan_a_price_or_a_purchase(): void
    {
        $found = [];
        foreach (['ODSign', 'ODSignCore/Sources'] as $folder) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2)."/ios/{$folder}")) as $file) {
                if ($file->getExtension() !== 'swift') {
                    continue;
                }
                foreach (file($file->getPathname()) as $number => $line) {
                    // As expressões que tiram o plano das mensagens do servidor (PlainText.withoutPlan) são #"…"#.
                    $line = preg_replace('/#".*?"#/u', '', $line);
                    if (! preg_match('~^\s*//~', $line) && preg_match('/"[^"]*\b(planos?|preços?|cobrança|comprar|contratar|R\$)(?!\w)[^"]*"/iu', $line)) {
                        $found[] = $file->getFilename().':'.($number + 1);
                    }
                }
            }
        }
        $this->assertSame([], $found);
    }

    /** A recusa que cita um arquivo chamado "Contrato" diz o que houve: só a chamada para contratar um plano sai. */
    public function test_a_file_called_contrato_does_not_hide_the_reason(): void
    {
        $unread = 'Não foi possível ler o arquivo Contrato de locação.pdf. Confira se ele abre no computador, salve de novo como PDF e envie outra vez.';
        $this->assertSame($unread, MobileApp::neutral($unread));
        foreach (['Para voltar a enviar envelopes, um administrador da conta precisa contratar um plano.', 'A conta está aguardando a contratação de um plano.', 'Contrate um plano para reativá-la.', 'Volta na hora com um plano maior.'] as $sale) {
            $this->assertStringNotContainsString('plano', MobileApp::neutral($sale));
        }
    }

    /** A assinatura feita toda pelo WhatsApp não é anunciada nas lojas: ela só existe com a Cloud API em uso (23/12/2026). */
    #[DataProvider('stores')]
    public function test_the_store_pages_do_not_announce_what_the_app_may_not_have(string $store): void
    {
        $text = file_get_contents(dirname(__DIR__, 2)."/{$store}/metadata/pt-BR/textos.md");
        $this->assertDoesNotMatchRegularExpression('/(aceite via|assin\w+ (feita )?(toda )?(pelo|no)) WhatsApp/iu', $text);
    }

    /** @return array<string, array{string}> */
    public static function stores(): array
    {
        return ['App Store' => ['ios'], 'Google Play' => ['android']];
    }
}
