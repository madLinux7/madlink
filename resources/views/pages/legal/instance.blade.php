<!DOCTYPE html>
<html lang="{{ $locale }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, follow">
    <title>{{ $legal->type->labelForLocale($locale) }} // madlink</title>
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <link rel="icon" href="{{ asset('favicon.svg') }}">

    @include('pages.components.style.global-css')
    @include('pages.legal.css')
    @include('pages.components.style.font-faces', ['fontConfig' => $fontConfig])
</head>

<body>
    <div class="legal-background" aria-hidden="true"></div>

    <div class="legal-page">
        <main>
            <article class="legal-document">
                <h1>{{ $legal->type->labelForLocale($locale) }}</h1>
                @if ($legal->type === App\Enums\LegalType::Imprint)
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
