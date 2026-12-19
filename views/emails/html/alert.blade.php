@php($e = $blueprint->email($translator, $url->to('forum')->base()))
<x-mail::html.notification :title="$e['title']">
    <x-slot:body>
        <p>{{ $e['lead'] }}</p>
        @if ($e['saw'] !== null)
            <p>{{ $e['saw'] }}</p>
        @endif
        <p>{{ $e['when'] }}</p>
        <p><a href="{{ $e['link'] }}">{{ $e['open'] }}</a></p>
        <p style="color:#5c5f64;font-size:13px">{{ $e['note'] }}</p>
    </x-slot:body>
</x-mail::html.notification>
