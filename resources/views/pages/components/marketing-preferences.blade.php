<div x-data="marketingPreferences" @open-marketing.window="openPreferences()"
    @keydown.escape.window="closeSheet(); dismissBanner()">
    <aside class="marketing-banner marketing-content" x-show="banner" style="display: none;" aria-labelledby="marketing-heading">
        <button class="marketing-close" type="button" @click="dismissBanner()" aria-label="{{ $locale === 'de' ? 'Schließen' : 'Close' }}">×</button>
        <h2 id="marketing-heading">{{ $locale === 'de' ? '🙏 Dürfen wir deine URL zu Marketing-Zwecken auswerten?' : '🙏 May we use your URL for marketing purposes?' }}</h2>
        @include('pages.components.marketing-choice')
    </aside>
    <template x-teleport="body">
        <div class="bs-portal">
            <div class="bs-backdrop-bg" x-show="open" style="display: none;" @click="closeSheet()"
                x-transition:enter="bs-fade-enter" x-transition:enter-start="bs-fade-enter-start" x-transition:enter-end="bs-fade-enter-end"
                x-transition:leave="bs-fade-leave" x-transition:leave-start="bs-fade-leave-start" x-transition:leave-end="bs-fade-leave-end"></div>
            <div class="bottom-sheet" x-ref="dialog" role="dialog" aria-modal="true" tabindex="-1"
                aria-label="{{ $locale === 'de' ? 'Marketing Präferenzen' : 'Marketing preferences' }}"
                @keydown.tab="trapFocus($event)" x-show="open" style="display: none;"
                @mousedown="dragStart($event)" @mousemove.window="dragMove($event)" @mouseup.window="dragEnd($event)"
                @touchstart="dragStart($event)" @touchmove.window="dragMove($event)" @touchend.window="dragEnd($event)"
                :class="isDragging && 'bottom-sheet--dragging'"
                :style="isDragging ? `transform: translateY(${dragY}px); transition: none;` : ''"
                x-transition:enter="bs-slide-enter" x-transition:enter-start="bs-slide-enter-start" x-transition:enter-end="bs-slide-enter-end"
                x-transition:leave="bs-slide-leave" x-transition:leave-start="bs-slide-leave-start" x-transition:leave-end="bs-slide-leave-end">
                <button type="button" class="bs-handle" aria-label="{{ $locale === 'de' ? 'Schließen' : 'Close' }}" @click="closeSheet()"><span class="bs-pill"></span></button>
                <div class="bs-content marketing-content">@include('pages.components.marketing-choice')</div>
            </div>
        </div>
    </template>
    <p class="marketing-storage-error" role="status" x-show="storageFailed" style="display: none;">{{ $locale === 'de' ? 'Deine Auswahl gilt nur für diese geöffnete Seite, da dein Browser sie nicht speichern konnte.' : 'Your choice applies only to this open page because your browser could not save it.' }}</p>
</div>
<style>
    .marketing-content { --success: oklch(0.525 0.154 150.069); --success-foreground: oklch(0.985 0 0); font: 400 14px/1.5 var(--font-body), sans-serif; color: #fff; }
    @media (prefers-color-scheme: dark) { .marketing-content { --success: oklch(0.723 0.191 149.579); --success-foreground: oklch(0.145 0 0); } }
    .marketing-banner { position: fixed; inset: auto 12px 12px auto; width: calc(100% - 24px); z-index: 9998; max-width: 750px; max-height: calc(100dvh - 24px); overflow-y: auto; margin: 0; padding: 24px; box-sizing: border-box; background: #1a1a1a; border: 1px solid rgba(255,255,255,.1); border-radius: 24px; box-shadow: 0 10px 40px rgba(0,0,0,.3); }
    @media (max-width: 750px) { .marketing-banner { left: 12px; margin-inline: auto; } }
    .marketing-content h2 { margin: 0 28px 16px 0; font: 650 18px/1.4 var(--font-body), sans-serif; }
    .marketing-content p { margin: 0 0 16px; }
    .marketing-option { display: flex; gap: 12px; align-items: flex-start; margin: 16px 0; cursor: pointer; }
    .marketing-option input { width: 20px; height: 20px; flex-shrink: 0; margin: 1px 0 0; accent-color: var(--success); }
    .marketing-option small { display: block; font-size: 12px; line-height: 1.5; color: #c7c7c7; margin-top: 4px; }
    .marketing-note { font-size: 12px; color: #c7c7c7; }
    .marketing-actions { display: flex; flex-direction: row; justify-content: center; gap: 16px; }
    .marketing-actions button { width: 100%; min-height: 44px; max-width: 215px; padding: 10px 16px; box-sizing: border-box; border: 1px solid rgba(255,255,255,.25); border-radius: 8px; background: transparent; color: #fff; font: inherit; cursor: pointer; }
    .marketing-actions .marketing-accept { color: var(--success-foreground); background: var(--success); border-color: var(--success); }

    @media (max-width: 750px) {
        .marketing-actions {
            gap: 8px;
            flex-direction: column;
        }
        .marketing-actions button {
            max-width: none;
        }
    }

    .marketing-close { position: absolute; top: 12px; right: 12px; width: 36px; height: 36px; border: 0; border-radius: 8px; background: transparent; color: #fff; font: 26px/1 sans-serif; cursor: pointer; }
    .marketing-content :focus-visible { outline: 2px solid #fff; outline-offset: 3px; }
    .marketing-storage-error { position: fixed; bottom: 12px; left: 12px; right: 12px; z-index: 10000; margin: 0 auto; max-width: 600px; padding: 12px; border: 1px solid #888; background: #1a1a1a; color: #fff; font: 14px/1.5 sans-serif; }
</style>
