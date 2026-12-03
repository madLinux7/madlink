@php
    $pageFonts = collect([$fontConfig['head'], $fontConfig['body']])->unique('key');
@endphp
<style>
    @foreach($pageFonts as $font)
        @font-face {
            font-family: '{{ $font['family'] }}';
            src: url('{{ $font['url'] }}') format('woff2');
            font-weight: {{ $font['fixedWeight'] ?? '100 900' }};
            font-style: {{ $font['style'] }};
            font-display: swap;
        }
    @endforeach
</style>
