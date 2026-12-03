<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, follow">
    <title>{{ $type->labelForLocale($locale) }}</title>
</head>
<body>
    <main>
        <h1>{{ $type->labelForLocale($locale) }}</h1>
        <p>{{ $locale === 'de' ? 'Für diese Seite wurden noch keine entsprechenden rechtlichen Angaben hinterlegt.' : 'The corresponding legal information has not yet been provided for this page.' }}</p>
    </main>
</body>
</html>
