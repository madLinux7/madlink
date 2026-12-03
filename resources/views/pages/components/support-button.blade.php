@php
    if ($supportLinks !== []) {
        app(\App\Theming\Rendering\ThemeRenderScope::class)->requireAlpine();
    }
    $platformNames = [
        'kofi' => 'Ko-fi',
        'paypal' => 'PayPal',
        'patreon' => 'Patreon',
        'buymeacoffee' => 'Buy Me a Coffee',
        'bitcoin' => 'Bitcoin',
        'ethereum' => 'Ethereum',
        'litecoin' => 'Litecoin',
        'dogecoin' => 'Dogecoin',
        'tron' => 'Tron',
        'solana' => 'Solana',
        'monero' => 'Monero',
        'xrp' => 'XRP',
        'xlm' => 'Stellar (XLM)',
        'cardano' => 'Cardano',
        'polkadot' => 'Polkadot',
        'polygon' => 'Polygon'
    ];
@endphp
@if($supportLinks !== [])
<div class="support-wrapper" x-data="supportDialog()">
    <button type="button" class="support-btn" x-cloak @click="open = true" :aria-expanded="open" aria-haspopup="dialog">
        ❤️ Support Me!
    </button>

    <details class="support-fallback" x-show="false">
        <summary class="support-btn">❤️ Support Me!</summary>
        <ul class="support-fallback-list">
            @foreach($supportLinks as $link)
                <li>
                    @if(in_array($link['platform'], ['kofi', 'paypal', 'patreon', 'buymeacoffee'], true))
                        <a href="{{ $isPreview ? '#' : $link['url'] }}" @if($isPreview) onclick="event.preventDefault()" @else target="_blank" rel="noopener" @endif>{{ $platformNames[$link['platform']] }}</a>
                    @else
                        <span>{{ $platformNames[$link['platform']] }}: <code>{{ $link['url'] }}</code></span>
                    @endif
                </li>
            @endforeach
        </ul>
    </details>
    <template x-teleport="body">
        <div class="bs-portal" @keydown.escape.window="open = false">

            <div class="bs-backdrop-bg" x-show="open" style="display: none;" @click="open = false"
                x-transition:enter="bs-fade-enter" x-transition:enter-start="bs-fade-enter-start"
                x-transition:enter-end="bs-fade-enter-end" x-transition:leave="bs-fade-leave"
                x-transition:leave-start="bs-fade-leave-start" x-transition:leave-end="bs-fade-leave-end">
            </div>

            <div class="bottom-sheet" x-ref="dialog" role="dialog" aria-modal="true" tabindex="-1"
                aria-label="Support Me!" @keydown.tab="trapFocus($event)" x-show="open" style="display: none;" @mousedown="dragStart($event)"
                @mousemove.window="dragMove($event)" @mouseup.window="dragEnd($event)" @touchstart="dragStart($event)"
                @touchmove.window="dragMove($event)" @touchend.window="dragEnd($event)"
                :class="isDragging && 'bottom-sheet--dragging'"
                :style="isDragging ? `transform: translateY(${dragY}px); transition: none;` : (dragY > 0 ? `transform: translateY(${dragY}px); transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1);` : '')"
                x-transition:enter="bs-slide-enter" x-transition:enter-start="bs-slide-enter-start"
                x-transition:enter-end="bs-slide-enter-end" x-transition:leave="bs-slide-leave"
                x-transition:leave-start="bs-slide-leave-start" x-transition:leave-end="bs-slide-leave-end">

                <button type="button" class="bs-handle" aria-label="{{ $locale === 'de' ? 'Schließen' : 'Close' }}" @click="open = false">
                    <span class="bs-pill"></span>
                </button>

                <div class="bs-content">
                    <h3 class="bs-title">Support Me!</h3>

                    <div class="support-list">
                        @foreach($supportLinks as $link)
                            @php($isWallet = ! in_array($link['platform'], ['kofi', 'paypal', 'patreon', 'buymeacoffee'], true))
                            @if($isWallet)
                                <button type="button" class="support-item" @click="copyToClipboard($event, {{ Illuminate\Support\Js::from($link['url']) }})"
                                    aria-label="{{ ($locale === 'de' ? 'Wallet-Adresse kopieren: ' : 'Copy wallet address: ').$platformNames[$link['platform']] }}">
                            @else
                                <a class="support-item" href="{{ $isPreview ? '#' : $link['url'] }}"
                                    @if($isPreview) onclick="event.preventDefault()" @else target="_blank" rel="noopener" @endif>
                            @endif
                                <div class="support-item-icon">
                                    @include('pages.components.donation-icons', ['style' => $link['platform']])
                                </div>
                                <div class="support-item-info">
                                    <div class="support-item-title">
                                        {{ $platformNames[$link['platform']] ?? ucfirst($link['platform']) }}
                                    </div>
                                    @if($isWallet)
                                        <div class="support-item-subtitle">{{ $link['url'] }}</div>
                                    @endif
                                </div>
                                @if($isWallet)
                                    <div class="support-item-action">
                                        {{-- Copy icon (default) --}}
                                        <svg aria-hidden="true" focusable="false" class="support-copy-icon" width="16" height="16" viewBox="0 0 256 256" fill="currentColor">
                                            <path d="M184,64H40a8,8,0,0,0-8,8V216a8,8,0,0,0,8,8H184a8,8,0,0,0,8-8V72A8,8,0,0,0,184,64Zm-8,144H48V80H176ZM224,40V184a8,8,0,0,1-16,0V48H72a8,8,0,0,1,0-16H216A8,8,0,0,1,224,40Z" />
                                        </svg>
                                        {{-- Checkmark icon (shown after copy) --}}
                                        <svg aria-hidden="true" focusable="false" class="support-check-icon" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                            stroke="#4ade80" stroke-width="2.5" style="display:none;">
                                            <polyline points="20 6 9 17 4 12"></polyline>
                                        </svg>
                                    </div>
                                @else
                                    <div class="support-item-action">
                                        <svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 256 256" fill="currentColor">
                                            <path d="M224,104a8,8,0,0,1-16,0V59.32l-66.33,66.34a8,8,0,0,1-11.32-11.32L196.68,48H152a8,8,0,0,1,0-16h64a8,8,0,0,1,8,8Zm-40,24a8,8,0,0,0-8,8v72H48V80h72a8,8,0,0,0,0-16H48A16,16,0,0,0,32,80V208a16,16,0,0,0,16,16H176a16,16,0,0,0,16-16V136A8,8,0,0,0,184,128Z" />
                                        </svg>
                                    </div>
                                @endif
                            @if($isWallet) </button> @else </a> @endif
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>
@endif
