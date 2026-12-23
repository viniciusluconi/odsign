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
    /** Nomes de documentos, juntos, que ainda cabem num título (duas linhas) e numa linha do histórico. */
    public const LONG_LIST = 140;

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
     * conclusão). Cada linha diz o que valia na hora, mesmo que uma correção tenha mudado o envelope ou a pessoa depois.
     */
    public static function describe(AuditEvent $a, Envelope $e, bool $withIp = true): string
    {
        $id = strtoupper($e->id);
        $text = match ($a->action) {
            'created' => trim(($a->actor_name ?: 'O remetente').($a->actor_email ? " ({$a->actor_email})" : ''))." criou o envelope número {$id}",
            'completed' => "Processo de assinatura concluído para o envelope número {$id}",
            default => rtrim((string) $a->description, '. '),
        };
        if ($a->action === 'signed') {
            // Registros de até 23/12/2026: "assinou o envelope como vendedor (link pessoal)". A mesma informação, na ordem de hoje.
            $text = (string) preg_replace('/ assinou o envelope como (.+?)((?: \([^()]*\))?)$/u', ' assinou como $1 o envelope$2', $text);
        }
        if ($a->action === 'sent') {
            $text = str_starts_with($text, 'Convite enviado a ') ? $text.self::invitation($a, $e) : 'O envelope foi enviado para assinatura'.self::deadline($a, $e);
        }
        if ($a->action === 'corrected') {
            $text .= self::deadline($a, $e);
        }
        if ($a->action === 'downloaded') {
            $text = self::downloadName($text);
        }
        if ($a->action === 'opened') {
            // Muitos documentos de nome comprido: a lista está no alto da trilha, e não em cada abertura.
            $text = (string) preg_replace_callback('/ \[documentos: (.+)\]$/su', fn ($m) => mb_strlen($m[1]) > self::LONG_LIST && ($count = substr_count($m[1], '.pdf, ') + 1) > 1 ? " [{$count} documentos]" : $m[0], $text);
        }
        // Celulares sempre parcialmente ocultos: também o de antes de uma correção e o de quem saiu do envelope.
        $text = (string) preg_replace_callback('/(?<![\w.@])\+(?:55 [1-9]\d \d{4,5}-\d{4}|\d{8,15})(?![\w@])/', fn ($m) => Phone::mask($m[0]), $text);
        // Ação do próprio participante pelo link: o IP de onde veio. A trilha nova mostra o IP numa coluna própria
        // ($withIp = false), com a mesma regra.
        if ($withIp && ($ip = self::ip($a, $e))) {
            $text .= '. IP: '.$ip;
        }

        return $text.'.';
    }

    /**
     * " para assinar, via WhatsApp. Forma de autenticação: Link pessoal": o que valia no convite, guardado no registro. Nos
     * registros anteriores a 22/12/2026, sem esses dados, vale o de agora, se a pessoa não foi corrigida depois.
     */
    protected static function invitation(AuditEvent $a, Envelope $e): string
    {
        $was = $a->meta ?? [];
        if (! isset($was['type'], $was['channel'])) {
            $r = $a->recipient_id ? $e->recipients->firstWhere('id', $a->recipient_id) : null;
            if (! $r || self::laterEvent($a, $e, fn (AuditEvent $x) => $x->action === 'recipient_corrected' && $x->recipient_id === $a->recipient_id)) {
                return '';
            }
            $was = $r->invitationTerms();
        }
        $auth = implode(' + ', array_filter(array_map(fn ($m) => Recipient::AUTH_METHODS[$m] ?? null, $was['auth'] ?? [])));

        return ' para '.($was['type'] === 'viewer' ? 'visualizar' : (in_array($was['type'], Recipient::SIGNER_TYPES, true) ? 'assinar' : 'receber uma cópia'))
            .', via '.($was['channel'] === 'email' ? 'e-mail' : Recipient::CHANNELS[$was['channel']] ?? $was['channel'])
            .($auth !== '' ? '. Forma de autenticação: '.$auth : '');
    }

    /** ". Data limite para assinatura: 21/04/2027": o prazo daquele envio (a correção pode mudar o do envelope). */
    protected static function deadline(AuditEvent $a, Envelope $e): string
    {
        $until = match (true) {
            array_key_exists('expires_at', $a->meta ?? []) => $a->meta['expires_at'],
            self::laterEvent($a, $e, fn (AuditEvent $x) => $x->action === 'corrected') => null,
            default => $e->expires_at,
        };

        // A mesma data das mensagens: o prazo vale até o fim do dia em Brasília (Envelope::deadline).
        return $until ? '. Data limite para assinatura: '.Dates::date($until) : '';
    }

    /** @param  callable(AuditEvent): bool  $is */
    protected static function laterEvent(AuditEvent $a, Envelope $e, callable $is): bool
    {
        return $e->auditEvents->contains(fn (AuditEvent $x) => $x->id > $a->id && $is($x));
    }

    /** "Maria transferiu o documento (documento assinado)": o registro guarda o tipo técnico do arquivo entre parênteses. */
    public static function downloadName(string $text): string
    {
        return (string) preg_replace_callback('/\((\w+)\)$/', fn ($m) => '('.(self::DOWNLOADS[$m[1]] ?? $m[1]).')', $text);
    }

    /** IP de uma linha do histórico: só nas ações do próprio participante pelo link (as demais são do remetente ou do sistema). */
    public static function ip(AuditEvent $a, Envelope $e): ?string
    {
        $r = $a->recipient_id ? $e->recipients->firstWhere('id', $a->recipient_id) : null;

        return $r && $a->ip && in_array($a->action, self::PARTICIPANT_ACTIONS, true) ? $a->ip : null;
    }

    /**
     * Linhas do histórico. No comprovante ($compact false), uma por registro. Na trilha (23/12/2026), as etapas de quem assinou
     * (termo, CPF, fotos, código, rubrica) vão embaixo da linha da assinatura, e o envio pelo celular, embaixo do convite: cada uma com
     * o seu horário e, quando é outro, o seu IP. Só a última de cada etapa: a que foi refeita continua na linha dela.
     *
     * @return Collection<int, array{when: CarbonInterface, text: string, ip: string|null, signed: bool, steps: list<string>}>
     */
    public static function history(Envelope $e, string $tz, bool $compact): Collection
    {
        $steps = $folded = [];
        if ($compact) {
            $events = $e->auditEvents->values();
            foreach ($events as $i => $a) {
                if (! $a->recipient_id) {
                    continue;
                }
                $mine = fn (AuditEvent $x) => $x->recipient_id === $a->recipient_id;
                if ($a->action === 'signed') {
                    $last = [];
                    foreach ($events->take($i)->filter($mine) as $x) {
                        if ($label = self::step($x)) {
                            unset($last[$label]); // refeita: fica a última, na ordem em que aconteceu
                            $last[$label] = $x;
                        }
                    }
                } elseif (in_array($a->action, ['whatsapp_sent', 'sms_sent'], true) && str_starts_with((string) $a->description, 'Convite enviado por ')) {
                    $invite = $events->take($i)->last(fn (AuditEvent $x) => $mine($x) && $x->action === 'sent');
                    if (! $invite || isset($steps[$invite->id])) {
                        continue;
                    }
                    $last = [$a->action === 'sms_sent' ? 'SMS enviado' : 'WhatsApp enviado' => $a];
                    $a = $invite;
                } else {
                    continue;
                }
                foreach ($last as $label => $x) {
                    $folded[$x->id] = true;
                    $day = $x->created_at->copy()->timezone($tz)->isSameDay($a->created_at->copy()->timezone($tz));
                    $ip = self::ip($x, $e);
                    $steps[$a->id][] = $label.' '.($day ? $x->created_at->copy()->timezone($tz)->format('H:i:s') : self::datetime($x->created_at, $tz))
                        .($ip && $ip !== self::ip($a, $e) ? " (IP {$ip})" : '');
                }
            }
        }

        return $e->auditEvents->reject(fn (AuditEvent $a) => isset($folded[$a->id]))->values()->map(fn (AuditEvent $a) => [
            'when' => $a->created_at, 'text' => self::describe($a, $e, false), 'ip' => self::ip($a, $e), 'signed' => $a->action === 'signed', 'steps' => $steps[$a->id] ?? [],
        ]);
    }

    /** Nome curto da etapa que vai junto da assinatura; null para o que fica sempre na própria linha (falha, correção, recusa...). */
    protected static function step(AuditEvent $a): ?string
    {
        $text = (string) $a->description;

        return match ($a->action) {
            'consented' => 'Aceite do termo',
            'tax_id_informed' => str_contains($text, 'CNPJ') ? 'CNPJ informado' : 'CPF informado',
            'identity_document_captured' => match (true) {
                str_starts_with($text, 'Frente') => 'Frente do documento',
                str_starts_with($text, 'Verso') => 'Verso do documento',
                str_starts_with($text, 'Selfie') => 'Selfie',
                default => null,
            },
            'email_code_sent' => 'Código enviado por e-mail',
            'sms_code_sent' => 'Código enviado por SMS',
            'whatsapp_code_sent' => 'Código enviado pelo WhatsApp',
            'signature_token_verified' => 'Código confirmado',
            'initialed' => 'Rubrica',
            default => null,
        };
    }

    /**
     * Texto do histórico com os nomes dos participantes e do remetente em negrito (escapado antes: só o <b> é HTML).
     *
     * $role: a linha é a de quem assinou, e o papel dela ("assinou como vendedor o envelope") também vai em negrito.
     *
     * @param  iterable<string|null>  $names
     */
    public static function emphasize(string $text, iterable $names, bool $role = false): HtmlString
    {
        $names = collect($names)->filter(fn ($n) => is_string($n) && mb_strlen(trim($n)) > 1)->map(fn ($n) => e(trim($n)))->unique()
            ->sortByDesc(fn ($n) => mb_strlen($n))->map(fn ($n) => preg_quote($n, '/'))->values();
        $html = e($text);
        if ($names->isNotEmpty()) {
            // O espaço depois do nome vai junto: fora do negrito, o DomPDF o perde quando o nome é comprido e quebra de linha.
            $html = (string) preg_replace('/(?<![\p{L}\p{N}])('.$names->implode('|').')(?![\p{L}\p{N}])( ?)/u', '<b>$1$2</b>', $html);
        }
        if ($role) {
            $html = (string) preg_replace('/(assinou como )(.+)( )(?=o envelope(?: \([^()]*\))?\.?$)/u', '$1<b>$2$3</b>', $html);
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

    /** Papel de quem assinou, para "Assinou como Parte e fiador em ..."; null sem papel e nas ações (roleLine). */
    public static function signedAs(Recipient $r): ?string
    {
        return $r->signKind() === 'sign' ? $r->signAsLabel() : null;
    }

    /** "Aprovou o documento", "Homologou o documento"...; null para quem assina (o papel vai na linha da data, signedAs). */
    public static function roleLine(Recipient $r): ?string
    {
        return match ($r->signKind()) {
            'approve' => 'Aprovou o documento',
            'ratify' => 'Homologou o documento',
            'receipt' => 'Acusou o recebimento do documento',
            default => null,
        };
    }

    /**
     * "Rubricou as 12 páginas" e, quando não foi junto com a assinatura, " em 15/11/2026 10:02:11"; null sem rubrica. $noRoom: as páginas do documento assinado em
     * que ela não foi desenhada, para não cobrir o conteúdo.
     *
     * @param  list<int>  $noRoom
     */
    public static function initialsLine(Recipient $r, Envelope $e, string $tz, array $noRoom = []): ?string
    {
        if (! $r->initialsAllPages() || ! $r->initialed_at) {
            return null;
        }
        $pages = (int) $e->documents->sum('pages');

        return 'Rubricou '.($pages === 1 ? 'a página' : "as {$pages} páginas").($r->signed_at?->equalTo($r->initialed_at) ? '' : ' em '.self::datetime($r->initialed_at, $tz))
            .($noRoom ? '. '.self::withoutRoom($noRoom, $pages).', a rubrica fica só na trilha de assinaturas' : '');
    }

    /** "Sem espaço em branco nas páginas 2 e 5 a 7": onde o ODSign não desenhou nada, para não cobrir o conteúdo. */
    public static function withoutRoom(array $pages, int $total): string
    {
        return 'Sem espaço em branco '.match (true) {
            $total === 1 => 'na página',
            count($pages) === $total => 'nas páginas',
            count($pages) === 1 => 'na página '.$pages[0],
            default => 'nas páginas '.self::pageList($pages),
        };
    }

    /** "2, 5 a 7 e 9" @param  list<int>  $pages  em ordem */
    protected static function pageList(array $pages): string
    {
        $runs = [];
        foreach ($pages as $page) {
            if ($runs && end($runs)[1] === $page - 1) {
                $runs[array_key_last($runs)][1] = $page;
            } else {
                $runs[] = [$page, $page];
            }
        }
        $parts = array_merge(...array_map(fn (array $run) => $run[1] - $run[0] > 1 ? ["{$run[0]} a {$run[1]}"] : range($run[0], $run[1]), $runs));

        return collect($parts)->join(', ', ' e ');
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
    public const PARTICIPANT_ACTIONS = [
        'opened', 'consented', 'signed', 'declined', 'downloaded', 'access_code_verified', 'access_code_failed',
        'whatsapp_verified', 'sms_verified', 'whatsapp_code_failed', 'sms_code_failed', 'whatsapp_code_sent', 'sms_code_sent',
        'email_code_sent', 'email_code_failed', 'identity_document_captured', 'signature_token_verified', 'tax_id_informed',
        'initialed', 'attachment_uploaded', 'attachment_removed',
    ];

    /** Nome de cada download na trilha (a descrição guarda o tipo técnico). */
    protected const DOWNLOADS = [
        'final' => 'documento assinado', 'signed' => 'documento assinado', 'combined' => 'documento assinado',
        'original' => 'documento original', 'package' => 'trilha completa em ZIP', 'certificate' => 'comprovante de conclusão',
        'timestamp' => 'carimbo do tempo', 'uploaded' => 'arquivo enviado, com a assinatura digital',
    ];

    /**
     * Foto do documento pessoal reduzida (até 900 px, JPEG) para a página de anexos; null quando o arquivo não pôde ser
     * decifrado ou não é imagem. Falha do armazenamento (S3 fora do ar) segue adiante: a trilha não sai sem a foto.
     */
    public static function photo(IdentityDocument $doc): ?string
    {
        if (self::$photos === null) {
            return self::reducedPhoto($doc);
        }

        return self::$photos[$doc->id] ??= self::reducedPhoto($doc);
    }

    /** @var array<int, string|null>|null fotos já reduzidas, só dentro de reusingPhotos() */
    protected static ?array $photos = null;

    /** Dentro de $run, cada foto é lida e reduzida uma vez só: a conclusão usa as mesmas na trilha e no comprovante. */
    public static function reusingPhotos(callable $run): mixed
    {
        self::$photos = [];
        try {
            return $run();
        } finally {
            self::$photos = null;
        }
    }

    protected static function reducedPhoto(IdentityDocument $doc): ?string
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
            // Média dos pontos: metade do tempo do imagescale bicúbico, e as letras do documento sem serrilhado.
            $small = imagecreatetruecolor(900, $height = max(1, (int) round(imagesy($img) * 900 / imagesx($img))));
            imagecopyresampled($small, $img, 0, 0, 0, 0, 900, $height, imagesx($img), imagesy($img));
            $img = $small;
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
