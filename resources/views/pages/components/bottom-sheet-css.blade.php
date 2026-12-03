<style>
    /* Portal Wrapper */
    .bs-portal {
        position: fixed;
        inset: 0;
        z-index: 9999;
        pointer-events: none;
        display: flex;
        flex-direction: column;
        justify-content: flex-end;
    }

    /* Backdrop */
    .bs-backdrop-bg {
        position: absolute;
        inset: 0;
        background: rgba(0, 0, 0, 0.5);
        pointer-events: auto;
    }

    /* Sheet */
    .bottom-sheet {
        position: relative;
        background: #1a1a1a;
        color: #ffffff;
        width: 100%;
        max-width: 500px;
        margin: 0 auto;
        border-radius: 24px 24px 0 0;
        box-shadow: 0 -10px 40px rgba(0, 0, 0, 0.3);
        border: 1px solid rgba(255, 255, 255, 0.1);
        border-bottom: none;
        pointer-events: auto;
        height: fit-content;
        max-height: 85dvh;
    }

    .bottom-sheet--dragging .bs-pill {
        background: rgba(255, 255, 255, 0.6);
        transform: scaleX(1.15);
    }

    .bs-handle {
        width: 100%;
        padding: 16px;
        display: flex;
        justify-content: center;
        cursor: grab;
    }

    .bs-handle:active {
        cursor: grabbing;
    }

    .bs-pill {
        width: 48px;
        height: 5px;
        background: rgba(255, 255, 255, 0.3);
        border-radius: 10px;
        transition: background 0.15s ease, transform 0.15s ease;
    }

    .bs-content {
        overflow-y: auto;
        overscroll-behavior: contain;
        -webkit-overflow-scrolling: touch;
        max-height: calc(85dvh - 53px);
        padding: 0 24px 24px;
    }

    .bs-title {
        position: sticky;
        top: 0;
        z-index: 1;
        background: #1a1a1a;
        text-align: center;
        font-size: 18px;
        font-weight: var(--font-head-weight);
        margin: 0;
        padding-bottom: 24px;
    }

    .legal-sheet .bs-title {
        padding-bottom: 16px;
    }

    /* Transitions */
    .bs-fade-enter {
        transition: opacity 0.3s ease-in;
    }

    .bs-fade-enter-start {
        opacity: 0;
    }

    .bs-fade-enter-end {
        opacity: 1;
    }

    .bs-fade-leave {
        transition: opacity 0.3s ease-out;
    }

    .bs-fade-leave-start {
        opacity: 1;
    }

    .bs-fade-leave-end {
        opacity: 0;
    }

    .bs-slide-enter {
        transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1);
    }

    .bs-slide-enter-start {
        transform: translateY(100%);
    }

    .bs-slide-enter-end {
        transform: translateY(0);
    }

    .bs-slide-leave {
        transition: transform 0.3s ease-in;
    }

    .bs-slide-leave-start {
        transform: translateY(0);
    }

    .bs-slide-leave-end {
        transform: translateY(100%);
    }

    .legal-content {
        --privacy-label: #b8b8b8;
        --privacy-border: #454545;
        color: rgba(255, 255, 255, 0.8);
        line-height: 1.6;
        font-size: 14px;
        font-weight: 400;
    }

    .legal-content :is(h1, h2) { font-weight: 700; }
    .legal-content :is(h3, h4, h5, h6) { font-weight: 650; }
    .legal-content :is(strong, b, dt) { font-weight: 600; }
    .legal-content h2 { font-size: 18px; margin: 0 0 12px; }
    .legal-content h3 { font-size: 15px; margin: 18px 0 6px; }
    .legal-content h4 { font-size: 14px; margin: 12px 0 4px; }
    .legal-content ul { margin: 6px 0; padding-left: 20px; }
    .legal-content li { margin: 2px 0; }
    .legal-content a { color: rgba(255,255,255,0.9); text-decoration: underline; }
    .legal-content__empty { color: rgba(255,255,255,0.5); }

    {!! file_get_contents(resource_path('views/legal/legal-content.css')) !!}

    button.bs-handle { border: 0; background: transparent; color: inherit; }
    @media (prefers-reduced-motion: reduce) {
        .bs-portal *, .bs-portal *::before, .bs-portal *::after { transition: none; animation: none; }
    }
</style>
