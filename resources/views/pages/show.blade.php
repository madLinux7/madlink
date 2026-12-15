@php
    $themeScriptUrls = array_map(fn (string $path): string => $themeAssets[$path], $theme->assets['scripts']);
    $themeStyleUrls = array_map(fn (string $path): string => $themeAssets[$path], $theme->assets['styles']);
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" data-preview-page-id="{{ $page->id }}"
    data-theme-slug="{{ $page->theme }}" data-theme-revision="{{ $theme->revision }}"
    data-requires-alpine="{{ ($requiresAlpine || $strictEuCompliance) ? 'true' : 'false' }}"
    data-theme-scripts="{{ json_encode($themeScriptUrls, JSON_THROW_ON_ERROR) }}"
    data-theme-diagnostics="{{ json_encode($themeDiagnostics ?? [], JSON_THROW_ON_ERROR) }}"
    @if(app()->environment('local')) data-theme-refresh-url="{{ route('theme-development.state', ['theme' => $page->theme], false) }}" @endif>
<head @if($isPreview) data-preview-managed-head @endif>
    <meta charset="utf-8">
    <meta name="referrer" content="{{ $isPreview ? 'same-origin' : 'no-referrer' }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $seoTitle ?? $page->title }} // madLink</title>

    @if($seoDescription)
        <meta name="description" content="{{ $seoDescription }}">
    @endif

    {{-- OG Tags --}}
    <meta property="og:title" content="{{ $seoTitle ?? $page->title }}">
    <meta property="og:type" content="profile">
    <meta property="og:url" content="{{ $page->publicUrl() }}">

    @if($ogImageUrl)
        <meta property="og:image" content="{{ $ogImageUrl }}">
    @elseif($profileImageUrl)
        <meta property="og:image" content="{{ $profileImageUrl }}">
    @endif
    @if($seoDescription)
        <meta property="og:description" content="{{ $seoDescription }}">
    @endif

    <meta property="og:site_name" content="madlink">

    {{-- Twitter Card --}}
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seoTitle ?? $page->title }}">

    @if($seoDescription)
        <meta name="twitter:description" content="{{ $seoDescription }}">
    @endif

    <link rel="canonical" href="{{ $page->publicUrl() }}">

    {{-- Global Shared CSS --}}
    @include('pages.components.style.global-css')
    @include('pages.components.style.font-faces', ['fontConfig' => $fontConfig])

    <style>
        .madlink-body {
            --font-head: '{{ $fontConfig['head']['family'] }}', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            --font-body: '{{ $fontConfig['body']['family'] }}', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            --font-head-weight: {{ $fontConfig['head']['weight'] }};
            --font-body-weight: {{ $fontConfig['body']['weight'] }};
            --font-head-style: {{ $fontConfig['head']['style'] }};
            --font-body-style: {{ $fontConfig['body']['style'] }};
            --font-head-synthesis: {{ $fontConfig['head']['fixedWeight'] === null ? 'auto' : 'none' }};
            --font-body-synthesis: {{ $fontConfig['body']['fixedWeight'] === null ? 'auto' : 'none' }};
            @if($avatarBorderRadius !== null)
                --avatar-border-radius: {{ $avatarBorderRadius }};
            @endif
        }
    </style>

    @include('pages.components.style.footer-css')
    @include('pages.components.style.avatar-breakpoints')
    @if($theme->linkType->value === 'link_button')
        @include('pages.components.style.link-button-css')
    @endif

    @if($hasLegalSheet || $page->support_links !== [] || $strictEuCompliance)
        @include('pages.components.bottom-sheet-css')
    @endif

    <style>.madlink-page { --accent-color: {{ $accentColor }}; }</style>
    <style data-theme-css>{!! $themeCss !!}</style>
    @foreach($themeStyleUrls as $url)
        <link rel="stylesheet" data-theme-style href="{{ $url }}">
    @endforeach

    {{-- User custom CSS (sanitized) --}}
    @if($safePageCss)
        <style>{!! $safePageCss !!}</style>
    @endif

    @if($isPreview)
        <style>
            body[data-preview-managed-body] { --warning: oklch(0.666 0.179 58.318); --warning-foreground: oklch(0.205 0 0); --success: oklch(0.525 0.154 150.069); --success-foreground: oklch(0.985 0 0); }
            @media (prefers-color-scheme: dark) {
                body[data-preview-managed-body] { --warning: oklch(0.769 0.188 70.08); --warning-foreground: oklch(0.145 0 0); --success: oklch(0.723 0.191 149.579); --success-foreground: oklch(0.145 0 0); }
            }
            body[data-preview-managed-body] [data-preview-profile-image] {
                cursor: pointer;
            }
            body[data-preview-managed-body] [data-preview-links] [data-preview-time-excluded] {
                opacity: 0.33 !important;
            }
            body[data-preview-managed-body] [data-preview-links] [data-preview-time-active] {
                opacity: 1 !important;
            }
            body[data-preview-managed-body] > [data-preview-schedule-warning] {
                --preview-schedule-color: var(--warning);
                --preview-schedule-foreground: var(--warning-foreground);
                position: absolute;
                pointer-events: none;
                z-index: 20;
                box-sizing: border-box;
                border: 3px dashed var(--preview-schedule-color);
            }
            body[data-preview-managed-body] > [data-preview-schedule-state="active"] {
                --preview-schedule-color: var(--success);
                --preview-schedule-foreground: var(--success-foreground);
            }
            [data-preview-schedule-warning] > svg {
                position: absolute;
                top: 5px;
                right: 5px;
                width: 30px;
                height: 30px;
                padding: 5px;
                box-sizing: border-box;
                overflow: hidden;
                border-radius: 50%;
                background: var(--preview-schedule-color);
                color: var(--preview-schedule-foreground);
            }
            ::-webkit-scrollbar { display: none; }
            html, body { -ms-overflow-style: none; scrollbar-width: none; }
        </style>
    @else
        <link rel="icon" href="{{ asset('favicon.svg') }}">
    @endif
