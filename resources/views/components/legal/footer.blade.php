@props(['page', 'legals', 'locale', 'isPreview'])

<div {{ $attributes->merge(['class' => 'madlink-footer-wrapper']) }} x-data>
    <div class="madlink-footer-splitter"></div>
    <nav class="madlink-footer" aria-label="{{ $locale === 'de' ? 'Rechtliche Informationen' : 'Legal information' }}">
        @foreach($legals as $legal)
            <a href="{{ $isPreview ? '#' : $legal['url'] }}"
                @if($isPreview && $legal['is_external'])
                    onclick="event.preventDefault()"
                @elseif($legal['is_external'])
                    target="_blank" rel="noopener"
                @else
                    @click.prevent="$dispatch('open-legal', {{ Illuminate\Support\Js::from(['type' => $legal['type'], 'title' => $legal['title']]) }})"
                @endif>{{ $legal['title'] }}</a>
        @endforeach
        @if($page->marketing_preferences)
            <button type="button" data-marketing-preferences @click="$dispatch('open-marketing')">{{ $locale === 'de' ? 'Marketing Präferenzen' : 'Marketing preferences' }}</button>
        @endif
    </nav>
</div>
