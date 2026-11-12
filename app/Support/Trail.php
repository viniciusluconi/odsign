<?php

namespace App\Support;

use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Services\Identity\IdDocumentService;
use App\Services\Storage\DocumentStorageException;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Dados da trilha de assinaturas (resources/views/pdf/certificate.blade.php), no formato do log da Clicksign: datas
 * "19 out 2026, 16:03:07", fuso no cabeçalho, quem concluiu, a linha do tempo com a forma de autenticação e o IP de
 * cada ação do participante, e as fotos do documento pessoal reduzidas para a página de anexos.
 */
final class Trail
{
    protected const MONTHS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    protected const MONTHS_LONG = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    /** "19 out 2026, 16:03:07" */
    public static function when(?CarbonInterface $d, string $tz): string
    {
        if (! $d) {
            return '—';
        }
        $d = $d->copy()->timezone($tz);

        return $d->format('d').' '.self::MONTHS[$d->month - 1].' '.$d->format('Y, H:i:s');
    }

    /** "19 out 2026 às 16:11:35" */
    public static function at(?CarbonInterface $d, string $tz): string
    {
        if (! $d) {
            return '—';
        }
        $d = $d->copy()->timezone($tz);

        return $d->format('d').' '.self::MONTHS[$d->month - 1].' '.$d->format('Y').' às '.$d->format('H:i:s');
    }

    /** "19 de outubro de 2026" */
    public static function longDate(CarbonInterface $d, string $tz): string
    {
        $d = $d->copy()->timezone($tz);

        return $d->format('j').' de '.self::MONTHS_LONG[$d->month - 1].' de '.$d->format('Y');
    }

    /** "GMT -03:00 Brasília" (o fuso do remetente, em que todas as datas da trilha estão). */
    public static function zone(string $tz): string
    {
        $offset = now()->timezone($tz)->format('P');
        $name = $tz === 'America/Sao_Paulo' ? 'Brasília' : str_replace('_', ' ', $tz);

        return 'GMT '.$offset.' '.$name;
    }

    public static function version(): string
    {
        $file = base_path('VERSION');
        $v = is_file($file) ? trim((string) file_get_contents($file)) : '';

        return $v !== '' ? 'v'.$v : '';
    }

    /** Quem aparece em "Assinaturas": signatários que assinaram e quem só visualizou e concluiu, na ordem do envelope. */
    public static function participants(Envelope $e): Collection
    {
        return $e->recipients
            ->filter(fn (Recipient $r) => in_array($r->type, ['signer', 'in_person_signer', 'viewer'], true) && in_array($r->status, ['signed', 'completed'], true))
            ->sortBy([['routing_order', 'asc'], ['signed_at', 'asc']])
            ->values();
    }

    /** E-mail ou celular (parcialmente oculto) do participante, como aparece na trilha. */
    public static function contact(Recipient $r): string
    {
        return $r->email ? 'E-mail: '.$r->email : ($r->phone ? 'Celular: '.Phone::mask($r->phone) : '');
    }

    /**
     * Texto de uma linha do "Log": a descrição da trilha de auditoria completada como no log da Clicksign (forma de
     * envio e de autenticação no convite, IP nas ações de quem recebeu o link, número do envelope na criação e na
     * conclusão).
     */
    public static function describe(AuditEvent $a, Envelope $e): string
    {
        $id = strtoupper($e->id);
        $r = $a->recipient_id ? $e->recipients->firstWhere('id', $a->recipient_id) : null;
        $text = match ($a->action) {
            'created' => trim(($a->actor_name ?: 'O remetente').($a->actor_email ? " ({$a->actor_email})" : ''))." criou o envelope número {$id}",
            'completed' => "Processo de assinatura concluído para o envelope número {$id}",
            default => rtrim((string) $a->description, '. '),
        };
        if ($a->action === 'sent' && ! $r) {
            $text = 'O envelope foi enviado para assinatura'.($e->expires_at ? '. Data limite para assinatura: '.$e->expires_at->copy()->timezone($e->sender?->timezone ?: Dates::tz())->format('d/m/Y') : '');
        }
        if ($a->action === 'sent' && $r) {
            $text .= ' para '.($r->type === 'viewer' ? 'visualizar' : ($r->signs() ? 'assinar' : 'receber uma cópia')).', via '.$r->channelLabel();
            if ($r->authLabel()) {
                $text .= '. Forma de autenticação: '.$r->authLabel();
            }
        }
        if ($a->action === 'downloaded') {
            $text = (string) preg_replace_callback('/\((\w+)\)$/', fn ($m) => '('.(self::DOWNLOADS[$m[1]] ?? $m[1]).')', $text);
        }
        // Celulares sempre parcialmente ocultos, como no restante da trilha.
        foreach ($e->recipients as $p) {
            if ($p->phone && ($full = Phone::format($p->phone)) !== '') {
                $text = str_replace($full, Phone::mask($p->phone), $text);
            }
        }
        // Ação do próprio participante pelo link (sem usuário logado do app): o IP de onde veio.
        if ($r && ! $a->user_id && $a->ip && in_array($a->action, self::PARTICIPANT_ACTIONS, true)) {
            $text .= '. IP: '.$a->ip;
        }

        return $text.'.';
    }

    /** Ações feitas por quem recebeu o link (as demais, como avisos e cópias, são do sistema). */
    protected const PARTICIPANT_ACTIONS = [
        'opened', 'consented', 'signed', 'declined', 'downloaded', 'access_code_verified', 'access_code_failed',
        'whatsapp_verified', 'sms_verified', 'whatsapp_code_failed', 'sms_code_failed', 'whatsapp_code_sent', 'sms_code_sent',
        'email_code_sent', 'email_code_failed', 'identity_document_captured', 'signature_token_verified', 'tax_id_informed',
    ];

    /** Nome de cada download na trilha (a descrição guarda o tipo técnico). */
    protected const DOWNLOADS = [
        'final' => 'documento assinado', 'signed' => 'documento assinado', 'combined' => 'documento assinado',
        'original' => 'documento original', 'package' => 'trilha completa em ZIP', 'certificate' => 'comprovante de conclusão',
        'timestamp' => 'carimbo do tempo',
    ];

    /**
     * Foto do documento pessoal reduzida (até 900 px, JPEG) para a página de anexos; null quando o arquivo não pôde ser
     * decifrado ou não é imagem. Falha do armazenamento (S3 fora do ar) segue adiante: a trilha não sai sem a foto.
     */
    public static function photo(IdentityDocument $doc): ?string
    {
        try {
            $img = @imagecreatefromstring(app(IdDocumentService::class)->read($doc));
        } catch (DocumentStorageException $e) {
            throw $e;
        } catch (\Throwable) {
            return null;
        }
        if (! $img) {
            return null;
        }
        if (imagesx($img) > 900) {
            $img = imagescale($img, 900, -1, IMG_BICUBIC) ?: $img;
        }
        ob_start();
        imagejpeg($img, null, 82);

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }

    /** Imagem (PNG/SVG) como data URI para o PDF. */
    public static function dataUri(string $mime, string $binary): string
    {
        return 'data:'.$mime.';base64,'.base64_encode($binary);
    }
}
