@php
    use App\Support\Trail;

    /*
     * Trilha de assinaturas no layout do log da Clicksign. Dois usos:
     * - $mode = 'trail': páginas anexadas ao fim do documento assinado (PdfService::renderFinal, antes do SHA-256).
     * - $mode = 'certificate' (padrão): comprovante de conclusão do pacote ZIP, com as provas de integridade e, quando
     *   houver, o selo ICP-Brasil aplicado em seguida (SealService).
     */
    $mode = $mode ?? 'certificate';
    $isTrail = $mode === 'trail';
    $tz = $envelope->sender?->timezone ?: \App\Support\Dates::tz();
    $fmt = fn ($d) => $d ? $d->copy()->timezone($tz)->format('d/m/Y H:i:s') : '—';
    $storage = app(\App\Services\Storage\DocumentStorage::class);
    // Falha do armazenamento (S3 fora do ar) interrompe a geração com DocumentStorageException: a conclusão é refeita
    // depois (envelopes:process-schedules), em vez de gravar o documento assinado sem a assinatura desenhada.
    $png = fn ($path) => $path ? 'data:image/png;base64,'.base64_encode($storage->get($path)) : null;
    $envelope->loadMissing(['recipients.identityDocuments', 'documents', 'auditEvents', 'sender', 'fields']);
    $id = strtoupper($envelope->id);
    $generated = $completedAt ?? now();
    $logo = \App\Support\Branding::logoDataUri();
    if (! $logo && is_file(public_path('email/logo.png'))) {
        $logo = Trail::dataUri('image/png', (string) file_get_contents(public_path('email/logo.png')));
    }
    $symbol = is_file(public_path('email/simbolo.png')) ? Trail::dataUri('image/png', (string) file_get_contents(public_path('email/simbolo.png'))) : null;
    $check = Trail::dataUri('image/svg+xml', \App\Support\SiteKit::iconSvg('circle-check', '#098356'));
    $docNames = $envelope->documents->pluck('name')->implode(', ');
    $pages = $envelope->documents->sum('pages');
    $people = Trail::participants($envelope);
    $withPhotos = $people->filter(fn ($r) => $r->identityDocuments->isNotEmpty());
    $events = $envelope->auditEvents;
    $cnpj = fn ($v) => \App\Support\Cnpj::format($v);
    $verifyUrl = $envelope->final_sha256 ? \App\Support\ShortLink::verify($envelope->final_sha256) : \App\Services\Notifier::url('verify.show');
    $verifyPage = \App\Services\Notifier::url('verify.show');
    $terms = 'https://'.config('site.domain').'/termos-de-uso';
    $ts = $timestamp ?? null;
    $tsIssued = $ts && $ts->isIssued();
    $completedMeta = $events->firstWhere('action', 'completed')?->meta ?? [];
    $trailEmbedded = (bool) ($completedMeta['trail'] ?? false);
    // Assinatura digital ICP-Brasil da operadora: no documento (trilha, $icp) ou no comprovante a selar ($seal).
    $icpSeal = $isTrail ? ($icp ?? null) : ($seal ?? null);
    $showBrand = $icpSeal && empty($icpSeal['development']) && ($isTrail ? ! empty($icpSeal['brand']) : \App\Services\Proofs\SealService::showBrand());
    $brandFile = resource_path('brand/icp-brasil/icp-brasil-vertical.png');
    $brand = $showBrand && is_file($brandFile) ? Trail::dataUri('image/png', (string) file_get_contents($brandFile)) : null;
    $sigLabel = ['style' => 'estilo pré-selecionado', 'draw' => 'desenhada na tela', 'upload' => 'imagem carregada'];
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>{{ $isTrail ? 'Trilha de assinaturas' : 'Comprovante de conclusão' }} — {{ $id }}</title>
<style>
    @font-face { font-family: 'Trilha'; font-style: normal; font-weight: normal; src: url('{{ resource_path('fonts/MuseoSans-300.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Trilha'; font-style: italic; font-weight: normal; src: url('{{ resource_path('fonts/MuseoSans-300-Italic.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Trilha'; font-style: normal; font-weight: bold; src: url('{{ resource_path('fonts/MuseoSans-700.ttf') }}') format('truetype'); }
    @page { margin: 96pt 40pt 74pt 40pt; }
    * { font-family: 'Trilha', 'DejaVu Sans', sans-serif; }
    body { font-size: 8.6pt; line-height: 1.38; color: #0E132F; margin: 0; }
    .mono { font-family: 'DejaVu Sans Mono', monospace; font-size: 7pt; word-break: break-all; }
    .muted { color: #575D6F; }
    a { color: #2F4BE3; text-decoration: underline; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; padding: 0; }
    hr { border: 0; border-top: 1.2pt solid #E4E3E4; margin: 14pt 0; }
    h1 { font-size: 14.5pt; margin: 0 0 3pt; line-height: 1.2; }
    h2 { font-size: 13pt; margin: 0 0 12pt; }
    #header { position: fixed; top: -66pt; left: 0; right: 0; height: 40pt; border-bottom: 1.2pt solid #E4E3E4; }
    #header img { max-height: 24pt; max-width: 150pt; }
    #header .info { text-align: right; font-size: 7.6pt; color: #575D6F; line-height: 1.4; }
    #footer { position: fixed; bottom: -50pt; left: 0; right: 0; height: 26pt; border-top: 1.2pt solid #E4E3E4; padding-top: 9pt; }
    #footer img { max-height: 13pt; max-width: 90pt; }
    #footer .id { font-size: 7pt; padding-left: 26pt; }
    .label { font-weight: bold; color: #575D6F; font-size: 7.6pt; }
    .signer { margin-bottom: 12pt; page-break-inside: avoid; }
    .signer .icon { width: 26pt; padding-top: 1pt; }
    .signer .name { font-weight: bold; font-size: 10.4pt; margin-bottom: 2pt; }
    .signer .line { margin-top: 1.5pt; }
    .sig { width: 190pt; padding-left: 10pt; }
    .sig .frame { border-left: 2pt solid #2F4BE3; padding: 1pt 0 1pt 7pt; }
    .sig .by { font-size: 6.6pt; font-weight: bold; }
    .sig img { max-height: 40pt; max-width: 170pt; margin-top: 2pt; }
    .stamp { background: #E9EEFF; padding: 5pt 7pt; margin-top: 2pt; }
    .stamp .t { color: #2F4BE3; font-size: 6.4pt; font-weight: bold; letter-spacing: 0.3pt; }
    .stamp .n { font-weight: bold; font-size: 9.6pt; }
    .stamp .h { color: #575D6F; font-size: 6.6pt; }
    .sigid { font-size: 6.4pt; margin-top: 2pt; color: #575D6F; }
    .log td { padding-bottom: 9pt; }
    .log .when { width: 122pt; color: #575D6F; padding-right: 12pt; }
    .valid .icon { width: 58pt; }
    .valid .icon img { width: 30pt; }
    /* Topo do logotipo na altura das maiúsculas da primeira linha (o título em negrito tem meia entrelinha acima). */
    .valid .icon img.icp { width: 44pt; margin-top: 5.9pt; }
    .valid b { color: #575D6F; font-size: 9pt; }
    .valid { color: #575D6F; }
    .exclusive { color: #575D6F; margin-top: 12pt; }
    .proof { border: 1pt solid #E4E3E4; padding: 6pt 8pt; margin-bottom: 7pt; page-break-inside: avoid; }
    .proof .t { font-weight: bold; font-size: 9pt; }
    .quote { font-style: italic; margin: 2pt 0; }
    .dev { background: #E9EEFF; padding: 1pt 4pt; font-weight: bold; }
    .annex { page-break-before: always; }
    .annex .who { font-weight: bold; font-size: 10.4pt; margin-top: 4pt; }
    .annex .kind { font-weight: bold; font-size: 7.6pt; letter-spacing: 0.3pt; margin: 12pt 0 4pt; }
    .annex .photo { width: 50%; padding-right: 12pt; }
    .annex .photo img { max-width: 230pt; max-height: 160pt; margin-top: 6pt; }
    .annex .photo.selfie img { max-height: 300pt; }
    .annex .cap { font-size: 7.4pt; color: #575D6F; }
</style>
</head>
<body>
<div id="header">
    <table>
        <tr>
            <td style="width:50%; vertical-align: middle;">@if ($logo)<img src="{{ $logo }}" alt="{{ config('app.name') }}">@else<b style="font-size:15pt; color:#2F4BE3">{{ config('app.name') }}</b>@endif</td>
            <td class="info" style="vertical-align: middle;">
                Datas e horários em {{ Trail::zone($tz) }}<br>
                {{ $isTrail ? 'Trilha gerada' : 'Comprovante gerado' }} em {{ Trail::longDate($generated, $tz) }}.@if (Trail::version()) Versão {{ Trail::version() }}.@endif
            </td>
        </tr>
    </table>
</div>
<div id="footer">
    <table>
        <tr>
            <td style="width:110pt; vertical-align: middle;">@if ($logo)<img src="{{ $logo }}" alt="">@else<b>{{ config('app.name') }}</b>@endif</td>
            <td class="id" style="vertical-align: middle;">{{ $id }}</td>
        </tr>
    </table>
</div>

@unless ($isTrail)
    <p class="muted" style="margin: 0 0 4pt; font-size: 8pt;"><b>Comprovante de conclusão</b> · {{ $envelope->statusLabel() }}</p>
@endunless
<h1>{{ $docNames ?: $envelope->subject }}</h1>
<div>Envelope número #{{ $id }}@if ($envelope->subject && $docNames !== $envelope->subject) · {{ $envelope->subject }}@endif</div>
<div class="muted" style="margin-top: 2pt;">{{ $pages }} {{ $pages === 1 ? 'página' : 'páginas' }}@if ($isTrail || $trailEmbedded) + trilha de assinaturas @endif · enviado por {{ $envelope->sender?->name }} ({{ $envelope->sender?->email }}) · conta {{ $envelope->account?->name }}</div>
<div style="margin-top: 3pt;"><span class="label">Hash do documento original (SHA256):</span> <span class="mono muted">{{ $envelope->original_sha256 ?? '—' }}</span></div>
@unless ($isTrail)
    <div style="margin-top: 1pt;"><span class="label">Hash do documento assinado (SHA256):</span> <span class="mono muted">{{ $envelope->final_sha256 ?? '—' }}</span></div>
    <div style="margin-top: 1pt;"><span class="label">Verificação:</span> <a href="{{ $verifyUrl }}">{{ $verifyUrl }}</a></div>
@endunless

<hr>
<h2>Assinaturas</h2>
@forelse ($people as $r)
    @php
        $drawn = $r->signature_path && $r->type !== 'viewer' && ($r->authMethod() === null || $r->authMethod() === 'signature' || $envelope->fields->where('recipient_id', $r->id)->whereIn('type', ['signature', 'initials'])->isNotEmpty());
        $image = $drawn ? $png($r->signature_path) : null;
    @endphp
    <table class="signer">
        <tr>
            <td class="icon"><img src="{{ $check }}" style="width:15pt; height:15pt;" alt=""></td>
            <td>
                <div class="name">{{ $r->name }}</div>
                @if (Trail::contact($r))<div class="line">{{ Trail::contact($r) }}</div>@endif
                @if ($r->taxIdLine())<div class="line">{{ $r->taxIdLine() }}</div>@endif
                <div class="line">{{ $r->authLabel() ? 'Autenticação: '.$r->authLabel() : ($r->type === 'viewer' ? 'Visualização com link pessoal' : 'Assinatura eletrônica nos campos do documento') }}</div>
                @if ($r->authEvidence())<div class="line muted">{{ $r->authEvidence() }}</div>@endif
                @unless ($isTrail)<div class="line muted">Método: {{ $r->methodLabel() }}</div>@endunless
                <div class="line">{{ $r->type === 'viewer' ? 'Visualizou e concluiu' : 'Assinou' }} em {{ Trail::at($r->signed_at, $tz) }}@if ($r->signed_ip) · IP {{ $r->signed_ip }}@endif</div>
            </td>
            <td class="sig">
                <div class="frame">
                    <div class="by">{{ $r->type === 'viewer' ? 'Visualizado por:' : 'Assinado por:' }}</div>
                    @if ($image)
                        <img src="{{ $image }}" alt="Assinatura de {{ $r->name }}">
                        <div class="sigid">Assinatura {{ $r->authMethod() === 'signature' ? 'manuscrita desenhada na tela' : ($sigLabel[$r->signature_type] ?? 'adotada') }}</div>
                    @else
                        <div class="stamp">
                            <div class="t">{{ $r->type === 'viewer' ? 'VISUALIZAÇÃO REGISTRADA' : 'ASSINADO ELETRONICAMENTE' }}</div>
                            <div class="n">{{ $r->name }}</div>
                            <div class="h">{{ match ($r->authMethod()) { 'email' => 'com token enviado por e-mail', 'sms' => 'com token enviado por SMS', 'whatsapp' => 'com token enviado pelo WhatsApp', 'document' => 'com documento pessoal fotografado', 'selfie' => 'com selfie e documento pessoal', default => 'com link pessoal e aceite do termo' } }}</div>
                        </div>
                    @endif
                    @if ($r->signature_hash)<div class="sigid mono">ID {{ $r->signature_hash }}</div>@endif
                </div>
            </td>
        </tr>
    </table>
@empty
    <p class="muted">Nenhum participante concluiu.</p>
@endforelse

<hr>
<h2>Log</h2>
<table class="log">
    @foreach ($events as $a)
        <tr>
            <td class="when">{{ Trail::when($a->created_at, $tz) }}</td>
            <td>{{ Trail::describe($a, $envelope) }}</td>
        </tr>
    @endforeach
    @if ($isTrail && ! $events->contains('action', 'completed'))
        <tr>
            <td class="when">{{ Trail::when($generated, $tz) }}</td>
            <td>Processo de assinatura concluído para o envelope número {{ $id }}.</td>
        </tr>
    @endif
</table>

@unless ($isTrail)
    <hr>
    <h2>Provas de integridade</h2>
    <div class="proof">
        <span class="t">Contrato final</span><br>
        ID do envelope <b>{{ $id }}</b> · SHA-256 dos bytes exatos do PDF final entregue (documento e trilha): <span class="mono">{{ $envelope->final_sha256 ?? '—' }}</span>
        @if (! empty($completedMeta['icp']))<br><span class="muted">{{ $events->firstWhere('action', 'document_sealed')?->description ?? 'Documento assinado digitalmente com o certificado ICP-Brasil da operadora' }}, na conclusão, antes do SHA-256 acima (o carimbo do tempo cobre o arquivo já assinado).</span>@endif
    </div>
    <div class="proof">
        <span class="t">Carimbo do tempo independente — FreeTSA (RFC 3161)</span><br>
        @if ($tsIssued)
            <p class="quote">A FreeTSA atesta que esta versão do documento já existia na data e hora indicadas. O horário de aceite de cada participante consta na trilha do envelope.</p>
            Emitido pela FreeTSA em <b>{{ $ts->issued_at->copy()->timezone('UTC')->format('d/m/Y H:i:s') }} UTC</b> ({{ $fmt($ts->issued_at) }} {{ $tz }}) · série {{ strtoupper((string) $ts->meta('serial')) }} · política {{ $ts->meta('policy') }} · resumo SHA-256 do contrato final.<br>
            <span class="muted">Autoridade independente da ICP-Brasil. O arquivo .tsr acompanha o pacote ZIP do envelope para verificação independente (openssl ts -verify).</span>
        @elseif ($ts && $ts->status === 'failed')
            <span class="muted">Não emitido até a geração deste comprovante: {{ $ts->last_error }} A situação atualizada fica na verificação: {{ $verifyUrl }}</span>
        @elseif ($ts)
            <span class="muted">Pendente: solicitado à FreeTSA e ainda não emitido em {{ $fmt(now()) }}. A data e hora do carimbo serão as informadas pela FreeTSA na emissão (independente da ICP-Brasil); a situação atualizada fica na verificação: {{ $verifyUrl }}</span>
        @else
            <span class="muted">Não aplicado a este envelope.</span>
        @endif
    </div>
    <div class="proof">
        <span class="t">Selo eletrônico ICP-Brasil do ODSign</span><br>
        @if (! empty($seal))
            <p class="quote">Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade. O SHA-256 vincula o comprovante à versão final do contrato.</p>
            Emitente: <b>{{ $seal['subject_name'] }}</b> · CNPJ {{ $cnpj($seal['cnpj']) }} · AC emissora: {{ $seal['issuer_name'] }} · certificado válido até {{ $seal['not_after']?->format('d/m/Y') }}<br>
            <span class="muted">Assinatura digital PAdES{{ ! empty($seal['policy']) ? ' ('.$seal['policy'].')' : '' }} aplicada a este PDF como última operação; confira no leitor de PDF ou no verificador do ITI.</span>
            @if (! empty($seal['development']))<br><span class="dev">CREDENCIAL DE DESENVOLVIMENTO — fictícia, sem validade jurídica (não é ICP-Brasil).</span>@endif
        @elseif (($sealProof ?? null) && $sealProof->status !== 'issued')
            <span class="muted">{{ $sealProof->status === 'failed' ? 'Não aplicado: '.$sealProof->last_error : 'Pendente: este arquivo ainda não tem o selo; a versão selada substitui esta assim que emitida.' }}</span>
        @else
            <span class="muted">Este comprovante não tem selo eletrônico.</span>
        @endif
    </div>
@endunless

<hr>
<table class="valid">
    <tr>
        <td class="icon">@if ($brand)<img class="icp" src="{{ $brand }}" alt="ICP-Brasil">@elseif ($symbol)<img src="{{ $symbol }}" alt="">@endif</td>
        <td>
            @if ($icpSeal)
                <b>{{ $isTrail ? 'Documento assinado digitalmente com certificado ICP-Brasil.' : 'Comprovante selado digitalmente com certificado ICP-Brasil.' }}</b><br>
                Assinatura digital de {{ $icpSeal['subject_name'] }} (CNPJ {{ $cnpj($icpSeal['cnpj']) }}), certificado emitido por {{ $icpSeal['issuer_name'] }}, aplicada a este PDF como última operação: confira no leitor de PDF ou em validar.iti.gov.br.<br>
                @if (! empty($icpSeal['development']))<span class="dev">CREDENCIAL DE DESENVOLVIMENTO — fictícia, sem validade jurídica (não é ICP-Brasil).</span><br>@endif
                Para conferir a validade, acesse <a href="{{ $verifyPage }}">{{ $verifyPage }}</a> e envie {{ $isTrail ? 'este arquivo em PDF' : 'este comprovante ou o documento assinado em PDF' }}.<br>
                As assinaturas dos participantes são eletrônicas e têm validade jurídica prevista na Lei nº 14.063/2020 (art. 4º) e na Medida Provisória nº 2.200-2/2001 (art. 10, § 2º);
                a assinatura digital ICP-Brasil identifica quem emitiu este arquivo e garante a sua integridade. Nenhum participante assinou com o próprio certificado ICP-Brasil.
            @else
                <b>Documento assinado eletronicamente com validade jurídica.</b><br>
                Para conferir a validade, acesse <a href="{{ $verifyPage }}">{{ $verifyPage }}</a> e envie {{ $isTrail ? 'este arquivo em PDF' : 'este comprovante ou o documento assinado em PDF' }}.<br>
                As assinaturas eletrônicas têm validade jurídica prevista na Lei nº 14.063/2020 (art. 4º) e na Medida Provisória nº 2.200-2/2001 (art. 10, § 2º).
                Nenhum participante assinou com o próprio certificado ICP-Brasil.
            @endif
        </td>
    </tr>
</table>
<p class="exclusive">
    Esta trilha de assinaturas é exclusiva e deve ser considerada parte do envelope nº {{ $id }}, com os efeitos previstos nos
    Termos de Uso do {{ config('app.name') }}, disponíveis em {{ $terms }}. Datas, horários, endereços IP e navegadores foram registrados a cada etapa;
    qualquer alteração no arquivo assinado invalida a verificação pelo SHA-256.
</p>

@if ($withPhotos->isNotEmpty())
    <div class="annex">
        <h2>Anexos</h2>
        @foreach ($withPhotos as $r)
            <div class="who">{{ $r->name }}</div>
            <div class="muted">Assinou o documento em {{ Trail::at($r->signed_at, $tz) }}</div>
            @php $selfies = $r->identityDocuments->where('side', 'selfie'); $sides = $r->identityDocuments->where('side', '!=', 'selfie'); @endphp
            @if ($sides->isNotEmpty())
                <div class="kind">DOCUMENTO PESSOAL ({{ mb_strtoupper($sides->first()->typeLabel()) }})</div>
                <table>
                    <tr>
                        @foreach ($sides as $doc)
                            <td class="photo">
                                <div class="cap">Foto {{ $doc->side === 'back' ? 'do verso' : 'da frente' }} do documento pessoal com hash SHA256 prefixo {{ substr($doc->sha256, 0, 6) }}(...)</div>
                                @if ($photo = Trail::photo($doc))<img src="{{ $photo }}" alt="{{ $doc->sideLabel() }} do documento pessoal">@endif
                                <div class="cap" style="margin-top: 4pt;">Fotografada pela câmera do navegador em {{ Trail::when($doc->created_at, $tz) }}</div>
                            </td>
                        @endforeach
                    </tr>
                </table>
            @endif
            @foreach ($selfies as $doc)
                <div class="kind">SELFIE COM DOCUMENTO PESSOAL ({{ mb_strtoupper($doc->typeLabel()) }})</div>
                <table>
                    <tr>
                        <td class="photo selfie">
                            <div class="cap">Selfie com o documento pessoal com hash SHA256 prefixo {{ substr($doc->sha256, 0, 6) }}(...)</div>
                            @if ($photo = Trail::photo($doc))<img src="{{ $photo }}" alt="Selfie com o documento pessoal">@endif
                            <div class="cap" style="margin-top: 4pt;">Tirada pela câmera frontal do navegador em {{ Trail::when($doc->created_at, $tz) }}, com o rosto detectado na moldura e o documento ao lado</div>
                        </td>
                        <td></td>
                    </tr>
                </table>
            @endforeach
        @endforeach
    </div>
@endif
</body>
</html>
