<?php

/*
 * Só lê. Procura, nos arquivos guardados dos envelopes, dos modelos e dos rascunhos, o que o documento assinado podia perder ou
 * mudar antes desta revisão. Não grava nada, não mostra nome, e-mail nem conteúdo: só o número do envelope, a data e o que foi achado.
 *
 * Uso, no servidor:  docker compose exec -T app php < conferir-documentos.php
 */

$root = getenv('ODSIGN_APP') ?: '/var/www/html';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Services\Storage\DocumentStorage;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

$storage = app(DocumentStorage::class);

/** Os objetos do PDF, sem o conteúdo dos trechos comprimidos. */
$objects = function (string $bytes): ?array {
    $file = sys_get_temp_dir().'/conferir-'.bin2hex(random_bytes(6)).'.pdf';
    file_put_contents($file, $bytes);
    $p = new Process(['qpdf', '--qdf', '--object-streams=disable', '--stream-data=preserve', '--decrypt', $file, '-'], null, null, null, 120);
    $p->run();
    @unlink($file);
    if (! in_array($p->getExitCode(), [0, 3], true)) {
        return null;
    }
    $text = preg_replace('/\bstream\r?\n.*?\nendstream/s', '', $p->getOutput());

    return $text === null ? null : explode("\nendobj", $text);
};

$look = function (string $stored, ?string $original) use ($objects): array {
    $found = [];
    foreach ($objects($stored) ?? ['?'] as $o) {
        if ($o === '?') {
            $found['não abriu para conferir'] = 1;
        }
        $has = fn (string $re) => preg_match($re, $o) === 1;
        if ($has('~/FT\s*/Sig\b~') && $has('~/V\s~')) {
            $found['já vinha com assinatura digital'] = ($found['já vinha com assinatura digital'] ?? 0) + 1;
        } elseif ($has('~/FT\s*/(Tx|Ch)\b~') && $has('~/V\s*(\((?!\))|<[0-9a-fA-F]{2,}|\[)~')) {
            $found['campo de texto preenchido'] = ($found['campo de texto preenchido'] ?? 0) + 1;
        } elseif ($has('~/FT\s*/Btn\b~') && $has('~/V\s*/(?!Off\b)\w~')) {
            $found['caixa marcada'] = ($found['caixa marcada'] ?? 0) + 1;
        }
        if ($has('~/Subtype\s*/(FreeText|Stamp|Ink|Highlight|Underline|StrikeOut|Squiggly|Square|Circle|Line|Polygon|PolyLine|Caret|Redact)\b~') && $has('~/Rect\b~')) {
            $found['anotação à vista (texto, carimbo, marca, desenho)'] = ($found['anotação à vista (texto, carimbo, marca, desenho)'] ?? 0) + 1;
        }
        if ($has('~/Subtype\s*/Text\b~') && $has('~/Rect\b~')) {
            $found['comentário (nota)'] = ($found['comentário (nota)'] ?? 0) + 1;
        }
        if ($has('~/URI\s*\(~')) {
            $found['link'] = ($found['link'] ?? 0) + 1;
        }
        if ($has('~/OFF\s*\[\s*\d+ 0 R~')) {
            $found['camada escondida'] = 1;
        }
        if ($has('~/(CCITTFaxDecode|JBIG2Decode|JPXDecode)\b~')) {
            $found['imagem que a tela antiga podia não mostrar'] = ($found['imagem que a tela antiga podia não mostrar'] ?? 0) + 1;
        }
    }
    if ($original !== null && str_contains(substr($original, 0, 1024), '%PDF-')) {
        $end = strrpos($original, 'startxref');
        if ($end === false || preg_match('/\d obj\b|\bendobj\b/', substr($original, $end))) {
            $found['arquivo recebido cortado (faltam páginas)'] = 1;
        }
    }

    return $found;
};

$rows = DB::table('documents as d')->join('envelopes as e', 'e.id', '=', 'd.envelope_id')
    ->whereIn('e.status', ['completed', 'sent', 'delivered', 'correct', 'created'])->orderBy('e.created_at')->orderBy('d.order')
    ->get(['d.id', 'd.envelope_id', 'd.pdf_path', 'd.original_path', 'd.pages', 'e.status', 'e.is_template', 'e.completed_at', 'e.created_at']);
$total = [];
$envelopes = [];
printf("%-38s %-10s %-20s %-9s %s\n", 'envelope', 'situação', 'concluído em (UTC)', 'documento', 'achado');
foreach ($rows as $row) {
    [$row->status, $group] = match (true) {
        (bool) $row->is_template => ['modelo', 'modelos'],
        $row->status === 'completed' => ['concluído', 'concluídos'],
        $row->status === 'created' => ['rascunho', 'rascunhos'],
        default => ['em curso', 'em curso'],
    };
    try {
        $stored = $storage->get($row->pdf_path);
        $original = $row->original_path && $storage->exists($row->original_path) ? $storage->get($row->original_path) : null;
        $found = $look($stored, $original);
    } catch (Throwable $e) {
        $found = ['arquivo não encontrado no armazenamento' => 1];
    }
    foreach ($found as $what => $n) {
        $total[$what][$group][$row->envelope_id] = true;
        $envelopes[$row->envelope_id] = true;
    }
    if ($found) {
        printf("%-38s %-10s %-20s %-9s %s\n", $row->envelope_id, $row->status, $row->completed_at ?? '-', $row->id, implode('; ', array_map(fn ($k, $n) => $n > 1 ? "$k ($n)" : $k, array_keys($found), $found)));
    }
}
echo "\nDocumentos conferidos: ".count($rows).'. Envelopes com algum achado: '.count($envelopes).".\n";
foreach ($total as $what => $by) {
    echo '- '.$what.': '.implode(', ', array_map(fn ($k, $ids) => count($ids).' '.$k, array_keys($by), $by))."\n";
}
