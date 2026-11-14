<?php

/*
 * Recursos de marca do app do iPhone, gerados a partir dos mesmos arquivos do site (identidade visual v2):
 *
 * - fontes Inter (400, 500, 600, 700) e Outfit (500, 600) do @fontsource (node_modules), convertidas de WOFF para TTF
 *   (o iOS não lê WOFF), com as licenças SIL OFL;
 * - ícones Material Symbols Rounded peso 500 (@material-symbols/svg-500) e o glifo do WhatsApp, em SVG no catálogo;
 * - logotipos oficiais de public/brand;
 * - ícone do app a partir de docs/identidade-visual/06-icone-app (claro, escuro e tingido do iOS 18+);
 * - cores AccentColor (ultramar) e LaunchBackground (branco).
 *
 * Uso: php ios/scripts/brand.php   (na raiz do repositório; precisa de node_modules e da extensão GD)
 */

$root = dirname(__DIR__, 2);
$app = "{$root}/ios/ODSign/Resources";
$assets = "{$app}/Assets.xcassets";

/** Símbolos do app (nome do Material Symbols; "-fill" é o desenho cheio). Ícone novo: acrescente aqui e rode de novo. */
$symbols = [
    'home', 'home-fill', 'description', 'description-fill', 'notifications', 'notifications-fill', 'account_circle', 'account_circle-fill',
    'add', 'search', 'signature', 'edit_document', 'contract_edit', 'send', 'forward_to_inbox', 'download', 'ios_share', 'history',
    'check_circle', 'check_circle-fill', 'cancel', 'cancel-fill', 'schedule', 'schedule-fill', 'alarm', 'block', 'block-fill',
    'warning', 'warning-fill', 'task', 'visibility', 'mail', 'sms', 'chat', 'lock', 'link', 'draw', 'password', 'id_card',
    'familiar_face_and_zone', 'photo_camera', 'document_scanner', 'upload_file', 'picture_as_pdf', 'folder_open', 'close',
    'chevron_right', 'more_horiz', 'logout', 'help', 'open_in_new', 'error', 'error-fill', 'info', 'info-fill', 'edit', 'delete',
    'person_add', 'person', 'format_list_numbered', 'refresh', 'done_all', 'archive', 'unarchive', 'inbox', 'group', 'verified',
    'verified-fill', 'hourglass_top', 'drafts', 'filter_list', 'key', 'mobile', 'domain', 'settings', 'policy', 'shield_lock',
    'notifications_off', 'mark_email_read', 'arrow_forward', 'badge', 'contact_mail',
];

function out(string $msg): void
{
    fwrite(STDOUT, $msg.PHP_EOL);
}

function writeJson(string $path, array $data): void
{
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
}

function catalogInfo(): array
{
    return ['author' => 'xcode', 'version' => 1];
}

/** WOFF 1.0 → SFNT (TTF/OTF): tabelas descomprimidas (zlib) e diretório refeito, cada tabela alinhada em 4 bytes. */
function woffToSfnt(string $woff): string
{
    if (substr($woff, 0, 4) !== 'wOFF') {
        throw new RuntimeException('Arquivo não é WOFF 1.0.');
    }
    $h = unpack('Nflavor/Nlength/nnum', substr($woff, 4, 10));
    $tables = [];
    for ($i = 0; $i < $h['num']; $i++) {
        $e = unpack('a4tag/Noffset/Ncomp/Norig/Nchecksum', substr($woff, 44 + 20 * $i, 20));
        $data = substr($woff, $e['offset'], $e['comp']);
        if ($e['comp'] < $e['orig']) {
            $data = gzuncompress($data);
            if ($data === false || strlen($data) !== $e['orig']) {
                throw new RuntimeException("Tabela {$e['tag']} corrompida.");
            }
        }
        $tables[$e['tag']] = [$e['checksum'], $data];
    }
    ksort($tables, SORT_STRING);
    $num = count($tables);
    $power = 2 ** (int) floor(log($num, 2));
    $sfnt = pack('Nnnnn', $h['flavor'], $num, $power * 16, (int) log($power, 2), $num * 16 - $power * 16);
    $offset = 12 + 16 * $num;
    $dir = '';
    $body = '';
    foreach ($tables as $tag => [$checksum, $data]) {
        $length = strlen($data);
        $dir .= pack('a4NNN', $tag, $checksum, $offset, $length);
        $padded = $data.str_repeat("\0", (4 - $length % 4) % 4);
        $body .= $padded;
        $offset += strlen($padded);
    }

    return $sfnt.$dir.$body;
}

