<x-mail::message>
@if ($logo = \App\Support\Branding::emailLogoUrl())
<img src="{{ $logo }}" alt="{{ config('app.name') }}" style="max-height:40px; max-width:200px; margin-bottom:16px">

@endif
# {{ $heading }}

@foreach ($lines as $line)
<p>{!! \App\Mail\EnvelopeNotification::htmlLine($line) !!}</p>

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
