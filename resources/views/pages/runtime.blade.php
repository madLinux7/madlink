@php
    $vite = app(\Illuminate\Foundation\Vite::class);
    $runtimeUrl = $vite->asset('resources/js/app.js');
    if (! $vite->isRunningHot()) {
        $runtimeUrl = parse_url($runtimeUrl, PHP_URL_PATH);
    }
@endphp
<script type="module" data-core-runtime @if($isPreview ?? false) data-preview-bridge @endif src="{{ $runtimeUrl }}"></script>
