<!DOCTYPE html>
<html lang="{{ request()->getPreferredLanguage(['en', 'de']) ?? 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>madlink</title>
    <noscript><meta http-equiv="refresh" content="0;url={{ url('/go/'.$link->id) }}"></noscript>
</head>
<body data-marketing-redirect data-marketing-strict="true"
    data-marketing-utms="{{ json_encode($utms, JSON_THROW_ON_ERROR) }}"
    data-marketing-version="{{ \App\Services\PageViewEuAttributionService::INFORMATION_VERSION }}"
    data-marketing-forward="{{ $link->page->forward_utms ? 'true' : 'false' }}">
    <p><a data-link-id="{{ $link->id }}" href="{{ $link->url }}" rel="noreferrer">{{ $link->url }}</a></p>
    <noscript><a href="{{ url('/go/'.$link->id) }}">{{ app()->getLocale() === 'de' ? 'Weiter' : 'Continue' }}</a></noscript>
    @include('pages.runtime', ['isPreview' => false])
</body>
</html>
