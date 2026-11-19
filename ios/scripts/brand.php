<?php

/*
 * Recursos de marca do app do iPhone, gerados a partir dos mesmos arquivos do site (identidade visual v2):
 *
 * - logotipos oficiais de public/brand;
 * - ícone do app a partir de docs/identidade-visual/06-icone-app (claro, escuro e tingido do iOS 18+);
 * - cores AccentColor (ultramar) e LaunchBackground (branco).
 *
 * Os ícones (Assets.xcassets/Icons: Bootstrap Icons) não saem daqui: vêm do mesmo gerador
 * do app web, `node scripts/icons/build.mjs`, a partir de scripts/icons/map.json ("ios").
 *
 * Uso: php ios/scripts/brand.php   (na raiz do repositório; precisa da extensão GD)
 */

$root = dirname(__DIR__, 2);
$app = "{$root}/ios/ODSign/Resources";
$assets = "{$app}/Assets.xcassets";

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

// ---------------------------------------------------------------- catálogo: marca e cores (Icons vem de scripts/icons/build.mjs)
writeJson("{$assets}/Contents.json", ['info' => catalogInfo()]);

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
