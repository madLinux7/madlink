<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, follow">
    <title>{{ $legal->type->labelForLocale($locale) }} // {{ $page->title }} // madlink</title>
    <link rel="canonical" href="{{ $page->publicUrl().'/'.$legal->type->canonicalPath() }}">
    <link rel="icon" href="{{ asset('favicon.svg') }}">

    @include('pages.components.style.global-css')
    @include('pages.legal.css')
    @include('pages.components.style.font-faces', ['fontConfig' => $fontConfig])
</head>
<body>
    @include('pages.components.page-background', [
        'page' => $page,
        'gradient' => $gradient,
        'profileImageUrl' => $profileImageUrl,
        'backgroundUrl' => $backgroundUrl,
        'backgroundMimeType' => $backgroundMimeType,
        'isPreview' => false,
        'alwaysRenderGradient' => true,
        'containerClass' => 'legal-background',
        'gradientClass' => 'legal-background',
        'blurredClass' => 'legal-background--blurred',
        'mediaClass' => 'legal-background__media',
        'videoClass' => 'legal-background__video',
        'videoPreload' => 'metadata',
    ])

    <div class="legal-page">
        <header class="legal-profile">
            @if($profileImageUrl !== null)
                <a
                   class="legal-avatar-link" href="{{ $page->publicUrl().'?utm_source=legal-'.$legal->type->canonicalPath() }}"
                   aria-label="{{ $page->title }}"
                >
                    <img
                        class="legal-avatar"
                        src="{{ $profileImageUrl }}" alt="{{ $page->title }}"
                        width="100" height="100" loading="eager"
                    >
                </a>
            @endif
            <div class="legal-title-wrapper">
                <h1 class="legal-title">
                    <a class="legal-title-link" href="{{ $page->publicUrl().'?utm_source=legal-'.$legal->type->canonicalPath() }}">{{ $page->title }}</a>
                </h1>
            </div>
        </header>

        <main>
            <article class="legal-document">
                @if($legal->type === App\Enums\LegalType::PrivacyPolicy)
                    <h2 class="legal-document__title">{{ $legal->type->labelForLocale($locale) }}</h2>
                @else
                    <h1>{{ $legal->type->labelForLocale($locale) }}</h1>
                @endif
                @if($legal->type === App\Enums\LegalType::Imprint)
                    <x-legal.imprint :legal="$legal" :locale="$locale" />
                @else
                    <div class="legal-document__content">
                        {!! $legalContent !!}
                    </div>
                @endif
            </article>
        </main>
    </div>
</body>
</html>
