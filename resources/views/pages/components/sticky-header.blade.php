<div class="madlink-sticky-header" data-preview-sticky-header>
    @if($profileImageUrl || $isPreview)
        <img class="madlink-sticky-avatar" data-preview-profile-image @if($profileImageUrl) src="{{ $profileImageUrl }}" @else hidden @endif alt="{{ $page->title }}" width="32"
            height="32">
    @endif
    <span class="madlink-sticky-name" data-preview-title>{{ $page->title }}</span>
</div>
