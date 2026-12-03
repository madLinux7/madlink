@php
    $showThumb = $link->thumbnail_url !== null;
    $showFavicon = $link->favicon_url !== null && $link->favicon_position !== 'none';
@endphp

<a href="{{ $isPreview ? '#' : $link->url }}"
    class="madlink-link-tile madlink-link-tile-top {{ $showThumb ? 'madlink-link-tile-has-thumb' : '' }} madlink-link-tile--title-{{ $link->title_position }}"
    data-preview-link-id="{{ $link->key }}" data-preview-link-variant="top"
    @if($link->custom_css !== null) style="{{ $link->custom_css }}" @endif
    @if(! $isPreview && ! str_starts_with($link->url, 'mailto:')) target="_blank" rel="noopener" @endif
    @if($isPreview) onclick="event.preventDefault()" @elseif($link->id !== null) data-link-id="{{ $link->id }}" @endif>
    @if($showThumb || $isPreview)
        <img class="madlink-link-tile-thumb" data-preview-link-thumbnail
            @if($showThumb) src="{{ $link->thumbnail_url }}" @else hidden @endif alt="{{ $link->title }}" loading="lazy">
        <div class="madlink-link-tile-overlay" data-preview-link-overlay @if(! $showThumb) hidden @endif></div>
    @endif
    @if($showFavicon || $isPreview)
        <span class="madlink-link-tile-favicon madlink-link-tile-favicon--{{ $link->favicon_position === 'top-right' ? 'right' : 'left' }}"
            data-preview-link-favicon-wrapper @if(! $showFavicon) hidden @endif>
            <img data-preview-link-favicon @if($showFavicon) src="{{ $link->favicon_url }}" @else hidden @endif alt="" loading="lazy">
        </span>
    @endif
    <span class="madlink-link-tile-title" data-preview-link-title @if($link->hide_title && $showThumb) style="color: transparent; text-shadow: none" @endif>{{ $link->title }}</span>
</a>
