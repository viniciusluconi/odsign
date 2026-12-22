<?php

namespace App\Services;

use App\Models\Recipient;
use App\Models\RecipientAttachment;
use App\Services\Pdf\PdfService;
use App\Services\Storage\DocumentStorage;
use App\Support\ImageMetadata;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

/**
 * Documentos pedidos a quem assina (Preparar › "Pedir documentos"): a lista fica em recipients.attachment_requests e os
 * arquivos enviados antes da assinatura, cifrados, em recipient_attachments. Só o remetente e os administradores da conta
 * abrem os arquivos (cada abertura vai para a trilha); a trilha de assinaturas lista o nome e o SHA-256 de cada um.
 */
class SignerAttachments
{
    /** Documentos pedidos por pessoa. */
    public const MAX_REQUESTS = 10;

    /** Sugestões da tela Preparar (o remetente também digita o próprio). */
    public const SUGGESTIONS = [
        'RG ou CNH (frente e verso)',
        'CPF',
        'Comprovante de residência',
        'Comprovante de renda',
        'Certidão de casamento ou de nascimento',
        'Carteira de trabalho',
        'Contrato social ou estatuto',
        'Cartão do CNPJ',
        'Procuração',
    ];

    public function __construct(protected DocumentStorage $storage, protected AuditLogger $audit) {}

    /**
     * Lista enviada por Preparar ou pela API, limpa: nome obrigatório (até 80 caracteres), instrução opcional (até 200),
     * obrigatório por padrão e um identificador curto que se mantém entre as edições (os arquivos já enviados apontam
     * para ele).
     *
     * @return list<array{id: string, name: string, help: string|null, required: bool}>
     */
    public static function normalize(mixed $items): array
    {
        $out = [];
        $seen = [];
        foreach (is_array($items) ? array_values($items) : [] as $item) {
            if (is_string($item)) {
                $item = ['name' => $item];
            }
            if (! is_array($item)) {
                continue;
            }
            $name = Str::limit(trim(preg_replace('/\s+/u', ' ', (string) ($item['name'] ?? '')) ?? ''), 80, '');
            if ($name === '') {
                continue;
            }
            $id = is_string($item['id'] ?? null) && preg_match('/^[a-z0-9]{8}$/', $item['id']) && ! isset($seen[$item['id']]) ? $item['id'] : Str::lower(Str::random(8));
            $seen[$id] = true;
            $help = trim(preg_replace('/\s+/u', ' ', (string) ($item['help'] ?? '')) ?? '');
            $out[] = [
                'id' => $id,
                'name' => $name,
                'help' => $help !== '' ? Str::limit($help, 200, '') : null,
                // Ausente ou vazio (`required=` no multipart da API chega nulo): obrigatório, o padrão documentado.
                'required' => ! isset($item['required']) || $item['required'] === '' || filter_var($item['required'], FILTER_VALIDATE_BOOLEAN),
            ];
            if (count($out) >= self::MAX_REQUESTS) {
                break;
            }
        }

        return $out;
    }

    /** @return list<array{id: string, name: string, help: string|null, required: bool}> */
    public static function requests(Recipient $r): array
    {
        return $r->signs() ? self::normalize($r->attachment_requests ?? []) : [];
    }

    /**
     * Pedidos com os arquivos já enviados, para a página de assinatura e a tela do envelope.
     *
     * @return list<array<string, mixed>>
     */
    public function state(Recipient $r): array
    {
        $files = $r->attachments()->get()->groupBy('request_id');

        return array_map(fn (array $req) => $req + [
            'files' => $files->get($req['id'], collect())->map(fn (RecipientAttachment $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'size' => $a->size,
                'mime' => $a->mime,
                'sha256' => $a->sha256,
                'uploaded_at' => $a->created_at?->toIso8601String(),
            ])->values()->all(),
        ], self::requests($r));
    }

    /** Nomes dos documentos obrigatórios ainda sem arquivo (a assinatura não conclui sem eles). */
    public function missing(Recipient $r): array
    {
        $sent = $r->attachments()->pluck('request_id')->unique()->all();

        return collect(self::requests($r))->filter(fn ($req) => $req['required'] && ! in_array($req['id'], $sent, true))->pluck('name')->values()->all();
    }