</head>
<body class="madlink-body"
    data-marketing-strict="{{ $strictEuCompliance ? 'true' : 'false' }}"
    data-marketing-forward="{{ $forwardUtms ? 'true' : 'false' }}"
    data-marketing-version="{{ \App\Services\PageViewEuAttributionService::INFORMATION_VERSION }}"
    data-marketing-utms="{{ json_encode($marketingUtms ?? [], JSON_THROW_ON_ERROR) }}"
    @if($marketingToken ?? null) data-marketing-token="{{ $marketingToken }}" data-marketing-attribution="{{ url('/analytics/'.$page->id.'/eu-attribute') }}" @endif @if($isPreview) data-preview-managed-body data-preview-schedules="{{ json_encode($previewSchedules, JSON_THROW_ON_ERROR) }}" @endif>
    {{-- TODO see how useful Preview Banner is / may be removed --}}
    {{-- @if($isPreview)
        @include('pages.components.preview-banner')
    @endif --}}
    {!! $backgroundHtml !!}

    <style>
        .custom-bg {
            position: fixed;
            inset: 0;
            z-index: -1;
            overflow: hidden;
            background-color: #000;
        }
        .custom-bg img, .custom-bg video {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .custom-bg--blurred img {
            filter: blur(40px) brightness(0.6);
            transform: scale(1.1); /* Prevent blur edges from showing */
        }
        .bg-gradient {
            position: fixed;
            inset: 0;
            z-index: 0;
        }
    </style>

    {!! $themeHtml !!}
    {!! $legalSheetHtml !!}
    {!! $qrHtml !!}
    @if($strictEuCompliance)
        @include('pages.components.marketing-preferences')
    @endif

    @include('pages.runtime', ['isPreview' => $isPreview])
</body>
</html>
