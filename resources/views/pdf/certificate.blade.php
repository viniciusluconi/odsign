@php
    use App\Support\Trail;

    /*
     * Trilha de assinaturas no modelo da identidade visual v2 (docs/identidade-visual/11-assinatura-e-evidencias/modelo-pdf:
     * A4, medidas em px a 96 px/pol., como no modelo). Dois usos:
     * - $mode = 'trail': páginas anexadas ao fim do documento assinado (PdfService::renderFinal, antes do SHA-256).
     * - $mode = 'certificate' (padrão): comprovante de conclusão do pacote ZIP, com as provas de integridade e, quando
     *   houver, o selo ICP-Brasil aplicado em seguida (SealService).
     * Tudo em sequência, sem quebra de página forçada (02/12/2026): documento, assinaturas, histórico, validade e anexos.
     * Os números de página ("Página X de Y" e "Y desta trilha") são desenhados pelo PdfService sobre os marcadores
     * invisíveis data-numero="rodape" e data-numero="total".
     * Layout minimalista em Arial (02/12/2026): sem caixas, fundos nem o selo com moldura, linhas finas só entre os itens e
     * todo endereço como link (o PdfService importa as anotações de URI para o documento assinado).
     * Cada título vai num bloco com o primeiro item dele (.keep), para não ficar sozinho no pé da página: o DomPDF não segue
     * page-break-after no título. Palavra comprida quebra (overflow-wrap), para nada sair da página nem empurrar a coluna do IP.
     */
    $mode = $mode ?? 'certificate';
    $isTrail = $mode === 'trail';
    $tz = $envelope->sender?->timezone ?: \App\Support\Dates::tz();
    $at = fn ($d) => Trail::datetime($d, $tz);
    $storage = app(\App\Services\Storage\DocumentStorage::class);
    $envelope->loadMissing(['recipients.identityDocuments', 'recipients.attachments', 'documents', 'auditEvents', 'sender', 'fields']);
    $id = strtoupper($envelope->id);
    $app = config('app.name');
    $generated = $completedAt ?? now();
    $logo = \App\Support\Branding::logoDataUri() ?? Trail::svg(public_path('brand/odsign-horizontal-grafite.svg'));
    $docNames = $envelope->documents->pluck('name')->implode(', ');
    // Vários documentos de nome comprido: o título é o assunto, e a lista vem embaixo, em letra pequena.
    $listed = $envelope->documents->count() > 1 && mb_strlen($docNames) > Trail::LONG_LIST;
    $title = $listed ? ($envelope->subject ?: $envelope->documents->first()->baseName()) : ($docNames ?: $envelope->subject);
    $pages = $envelope->documents->sum('pages');
    $people = Trail::participants($envelope);
    $signers = $envelope->recipients->filter(fn ($r) => $r->signs());
    $signed = $signers->filter(fn ($r) => in_array($r->status, ['signed', 'completed'], true))->count();
    $events = $envelope->auditEvents;
    $cnpj = fn ($v) => \App\Support\Cnpj::format($v);
    $verifyPage = \App\Services\Notifier::url('verify.show');
    $verifyUrl = $envelope->final_sha256 ? \App\Support\ShortLink::verify($envelope->final_sha256) : $verifyPage;
    // A trilha vai dentro do arquivo que recebe o SHA-256: o QR leva à página de verificação; o comprovante, ao documento.
    $qrTarget = $isTrail ? $verifyPage : $verifyUrl;
    $bare = fn (string $url) => rtrim((string) preg_replace('#^https?://#', '', $url), '/');
    $terms = 'https://'.config('site.domain').'/termos-de-uso';
    $ts = $timestamp ?? null;
    $tsIssued = $ts && $ts->isIssued();
    $tsa = \App\Services\Proofs\Timestamp\TimestampAuthority::of($ts);
    $fmt = fn ($d) => $d ? $d->copy()->timezone($tz)->format('d/m/Y H:i:s') : '—';
    $completedMeta = $events->firstWhere('action', 'completed')?->meta ?? [];
    $trailEmbedded = (bool) ($completedMeta['trail'] ?? false);
    // Páginas em que o carimbo ou a rubrica não foi desenhado, para não cobrir o conteúdo (PdfService::$noRoom).
    $noRoom = $isTrail ? ($noRoom ?? []) : ($completedMeta['no_room'] ?? []);
    // Assinatura digital ICP-Brasil da operadora: no documento (trilha, $icp) ou no comprovante a selar ($seal).
    $icpSeal = $isTrail ? ($icp ?? null) : ($seal ?? null);
    $showBrand = $icpSeal && empty($icpSeal['development']) && ($isTrail ? ! empty($icpSeal['brand']) : \App\Services\Proofs\SealService::showBrand());
    $brand = $showBrand ? Trail::svg(resource_path('brand/icp-brasil/icp-brasil-vertical-positiva.svg')) : null;
    // Nomes em negrito no histórico: participantes, remetente e quem agiu pelo app.
    $names = $envelope->recipients->pluck('name')->push($envelope->sender?->name)->merge($events->pluck('actor_name'))->reject(fn ($n) => in_array($n, ['Sistema', null], true));
    // A trilha junta as etapas de cada assinatura numa linha; o comprovante traz um registro por linha (23/12/2026).
    $rows = Trail::history($envelope, $tz, $isTrail);
    $eventCount = $events->count();
    if ($isTrail && ! $events->contains('action', 'completed')) {
        $rows->push(['when' => $generated, 'text' => "Processo de assinatura concluído para o envelope número {$id}.", 'ip' => null, 'signed' => false, 'steps' => []]);
        $eventCount++;
    }
    // Falha do armazenamento (S3 fora do ar) interrompe a geração com DocumentStorageException: a conclusão é refeita
    // depois (envelopes:process-schedules), em vez de gravar o documento assinado sem a assinatura desenhada.
    $signature = function ($r) use ($envelope, $storage) {
        $drawn = $r->signature_path && $r->type !== 'viewer' && ($r->authMethod() === null || $r->hasAuth('signature') || $envelope->fields->where('recipient_id', $r->id)->whereIn('type', ['signature', 'initials'])->isNotEmpty());
        if (! $drawn) {
            return null;
        }
        $bytes = $storage->get($r->signature_path);

        return ['uri' => Trail::dataUri('image/png', $bytes), 'sha' => hash('sha256', $bytes)];
    };
    $sigs = $people->mapWithKeys(fn ($r) => [$r->id => $signature($r)]);
    // Documentos pedidos a quem assina: a trilha lista nome e SHA-256; os arquivos ficam só com o remetente.
    $uploads = $people->flatMap(fn ($r) => $r->attachments->map(fn ($a) => ['who' => $r->name, 'what' => collect(\App\Services\SignerAttachments::requests($r))->firstWhere('id', $a->request_id)['name'] ?? 'Documento', 'file' => $a]));
    $plural = fn (int $n, string $one, string $many) => $n.' '.($n === 1 ? $one : $many);
    // Anexos de autenticação de cada pessoa, na ordem: documento pessoal, selfie e assinatura. $size é a classe da foto.
    $annexes = $people->flatMap(function ($r) use ($sigs, $at) {
        $sides = $r->identityDocuments->where('side', '!=', 'selfie')->sortBy(fn ($d) => $d->side === 'back' ? 1 : 0)->values();
        // Pelo WhatsApp, a foto sai um pouco maior e o cabeçalho diz a câmera do WhatsApp; a página segue igual.
        $viaWa = ($sides->first()?->analysis['capture']['source'] ?? null) === 'whatsapp';
        $items = [];
        // Documento e selfie da mesma pessoa: lado a lado, com um título só (23/12/2026).
        $selfies = $r->identityDocuments->where('side', 'selfie')->values();
        $together = $sides->isNotEmpty() && $selfies->isNotEmpty();
        $selfiePhoto = fn ($d, bool $own) => ['uri' => Trail::photo($d), 'alt' => 'Selfie com o documento pessoal', 'caption' => 'Selfie · '.$d->declaredLabel().($own ? '' : ' · tirada pela '.$d->cameraLabel().' em '.$at($d->created_at)).' · SHA-256 '.Trail::shortHash($d->sha256)];
        if ($sides->isNotEmpty()) {
            $items[] = ['what' => $together ? 'Documento pessoal e selfie' : 'Documento pessoal', 'who' => $r->name, 'as' => Trail::signedAs($r), 'how' => 'fotografado pela câmera '.($viaWa ? 'do WhatsApp' : 'do navegador').' em '.$at($sides->first()->created_at), 'size' => match (true) {
                $together => $sides->count() + $selfies->count() > 2 ? 'tres' : '',
                $viaWa && $sides->count() === 1 => 'wa',
                default => '',
            },
                'photos' => $sides->map(fn ($d) => ['uri' => Trail::photo($d), 'alt' => $d->sideLabel().' do documento pessoal', 'caption' => $d->declaredLabel().' · '.($d->side === 'back' ? 'verso' : 'frente').' · SHA-256 '.Trail::shortHash($d->sha256)])->concat($together ? $selfies->map(fn ($d) => $selfiePhoto($d, false)) : [])->all()];
        }
        foreach ($together ? [] : $selfies as $d) {
            $items[] = ['what' => 'Selfie com documento', 'who' => $r->name, 'as' => Trail::signedAs($r), 'how' => 'tirada pela '.$d->cameraLabel().' em '.$at($d->created_at), 'size' => 'alta',
                'photos' => [$selfiePhoto($d, true)]];
        }
        if ($sig = $sigs[$r->id]) {
            [$what, $how] = match ($r->hasAuth('signature') ? 'draw' : $r->signature_type) {
                'style' => ['Assinatura adotada', 'estilo pré-selecionado, adotado em'],
                'upload' => ['Assinatura carregada', 'imagem carregada em'],
                default => ['Assinatura desenhada', 'desenhada na tela em'],
            };
            $items[] = ['what' => $what, 'who' => $r->name, 'how' => $how.' '.$at($r->signed_at), 'size' => 'sig',
                'photos' => [['uri' => $sig['uri'], 'alt' => 'Assinatura de '.$r->name, 'caption' => 'Imagem da assinatura · SHA-256 '.Trail::shortHash($sig['sha'])]]];
        }

        return $items;
    })->values();
