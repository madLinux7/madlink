@php
    app(\App\Theming\Rendering\ThemeRenderScope::class)->claim('qr-code');
    $qrCodeSetting = $page->theme_config['qr_code'];
    if ($qrCodeSetting !== 'hide' && $qrCodeUrl !== null) {
        app(\App\Theming\Rendering\ThemeRenderScope::class)->requireAlpine();
    }
@endphp

@if ($qrCodeSetting !== 'hide' && $qrCodeUrl)
    <div class="madlink-qr {{ $qrCodeSetting === 'always' ? 'madlink-qr--always' : '' }}" x-data="{ open: false }"
        @keydown.escape.window="open = false">
        <button type="button" class="madlink-qr-toggle" @click="open = !open" :aria-expanded="open"
            aria-label="{{ $locale === 'de' ? 'QR-Code anzeigen' : 'Show QR code' }}"
            title="{{ $locale === 'de' ? 'Auf dem Handy ansehen' : 'View on mobile' }}">
            <svg aria-hidden="true" focusable="false" width="24" height="24" viewBox="0 0 256 256"
                fill="currentColor">
                <path
                    d="M104,40H56A16,16,0,0,0,40,56v48a16,16,0,0,0,16,16h48a16,16,0,0,0,16-16V56A16,16,0,0,0,104,40Zm0,64H56V56h48v48Zm0,32H56a16,16,0,0,0-16,16v48a16,16,0,0,0,16,16h48a16,16,0,0,0,16-16V152A16,16,0,0,0,104,136Zm0,64H56V152h48v48ZM200,40H152a16,16,0,0,0-16,16v48a16,16,0,0,0,16,16h48a16,16,0,0,0,16-16V56A16,16,0,0,0,200,40Zm0,64H152V56h48v48Zm-64,72V144a8,8,0,0,1,16,0v32a8,8,0,0,1-16,0Zm80-16a8,8,0,0,1-8,8H184v40a8,8,0,0,1-8,8H144a8,8,0,0,1,0-16h24V144a8,8,0,0,1,16,0v8h24A8,8,0,0,1,216,160Zm0,32v16a8,8,0,0,1-16,0V192a8,8,0,0,1,16,0Z" />
            </svg>
        </button>
        <noscript><a class="madlink-qr-fallback" href="{{ $isPreview ? '#' : $qrCodeUrl }}"
                @if ($isPreview) onclick="event.preventDefault()" @endif>{{ $locale === 'de' ? 'QR-Code anzeigen' : 'Show QR code' }}</a></noscript>
        <div class="madlink-qr-popup" x-show="open" x-cloak @click.outside="open = false" x-transition>
            <img src="{{ $qrCodeUrl }}" alt="QR Code" width="160" height="160" loading="lazy">
        </div>
    </div>
@endif
