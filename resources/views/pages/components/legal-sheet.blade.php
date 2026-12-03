@php
    app(\App\Theming\Rendering\ThemeRenderScope::class)->claim('legal-sheet');
    $internalLegals = array_values(array_filter($legals, fn (array $legal): bool => ! $legal['is_external']));
    if ($internalLegals !== []) {
        app(\App\Theming\Rendering\ThemeRenderScope::class)->requireAlpine();
    }
@endphp
@if($internalLegals !== [])
<div data-empty-legal="{{ $locale === 'de' ? 'Keine Informationen hinterlegt.' : 'No information provided.' }}"
    data-empty-content="{{ $locale === 'de' ? 'Kein Inhalt hinterlegt.' : 'No content provided.' }}" x-data="legalSheet()" @open-legal.window="openSheet($event.detail.type, $event.detail.title)">
    <template x-teleport="body">
        <div class="bs-portal" @keydown.escape.window="closeSheet()">

            <div class="bs-backdrop-bg" x-show="open" style="display: none;" @click="closeSheet()"
                x-transition:enter="bs-fade-enter" x-transition:enter-start="bs-fade-enter-start"
                x-transition:enter-end="bs-fade-enter-end" x-transition:leave="bs-fade-leave"
                x-transition:leave-start="bs-fade-leave-start" x-transition:leave-end="bs-fade-leave-end">
            </div>

            <div class="bottom-sheet legal-sheet" x-ref="dialog" role="dialog" aria-modal="true" tabindex="-1"
                :aria-label="title" @keydown.tab="trapFocus($event)" x-show="open" style="display: none;" @mousedown="dragStart($event)"
                @mousemove.window="dragMove($event)" @mouseup.window="dragEnd($event)" @touchstart="dragStart($event)"
                @touchmove.window="dragMove($event)" @touchend.window="dragEnd($event)"
                :class="isDragging && 'bottom-sheet--dragging'"
                :style="isDragging ? `transform: translateY(${dragY}px); transition: none;` : (dragY > 0 ? `transform: translateY(${dragY}px); transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1);` : '')"
                x-transition:enter="bs-slide-enter" x-transition:enter-start="bs-slide-enter-start"
                x-transition:enter-end="bs-slide-enter-end" x-transition:leave="bs-slide-leave"
                x-transition:leave-start="bs-slide-leave-start" x-transition:leave-end="bs-slide-leave-end">

                <button type="button" class="bs-handle" aria-label="{{ $locale === 'de' ? 'Schließen' : 'Close' }}" @click="closeSheet()">
                    <span class="bs-pill"></span>
                </button>

                <div class="bs-content">
                    <h2 class="bs-title" x-text="title"></h2>

                    <div class="legal-content" x-html="content">
                    </div>
                </div>
            </div>
        </div>
    </template>

    @foreach($internalLegals as $legal)
        <template
            data-legal-type="{{ $legal['type'] }}"
            data-legal-title="{{ $legal['title'] }}"
        >
            {!! $legal['content_html'] ?? '' !!}
        </template>
    @endforeach
</div>
@endif