/** Nome PostScript (nameID 6) da fonte, o que o SwiftUI usa em Font.custom. */
function postScriptName(string $sfnt): string
{
    $num = unpack('n', substr($sfnt, 4, 2))[1];
    for ($i = 0; $i < $num; $i++) {
        $r = unpack('a4tag/Nchecksum/Noffset/Nlength', substr($sfnt, 12 + 16 * $i, 16));
        if ($r['tag'] !== 'name') {
            continue;
        }
        $table = substr($sfnt, $r['offset'], $r['length']);
        $head = unpack('nformat/ncount/nstorage', substr($table, 0, 6));
        for ($j = 0; $j < $head['count']; $j++) {
            $n = unpack('nplatform/nencoding/nlanguage/nname/nlength/noffset', substr($table, 6 + 12 * $j, 12));
            if ($n['name'] === 6) {
                $raw = substr($table, $head['storage'] + $n['offset'], $n['length']);

                return $n['platform'] === 3 || $n['platform'] === 0 ? mb_convert_encoding($raw, 'UTF-8', 'UTF-16BE') : $raw;
            }
        }
    }
    throw new RuntimeException('Fonte sem nome PostScript.');
}

// ---------------------------------------------------------------- fontes
$fonts = [
    ['inter', 'latin-400-normal'], ['inter', 'latin-500-normal'], ['inter', 'latin-600-normal'], ['inter', 'latin-700-normal'],
    ['outfit', 'latin-500-normal'], ['outfit', 'latin-600-normal'],
];
@mkdir("{$app}/Fonts", 0777, true);
foreach (glob("{$app}/Fonts/*.ttf") as $old) {
    unlink($old);
}
$names = [];
foreach ($fonts as [$family, $variant]) {
    $src = "{$root}/node_modules/@fontsource/{$family}/files/{$family}-{$variant}.woff";
    $sfnt = woffToSfnt((string) file_get_contents($src));
    $name = postScriptName($sfnt);
    file_put_contents("{$app}/Fonts/{$name}.ttf", $sfnt);
    $names[] = $name;
    out("fonte {$name}.ttf");
}
copy("{$root}/node_modules/@fontsource/inter/LICENSE", "{$app}/Fonts/LICENSE-Inter.txt");
copy("{$root}/node_modules/@fontsource/outfit/LICENSE", "{$app}/Fonts/LICENSE-Outfit.txt");

