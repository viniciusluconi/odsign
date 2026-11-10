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
</style>
</head>
<body>
<table>
    <tr>
        <td><h1>Certificado de conclusão</h1><span class="muted">Gerado em {{ $fmt(now()) }} ({{ $tz }})</span></td>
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
    <tr><td colspan="2">Verificação: {{ route('verify.show', $envelope->final_sha256 ?? 'pendente') }}</td></tr>
</table>

<div class="bar">Eventos dos destinatários</div>
<table>
    <tr><th style="width:36%">Destinatário</th><th style="width:30%">Assinatura</th><th>Data/hora</th></tr>
    @foreach ($envelope->recipients as $r)
        <tr>
            <td>
                <b>{{ $r->name }}</b><br>{{ $r->contactLabel() }}<br>
                <span class="muted">{{ $types[$r->type] ?? $r->type }} · ordem {{ $r->routing_order }}</span><br>
                <span class="muted">Autenticação: e-mail{{ $r->access_code ? ' + código de acesso' : '' }}</span>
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
</p>
</body>
</html>