    /** O PDF pede senha para abrir: quem pediu o documento não o leria. Sem o qpdf não há como saber, e o arquivo passa. */
    protected function asksPassword(string $path): bool
    {
        $qpdf = PdfService::qpdf();
        try {
            // qpdf: 0 = pede senha, 2 = sem proteção, 3 = protegido, mas abre sem senha
            return $qpdf && (new Process([$qpdf, '--requires-password', $path], timeout: 30))->run() === 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Guarda um arquivo enviado por quem assina. Fotos perdem os metadados (EXIF, localização do celular) antes do
     * SHA-256; PDFs ficam como vieram, com o cabeçalho no começo do arquivo (os primeiros 1.024 bytes, como nos leitores).
     *
     * @throws ValidationException
     */
    public function store(Recipient $r, string $requestId, UploadedFile $file): RecipientAttachment
    {
        $request = collect(self::requests($r))->firstWhere('id', $requestId);
        if (! $request) {
            throw ValidationException::withMessages(['file' => 'Este documento não foi pedido.']);
        }
        $this->assertRoom($r, $requestId);
        $mime = (string) $file->getMimeType();
        if (! isset(RecipientAttachment::MIMES[$mime])) {
            throw ValidationException::withMessages(['file' => 'Envie o documento em PDF, JPG ou PNG.']);
        }
        $bytes = (string) file_get_contents($file->getRealPath());
        if ($mime !== 'application/pdf') {
            $bytes = ImageMetadata::strip($bytes, $mime);
        } elseif (! str_contains(substr($bytes, 0, 1024), '%PDF-')) {
            throw ValidationException::withMessages(['file' => 'O arquivo não é um PDF válido. Envie outro PDF ou uma foto do documento.']);
        } elseif ($this->asksPassword($file->getRealPath())) {
            throw ValidationException::withMessages(['file' => 'Este PDF pede senha para abrir. Envie uma cópia sem senha ou uma foto do documento.']);
        }
        $e = $r->envelope;
        $ext = $mime === 'application/pdf' ? 'pdf' : ($mime === 'image/png' ? 'png' : 'jpg');
        $path = "envelopes/{$e->account_id}/{$e->id}/attachments/{$r->id}-".Str::random(16).".{$ext}.enc";
        $name = self::fileName($file->getClientOriginalName(), $ext);
        // Contagem e gravação sob a trava da linha do destinatário: dois envios ao mesmo tempo não passam do limite.
        $attachment = DB::transaction(function () use ($r, $requestId, $path, $name, $mime, $bytes) {
            Recipient::whereKey($r->id)->lockForUpdate()->first();
            $this->assertRoom($r, $requestId);
            $this->storage->put($path, Crypt::encryptString($bytes));
            try {
                return $r->attachments()->create([
                    'envelope_id' => $r->envelope_id,
                    'request_id' => $requestId,
                    'path' => $path,
                    'name' => $name,
                    'mime' => $mime,
                    'size' => strlen($bytes),
                    'sha256' => hash('sha256', $bytes),
                    'ip' => request()?->ip(),
                ]);
            } catch (\Throwable $ex) {
                $this->storage->delete($path); // sem registro, o arquivo cifrado não fica sem dono

                throw $ex;
            }
        });
        $this->audit->log($e, 'attachment_uploaded', "{$r->name} enviou o documento pedido “{$request['name']}” ({$name}, SHA-256 ".substr($attachment->sha256, 0, 16).'…)', $r, ['request_id' => $requestId, 'attachment_id' => $attachment->id]);

        return $attachment;
    }

    /** @throws ValidationException quando o pedido já tem o máximo de arquivos */
    protected function assertRoom(Recipient $r, string $requestId): void
    {
        if ($r->attachments()->where('request_id', $requestId)->count() >= RecipientAttachment::MAX_FILES) {
            throw ValidationException::withMessages(['file' => 'Envie no máximo '.RecipientAttachment::MAX_FILES.' arquivos para cada documento.']);
        }
    }

    /** Tira um arquivo enviado (só antes de assinar). */
    public function delete(Recipient $r, RecipientAttachment $attachment): void
    {
        abort_unless($attachment->recipient_id === $r->id, 404);
        $request = collect(self::requests($r))->firstWhere('id', $attachment->request_id);
        $attachment->delete();
        $this->storage->delete($attachment->path);
        $this->audit->log($r->envelope, 'attachment_removed', "{$r->name} retirou o arquivo {$attachment->name} do documento pedido “".($request['name'] ?? 'documento').'”', $r);
    }

    public function read(RecipientAttachment $attachment): string
    {
        return Crypt::decryptString($this->storage->get($attachment->path));
    }

    /**
     * Remove os arquivos de quem sai do envelope ou é reiniciado numa correção (outra pessoa, outro e-mail) e os dos
     * pedidos que o remetente tirou ($keep: identificadores que continuam pedidos; null = remove todos). O arquivo só
     * sai depois do commit de quem chamou, como as fotos do documento pessoal.
     *
     * @param  list<string>|null  $keep
     */
    public function forget(Recipient $r, ?array $keep = null): void
    {
        $q = $r->attachments();
        if ($keep !== null) {
            $q->whereNotIn('request_id', $keep);
        }
        foreach ($q->get() as $attachment) {
            $attachment->delete();
            DB::afterCommit(fn () => $this->storage->delete($attachment->path));
        }
    }

    /**
     * Nome do arquivo para a trilha e o download: sem caminho, sem caracteres de controle nem os invisíveis de formatação
     * (\p{Cf}: a inversão da direção do texto, U+202E, faria um nome terminado em "fdp.exe" aparecer com outra extensão
     * na tela do remetente e na trilha) e com a extensão real.
     */
    public static function fileName(?string $original, string $ext): string
    {
        $base = pathinfo((string) $original, PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[\p{Cc}\p{Cf}"\\\\\/:*?<>|]+/u', ' ', $base));
        $base = Str::limit($base !== '' ? $base : 'documento', 120, '');

        return "{$base}.{$ext}";
    }
}
