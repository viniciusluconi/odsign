<?php

namespace App\Support;

use App\Services\Pdf\DocumentConverter;
use Illuminate\Http\Request;

/**
 * Regra dos arquivos enviados para um envelope (Preparar e o arquivo solto no Início): PDF, imagens e, com a
 * funcionalidade, Word. Conteúdo (mimes) e nome (extensions): o conversor abre o PDF e a foto pelo conteúdo e o Word pela
 * extensão, e nenhum dos dois leva um arquivo à conversão com a funcionalidade desligada. O Word fora do plano diz em que
 * plano está.
 */
class DocumentUploads
{
    public static function validate(Request $request): void
    {
        $exts = ['pdf', ...DocumentConverter::IMAGES, ...(feature('docx_conversion') ? DocumentConverter::OFFICE : [])];
        $unsupported = 'Formato não suportado. Use: '.implode(', ', $exts).'.';
        $office = collect($request->file('files', []))->contains(fn ($f) => $f && in_array(strtolower((string) $f->getClientOriginalExtension()), DocumentConverter::OFFICE, true));
        if ($office && ! feature('docx_conversion') && ($locked = PlanLocks::sentence($request->user(), 'docx_conversion'))) {
            $unsupported = $locked.' Por enquanto, envie o documento em PDF.';
        }
        $request->validate([
            'files' => ['required', 'array', 'max:10'],
            'files.*' => ['file', 'max:25600', 'mimes:'.implode(',', $exts), 'extensions:'.implode(',', $exts)],
        ], ['files.*.mimes' => $unsupported, 'files.*.extensions' => $unsupported, 'files.*.max' => 'Arquivo acima de 25 MB.']);
    }
}
