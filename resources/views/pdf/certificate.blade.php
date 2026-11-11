@php
    $tz = $envelope->sender?->timezone ?: \App\Support\Dates::tz();
    $fmt = fn ($d) => $d ? $d->copy()->timezone($tz)->format('d/m/Y H:i:s') : '—';
    $storage = app(\App\Services\Storage\DocumentStorage::class);
    $img = function ($path) use ($storage) {
        try { return $path ? 'data:image/png;base64,'.base64_encode($storage->get($path)) : null; } catch (\Throwable) { return null; }
    };
    $types = \App\Models\Recipient::TYPES;
    $sigLabel = ['style' => 'Estilo pré-selecionado', 'draw' => 'Desenhada', 'upload' => 'Imagem carregada'];
    $pages = $envelope->documents->sum('pages');
    $signatures = $envelope->fields->where('type', 'signature')->count();
    $initials = $envelope->fields->where('type', 'initials')->count();
    $cnpj = fn ($v) => \App\Support\Cnpj::format($v);
    $verifyUrl = route('verify.show', $envelope->final_sha256 ?? 'pendente');
    $ts = $timestamp ?? null;
    $tsIssued = $ts && $ts->isIssued();
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { font-size: 9px; color: #0E132F; margin: 0; }
    h1 { font-size: 15px; margin: 0 0 2px; }
    .brand { color: #2F4BE3; font-weight: bold; font-size: 13px; }
    .bar { background: #E9EEFF; font-weight: bold; padding: 4px 6px; font-size: 10px; margin-top: 10px; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; padding: 3px 6px; text-align: left; }
    th { font-size: 9px; }
    .muted { color: #575D6F; }
    .sig { border-left: 2px solid #2F4BE3; padding-left: 4px; }
    .sig img { max-height: 34px; max-width: 150px; }
    .hash { font-family: DejaVu Sans Mono, monospace; font-size: 8px; word-break: break-all; }
    .legal { margin-top: 14px; font-size: 8px; color: #575D6F; }
    .proof { border: 1px solid #E4E3E4; padding: 5px 7px; margin-top: 6px; }
    .proof b.t { font-size: 9.5px; }
    .quote { font-style: italic; margin: 2px 0; }
    .pending { color: #575D6F; }
    .dev { color: #0E132F; background: #E9EEFF; padding: 2px 4px; font-weight: bold; }
</style>
</head>
<body>
<table>
    <tr>
        <td><h1>Comprovante de conclusão</h1><span class="muted">Gerado em {{ $fmt(now()) }} ({{ $tz }})</span></td>
        <td style="text-align:right">@if ($logo = \App\Support\Branding::logoDataUri())<img src="{{ $logo }}" alt="{{ config('app.name') }}" style="max-height:30px; max-width:160px">@else<span class="brand">{{ config('app.name') }}</span>@endif</td>
    </tr>
</table>

<div class="bar">Resumo do envelope</div>
<table>
    <tr><td>ID do envelope: <b>{{ strtoupper($envelope->id) }}</b></td><td>Estado: <b>{{ $envelope->statusLabel() }}</b></td></tr>
    <tr><td>Assunto: {{ $envelope->subject }}</td><td>Remetente: {{ $envelope->sender?->name }} ({{ $envelope->sender?->email }})</td></tr>
    <tr><td>Documentos: {{ $envelope->documents->pluck('name')->implode(', ') }} — {{ $pages }} página(s)</td><td>Assinaturas: {{ $signatures }} · Iniciais: {{ $initials }}</td></tr>
    <tr><td>Carimbo do ID no documento: {{ $envelope->envelope_id_stamping ? 'Ativado' : 'Desativado' }}</td><td>Conta: {{ $envelope->account?->name }}</td></tr>
    <tr><td colspan="2">Hash SHA-256 do documento original: <span class="hash">{{ $envelope->original_sha256 ?? '—' }}</span></td></tr>
    <tr><td colspan="2">Hash SHA-256 do documento assinado: <span class="hash">{{ $envelope->final_sha256 ?? '—' }}</span></td></tr>
    <tr><td colspan="2">Verificação: {{ $verifyUrl }}</td></tr>
</table>

<div class="bar">Provas de integridade</div>
<div class="proof">
    <b class="t">Contrato final</b><br>
    ID do envelope <b>{{ strtoupper($envelope->id) }}</b> · SHA-256 dos bytes exatos do PDF final entregue: <span class="hash">{{ $envelope->final_sha256 ?? '—' }}</span>
</div>
<div class="proof">
    <b class="t">Carimbo do tempo independente — FreeTSA (RFC 3161)</b><br>
    @if ($tsIssued)
        <p class="quote">A FreeTSA atesta que esta versão do documento já existia na data e hora indicadas. O horário de aceite de cada participante consta na trilha do envelope.</p>
        Emitido pela FreeTSA em <b>{{ $ts->issued_at->copy()->timezone('UTC')->format('d/m/Y H:i:s') }} UTC</b> ({{ $fmt($ts->issued_at) }} {{ $tz }}) · série {{ strtoupper((string) $ts->meta('serial')) }} · política {{ $ts->meta('policy') }} · resumo SHA-256 do contrato final.<br>
        <span class="muted">Autoridade independente da ICP-Brasil. O arquivo .tsr acompanha o pacote ZIP do envelope para verificação independente (openssl ts -verify).</span>
    @elseif ($ts && $ts->status === 'failed')
        <span class="pending">Não emitido até a geração deste comprovante: {{ $ts->last_error }} A situação atualizada fica na verificação: {{ $verifyUrl }}</span>
    @elseif ($ts)
        <span class="pending">Pendente: solicitado à FreeTSA e ainda não emitido em {{ $fmt(now()) }}. A data e hora do carimbo serão as informadas pela FreeTSA na emissão (independente da ICP-Brasil); a situação atualizada fica na verificação: {{ $verifyUrl }}</span>
    @else
        <span class="pending">Não aplicado a este envelope.</span>
    @endif
</div>
<div class="proof">
    <b class="t">Selo eletrônico ICP-Brasil do ODSign</b><br>
    @if (! empty($seal))
        <p class="quote">Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade. O SHA-256 vincula o comprovante à versão final do contrato.</p>
        Emitente: <b>{{ $seal['subject_name'] }}</b> · CNPJ {{ $cnpj($seal['cnpj']) }} · AC emissora: {{ $seal['issuer_name'] }} · certificado válido até {{ $seal['not_after']?->format('d/m/Y') }}<br>
        <span class="muted">Assinatura digital PAdES{{ ! empty($seal['policy']) ? ' ('.$seal['policy'].')' : '' }} aplicada a este PDF como última operação; confira no leitor de PDF ou no verificador do ITI.</span>
        @if (! empty($seal['development']))<br><span class="dev">CREDENCIAL DE DESENVOLVIMENTO — fictícia, sem validade jurídica (não é ICP-Brasil).</span>@endif
    @elseif (($sealProof ?? null) && $sealProof->status !== 'issued')
        <span class="pending">{{ $sealProof->status === 'failed' ? 'Não aplicado: '.$sealProof->last_error : 'Pendente: este arquivo ainda não tem o selo; a versão selada substitui esta assim que emitida.' }}</span>
    @else
        <span class="pending">Este comprovante não tem selo eletrônico.</span>
    @endif
</div>

<div class="bar">Trilha de aceite por participante</div>
<table>
    <tr><th style="width:36%">Destinatário</th><th style="width:30%">Assinatura</th><th>Data/hora</th></tr>
    @foreach ($envelope->recipients as $r)
        <tr>
            <td>
                <b>{{ $r->name }}</b><br>{{ $r->contactLabel() }}<br>
                <span class="muted">{{ $types[$r->type] ?? $r->type }} · ordem {{ $r->routing_order }}</span><br>
                <span class="muted">Método: {{ $r->methodLabel() }}</span><br>
                <span class="muted">Ato: {{ $r->actLabel() }}</span>
            </td>
            <td>
                @if ($r->signature_path && in_array($r->status, ['signed', 'completed']))
                    <div class="sig"><span class="muted" style="font-size:7px">Assinado por:</span><br><img src="{{ $img($r->signature_path) }}"><br><span class="hash">{{ $r->signature_hash }}...</span></div>
                    <span class="muted">Adoção: {{ $sigLabel[$r->signature_type] ?? '—' }}</span><br>
                @endif
                @if ($r->signed_ip)<span class="muted">IP: {{ $r->signed_ip }}</span>@endif
            </td>
            <td>
                Enviado: {{ $fmt($r->sent_at) }}<br>
                Visualizado: {{ $fmt($r->delivered_at) }}<br>
                @foreach ($envelope->auditEvents->where('recipient_id', $r->id)->whereIn('action', ['access_code_verified', 'whatsapp_verified', 'sms_verified']) as $v)
                    {{ ['access_code_verified' => 'Código de acesso confirmado', 'sms_verified' => 'Código por SMS confirmado', 'whatsapp_verified' => 'Código no WhatsApp confirmado'][$v->action] }}: {{ $fmt($v->created_at) }}<br>
                @endforeach
                Termo aceito: {{ $fmt($r->consent_at) }}<br>
                @if ($r->status === 'declined') Recusou: {{ $fmt($r->declined_at) }}<br>Motivo: {{ $r->decline_reason }}
                @else Assinado: {{ $fmt($r->signed_at) }} @endif
            </td>
        </tr>
    @endforeach
</table>

<div class="bar">Trilha de auditoria</div>
<table>
    <tr><th style="width:18%">Data/hora</th><th style="width:22%">Usuário</th><th style="width:14%">Ação</th><th>Atividade</th><th style="width:12%">IP</th></tr>
    @foreach ($envelope->auditEvents as $a)
        <tr>
            <td>{{ $fmt($a->created_at) }}</td>
            <td>{{ $a->actor_name }}<br><span class="muted">{{ $a->actor_email }} · {{ $a->source }}</span></td>
            <td>{{ \App\Models\AuditEvent::ACTION_LABELS[$a->action] ?? $a->action }}</td>
            <td>{{ $a->description }}@if ($a->document_sha256)<br><span class="hash">SHA-256 {{ $a->document_sha256 }}</span>@endif</td>
            <td>{{ $a->ip ?? '—' }}</td>
        </tr>
    @endforeach
</table>

<div class="bar">Resumo dos eventos do envelope</div>
<table>
    <tr><td>Envelope enviado</td><td>Hash registrado</td><td>{{ $fmt($envelope->sent_at) }}</td></tr>
    <tr><td>Entregue</td><td>Verificado</td><td>{{ $fmt($envelope->delivered_at) }}</td></tr>
    <tr><td>Concluído</td><td>Verificado</td><td>{{ $fmt($envelope->completed_at) }}</td></tr>
</table>

<p class="legal">
    Assinaturas eletrônicas realizadas nos termos da Lei nº 14.063/2020 (art. 4º) e da MP nº 2.200-2/2001 (art. 10, § 2º), com identificação do signatário
    por endereço de e-mail e link de uso único com token aleatório e prazo de validade, registro de IP, navegador, data e hora (UTC convertida para {{ $tz }}),
    aceite do termo de assinatura eletrônica e integridade garantida por hash SHA-256 do documento. Qualquer alteração posterior no PDF invalida o hash acima.
    Nenhum participante deste envelope assinou com o próprio certificado ICP-Brasil: o selo eletrônico identifica a empresa emitente do comprovante
    e o carimbo da FreeTSA, quando emitido, comprova a existência do contrato final na data indicada; nenhum dos dois substitui a manifestação de vontade registrada acima.
</p>
</body>
</html>
