<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Nomes dos arquivos baixados. Os nomes vêm de quem enviou o documento (acentos, espaços, dois-pontos): limpos para
 * qualquer sistema e, no Content-Disposition, em UTF-8 no filename* (RFC 6266), com uma reserva só em ASCII no
 * filename, sempre entre aspas, como antes, para quem já lê o nome por ali (integrações da API).
 */
class Downloads
{
    /**
     * Nome de arquivo seguro, sem a extensão: sem caminho, aspas, caracteres de controle nem os que o Windows recusa,
     * espaços juntos e até 120 caracteres (e 200 bytes, para caber com a extensão no limite de 255 bytes dos
     * sistemas de arquivos). Sem nada que sirva, o padrão.
     */
    public static function safeName(string $name, string $default = 'documento'): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F"\\\\\/:*?<>|\s]+/u', ' ', (string) Text::nfc($name)));
        $name = rtrim(mb_strcut(Str::limit($name, 120, ''), 0, 200, 'UTF-8'));

        return $name !== '' ? $name : $default;
    }

    /** Content-Disposition do download: o nome em ASCII no filename e, quando difere, em UTF-8 no filename*. */
    public static function disposition(string $fileName, string $type = 'attachment'): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F"\\\\\/]+/u', ' ', $fileName)) ?: 'arquivo';
        $fallback = trim((string) preg_replace('/[^\x20-\x7E]+|[%"\\\\\/]+/', '', Str::ascii($name))) ?: 'arquivo';

        return $type.'; filename="'.$fallback.'"'.($fallback !== $name ? "; filename*=UTF-8''".rawurlencode($name) : '');
    }
}
