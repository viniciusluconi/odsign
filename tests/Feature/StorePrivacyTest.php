<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Privacidade na App Store: o manifesto que vai dentro do app declara os mesmos dados que as respostas da loja. */
class StorePrivacyTest extends TestCase
{
    /** Dado de ios/metadata/privacidade.md => tipo da Apple no PrivacyInfo.xcprivacy. */
    protected const TYPES = [
        'Nome' => 'Name', 'E-mail' => 'EmailAddress', 'Telefone' => 'PhoneNumber', 'Outros dados' => 'OtherDataTypes',
        'Outro conteúdo do usuário' => 'OtherUserContent', 'ID do dispositivo' => 'DeviceID',
    ];

    public function test_the_manifest_declares_what_the_store_answers_declare(): void
    {
        preg_match_all('/^\| ([^|(]+?) \([^|]*\) \| Sim \|/mu', (string) file_get_contents(base_path('ios/metadata/privacidade.md')), $answers);
        preg_match_all('~<string>NSPrivacyCollectedDataType((?!Purpose)\w+)</string>~', (string) file_get_contents(base_path('ios/ODSign/Resources/PrivacyInfo.xcprivacy')), $manifest);

        $this->assertSame(array_map(fn (string $data) => self::TYPES[$data] ?? $data, $answers[1]), $manifest[1]);
    }
}
