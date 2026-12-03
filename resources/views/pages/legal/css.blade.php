<style>
    html, body { min-height: 100%; }

    body {
        --accent-color: #fff;
        --font-head: '{{ $fontConfig['head']['family'] }}', sans-serif;
        --font-body: '{{ $fontConfig['body']['family'] }}', sans-serif;
        --font-head-weight: {{ $fontConfig['head']['weight'] }};
        --font-body-weight: {{ $fontConfig['body']['weight'] }};
        --font-head-style: {{ $fontConfig['head']['style'] }};
        --font-body-style: {{ $fontConfig['body']['style'] }};
        --font-head-synthesis: {{ $fontConfig['head']['fixedWeight'] === null ? 'auto' : 'none' }};
        --font-body-synthesis: {{ $fontConfig['body']['fixedWeight'] === null ? 'auto' : 'none' }};
        background: #000;
        color: #fff;
        font-family: var(--font-body);
        font-weight: var(--font-body-weight);
        font-style: var(--font-body-style);
        font-synthesis: var(--font-body-synthesis);
        -webkit-font-smoothing: antialiased;
    }

    .legal-background, .legal-background__media { position: fixed; inset: 0; }
    .legal-background { z-index: 0; background: {{ $gradient->css() }}; }
    .legal-background__media { width: 100%; height: 100%; object-fit: cover; }
    .legal-background--blurred .legal-background__media { filter: blur(40px) brightness(.6); transform: scale(1.1); }

    .legal-page {
        position: relative;
        z-index: 1;
        width: min(100% - 32px, 720px);
        min-height: 100vh;
        margin: 0 auto;
        padding: 36px 0;
    }

    .legal-profile {
        margin-bottom: 28px;
        text-align: center;
    }

    .legal-avatar-link {
        display: inline-block;
        border-radius: 50%;
        transition: transform 0.2s ease;
    }

    .legal-avatar-link:hover {
        transform: scale(1.03);
    }

    .legal-avatar-link:focus-visible {
        outline: 3px solid var(--accent-color);
        outline-offset: 4px;
    }

    .legal-avatar {
        width: 100px;
        height: 100px;
        margin-bottom: 16px;
        border: 3px solid rgba(255, 255, 255, 0.3);
        border-radius: 50%;
        object-fit: cover;
    }

    .legal-title-wrapper {
        display: flex;
        flex-direction: row;
        align-items: center;
        justify-content: center;
        gap: 4px;
        margin-bottom: 8px;
    }

    .legal-title {
        color: var(--accent-color);
        font-family: var(--font-head);
        font-style: var(--font-head-style);
        font-synthesis: var(--font-head-synthesis);
        font-size: 24px;
        font-weight: var(--font-head-weight);
    }

    .legal-title-link {
        color: inherit;
        text-decoration: none;
    }

    .legal-title-link:hover {
        text-decoration: underline;
        text-underline-offset: 3px;
    }

    .legal-document {
        --privacy-label: #50505e;
        --privacy-border: #b4b4bc;
        overflow-wrap: anywhere;
        padding: clamp(24px, 5vw, 48px);
        border-radius: 24px;
        background: rgb(255 255 255 / .85);
        color: #1a1a2e;
        backdrop-filter: blur(12px);
        line-height: 1.65;
    }

    .legal-document :is(h1, .legal-document__title) { margin-bottom: 28px; font: var(--font-head-style) var(--font-head-weight) clamp(24px, 3vw, 40px) var(--font-head); font-synthesis: var(--font-head-synthesis); text-align: center }
    .legal-document h2:not(.legal-document__title) { margin-bottom: 24px; font: var(--font-head-style) var(--font-head-weight) clamp(18px, 2vw, 36px)/1.2 var(--font-head); font-synthesis: var(--font-head-synthesis); }
    .legal-document h3 { margin: 28px 0 10px; font-size: 20px; }
    .legal-document h4 { margin: 22px 0 8px; font-size: 17px; }
    .legal-document p, .legal-document ul, .legal-document ol { margin: 0 0 16px; }
    .legal-document ul, .legal-document ol { padding-left: 24px; }
    .legal-document a { color: #1a1a2e; font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }
    .legal-document a:focus-visible { border-radius: 2px; outline: 3px solid #1a1a2e; outline-offset: 3px; }

    {!! file_get_contents(resource_path('views/legal/legal-content.css')) !!}

    @media (max-width: 568px) {
        .legal-page { width: 100%; padding: 24px 16px; }
        .legal-document { border-radius: 18px; }
    }

    @media (prefers-reduced-motion: reduce) {
        .legal-background__video { display: none; }
    }
</style>
