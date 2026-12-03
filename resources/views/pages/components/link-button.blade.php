@php
    $showThumb = $link->thumbnail_url !== null && $link->thumbnail_position !== 'none';
    $showFavicon = $link->favicon_url !== null && $link->favicon_position !== 'none';
@endphp

<a href="{{ $isPreview ? '#' : $link->url }}"
    class="link-button {{ $showThumb ? 'link-button--thumb-'.$link->thumbnail_position : '' }} {{ $link->favicon_position === 'top-right' ? 'link-button--favicon-right' : '' }}"
    data-preview-link-id="{{ $link->key }}" data-preview-link-variant="default"
    @if($link->custom_css !== null) style="{{ $link->custom_css }}" @endif
    @if(! $isPreview && ! str_starts_with($link->url, 'mailto:')) target="_blank" rel="noopener" @endif
    @if($isPreview) onclick="event.preventDefault()" @elseif($link->id !== null) data-link-id="{{ $link->id }}" @endif>
    @if($showThumb || $isPreview)
        <img class="link-button-thumb link-button-thumb--{{ $link->thumbnail_type }}" data-preview-link-thumbnail
            @if($showThumb) src="{{ $link->thumbnail_url }}" @else hidden @endif alt="" loading="lazy">
    @endif
    @if($showFavicon || $isPreview)
        <img class="link-button-favicon" data-preview-link-favicon
            @if($showFavicon) src="{{ $link->favicon_url }}" @else hidden @endif alt="" loading="lazy">
    @endif
    <span class="link-button-title" data-preview-link-title @if($link->hide_title && $showThumb) style="color: transparent; text-shadow: none" @endif>{{ $link->title }}</span>
</a>