// ---------------------------------------------------------------- catálogo: ícones, marca e cores
writeJson("{$assets}/Contents.json", ['info' => catalogInfo()]);
$icons = "{$assets}/Icons";
if (is_dir($icons)) {
    foreach (glob("{$icons}/*.imageset/*") as $f) {
        unlink($f);
    }
    foreach (glob("{$icons}/*.imageset") as $d) {
        rmdir($d);
    }
}
writeJson("{$icons}/Contents.json", ['info' => catalogInfo()]);
$template = fn (string $file) => [
    'images' => [['filename' => $file, 'idiom' => 'universal']],
    'info' => catalogInfo(),
    'properties' => ['preserves-vector-representation' => true, 'template-rendering-intent' => 'template'],
];
foreach ($symbols as $symbol) {
    $src = "{$root}/node_modules/@material-symbols/svg-500/rounded/{$symbol}.svg";
    if (! is_file($src)) {
        throw new RuntimeException("Símbolo inexistente: {$symbol}");
    }
    $set = "{$icons}/ms-{$symbol}.imageset";
    @mkdir($set, 0777, true);
    // Tamanho natural de 24 pt (o da barra de abas); nas telas o app redimensiona pela escala de ícones.
    file_put_contents("{$set}/{$symbol}.svg", preg_replace('/\swidth="48" height="48"/', ' width="24" height="24"', (string) file_get_contents($src), 1));
    writeJson("{$set}/Contents.json", $template("{$symbol}.svg"));
}
// WhatsApp: marca de terceiro (fora dos Material Symbols), o mesmo glifo do WhatsAppIcon do site.
$vue = (string) file_get_contents("{$root}/resources/js/Components/icons/WhatsAppIcon.vue");
preg_match('/\sd="([^"]+)"/', $vue, $m) || throw new RuntimeException('Glifo do WhatsApp não encontrado.');
@mkdir("{$icons}/brand-whatsapp.imageset", 0777, true);
file_put_contents("{$icons}/brand-whatsapp.imageset/whatsapp.svg", '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="-2.4 -2.4 28.8 28.8"><path d="'.$m[1].'"/></svg>'."\n");
writeJson("{$icons}/brand-whatsapp.imageset/Contents.json", $template('whatsapp.svg'));
out(count($symbols).' símbolos e o WhatsApp');

$brand = "{$assets}/Brand";
writeJson("{$brand}/Contents.json", ['info' => catalogInfo()]);
foreach (['LogoHorizontal' => 'odsign-horizontal-cor.svg', 'LogoHorizontalNegativo' => 'odsign-horizontal-negativo.svg', 'Symbol' => 'odsign-simbolo-ultramar.svg', 'SymbolLuz' => 'odsign-simbolo-luz.svg'] as $asset => $file) {
    @mkdir("{$brand}/{$asset}.imageset", 0777, true);
    // O SVG do logotipo traz metadados (C2PA) que o compilador de catálogos não precisa: só os desenhos.
    $svg = (string) file_get_contents("{$root}/public/brand/{$file}");
    $svg = preg_replace('#<metadata.*?</metadata>#s', '', $svg);
    $svg = preg_replace('#\sxmlns:c2pa="[^"]*"#', '', $svg);
    // O símbolo aparece no tamanho natural na tela de abertura (UILaunchScreen): 96 pt, como um ícone grande.
    if (str_starts_with($asset, 'Symbol')) {
        $svg = preg_replace('/\swidth="400" height="400"/', ' width="96" height="96"', (string) $svg, 1);
    }
    file_put_contents("{$brand}/{$asset}.imageset/{$file}", $svg);
    writeJson("{$brand}/{$asset}.imageset/Contents.json", ['images' => [['filename' => $file, 'idiom' => 'universal']], 'info' => catalogInfo(), 'properties' => ['preserves-vector-representation' => true]]);
}

$color = fn (string $hex) => [
    'colors' => [['color' => ['color-space' => 'srgb', 'components' => [
        'red' => sprintf('0x%s', substr($hex, 1, 2)), 'green' => sprintf('0x%s', substr($hex, 3, 2)), 'blue' => sprintf('0x%s', substr($hex, 5, 2)), 'alpha' => '1.000',
    ]], 'idiom' => 'universal']],
    'info' => catalogInfo(),
];
writeJson("{$assets}/AccentColor.colorset/Contents.json", $color('#2F4BE3'));
writeJson("{$assets}/LaunchBackground.colorset/Contents.json", $color('#FFFFFF'));

// ---------------------------------------------------------------- ícone do app
$iconSet = "{$assets}/AppIcon.appiconset";
@mkdir($iconSet, 0777, true);
$store = imagecreatefrompng("{$root}/docs/identidade-visual/06-icone-app/odsign-app-icon-loja-1024.png");
$size = imagesx($store);
// Claro: o ícone da loja, sem canal alfa (exigência da App Store).
$light = imagecreatetruecolor($size, $size);
imagefill($light, 0, 0, imagecolorallocate($light, 255, 255, 255));
imagecopy($light, $store, 0, 0, 0, 0, $size, $size);
imagesavealpha($light, false);
imagepng($light, "{$iconSet}/AppIcon-1024.png", 9);

