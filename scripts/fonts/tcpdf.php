<?php

// Gera as fontes da TCPDF pelo papel do peso no design system (ods400 texto, ods500 rótulos, ods600 destaque) a partir
// dos TTF da PP Fraktion Sans em resources/fonts (resources/fonts/README.md). Uso: php scripts/fonts/tcpdf.php
require __DIR__.'/../../vendor/autoload.php';
$out = __DIR__.'/../../resources/fonts/tcpdf/';
$roles = ['ods400' => 'PPFraktionSans-Light.ttf', 'ods500' => 'PPFraktionSans-Light.ttf', 'ods600' => 'PPFraktionSans-Bold.ttf'];
foreach ($roles as $role => $ttf) {
    $tmp = sys_get_temp_dir()."/{$role}/";
    @mkdir($tmp, 0777, true);
    $name = TCPDF_FONTS::addTTFfont(__DIR__."/../../resources/fonts/{$ttf}", 'TrueTypeUnicode', '', 32, $tmp);
    if (! $name) {
        fwrite(STDERR, "falhou: {$ttf}\n");
        exit(1);
    }
    foreach (['.z', '.ctg.z'] as $ext) {
        copy("{$tmp}{$name}{$ext}", "{$out}{$role}{$ext}");
    }
    $php = file_get_contents("{$tmp}{$name}.php");
    $php = str_replace(["\$file='{$name}.z';", "\$ctg='{$name}.ctg.z';"], ["\$file='{$role}.z';", "\$ctg='{$role}.ctg.z';"], $php, $n);
    if ($n !== 2) {
        fwrite(STDERR, "referências inesperadas em {$name}.php\n");
        exit(1);
    }
    file_put_contents("{$out}{$role}.php", $php);
    echo "{$role} ← {$ttf} ({$name})\n";
}
