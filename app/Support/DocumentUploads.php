<?php

namespace App\Support;

use App\Services\Pdf\DocumentConverter;
use App\Services\SendingCapabilities;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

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
        $unsupported = null;
        $office = collect($request->file('files', []))->contains(fn ($f) => $f && in_array(strtolower((string) $f->getClientOriginalExtension()), DocumentConverter::OFFICE, true));
        if ($office && ! feature('docx_conversion') && ($locked = PlanLocks::sentence($request->user(), 'docx_conversion'))) {
            $unsupported = $locked.' Por enquanto, envie o documento em PDF.';
        }
        $request->validate([
            'files' => ['required', 'array', 'max:'.SendingCapabilities::MAX_FILES],
            'files.*' => self::rules($exts),
        ], self::messages($exts, $unsupported));
    }

    /**
     * Regras de cada arquivo, as mesmas na tela, na API v1 e nos apps: uma de cada vez, para a recusa dizer só o que houve.
     *
     * @param  list<string>  $types
     * @return list<mixed>
     */
    public static function rules(array $types): array
    {
        $filled = function (string $attribute, mixed $file, \Closure $fail) {
            if ($file instanceof UploadedFile && ! $file->getSize()) {
                $fail('O arquivo está vazio. Confira se ele abre no computador e envie outra vez.');
            }
        };

        return ['bail', 'file', 'extensions:'.implode(',', $types), $filled, 'max:'.SendingCapabilities::MAX_FILE_MB * 1024, 'mimes:'.implode(',', $types)];
    }

    /**
     * @param  list<string>  $types
     * @param  string|null  $unsupported  frase própria para o formato que não entra (o Word fora do plano)
     * @return array<string, string>
     */
    public static function messages(array $types, ?string $unsupported = null): array
    {
        return [
            'files.*.extensions' => $unsupported ?? 'Formato não suportado. Use: '.implode(', ', $types).'.',
            'files.*.max' => 'Arquivo acima de '.SendingCapabilities::MAX_FILE_MB.' MB.',
            'files.*.mimes' => 'O arquivo está com defeito ou não é do formato que o nome diz. Confira se ele abre no computador, salve de novo como PDF e envie outra vez.',
        ];
    }
}
