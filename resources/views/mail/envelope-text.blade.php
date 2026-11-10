{{-- Versão em texto puro (text/plain): sem HTML, por isso {!! !!} --}}
{!! $heading !!}

@foreach ($lines as $line)
{!! $line !!}

@endforeach
@if ($actionUrl)
{!! $actionText ?? 'Abrir' !!}: {!! $actionUrl !!}

@endif
@if ($note)
{!! $note !!}

@endif
{!! config('app.name') !!}
