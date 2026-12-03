@php
    app(\App\Theming\Rendering\ThemeRenderScope::class)->claim('page-background');
    $bgMode = $page->theme_config['background'];
    $containerClass = $containerClass ?? 'custom-bg';
    $gradientClass = $gradientClass ?? 'bg-gradient';
    $blurredClass = $blurredClass ?? $containerClass.'--blurred';
    $mediaClass = $mediaClass ?? null;
    $videoClass = $videoClass ?? null;
    $videoPreload = $videoPreload ?? 'auto';
    $hasBackgroundMedia = $bgMode !== 'gradient' && $backgroundUrl !== null;
@endphp

<div data-preview-background-slot>
    @if(($alwaysRenderGradient ?? false) || ! $hasBackgroundMedia)
        <div class="{{ $gradientClass }}" data-preview-gradient style="background: {{ $gradient->css() }}" aria-hidden="true"></div>
    @endif
    @if($hasBackgroundMedia)
        <div class="{{ $containerClass }} {{ $bgMode === 'profile_pic' ? $blurredClass : '' }}" data-preview-background-container aria-hidden="true">
            @if(str_starts_with($backgroundMimeType ?? '', 'video/'))
                <video data-preview-background-media @class([$mediaClass => $mediaClass, $videoClass => $videoClass]) src="{{ $backgroundUrl }}"
                    autoplay loop muted playsinline preload="{{ $videoPreload }}" disablepictureinpicture></video>
            @else
                <img data-preview-background-media @class([$mediaClass => $mediaClass]) src="{{ $backgroundUrl }}" alt="">
            @endif
        </div>
    @endif
    @if($isPreview)
        <template data-preview-background-template="image">
            <div class="{{ $containerClass }} {{ $bgMode === 'profile_pic' ? $blurredClass : '' }}" data-preview-background-container aria-hidden="true">
                <img data-preview-background-media @class([$mediaClass => $mediaClass]) alt="">
            </div>
        </template>
        <template data-preview-background-template="video">
            <div class="{{ $containerClass }} {{ $bgMode === 'profile_pic' ? $blurredClass : '' }}" data-preview-background-container aria-hidden="true">
                <video data-preview-background-media @class([$mediaClass => $mediaClass, $videoClass => $videoClass])
                    autoplay loop muted playsinline preload="{{ $videoPreload }}" disablepictureinpicture></video>
            </div>
        </template>
    @endif
</div>
