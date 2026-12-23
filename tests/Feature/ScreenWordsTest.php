<?php

namespace Tests\Feature;

use App\Services\Docs\OpenApiSpec;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * As palavras que a pessoa lê nas telas, nas mensagens, na trilha, nos planos, nos apps e no contrato da API: quem assina
 * recebe um código ("token" é só o da API e o dos provedores), os menus têm o nome de hoje e nenhum recurso fica amarrado a
 * um plano. Comentários e nomes internos ficam de fora.
 */
class ScreenWordsTest extends TestCase
{
    public function test_who_signs_gets_a_code_and_not_a_token(): void
    {
        $this->assertNotWritten('/\btoken (de assinatura|de 6 dígitos|do signatário|enviado|por e-mail|por SMS|pelo WhatsApp|pelo celular)|recebe o token/iu');
    }

    public function test_menus_have_the_name_on_the_screen(): void
    {
        // O painel da SMS Mais tem o próprio Configurações › API.
        $this->assertNotWritten('/(?<!SMS Mais › )Configurações › API(?! e automações| no painel da SMS Mais|; cole na aba Conexão, em SMS Mais)/iu');
        $this->assertNotWritten('/\blog de atividades\b/iu');
    }

    public function test_texts_follow_the_glossary(): void
    {
        $this->assertNotWritten('/\bmanuscrit|\beliminar\b|\beliminad/iu');
        $this->assertDoesNotMatchRegularExpression('/\bestados?\b|conforme o plano|desde o (Starter|Team|Business|Corporate|Enterprise)/iu', OpenApiSpec::repositoryYaml());
    }

    /** Nenhum texto do código, fora dos comentários, casa com o padrão. */
    protected function assertNotWritten(string $pattern): void
    {
        $found = [];
        foreach (['app', 'config', 'lang', 'routes', 'resources/js', 'resources/views', 'ios/ODSign', 'ios/ODSignCore/Sources', 'android/app/src/main', 'android/core/src/main'] as $dir) {
            foreach (File::allFiles(base_path($dir)) as $file) {
                if (! in_array($file->getExtension(), ['php', 'vue', 'ts', 'json', 'swift', 'kt', 'xml'], true)) {
                    continue;
                }
                $code = $file->getExtension() === 'php' ? php_strip_whitespace($file->getPathname()) : $file->getContents();
                $code = (string) preg_replace(['~/\*.*?\*/~s', '~<!--.*?-->~s', '~\{\{--.*?--\}\}~s', '~^\s*//.*$~m'], '', $code);
                if (preg_match($pattern, $code, $m)) {
                    $found[] = "{$dir}/{$file->getRelativePathname()}: {$m[0]}";
                }
            }
        }

        $this->assertSame([], $found);
    }
}
