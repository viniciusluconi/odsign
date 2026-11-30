<?php

namespace App\Support;

use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Services\Identity\IdDocumentService;
use App\Services\SignerAttachments;
use App\Services\Storage\DocumentStorageException;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * Dados da trilha de assinaturas (resources/views/pdf/certificate.blade.php), no formato do log da Clicksign: datas
 * "19 out 2026, 16:03:07", fuso no cabeçalho, quem concluiu, a linha do tempo com a forma de autenticação e o IP de
 * cada ação do participante, e as fotos do documento pessoal reduzidas para a página de anexos.
 */
final class Trail
{
    protected const MONTHS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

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
    public static function describe(AuditEvent $a, Envelope $e, bool $withIp = true): string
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
        // Ação do próprio participante pelo link (sem usuário logado do app): o IP de onde veio. A trilha nova mostra o IP
        // numa coluna própria ($withIp = false), com a mesma regra.
        if ($withIp && ($ip = self::ip($a, $e))) {
            $text .= '. IP: '.$ip;
        }

        return $text.'.';
    }

    /** IP de uma linha do histórico: só nas ações do próprio participante pelo link (sem usuário logado do app). */
    public static function ip(AuditEvent $a, Envelope $e): ?string
    {
        $r = $a->recipient_id ? $e->recipients->firstWhere('id', $a->recipient_id) : null;

        return $r && ! $a->user_id && $a->ip && in_array($a->action, self::PARTICIPANT_ACTIONS, true) ? $a->ip : null;
    }

    /**
     * Texto do histórico com os nomes dos participantes e do remetente em negrito (escapado antes: só o <b> é HTML).
     *
     * @param  iterable<string|null>  $names
     */
    public static function emphasize(string $text, iterable $names): HtmlString
    {
        $names = collect($names)->filter(fn ($n) => is_string($n) && mb_strlen(trim($n)) > 1)->map(fn ($n) => e(trim($n)))->unique()
            ->sortByDesc(fn ($n) => mb_strlen($n))->map(fn ($n) => preg_quote($n, '/'))->values();
        $html = e($text);
        if ($names->isNotEmpty()) {
            $html = (string) preg_replace('/(?<![\p{L}\p{N}])('.$names->implode('|').')(?![\p{L}\p{N}])/u', '<b>$1</b>', $html);
        }

        return new HtmlString($html);
    }

    /** "10/11/2026 09:40:41" no fuso do remetente (trilha da identidade visual v2). */
    public static function datetime(?CarbonInterface $d, string $tz): string
    {
        return $d ? $d->copy()->timezone($tz)->format('d/m/Y H:i:s') : '—';
    }

    /** "10/11/2026 às 11:03:10" */
    public static function dayAt(CarbonInterface $d, string $tz): string
    {
        $d = $d->copy()->timezone($tz);

        return $d->format('d/m/Y').' às '.$d->format('H:i:s');
    }

    /** "GMT −03:00 (Brasília)": o fuso do remetente na data indicada, com o sinal de menos tipográfico. */
    public static function zoneLabel(string $tz, ?CarbonInterface $at = null): string
    {
        $offset = str_replace('-', '−', ($at ?? now())->copy()->timezone($tz)->format('P'));
        $name = $tz === 'America/Sao_Paulo' ? 'Brasília' : str_replace('_', ' ', $tz);

        return "GMT {$offset} ({$name})";
    }

    /** Tamanho de arquivo: "845 KB", "2,4 MB". */
    public static function size(int $bytes): string
    {
        return $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', '.').' MB' : max(1, (int) round($bytes / 1024)).' KB';
    }

    /** SHA-256 abreviado para os anexos: "3f9a2c71e5…b84d0e19". */
    public static function shortHash(?string $sha): string
    {
        return $sha ? substr($sha, 0, 10).'…'.substr($sha, -8) : '—';
    }

    /** Papel (modelos) e contato do participante: "Contratante · nome@empresa.com" ou o celular parcialmente oculto. */
    public static function roleContact(Recipient $r): string
    {
        return implode(' · ', array_filter([$r->role_name ?: null, $r->email ?: ($r->phone ? Phone::mask($r->phone) : null)]));
    }

    /** Navegador e sistema do user agent gravado na assinatura: "Chrome 130 · Windows", "Safari 18 · iOS 18". */
    public static function browser(?string $ua): ?string
    {
        if (! $ua) {
            return null;
        }
        $browser = match (true) {
            (bool) preg_match('#Edg(?:e|A|iOS)?/(\d+)#', $ua, $m) => 'Edge '.$m[1],
            (bool) preg_match('#(?:OPR|Opera)/(\d+)#', $ua, $m) => 'Opera '.$m[1],
            (bool) preg_match('#SamsungBrowser/(\d+)#', $ua, $m) => 'Samsung Internet '.$m[1],
            (bool) preg_match('#(?:Firefox|FxiOS)/(\d+)#', $ua, $m) => 'Firefox '.$m[1],
            (bool) preg_match('#(?:Chrome|CriOS)/(\d+)#', $ua, $m) => 'Chrome '.$m[1],
            (bool) preg_match('#Version/(\d+).*Safari/#', $ua, $m) => 'Safari '.$m[1],
            default => null,
        };
        $os = match (true) {
            (bool) preg_match('#(?:iPhone|iPad|iPod).*? OS (\d+)#', $ua, $m) => 'iOS '.$m[1],
            (bool) preg_match('#Android (\d+)#', $ua, $m) => 'Android '.$m[1],
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS X') => 'macOS',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };
        $parts = array_filter([$browser, $os]);

        return $parts ? implode(' · ', $parts) : null;
    }

    /**
     * Rótulo do selo: ninguém assina aqui com o próprio certificado ICP-Brasil, então nunca é "Assinado digitalmente". As
     * ações de "assinar como" (aprovar, homologar, acusar recebimento) têm rótulo próprio.
     */
    public static function sealLabel(Recipient $r): string
    {
        if ($r->type === 'viewer') {
            return 'Visualização registrada';
        }

        return match ($r->signKind()) {
            'approve' => 'Aprovado eletronicamente',
            'ratify' => 'Homologado eletronicamente',
            'receipt' => 'Recebimento confirmado',
            default => 'Assinado eletronicamente',
        };
    }

    /** "Assinou como parte e fiador", "Aprovou o documento"...; null sem papel. */
    public static function roleLine(Recipient $r): ?string
    {
        if (! $r->signAsLabel()) {
            return null;
        }

        return match ($r->signKind()) {
            'approve' => 'Aprovou o documento',
            'ratify' => 'Homologou o documento',
            'receipt' => 'Acusou o recebimento do documento',
            default => 'Assinou como '.mb_strtolower($r->signAsLabel()),
        };
    }

    /** "Rubricou as 12 páginas (iniciais MSS) em 15/11/2026 10:02:11"; null sem rubrica. */
    public static function initialsLine(Recipient $r, Envelope $e, string $tz): ?string
    {
        if (! $r->initialsAllPages() || ! $r->initialed_at) {
            return null;
        }
        $pages = (int) $e->documents->sum('pages');

        return 'Rubricou '.($pages === 1 ? 'a página' : "as {$pages} páginas").' (iniciais '.$r->initialsText().') em '.self::datetime($r->initialed_at, $tz);
    }

    /** "RG ou CNH (2 arquivos), Comprovante de residência (1 arquivo)"; null sem documentos enviados. */
    public static function attachmentsLine(Recipient $r): ?string
    {
        $files = $r->relationLoaded('attachments') ? $r->attachments : $r->attachments()->get();
        if ($files->isEmpty()) {
            return null;
        }
        $names = collect(SignerAttachments::requests($r))->pluck('name', 'id');

        return $files->groupBy('request_id')->map(fn ($group, $id) => ($names[$id] ?? 'Documento').' ('.$group->count().' '.($group->count() === 1 ? 'arquivo' : 'arquivos').')')->implode(', ');
    }

    /** Método no selo (nomes do handoff): "Código por SMS", "Documento pessoal fotografado", "Assinatura desenhada na tela"… */
    public static function sealMethod(Recipient $r, bool $drawn): string
    {
        if ($r->type === 'viewer') {
            return 'Visualização com link pessoal';
        }

        // Várias formas (28/11/2026): os nomes juntos, na ordem das etapas.
        if (count($r->authMethods()) > 1) {
            return implode(' + ', array_map(fn ($m) => self::sealMethodName($m), $r->authMethods()));
        }

        return match ($r->authMethod()) {
            'sms' => 'Código por SMS',
            'whatsapp' => 'Código por WhatsApp',
            'email' => 'Código por e-mail',
            'document' => 'Documento pessoal fotografado',
            'selfie' => 'Selfie com documento pessoal',
            'signature' => 'Assinatura desenhada na tela',
            'link' => 'Link pessoal e confirmação na tela',
            default => $drawn ? match ($r->signature_type) {
                'style' => 'Assinatura em estilo pré-selecionado',
                'upload' => 'Imagem de assinatura carregada',
                default => 'Assinatura desenhada na tela',
            } : 'Assinatura nos campos do documento',
        };
    }

    protected static function sealMethodName(string $method): string
    {
        return match ($method) {
            'sms' => 'Código por SMS',
            'whatsapp' => 'Código por WhatsApp',
            'email' => 'Código por e-mail',
            'document' => 'Documento pessoal fotografado',
            'selfie' => 'Selfie com documento pessoal',
            'signature' => 'Assinatura desenhada na tela',
            default => 'Link pessoal e confirmação na tela',
        };
    }

    /** QR Code (SVG da própria TCPDF, sem dependência nova) como data URI. */
    public static function qr(string $text): string
    {
        return self::dataUri('image/svg+xml', (new \TCPDF2DBarcode($text, 'QRCODE,M'))->getBarcodeSVGcode(3, 3, '#0E132F'));
    }

    /**
     * SVG da marca como data URI para o DomPDF: sem os metadados, com width/height iguais ao viewBox (a php-svg-lib não
     * escala o desenho quando width/height diferem do viewBox) e com os arcos dos caminhos em curvas de Bézier (ela
     * descarta alguns arcos, e o símbolo saía cortado; ver SvgPath). Null se o arquivo não existir.
     */
    public static function svg(string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }
        $svg = (string) preg_replace('#<metadata\b.*?</metadata>#s', '', (string) file_get_contents($path));
        if (preg_match('/<svg\b[^>]*\bviewBox="\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*"/', $svg, $box)) {
            $svg = (string) preg_replace_callback('/<svg\b[^>]*>/', fn ($tag) => (string) preg_replace('/^<svg\b/', '<svg width="'.$box[1].'" height="'.$box[2].'"', (string) preg_replace('/\s(?:width|height)="[^"]*"/', '', $tag[0])), $svg, 1);
        }
        $svg = (string) preg_replace_callback('/(<path\b[^>]*?\sd\s*=\s*)(["\'])(.*?)\2/s', fn ($m) => $m[1].$m[2].SvgPath::withoutArcs($m[3]).$m[2], $svg);

        return self::dataUri('image/svg+xml', $svg);
    }

    /** Ações feitas por quem recebeu o link (as demais, como avisos e cópias, são do sistema). */
    protected const PARTICIPANT_ACTIONS = [
        'opened', 'consented', 'signed', 'declined', 'downloaded', 'access_code_verified', 'access_code_failed',
        'whatsapp_verified', 'sms_verified', 'whatsapp_code_failed', 'sms_code_failed', 'whatsapp_code_sent', 'sms_code_sent',
        'email_code_sent', 'email_code_failed', 'identity_document_captured', 'signature_token_verified', 'tax_id_informed',
        'initialed', 'attachment_uploaded', 'attachment_removed',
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