// Caixa do símbolo no ícone da loja: escuro e tingido ficam do mesmo tamanho e no mesmo lugar.
[$x0, $y0, $x1, $y1] = [$size, $size, 0, 0];
for ($y = 0; $y < $size; $y += 2) {
    for ($x = 0; $x < $size; $x += 2) {
        $rgb = imagecolorsforindex($light, imagecolorat($light, $x, $y));
        if ($rgb['red'] < 200) {
            [$x0, $y0, $x1, $y1] = [min($x0, $x), min($y0, $y), max($x1, $x), max($y1, $y)];
        }
    }
}
$box = max($x1 - $x0, $y1 - $y0) + 2;
out("símbolo no ícone: x={$x0} y={$y0} lado={$box}");

/** Desenha o símbolo (viewBox 100: círculo r50 com o canto superior esquerdo reto, furo r25) com antisserrilhado 4×4. */
$symbolIcon = function (array $rgb, int $size, int $x0, int $y0, int $box): GdImage {
    $img = imagecreatetruecolor($size, $size);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    $inside = function (float $u, float $v): bool {
        $d = ($u - 50) ** 2 + ($v - 50) ** 2;

        return ($d <= 2500 || ($u >= 0 && $u <= 50 && $v >= 0 && $v <= 50)) && $d >= 625;
    };
    for ($y = $y0 - 2; $y <= $y0 + $box + 2; $y++) {
        for ($x = $x0 - 2; $x <= $x0 + $box + 2; $x++) {
            $hits = 0;
            for ($sy = 0; $sy < 4; $sy++) {
                for ($sx = 0; $sx < 4; $sx++) {
                    $u = (($x + ($sx + 0.5) / 4) - $x0) / $box * 100;
                    $v = (($y + ($sy + 0.5) / 4) - $y0) / $box * 100;
                    $hits += ($u >= 0 && $u <= 100 && $v >= 0 && $v <= 100 && $inside($u, $v)) ? 1 : 0;
                }
            }
            if ($hits > 0) {
                $alpha = 127 - (int) round(127 * $hits / 16);
                imagesetpixel($img, $x, $y, imagecolorallocatealpha($img, $rgb[0], $rgb[1], $rgb[2], $alpha));
            }
        }
    }

    return $img;
};
// Escuro: o símbolo em Luz sobre fundo transparente (o iOS põe o fundo escuro). Tingido: em tons de cinza.
imagepng($symbolIcon([0x8E, 0xA5, 0xFD], $size, $x0, $y0, $box), "{$iconSet}/AppIcon-Dark-1024.png", 9);
imagepng($symbolIcon([0xF2, 0xF2, 0xF2], $size, $x0, $y0, $box), "{$iconSet}/AppIcon-Tinted-1024.png", 9);
writeJson("{$iconSet}/Contents.json", [
    'images' => [
        ['filename' => 'AppIcon-1024.png', 'idiom' => 'universal', 'platform' => 'ios', 'size' => '1024x1024'],
        ['appearances' => [['appearance' => 'luminosity', 'value' => 'dark']], 'filename' => 'AppIcon-Dark-1024.png', 'idiom' => 'universal', 'platform' => 'ios', 'size' => '1024x1024'],
        ['appearances' => [['appearance' => 'luminosity', 'value' => 'tinted']], 'filename' => 'AppIcon-Tinted-1024.png', 'idiom' => 'universal', 'platform' => 'ios', 'size' => '1024x1024'],
    ],
    'info' => catalogInfo(),
]);
out('ícone do app (claro, escuro e tingido)');
out('Fontes para o Info.plist (UIAppFonts): '.implode(', ', array_map(fn ($n) => "{$n}.ttf", $names)));
