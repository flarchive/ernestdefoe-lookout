@php($e = $blueprint->email($translator, $url->to('forum')->base()))
<x-mail::plain.notification :title="$e['title']">
<x-slot:body>
{{ $e['lead'] }}
@if ($e['saw'] !== null)

{{ $e['saw'] }}
@endif

{{ $e['when'] }}

{{ $e['open'] }}: {{ $e['link'] }}

{{ $e['note'] }}
</x-slot:body>
</x-mail::plain.notification>