@endphp
@php
    $link = fn (string $url, ?string $text = null) => '<a href="'.e($url).'">'.e($text ?? $bare($url)).'</a>';
    $lei14063 = 'https://www.planalto.gov.br/ccivil_03/_ato2019-2022/2020/lei/l14063.htm';
    $mp2200 = 'https://www.planalto.gov.br/ccivil_03/mpv/antigas_2001/2200-2.htm';
    $iti = 'https://validar.iti.gov.br';
    $footerUrl = $isTrail ? $verifyPage : $verifyUrl;
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>{{ $isTrail ? 'Trilha de assinaturas' : 'Comprovante de conclusão' }} — {{ $id }}</title>
<style>
    @font-face { font-family: 'Arial'; font-style: normal; font-weight: normal; src: url('{{ resource_path('fonts/Arial-Regular.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Arial'; font-style: normal; font-weight: bold; src: url('{{ resource_path('fonts/Arial-Bold.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Arial'; font-style: italic; font-weight: normal; src: url('{{ resource_path('fonts/Arial-Italic.ttf') }}') format('truetype'); }
    /* A4 = 794 × 1123 px. Cabeçalho a 40 px do topo, conteúdo a partir de 96 px, rodapé a 36 px da base. */
    @page { margin: 96px 72px 76px 72px; }
    body { font-family: Arial, Helvetica, sans-serif; margin: 0; color: #0E132F; font-size: 10px; line-height: 14px; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; padding: 0; }
    b { font-weight: bold; }
    a { color: #2F4BE3; text-decoration: none; }
    .muted { color: #575D6F; }
    .keep { page-break-inside: avoid; }
    h1, .meta td, .sig .l, .log .d, .p, .proof, .anx .w { overflow-wrap: anywhere; }

    #header { position: fixed; top: -58px; left: 0; right: 0; height: 20px; }
    #header td { vertical-align: middle; }
    #header img { height: 19px; }
    #header .r { text-align: right; font-size: 9px; line-height: 12px; color: #575D6F; }
    #header .r b { color: #0E132F; }
    #footer { position: fixed; bottom: -40px; left: 0; right: 0; height: 12px; font-size: 8.5px; line-height: 12px; color: #575D6F; }
    #footer .r { text-align: right; }

    h1 { margin: 0; font-size: 18px; line-height: 23px; font-weight: bold; }
    .sub { margin-top: 4px; color: #575D6F; }
    .sub b { color: #098356; }

    .meta { margin-top: 18px; }
    .meta .grid td { padding: 0 10px 4px 0; }
    .meta .k { width: 82px; color: #575D6F; }
    .meta .hash { font-size: 9px; letter-spacing: 0.01em; }
    .meta .docs { font-size: 9px; line-height: 12px; }
    .meta .qr { width: 64px; padding-left: 16px; }
    .meta .qr img { width: 64px; height: 64px; }
    .verify { margin-top: 6px; color: #575D6F; overflow-wrap: normal; }

    h2 { margin: 28px 0 0; padding-bottom: 6px; border-bottom: 0.75px solid #0E132F; font-size: 11px; line-height: 14px; font-weight: bold; }
    h2 span { float: right; font-weight: normal; color: #575D6F; }
    h2.first { margin-top: 0; }

    .sig { border-bottom: 0.75px solid #E6E7EC; page-break-inside: avoid; }
    .sig td { padding: 10px 0 9px; }
    .sig .l { padding-right: 20px; }
    .sig .n { font-size: 11px; line-height: 15px; font-weight: bold; }
    .sig .n span { font-weight: normal; color: #575D6F; }
    .sig .d { margin-top: 2px; color: #3C4258; }
    .sig .d .k { color: #575D6F; }
    .sig .d .k b { color: #0E132F; }
    .sig .s { width: 170px; text-align: right; }
    .sig .s img { max-height: 34px; max-width: 170px; }
    .sig .s .id { margin-top: 2px; font-size: 8.5px; line-height: 11px; color: #575D6F; }

    .log td { padding: 4px 0; border-bottom: 0.75px solid #EEEFF2; font-size: 9px; line-height: 12px; }
    .log .t { width: 102px; color: #575D6F; }
    .log .d { padding-right: 10px; }
    .log .d .st { margin-top: 1px; color: #575D6F; }
    .log .ip { width: 92px; text-align: right; color: #575D6F; }

    .p { margin: 8px 0 0; color: #3C4258; }
    .p b { color: #0E132F; }
    .proof { margin-top: 10px; color: #3C4258; page-break-inside: avoid; }
    .proof .t { font-weight: bold; color: #0E132F; }
    .dev { margin-top: 4px; font-weight: bold; color: #0E132F; }
    .icp { width: 44px; padding-right: 14px; }
    .icp img { width: 44px; }

    .anx { margin-top: 16px; page-break-inside: avoid; }
    .anx .w { font-weight: bold; }
    .anx .w span { font-weight: normal; color: #575D6F; }
    .anx .w span b { font-weight: bold; color: #0E132F; }
    .fotos { margin-top: 6px; }
    .fotos .c { width: 317px; }
    .fotos .gap { width: 16px; }
    .fotos .img { height: 150px; vertical-align: bottom; }
    .fotos .img img { max-width: 317px; max-height: 150px; }
    .fotos .img.alta { height: auto; }
    .fotos .img.alta img { max-height: 260px; }
    /* Frente, verso e selfie na mesma linha (23/12/2026). */
    .fotos .c.tres { width: 206px; }
    .fotos .img.tres { height: 138px; }
    .fotos .img.tres img { max-width: 206px; max-height: 138px; }
    /* Foto do documento pelo WhatsApp (12/12/2026): uma só, um pouco maior que as da página. */
    .fotos .c.wa { width: 440px; }
    .fotos .img.wa { height: 220px; }
    .fotos .img.wa img { max-width: 440px; max-height: 220px; }
    .fotos .img.sig { height: 70px; }
    .fotos .img.sig img { max-height: 70px; }
    .fotos .cap { padding-top: 4px; font-size: 8.5px; line-height: 11px; color: #575D6F; }
</style>
</head>
<body>
<div id="header">
    <table>
        <tr>
            <td><img src="{{ $logo }}" alt="{{ $app }}"></td>
            <td class="r"><b>{{ $isTrail ? 'Trilha de assinaturas' : 'Comprovante de conclusão' }}</b> · {{ Trail::dayAt($generated, $tz) }} · {{ Trail::zoneLabel($tz, $generated) }}</td>
        </tr>
    </table>
</div>
<div id="footer">
    <table>
        <tr>
            <td>Envelope {{ $id }} · Verifique em {!! $link($footerUrl) !!}</td>
            <td class="r"><span data-numero="rodape" style="visibility: hidden">Página 88 de 88 {{ $isTrail ? 'da trilha' : 'do comprovante' }}</span></td>
        </tr>
    </table>
</div>

<h1>{{ $title }}</h1>
<div class="sub"><b>{{ $isTrail ? 'Concluído' : $envelope->statusLabel() }}</b> em {{ $at($isTrail ? $generated : $envelope->completed_at) }}@if ($signers->isNotEmpty()) · {{ $signed }} de {{ $plural($signers->count(), 'assinatura', 'assinaturas') }}@endif</div>

<table class="meta">
    <tr>
        <td>
            <table class="grid">
                <tr><td class="k">Envelope</td><td>{{ $id }}</td></tr>
                @if ($envelope->subject && $title !== $envelope->subject)<tr><td class="k">Assunto</td><td>{{ $envelope->subject }}</td></tr>@endif
                @if ($listed)<tr><td class="k">Documentos</td><td class="docs">@foreach ($envelope->documents as $doc)<div>{{ $loop->iteration }}. {{ $doc->name }}</div>@endforeach</td></tr>@endif
                <tr><td class="k">Remetente</td><td>{{ $envelope->sender?->name }}@if ($envelope->account?->name) · {{ $envelope->account->name }}@endif</td></tr>
                <tr><td class="k">Criado em</td><td>{{ $at($envelope->created_at) }}</td></tr>
                <tr><td class="k">Páginas</td><td>{{ $pages }} do documento + @if ($isTrail)<span data-numero="total" style="visibility: hidden">88 desta trilha</span>@else{{ $trailEmbedded ? 'trilha de assinaturas' : '—' }}@endif</td></tr>
                @if (! empty($noRoom['stamp']))<tr><td class="k">Carimbo</td><td>{{ Trail::withoutRoom($noRoom['stamp'], $pages) }}, o número do envelope fica só na trilha de assinaturas</td></tr>@endif
                <tr><td class="k">SHA-256 original</td><td class="hash">{{ $envelope->original_sha256 ?? '—' }}@if ($isTrail && $envelope->original_sha256)<div class="muted">do documento antes das assinaturas</div>@endif</td></tr>
                @unless ($isTrail)<tr><td class="k">SHA-256 assinado</td><td class="hash">{{ $envelope->final_sha256 ?? '—' }}</td></tr>@endunless
            </table>
            <div class="verify">Confira a autenticidade em {!! $link($qrTarget) !!}{{ $isTrail ? ', enviando este arquivo em PDF.' : '.' }}</div>
        </td>
        <td class="qr"><a href="{{ $qrTarget }}"><img src="{{ Trail::qr($qrTarget) }}" alt="QR Code para {{ $bare($qrTarget) }}"></a></td>
    </tr>
</table>

@if ($people->isEmpty())
    <h2>Assinaturas @if ($signers->isNotEmpty())<span>{{ $signed }} de {{ $signers->count() }}</span>@endif</h2>
    <p class="p">Nenhum participante concluiu.</p>
@endif
@foreach ($people as $r)
    @if ($loop->first)<div class="keep"><h2>Assinaturas @if ($signers->isNotEmpty())<span>{{ $signed }} de {{ $signers->count() }}</span>@endif</h2>@endif
    @php
        $viewer = $r->type === 'viewer';
        $auth = $r->authEvidence() ?? ($viewer ? 'Visualização com link pessoal' : 'Assinatura eletrônica nos campos do documento');
        $details = collect([
            // Papel escolhido em Preparar: "Assinou como Vendedor em ..."; sem papel, só "Assinou em ...". O espaço vai no negrito (DomPDF).
            [match (true) {
                $viewer => 'Visualizou em',
                ($as = Trail::signedAs($r)) !== null => new \Illuminate\Support\HtmlString('Assinou como <b>'.e($as).' </b>em'),
                default => 'Assinou em',
            }, $at($r->signed_at)],
            $r->signed_ip ? ['IP', $r->signed_ip] : null,
            ($browser = Trail::browser($r->signed_user_agent)) ? [null, $browser] : null,
        ])->filter();
        $extra = collect([
            ($role = Trail::roleLine($r)) ? [null, $role] : null,
            ['Autenticação', $auth],
            $r->tax_id ? [\App\Support\TaxId::label($r->tax_id), \App\Support\TaxId::format($r->tax_id)] : null,
            ($rub = Trail::initialsLine($r, $envelope, $tz, $noRoom['initials'][$r->id] ?? [])) ? [null, $rub] : null,
            ($docsSent = Trail::attachmentsLine($r)) ? ['Documentos', $docsSent] : null,
            $isTrail ? null : ['Método', $r->methodLabel()],
        ])->filter();
    @endphp
    <table class="sig">
        <tr>
            <td class="l">
                <div class="n">{{ $r->name }}@if ($rc = Trail::roleContact($r)) <span>· {{ $rc }}</span>@endif</div>
                <div class="d">@foreach ($details as [$k, $v])@if (! $loop->first) · @endif @if ($k)<span class="k">{{ $k }}</span> @endif{{ $v }}@endforeach</div>
                @foreach ($extra as [$k, $v])<div class="d">@if ($k)<span class="k">{{ $k }}:</span> @endif{{ $v }}</div>@endforeach
            </td>
            <td class="s">
                @if ($img = $sigs[$r->id]['uri'] ?? null)<img src="{{ $img }}" alt="Assinatura de {{ $r->name }}">@endif
                <div class="id">{{ Trail::sealLabel($r) }}@if ($r->signature_hash)<br>ID {{ $r->signature_hash }}@endif</div>
            </td>
        </tr>
    </table>
    @if ($loop->first)</div>@endif
@endforeach

<div class="keep">
    <h2>Histórico <span>{{ $plural($eventCount, 'evento', 'eventos') }}</span></h2>
    @if ($first = $rows->first())
        <table class="log"><tr><td class="t">{{ $at($first['when']) }}</td><td class="d">{{ Trail::emphasize($first['text'], $names, $first['signed']) }}@if ($first['steps'])<div class="st">{{ implode(' · ', $first['steps']) }}</div>@endif</td><td class="ip">{{ $first['ip'] ?? '—' }}</td></tr></table>
    @endif
</div>
<table class="log">
    @foreach ($rows->slice(1) as $row)
        <tr><td class="t">{{ $at($row['when']) }}</td><td class="d">{{ Trail::emphasize($row['text'], $names, $row['signed']) }}@if ($row['steps'])<div class="st">{{ implode(' · ', $row['steps']) }}</div>@endif</td><td class="ip">{{ $row['ip'] ?? '—' }}</td></tr>
    @endforeach
</table>

@unless ($isTrail)
    <div class="keep">
        <h2>Provas de integridade</h2>
        <div class="proof">
            <div class="t">Contrato final</div>
            SHA-256 dos bytes exatos do PDF final entregue (documento e trilha): {{ $envelope->final_sha256 ?? '—' }}
            @if (! empty($completedMeta['icp']))<br>{{ $events->firstWhere('action', 'document_sealed')?->description ?? 'Documento assinado digitalmente com o certificado ICP-Brasil da operadora' }}, na conclusão, antes do SHA-256 acima (o carimbo do tempo cobre o arquivo já assinado).@endif
        </div>
    </div>
    <div class="proof">
        <div class="t">Carimbo do tempo {!! $tsIssued ? '— '.$link($tsa::SITE, $tsa::NAME).' ' : '' !!}(RFC 3161)</div>
        @if ($tsIssued)
            A {{ $tsa::NAME }} atesta que esta versão do documento já existia na data e hora indicadas. Emitido em <b>{{ $ts->issued_at->copy()->timezone('UTC')->format('d/m/Y H:i:s') }} UTC</b> ({{ $fmt($ts->issued_at) }} {{ $tz }}) · série {{ strtoupper((string) $ts->meta('serial')) }} · política {{ $ts->meta('policy') }}.
            O arquivo .tsr acompanha o pacote ZIP (openssl ts -verify). Autoridade independente da ICP-Brasil.
        @elseif ($ts && $ts->status === 'failed')
            Não emitido até a geração deste comprovante. Situação atualizada em {!! $link($verifyUrl) !!}.
        @elseif ($ts)
            Pendente: solicitado e ainda não emitido em {{ $fmt(now()) }}. Situação atualizada em {!! $link($verifyUrl) !!}.
        @else
            Não aplicado a este envelope.
        @endif
    </div>
    <div class="proof">
        <div class="t">Selo eletrônico ICP-Brasil do ODSign</div>
        @if (! empty($seal))
            Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade. Emitente <b>{{ $seal['subject_name'] }}</b> · CNPJ {{ $cnpj($seal['cnpj']) }} · AC {{ $seal['issuer_name'] }} · válido até {{ $seal['not_after']?->format('d/m/Y') }}.
            Assinatura PAdES{{ ! empty($seal['policy']) ? ' ('.$seal['policy'].')' : '' }} aplicada a este PDF como última operação; confira no leitor de PDF ou em {!! $link($iti) !!}.
            @if (! empty($seal['development']))<div class="dev">CREDENCIAL DE DESENVOLVIMENTO — fictícia, sem validade jurídica (não é ICP-Brasil).</div>@endif
        @elseif (($sealProof ?? null) && $sealProof->status !== 'issued')
            {{ $sealProof->status === 'failed' ? 'Não aplicado a este comprovante.' : 'Pendente: este arquivo ainda não tem o selo; a versão selada substitui esta assim que emitida.' }}
        @else
            Este comprovante não tem selo eletrônico.
        @endif
    </div>
@endunless

@foreach ($uploads as $u)
    @if ($loop->first)
        <div class="keep">
            <h2>Documentos enviados pelos participantes <span>{{ $plural($uploads->count(), 'arquivo', 'arquivos') }}</span></h2>
            <p class="p">Pedidos pelo remetente e enviados antes da assinatura; os arquivos ficam no envelope, só com o remetente e os administradores da conta.</p>
    @endif
    <table class="log">
        <tr>
            <td class="t">{{ $at($u['file']->created_at) }}</td>
            <td class="d"><b>{{ $u['who'] }}</b> · {{ $u['what'] }} · {{ $u['file']->name }} ({{ Trail::size($u['file']->size) }})<br><span class="muted">SHA-256 {{ $u['file']->sha256 }}</span></td>
            <td class="ip">{{ $u['file']->ip ?? '—' }}</td>
        </tr>
    </table>
    @if ($loop->first)</div>@endif
@endforeach

<div class="keep">
    <h2>Validade jurídica</h2>
    <table style="margin-top: 8px">
        <tr>
            @if ($brand)<td class="icp"><img src="{{ $brand }}" alt="ICP-Brasil"></td>@endif
            <td>
                {{-- Um parágrafo só (23/12/2026): o que garante o arquivo, as leis, os Termos de Uso e onde conferir. --}}
                <p class="p" style="margin-top: 0">
                    @if ($icpSeal)
                        <b>{{ $isTrail ? 'Documento assinado digitalmente com certificado ICP-Brasil' : 'Comprovante selado digitalmente com certificado ICP-Brasil' }}</b>
                        de {{ $icpSeal['subject_name'] }} (CNPJ {{ $cnpj($icpSeal['cnpj']) }}), emitido por {{ $icpSeal['issuer_name'] }}, que garante a integridade do arquivo.
                    @else
                        <b>Documento assinado eletronicamente com validade jurídica.</b>
                    @endif
                    As assinaturas eletrônicas dos participantes têm validade pela {!! $link($lei14063, 'Lei nº 14.063/2020 (art. 4º)') !!}
                    e pela {!! $link($mp2200, 'Medida Provisória nº 2.200-2/2001 (art. 10, § 2º)') !!}, com os Termos de Uso do {{ $app }}, em {!! $link($terms) !!}.
                    Qualquer alteração no arquivo assinado invalida a verificação, em {!! $link($verifyPage) !!}@if ($icpSeal) ou {!! $link($iti) !!}@endif.
                </p>
                @if (! empty($icpSeal['development']))<div class="dev">CREDENCIAL DE DESENVOLVIMENTO — fictícia, sem validade jurídica (não é ICP-Brasil).</div>@endif
            </td>
        </tr>
    </table>
</div>

@foreach ($annexes as $a)
    @if ($loop->first)
        <div class="keep">
            <h2>Anexos de autenticação <span>{{ $plural($annexes->sum(fn ($x) => count($x['photos'])), 'imagem', 'imagens') }}</span></h2>
            <p class="p">Imagens registradas na autenticação, com o SHA-256 de cada arquivo; as originais ficam guardadas no envelope.</p>
    @endif
    <div class="anx">
        <div class="w">{{ $a['what'] }} · {{ $a['who'] }} <span>@if ($a['as'] ?? null)· assinou como <b>{{ $a['as'] }} </b>@endif· {{ $a['how'] }}</span></div>
        <table class="fotos">
            <tr>
                @foreach ($a['photos'] as $photo)
                    @if (! $loop->first)<td class="gap"></td>@endif
                    <td class="c {{ in_array($a['size'], ['wa', 'tres'], true) ? $a['size'] : '' }}">
                        <table><tr><td class="img {{ $a['size'] }}">@if ($photo['uri'])<img src="{{ $photo['uri'] }}" alt="{{ $photo['alt'] }}">@endif</td></tr></table>
                        <div class="cap">{{ $photo['caption'] }}</div>
                    </td>
                @endforeach
                @if (count($a['photos']) === 1)<td class="gap"></td><td @class(['c' => $a['size'] !== 'wa'])></td>@endif
            </tr>
        </table>
    </div>
    @if ($loop->first)</div>@endif
@endforeach
</body>
</html>
