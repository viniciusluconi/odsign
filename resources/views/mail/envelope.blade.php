<x-mail::message>
# {{ $heading }}

@foreach ($lines as $line)
{{ $line }}

@endforeach
@if ($actionUrl)
<x-mail::button :url="$actionUrl" color="primary">
{{ $actionText ?? 'Abrir' }}
</x-mail::button>
@endif

@if ($note)
<small>{{ $note }}</small>
@endif

{{ config('app.name') }}
</x-mail::message>
