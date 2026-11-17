@php
    use App\Support\Trail;

    /*
     * Trilha de assinaturas no modelo da identidade visual v2 (docs/identidade-visual/11-assinatura-e-evidencias/modelo-pdf:
     * A4, medidas em px a 96 px/pol., como no modelo). Dois usos:
     * - $mode = 'trail': páginas anexadas ao fim do documento assinado (PdfService::renderFinal, antes do SHA-256).
     * - $mode = 'certificate' (padrão): comprovante de conclusão do pacote ZIP, com as provas de integridade e, quando
     *   houver, o selo ICP-Brasil aplicado em seguida (SealService).
     * Página 1: documento e assinaturas; página 2: histórico, certificação e validade jurídica; página 3: anexos.
     * Os números de página ("Página X de Y" e "Y desta trilha") são desenhados pelo PdfService sobre os marcadores
     * invisíveis data-numero="rodape" e data-numero="total".
     * Caixas e cartões com o mesmo raio nos quatro cantos, sem o canto reto do modelo (17/11/2026); o selo segue só com
     * as linhas de cima e da esquerda.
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
    $logo = \App\Support\Branding::logoDataUri() ?? Trail::svg(public_path('brand/odsign-horizontal-cor.svg'));
    $symbol = Trail::svg(public_path('brand/odsign-simbolo-ultramar.svg'));
    $docNames = $envelope->documents->pluck('name')->implode(', ');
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
    $bare = fn (string $url) => preg_replace('#^https?://#', '', $url);
    $terms = 'https://'.config('site.domain').'/termos-de-uso';
    $ts = $timestamp ?? null;
    $tsIssued = $ts && $ts->isIssued();
    $fmt = fn ($d) => $d ? $d->copy()->timezone($tz)->format('d/m/Y H:i:s') : '—';
    $completedMeta = $events->firstWhere('action', 'completed')?->meta ?? [];
    $trailEmbedded = (bool) ($completedMeta['trail'] ?? false);
    // Assinatura digital ICP-Brasil da operadora: no documento (trilha, $icp) ou no comprovante a selar ($seal).
    $icpSeal = $isTrail ? ($icp ?? null) : ($seal ?? null);
    $showBrand = $icpSeal && empty($icpSeal['development']) && ($isTrail ? ! empty($icpSeal['brand']) : \App\Services\Proofs\SealService::showBrand());
    $brand = $showBrand ? Trail::svg(resource_path('brand/icp-brasil/icp-brasil-vertical-positiva.svg')) : null;
    // Nomes em negrito no histórico: participantes, remetente e quem agiu pelo app.
    $names = $envelope->recipients->pluck('name')->push($envelope->sender?->name)->merge($events->pluck('actor_name'))->reject(fn ($n) => in_array($n, ['Sistema', null], true));
    $rows = $events->map(fn ($a) => ['when' => $a->created_at, 'text' => Trail::describe($a, $envelope, false), 'ip' => Trail::ip($a, $envelope)]);
    if ($isTrail && ! $events->contains('action', 'completed')) {
        $rows->push(['when' => $generated, 'text' => "Processo de assinatura concluído para o envelope número {$id}.", 'ip' => null]);
    }
    // Falha do armazenamento (S3 fora do ar) interrompe a geração com DocumentStorageException: a conclusão é refeita
    // depois (envelopes:process-schedules), em vez de gravar o documento assinado sem a assinatura desenhada.
    $signature = function ($r) use ($envelope, $storage) {
        $drawn = $r->signature_path && $r->type !== 'viewer' && ($r->authMethod() === null || $r->authMethod() === 'signature' || $envelope->fields->where('recipient_id', $r->id)->whereIn('type', ['signature', 'initials'])->isNotEmpty());
        if (! $drawn) {
            return null;
        }
        $bytes = $storage->get($r->signature_path);

        return ['uri' => Trail::dataUri('image/png', $bytes), 'sha' => hash('sha256', $bytes)];
    };
    $sigs = $people->mapWithKeys(fn ($r) => [$r->id => $signature($r)]);
    $annexes = $people->filter(fn ($r) => $r->identityDocuments->isNotEmpty() || $sigs[$r->id]);
    // Documentos pedidos a quem assina: a trilha lista nome e SHA-256; os arquivos ficam só com o remetente.
    $uploads = $people->flatMap(fn ($r) => $r->attachments->map(fn ($a) => ['who' => $r->name, 'what' => collect(\App\Services\SignerAttachments::requests($r))->firstWhere('id', $a->request_id)['name'] ?? 'Documento', 'file' => $a]));
    $images = $annexes->sum(fn ($r) => $r->identityDocuments->count() + ($sigs[$r->id] ? 1 : 0));
    $plural = fn (int $n, string $one, string $many) => $n.' '.($n === 1 ? $one : $many);
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>{{ $isTrail ? 'Trilha de assinaturas' : 'Comprovante de conclusão' }} — {{ $id }}</title>
<style>
    {{-- Mona Sans (resources/fonts): Regular no normal, SemiBold no negrito e Medium como TrilhaMedia (o DomPDF só conhece
         normal e negrito por família). --}}
    @font-face { font-family: 'Trilha'; font-style: normal; font-weight: normal; src: url('{{ resource_path('fonts/MonaSans-Regular.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Trilha'; font-style: italic; font-weight: normal; src: url('{{ resource_path('fonts/MonaSans-Italic.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Trilha'; font-style: normal; font-weight: bold; src: url('{{ resource_path('fonts/MonaSans-SemiBold.ttf') }}') format('truetype'); }
    @font-face { font-family: 'TrilhaMedia'; font-style: normal; font-weight: normal; src: url('{{ resource_path('fonts/MonaSans-Medium.ttf') }}') format('truetype'); }
    /* A4 = 794 × 1123 px. Cabeçalho a 52 px do topo, conteúdo a partir de 123 px, rodapé a 34 px da base. */
    @page { margin: 123px 72px 84px 72px; }
    * { font-family: 'Trilha', 'DejaVu Sans', sans-serif; }
    body { margin: 0; color: #0E132F; font-size: 10.5px; line-height: 15px; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; padding: 0; }
    b { font-weight: bold; }
    a { color: #2F4BE3; text-decoration: none; }
    .md { font-family: 'TrilhaMedia', 'DejaVu Sans', sans-serif; }
    .muted { color: #575D6F; }
    .keep { page-break-inside: avoid; }
    .newpage { page-break-before: always; }

    #header { position: fixed; top: -71px; left: 0; right: 0; height: 30px; padding-bottom: 14px; border-bottom: 1px solid #DADCE3; }
    #header td { vertical-align: bottom; }
    #header img { height: 20px; }
    #header .t { font-size: 11.5px; line-height: 16px; font-weight: bold; text-align: right; }
    #header .s { font-size: 10px; line-height: 14px; color: #575D6F; text-align: right; }
    #footer { position: fixed; bottom: -50px; left: 0; right: 0; height: 12px; padding-top: 10px; border-top: 1px solid #DADCE3; font-size: 9.5px; line-height: 12px; color: #575D6F; }
    /* Imagens e inline-blocks com vertical-align em comprimento: o DomPDF os posiciona pela altura inteira da fonte (1,41 em
       na Mona Sans), não pela linha de base; os valores abaixo somam 0,21 × o corpo do texto para ficarem onde o modelo põe. */
    #footer img { width: 10px; height: 10px; margin-right: 6px; vertical-align: 1px; }
    #footer .r { text-align: right; }

    .eyebrow { margin-top: 4px; font-size: 9.5px; line-height: 12px; font-weight: bold; letter-spacing: 0.1em; color: #575D6F; }
    h1 { margin: 8px 0 0; font-size: 22px; line-height: 28px; font-weight: bold; letter-spacing: -0.01em; }
    .status { margin-top: 10px; font-size: 11.5px; line-height: 16px; color: #3C4258; }
    .status .dot { display: inline-block; width: 9px; height: 9px; margin-right: 6px; background: #098356; border-radius: 4.5px; vertical-align: 2.4px; }
    .status b { color: #0E132F; }
    .meta { margin-top: 20px; font-size: 11px; line-height: 16px; }
    .meta td { padding: 0 12px 7px 0; }
    .meta .k { color: #575D6F; }
    .meta .k1 { width: 96px; }
    .meta .v1 { width: 205px; }
    .meta .k2 { width: 92px; }
    .meta .v2 { width: 209px; }

    .hash { margin-top: 13px; padding: 14px 16px; background: #F4F5F9; border-radius: 8px; }
    .hash td { vertical-align: middle; }
    .hash .k { font-size: 10px; line-height: 14px; color: #575D6F; }
    .hash .v { margin-top: 2px; font-size: 10.5px; line-height: 15px; word-break: break-all; }
    .hash .u { margin-top: 9px; font-size: 10px; line-height: 14px; color: #575D6F; }
    .hash .u b { color: #2F4BE3; }
    .hash .txt { width: 524px; }
    .hash .qr { width: 72px; padding-left: 22px; }
    .hash .qr img { width: 72px; height: 72px; }

    .h2 { margin-top: 28px; padding-bottom: 9px; border-bottom: 1.5px solid #0E132F; }
    .h2 td { vertical-align: bottom; }
    .h2 h2 { margin: 0; font-size: 15px; line-height: 20px; font-weight: bold; }
    .h2 .r { text-align: right; font-size: 10.5px; line-height: 20px; color: #575D6F; }
    .newpage .h2.first, .h2.first { margin-top: 0; }

    .sig { border-bottom: 1px solid #DADCE3; page-break-inside: avoid; }
    .sig > tbody > tr > td, .sig > tr > td { padding: 16px 0 15px; }
    .sig .l { width: 370px; padding-right: 28px; }
    .sig .s { width: 252px; }
    .sig .n { font-size: 13.5px; line-height: 18px; font-weight: bold; }
    .sig .rc { margin-top: 1px; color: #575D6F; }
    .kv { margin-top: 9px; }
    .kv td { padding-bottom: 3px; }
    .kv .k { width: 84px; color: #575D6F; }
    .kv .v { width: 286px; }

    .selo { width: 238px; border-top: 1.5px solid #0E132F; border-left: 1.5px solid #0E132F; padding: 9px 0 1px 12px; }
    .selo-t { font-size: 8.5px; line-height: 12px; font-weight: bold; letter-spacing: 0.1em; color: #575D6F; }
    .selo-t img { width: 12px; height: 12px; margin-right: 6px; vertical-align: -0.2px; }
    .selo-sig { width: 226px; margin-top: 4px; }
    .selo-sig td { height: 43px; vertical-align: bottom; border-bottom: 1px solid #C9CDD8; }
    .selo-sig img { max-height: 42px; max-width: 226px; }
    .selo-n { margin-top: 6px; font-size: 14px; line-height: 18px; font-weight: bold; letter-spacing: -0.005em; }
    .selo-m { margin-top: 1px; font-size: 10.5px; line-height: 14px; color: #3C4258; }
    .selo-f { margin-top: 5px; font-family: 'TrilhaMedia', 'DejaVu Sans', sans-serif; font-size: 9.5px; line-height: 12px; color: #575D6F; }

        .log td { padding: 4.5px 0; border-bottom: 1px solid #E6E7EC; }
    .log .t { width: 118px; color: #575D6F; }
    .log .d { width: 416px; padding-right: 12px; }
    .log .ip { width: 104px; text-align: right; color: #575D6F; }

    .cert { margin-top: 16px; padding: 16px 18px; border: 1px solid #DADCE3; border-radius: 8px; }
    .cert .icon { width: 62px; padding-right: 20px; }
    .cert .body { width: 530px; }
    .cert .icon img.icp { width: 62px; margin-top: 2px; }
    .cert .icon img.sym { width: 30px; margin-top: 2px; }
    .cert h3 { margin: 0; font-size: 12.5px; line-height: 17px; font-weight: bold; }
    .cert p { margin: 3px 0 0; color: #3C4258; }
    .cert .kv { margin-top: 10px; }
    .cert .kv .k { width: 124px; }
    .cert .kv .v { width: 406px; }
    .dev { margin-top: 8px; font-weight: bold; color: #0E132F; }
    .legal { margin-top: 16px; line-height: 16px; color: #3C4258; }
    .legal p { margin: 0 0 8px; }
    .legal b { color: #0E132F; }

    .proof { margin-top: 12px; padding: 12px 16px; border: 1px solid #DADCE3; border-radius: 8px; page-break-inside: avoid; color: #3C4258; }
    .proof .t { font-size: 11.5px; line-height: 16px; font-weight: bold; color: #0E132F; }
    .proof .q { margin: 4px 0; font-style: italic; }

    .intro { margin: 12px 0 0; line-height: 16px; color: #3C4258; }
    .anx { margin-top: 20px; page-break-inside: avoid; }
    .anx + .anx { margin-top: 28px; }
    .anx-h td { vertical-align: bottom; }
    .anx-h .w { font-size: 12.5px; line-height: 17px; font-weight: bold; }
    .anx-h .r { text-align: right; color: #575D6F; padding-left: 12px; }
    .fotos { margin-top: 10px; }
    .fotos .c { width: 317px; }
    .fotos .gap { width: 16px; }
    .foto { border: 1px solid #DADCE3; border-radius: 8px; }
    .foto .img { height: 196px; text-align: center; vertical-align: middle; background: #F4F5F9; border-radius: 7px 7px 0 0; }
    .foto .img.sig { background: #FFFFFF; }
    .foto .img img { max-width: 293px; max-height: 188px; }
    .foto .img.alta { height: 360px; }
    .foto .img.alta img { max-height: 352px; }
    .foto .cap { padding: 8px 11px 9px; border-top: 1px solid #E6E7EC; font-size: 10px; line-height: 14px; color: #575D6F; }
    .foto .cap b { display: block; font-size: 10.5px; line-height: 15px; color: #0E132F; }
</style>
</head>
<body>
<div id="header">
    <table>
        <tr>
            <td><img src="{{ $logo }}" alt="{{ $app }}"></td>
            <td>
                <div class="t">{{ $isTrail ? 'Trilha de assinaturas' : 'Comprovante de conclusão' }}</div>
                <div class="s">{{ $isTrail ? 'Gerada' : 'Gerado' }} em {{ Trail::dayAt($generated, $tz) }} · {{ Trail::zoneLabel($tz, $generated) }}@if (Trail::version()) · {{ Trail::version() }}@endif</div>
            </td>
        </tr>
    </table>
</div>
<div id="footer">
    <table>
        <tr>
            <td>@if ($symbol)<img src="{{ $symbol }}" alt="">@endif{{ $app }} · Envelope {{ $id }}</td>
            <td class="r"><span data-numero="rodape" style="visibility: hidden">Página 88 de 88 {{ $isTrail ? 'da trilha' : 'do comprovante' }}</span></td>
        </tr>
    </table>
</div>

{{-- Página 1 · documento e assinaturas --}}
<div class="eyebrow">DOCUMENTO</div>
<h1>{{ $docNames ?: $envelope->subject }}</h1>
<div class="status"><span class="dot"></span><b>{{ $isTrail ? 'Concluído' : $envelope->statusLabel() }}</b>@if ($signers->isNotEmpty()) · {{ $signed }} de {{ $plural($signers->count(), 'assinatura', 'assinaturas') }}@endif</div>
<table class="meta">
    <tr><td class="k">Envelope</td><td class="md" colspan="3">{{ $id }}</td></tr>
    @if ($envelope->subject && $docNames !== $envelope->subject)
        <tr><td class="k">Assunto</td><td class="md" colspan="3">{{ $envelope->subject }}</td></tr>
    @endif
    <tr><td class="k">Remetente</td><td class="md" colspan="3">{{ $envelope->sender?->name }}@if ($envelope->sender?->email) · {{ $envelope->sender->email }}@endif</td></tr>
    <tr>
        <td class="k k1">Conta</td><td class="md v1">{{ $envelope->account?->name ?? '—' }}</td>
        <td class="k k2">Páginas</td>
        <td class="md v2">{{ $pages }} do documento + @if ($isTrail)<span data-numero="total" style="visibility: hidden">88 desta trilha</span>@else{{ $trailEmbedded ? 'trilha de assinaturas' : '—' }}@endif</td>
    </tr>
    <tr>
        <td class="k k1">Criado em</td><td class="md v1">{{ $at($envelope->created_at) }}</td>
        <td class="k k2">Concluído em</td><td class="md v2">{{ $at($isTrail ? $generated : $envelope->completed_at) }}</td>
    </tr>
</table>
<div class="hash">
    <table>
        <tr>
            <td class="txt">
                <div class="k">Hash SHA-256 do documento original</div>
                <div class="v md">{{ $envelope->original_sha256 ?? '—' }}</div>
                @unless ($isTrail)
                    <div class="k" style="margin-top: 9px">Hash SHA-256 do documento assinado</div>
                    <div class="v md">{{ $envelope->final_sha256 ?? '—' }}</div>
                @endunless
                <div class="u">Confira a autenticidade em <a href="{{ $qrTarget }}"><b>{{ $bare($qrTarget) }}</b></a>{{ $isTrail ? ' enviando este arquivo em PDF.' : '.' }}</div>
            </td>
            <td class="qr"><img src="{{ Trail::qr($qrTarget) }}" alt="QR Code para {{ $bare($qrTarget) }}"></td>
        </tr>
    </table>
</div>

<table class="h2">
    <tr><td><h2>Assinaturas</h2></td>@if ($signers->isNotEmpty())<td class="r">{{ $signed }} de {{ $signers->count() }} {{ $signers->count() === 1 ? 'concluída' : 'concluídas' }}</td>@endif</tr>
</table>
@forelse ($people as $r)
    @php
        $viewer = $r->type === 'viewer';
        $auth = $r->authEvidence() ?? ($viewer ? 'Visualização com link pessoal' : 'Assinatura eletrônica nos campos do documento');
    @endphp
    <table class="sig">
        <tr>
            <td class="l">
                <div class="n">{{ $r->name }}</div>
                @if ($rc = Trail::roleContact($r))<div class="rc">{{ $rc }}</div>@endif
                <table class="kv">
                    @if ($role = Trail::roleLine($r))<tr><td class="k">Papel</td><td class="md v">{{ $role }}</td></tr>@endif
                    <tr><td class="k">Autenticação</td><td class="md v">{{ $auth }}</td></tr>
                    @if ($r->tax_id)<tr><td class="k">{{ \App\Support\TaxId::label($r->tax_id) }}</td><td class="md v">{{ \App\Support\TaxId::format($r->tax_id) }}</td></tr>@endif
                    @if ($rub = Trail::initialsLine($r, $envelope, $tz))<tr><td class="k">Rubrica</td><td class="md v">{{ $rub }}</td></tr>@endif
                    @if ($docsSent = Trail::attachmentsLine($r))<tr><td class="k">Documentos</td><td class="md v">{{ $docsSent }}</td></tr>@endif
                    @unless ($isTrail)<tr><td class="k">Método</td><td class="md v">{{ $r->methodLabel() }}</td></tr>@endunless
                    <tr><td class="k">{{ $viewer ? 'Visualizou em' : 'Assinou em' }}</td><td class="md v">{{ $at($r->signed_at) }}</td></tr>
                    @if ($r->signed_ip)<tr><td class="k">IP</td><td class="md v">{{ $r->signed_ip }}</td></tr>@endif
                    @if ($browser = Trail::browser($r->signed_user_agent))<tr><td class="k">Navegador</td><td class="md v">{{ $browser }}</td></tr>@endif
                </table>
            </td>
            <td class="s">
                @include('pdf.partials.selo', ['label' => Trail::sealLabel($r), 'name' => $r->name, 'method' => Trail::sealMethod($r, (bool) $sigs[$r->id]), 'when' => $at($r->signed_at), 'id' => $r->signature_hash, 'image' => $sigs[$r->id]['uri'] ?? null])
            </td>
        </tr>
    </table>
@empty
    <p class="muted" style="margin-top: 16px">Nenhum participante concluiu.</p>
@endforelse

{{-- Página 2 · histórico, provas (comprovante) e certificação --}}
<div class="newpage">
    <div class="keep">
        <table class="h2 first"><tr><td><h2>Histórico do envelope</h2></td><td class="r">{{ $plural($rows->count(), 'evento', 'eventos') }}</td></tr></table>
        @if ($first = $rows->first())
            <table class="log"><tr><td class="t">{{ $at($first['when']) }}</td><td class="d">{{ Trail::emphasize($first['text'], $names) }}</td><td class="ip">{{ $first['ip'] ?? '—' }}</td></tr></table>
        @endif
    </div>
    <table class="log">
        @foreach ($rows->slice(1) as $row)
            <tr><td class="t">{{ $at($row['when']) }}</td><td class="d">{{ Trail::emphasize($row['text'], $names) }}</td><td class="ip">{{ $row['ip'] ?? '—' }}</td></tr>
        @endforeach
    </table>

    @unless ($isTrail)
        <table class="h2"><tr><td><h2>Provas de integridade</h2></td></tr></table>
        <div class="proof">
            <div class="t">Contrato final</div>
            ID do envelope <b>{{ $id }}</b> · SHA-256 dos bytes exatos do PDF final entregue (documento e trilha): <span class="md">{{ $envelope->final_sha256 ?? '—' }}</span>
            @if (! empty($completedMeta['icp']))<br>{{ $events->firstWhere('action', 'document_sealed')?->description ?? 'Documento assinado digitalmente com o certificado ICP-Brasil da operadora' }}, na conclusão, antes do SHA-256 acima (o carimbo do tempo cobre o arquivo já assinado).@endif
        </div>
        <div class="proof">
            <div class="t">Carimbo do tempo independente — FreeTSA (RFC 3161)</div>
            @if ($tsIssued)
                <p class="q">A FreeTSA atesta que esta versão do documento já existia na data e hora indicadas. O horário de aceite de cada participante consta na trilha do envelope.</p>
                Emitido pela FreeTSA em <b>{{ $ts->issued_at->copy()->timezone('UTC')->format('d/m/Y H:i:s') }} UTC</b> ({{ $fmt($ts->issued_at) }} {{ $tz }}) · série {{ strtoupper((string) $ts->meta('serial')) }} · política {{ $ts->meta('policy') }} · resumo SHA-256 do contrato final.<br>
                Autoridade independente da ICP-Brasil. O arquivo .tsr acompanha o pacote ZIP do envelope para verificação independente (openssl ts -verify).
            @elseif ($ts && $ts->status === 'failed')
                Não emitido até a geração deste comprovante: {{ $ts->last_error }} A situação atualizada fica na verificação: {{ $verifyUrl }}
            @elseif ($ts)
                Pendente: solicitado à FreeTSA e ainda não emitido em {{ $fmt(now()) }}. A data e hora do carimbo serão as informadas pela FreeTSA na emissão (independente da ICP-Brasil); a situação atualizada fica na verificação: {{ $verifyUrl }}
            @else
                Não aplicado a este envelope.
            @endif
        </div>
        <div class="proof">
            <div class="t">Selo eletrônico ICP-Brasil do ODSign</div>
            @if (! empty($seal))
                <p class="q">Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade. O SHA-256 vincula o comprovante à versão final do contrato.</p>
                Emitente: <b>{{ $seal['subject_name'] }}</b> · CNPJ {{ $cnpj($seal['cnpj']) }} · AC emissora: {{ $seal['issuer_name'] }} · certificado válido até {{ $seal['not_after']?->format('d/m/Y') }}<br>
                Assinatura digital PAdES{{ ! empty($seal['policy']) ? ' ('.$seal['policy'].')' : '' }} aplicada a este PDF como última operação; confira no leitor de PDF ou no verificador do ITI.
                @if (! empty($seal['development']))<div class="dev">CREDENCIAL DE DESENVOLVIMENTO — fictícia, sem validade jurídica (não é ICP-Brasil).</div>@endif
            @elseif (($sealProof ?? null) && $sealProof->status !== 'issued')
                {{ $sealProof->status === 'failed' ? 'Não aplicado: '.$sealProof->last_error : 'Pendente: este arquivo ainda não tem o selo; a versão selada substitui esta assim que emitida.' }}
            @else
                Este comprovante não tem selo eletrônico.
            @endif
        </div>
    @endunless

    @if ($uploads->isNotEmpty())
        <div class="keep">
            <table class="h2"><tr><td><h2>Documentos enviados pelos participantes</h2></td><td class="r">{{ $plural($uploads->count(), 'arquivo', 'arquivos') }}</td></tr></table>
            <p class="intro">Pedidos pelo remetente e enviados antes da assinatura. Os arquivos ficam guardados no envelope, com acesso só do remetente e dos administradores da conta; o SHA-256 identifica cada um.</p>
        </div>
        <table class="log">
            @foreach ($uploads as $u)
                <tr>
                    <td class="t">{{ $at($u['file']->created_at) }}</td>
                    <td class="d"><b>{{ $u['who'] }}</b> · {{ $u['what'] }} · {{ $u['file']->name }} ({{ \App\Support\Trail::size($u['file']->size) }})<br><span class="muted">SHA-256 <span class="md">{{ $u['file']->sha256 }}</span></span></td>
                    <td class="ip">{{ $u['file']->ip ?? '—' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <div class="keep">
        <table class="h2"><tr><td><h2>Certificação e validade jurídica</h2></td></tr></table>
        <div class="cert">
            <table>
                <tr>
                    <td class="icon">@if ($brand)<img class="icp" src="{{ $brand }}" alt="ICP-Brasil">@elseif ($symbol)<img class="sym" src="{{ $symbol }}" alt="">@endif</td>
                    <td class="body">
                        @if ($icpSeal)
                            <h3>{{ $isTrail ? 'Documento assinado digitalmente com certificado ICP-Brasil.' : 'Comprovante selado digitalmente com certificado ICP-Brasil.' }}</h3>
                            <p>A assinatura digital da plataforma foi aplicada a este PDF como última operação e garante a integridade do arquivo.</p>
                            <table class="kv">
                                <tr><td class="k">Titular</td><td class="md v">{{ $icpSeal['subject_name'] }} (CNPJ {{ $cnpj($icpSeal['cnpj']) }})</td></tr>
                                <tr><td class="k">Certificado emitido por</td><td class="md v">{{ $icpSeal['issuer_name'] }}</td></tr>
                                <tr><td class="k">Como verificar</td><td class="md v">No leitor de PDF, em validar.iti.gov.br ou em {{ $bare($verifyPage) }}, enviando {{ $isTrail ? 'este arquivo em PDF' : 'este comprovante ou o documento assinado em PDF' }}</td></tr>
                            </table>
                            @if (! empty($icpSeal['development']))<div class="dev">CREDENCIAL DE DESENVOLVIMENTO — fictícia, sem validade jurídica (não é ICP-Brasil).</div>@endif
                        @else
                            <h3>Documento assinado eletronicamente com validade jurídica.</h3>
                            <table class="kv">
                                <tr><td class="k">Como verificar</td><td class="md v">Em {{ $bare($verifyPage) }}, enviando {{ $isTrail ? 'este arquivo em PDF' : 'este comprovante ou o documento assinado em PDF' }}</td></tr>
                            </table>
                        @endif
                    </td>
                </tr>
            </table>
        </div>
    </div>
    <div class="legal">
        @if ($icpSeal)
            <p>As assinaturas dos participantes são eletrônicas e têm validade jurídica prevista na <b>Lei nº 14.063/2020 (art. 4º)</b> e na <b>Medida Provisória nº 2.200-2/2001 (art. 10, § 2º)</b>;
                a assinatura digital ICP-Brasil identifica quem emitiu este arquivo e garante a sua integridade. Nenhum participante assinou com o próprio certificado ICP-Brasil.</p>
        @else
            <p>As assinaturas eletrônicas têm validade jurídica prevista na <b>Lei nº 14.063/2020 (art. 4º)</b> e na <b>Medida Provisória nº 2.200-2/2001 (art. 10, § 2º)</b>.
                Nenhum participante assinou com o próprio certificado ICP-Brasil.</p>
        @endif
        <p>Esta trilha de assinaturas é exclusiva e deve ser considerada parte do envelope nº {{ $id }}, com os efeitos previstos nos
            Termos de Uso do {{ $app }}, disponíveis em {{ $terms }}. Datas, horários, endereços IP e navegadores foram registrados a cada etapa;
            qualquer alteração no arquivo assinado invalida a verificação pelo SHA-256.</p>
    </div>
</div>

{{-- Página 3 · anexos de autenticação --}}
@if ($annexes->isNotEmpty())
    <div class="newpage">
        <table class="h2 first"><tr><td><h2>Anexos de autenticação</h2></td><td class="r">{{ $plural($images, 'imagem', 'imagens') }}</td></tr></table>
        <p class="intro">Imagens registradas durante a autenticação dos participantes, com o hash SHA-256 de cada arquivo. As imagens originais ficam guardadas no envelope.</p>
        @foreach ($annexes as $r)
            @php
                $sides = $r->identityDocuments->where('side', '!=', 'selfie')->sortBy(fn ($d) => $d->side === 'back' ? 1 : 0)->values();
                $selfies = $r->identityDocuments->where('side', 'selfie')->values();
                $sig = $sigs[$r->id];
            @endphp
            @if ($sides->isNotEmpty())
                <div class="anx">
                    <table class="anx-h"><tr><td class="w">Documento pessoal · {{ $r->name }}</td><td class="r">Fotografado pela câmera do navegador em {{ $at($sides->first()->created_at) }}</td></tr></table>
                    <table class="fotos">
                        <tr>
                            @foreach ($sides as $i => $doc)
                                @if ($i > 0)<td class="gap"></td>@endif
                                <td class="c">
                                    <div class="foto">
                                        <table><tr><td class="img">@if ($photo = Trail::photo($doc))<img src="{{ $photo }}" alt="{{ $doc->sideLabel() }} do documento pessoal">@endif</td></tr></table>
                                        <div class="cap"><b>{{ $doc->typeLabel() }} · {{ $doc->side === 'back' ? 'verso' : 'frente' }}</b>SHA-256 <span class="md">{{ Trail::shortHash($doc->sha256) }}</span></div>
                                    </div>
                                </td>
                            @endforeach
                            @if ($sides->count() === 1)<td class="gap"></td><td class="c"></td>@endif
                        </tr>
                    </table>
                </div>
            @endif
            @foreach ($selfies as $doc)
                <div class="anx">
                    <table class="anx-h"><tr><td class="w">Selfie com documento · {{ $r->name }}</td><td class="r">Tirada pela câmera frontal do navegador em {{ $at($doc->created_at) }}</td></tr></table>
                    <table class="fotos">
                        <tr>
                            <td class="c">
                                <div class="foto">
                                    <table><tr><td class="img alta">@if ($photo = Trail::photo($doc))<img src="{{ $photo }}" alt="Selfie com o documento pessoal">@endif</td></tr></table>
                                    <div class="cap"><b>Selfie · {{ $doc->typeLabel() }}</b>Rosto detectado na moldura e documento ao lado · SHA-256 <span class="md">{{ Trail::shortHash($doc->sha256) }}</span></div>
                                </div>
                            </td>
                            <td class="gap"></td><td class="c"></td>
                        </tr>
                    </table>
                </div>
            @endforeach
            @if ($sig)
                @php
                    [$what, $how] = match ($r->authMethod() === 'signature' ? 'draw' : $r->signature_type) {
                        'style' => ['Assinatura adotada', 'Estilo pré-selecionado, adotado em'],
                        'upload' => ['Assinatura carregada', 'Imagem carregada em'],
                        default => ['Assinatura desenhada', 'Desenhada na tela em'],
                    };
                @endphp
                <div class="anx">
                    <table class="anx-h"><tr><td class="w">{{ $what }} · {{ $r->name }}</td><td class="r">{{ $how }} {{ $at($r->signed_at) }}</td></tr></table>
                    <table class="fotos">
                        <tr>
                            <td class="c">
                                <div class="foto">
                                    <table><tr><td class="img sig"><img src="{{ $sig['uri'] }}" alt="Assinatura de {{ $r->name }}"></td></tr></table>
                                    <div class="cap"><b>Imagem da assinatura</b>SHA-256 <span class="md">{{ Trail::shortHash($sig['sha']) }}</span></div>
                                </div>
                            </td>
                            <td class="gap"></td><td class="c"></td>
                        </tr>
                    </table>
                </div>
            @endif
        @endforeach
    </div>
@endif
</body>
</html>
