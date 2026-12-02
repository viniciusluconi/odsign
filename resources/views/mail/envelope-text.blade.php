{{-- Versão em texto puro (text/plain) do mesmo modelo: sem HTML, por isso {!! !!} --}}
{!! $heading !!}

@if ($lead)
{!! $lead !!}

@endif
@if ($code)
Código: {!! $code !!}

@elseif ($actionUrl)
{!! $actionText ?? 'Abrir' !!}: {!! $actionUrl !!}

@endif
@if ($fromName)
{!! $fromLabel !!}: {!! $fromName !!}@if ($fromEmail) <{!! $fromEmail !!}>@endif


@endif
@foreach ($lines as $line)
{!! $line !!}

@endforeach
@foreach ($messages as $message)
{!! $message['label'] !!}: {!! $message['text'] !!}

@endforeach
@foreach ($details as $row)
{!! $row['label'] !!}: {!! $row['value'] !!}
@endforeach
@if ($details)

@endif
@if ($note)
{!! $noteTitle !!}: {!! $note !!}

@endif
@if (! empty($inviteUrl))
Também precisa colher assinaturas? Experimente o {!! $appName !!} grátis: {!! $inviteUrl !!}

@endif
--
Copyright © {!! $year !!} {!! $company !!}
@if ($fromName && $fromLabel === \App\Mail\EnvelopeNotification::FROM_SENDER)
Esta mensagem foi enviada por {!! $fromName !!} por meio do {!! $appName !!}, plataforma de assinatura eletrônica. Se você não reconhece este envio, fale diretamente com o remetente.
@else
Esta mensagem foi enviada automaticamente pelo {!! $appName !!}, plataforma de assinatura eletrônica.
@endif
Conheça o {!! $appName !!}: {!! $siteUrl !!}
@if (! empty($unsubscribeUrl))
Parar de receber este aviso por e-mail: {!! $unsubscribeUrl !!}
@endif
@foreach ($legalLinks as $label => $href)
{!! $label !!}: {!! $href !!}
@endforeach
