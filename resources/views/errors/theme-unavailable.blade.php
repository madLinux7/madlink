<!DOCTYPE html>
<html lang="en" data-preview-page-id="{{ $previewPageId ?? $publicPageId ?? '' }}"
    data-theme-slug="{{ $themeSlug ?? '' }}" data-theme-revision="{{ $themeRevision ?? 'missing' }}"
    @if(app()->environment('local') && isset($themeSlug)) data-theme-refresh-url="{{ route('theme-development.state', ['theme' => $themeSlug], false) }}" @endif>
<head @isset($previewPageId) data-preview-managed-head @endisset>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Temporarily unavailable</title>
    <style>
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #0f0c29;
            color: #fff;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
        }
        h1 {
            font-size: 1.5rem;
            font-weight: 600;
            margin: 0 0 .5rem;
        }
        p {
            margin: 0;
            opacity: .7;
            font-size: .95rem;
        }
        .box {
            text-align: center;
            padding: 2rem;
        }
    </style>
</head>
<body @isset($previewPageId) data-preview-managed-body @endisset>
    <div class="box">
        <h1>This page is temporarily unavailable.</h1>
        <p>Please check back soon.</p>
    </div>
    @if(isset($previewPageId) || (app()->environment('local') && isset($themeSlug)))
        @include('pages.runtime', ['isPreview' => isset($previewPageId)])
    @endif
</body>
</html>
