<style>
    /* Global Reset */
    *,
    *::before,
    *::after {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
    }

    /* Social icons */
    .madlink-social {
        --social-icon-size: 32px;
        display: flex;
        justify-content: center;
        gap: 16px;
        margin-top: 16px;
    }

    .madlink-social a {
        color: var(--accent-color);
        text-decoration: none;
        font-size: 14px;
        font-weight: 500;
        transition: color 0.15s ease;
        overflow: hidden;
    }

    .madlink-social a svg {
        width: var(--social-icon-size);
        height: var(--social-icon-size);
        display: block;
    }

    .madlink-social a:hover {
        color: #fff;
    }

    .support-wrapper {
        margin-top: 16px;
        display: flex;
        justify-content: center;
    }

    .support-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 10px 20px;
        font-family: var(--font-body);
        font-style: var(--font-body-style);
        font-synthesis: var(--font-body-synthesis);
        background: rgba(255, 255, 255, 0.1);
        backdrop-filter: blur(10px);
        border: 1px solid rgba(255, 255, 255, 0.2);
        border-radius: 9999px;
        color: var(--accent-color);
        font-weight: var(--font-head-weight);
        font-size: 14px;
        cursor: pointer;
        transition: all 0.2s ease;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }

    .support-btn:hover {
        background: rgba(255, 255, 255, 0.2);
        transform: translateY(-2px);
    }

    .support-icon {
        color: #ff4757;
    }

    .support-list {
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    .support-item {
        display: flex;
        align-items: center;
        gap: 16px;
        padding: 12px 16px;
        background: rgba(255, 255, 255, 0.05);
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 16px;
        text-decoration: none;
        color: inherit;
        transition: all 0.2s ease;
    }

    .support-item:hover {
        background: rgba(255, 255, 255, 0.1);
        transform: translateY(-1px);
    }

    .support-item-icon {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, 0.85);
        overflow: hidden;
        flex-shrink: 0;
    }

    .support-item-info {
        flex: 1;
        width: 100%;
        overflow: hidden;
        /*text-overflow: ellipsis;*/
        /*white-space: nowrap;*/
    }

    .support-item-title {
        font-weight: var(--font-head-weight);
        font-size: 16px;
    }

    .support-item-subtitle {
        font-size: 14px;
        font-family: monospace;
        color: rgba(255, 255, 255, 0.6);
        margin-top: 2px;
        text-overflow: ellipsis;
        overflow: hidden;
        width: 100%;
        height: 1.2em;
        white-space: nowrap;
    }

    .support-item-action {
        color: rgba(255, 255, 255, 0.5);
    }

        .madlink-qr {
            position: fixed;
            bottom: 24px;
            right: 24px;
            z-index: 50;
        }

        .madlink-qr-toggle {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            color: #fff;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            transition: background 0.15s ease;
        }

        .madlink-qr-toggle:hover {
            background: rgba(255, 255, 255, 0.25);
        }

        .madlink-qr-popup {
            position: absolute;
            bottom: 64px;
            right: 0;
            border-radius: 16px;
            padding: 16px;
            backdrop-filter: blur(8px);
            background: rgba(255, 255, 255, .6);
            box-shadow: 0 8px 32px rgba(0, 0, 0, .5);
            overflow: hidden;
        }

        .madlink-qr-popup img {
            width: 160px;
            height: 160px;
        }

        @media (max-width: 767px) {
            .madlink-qr {
                display: none;
            }
        }

        @media (min-width: 1056px) {
            .madlink-qr--always .madlink-qr-toggle {
                display: none !important;
            }

            .madlink-qr--always .madlink-qr-popup {
                display: block !important;
                bottom: 0 !important;
            }
        }

        @media (max-width: 1057px) {
            .madlink-qr--always {
                display: none !important;
            }
        }

    [hidden], [x-cloak] { display: none !important; }
    .madlink-body {
        background: #000;
        color: #fff;
        font-family: var(--font-body);
        font-weight: var(--font-body-weight);
        font-style: var(--font-body-style);
        font-synthesis: var(--font-body-synthesis);
        -webkit-font-smoothing: antialiased;
    }
    .support-item { width: 100%; font: inherit; text-align: left; cursor: pointer; }
    .support-item-icon svg { width: 24px; height: 24px; }
    .support-item-action { width: 16px; height: 16px; overflow: hidden; flex-shrink: 0; }
    .support-item-action svg { width: 16px; height: 16px; }

    .support-fallback { max-width: 100%; color: var(--accent-color); }
    .support-fallback-list { padding: 16px 24px; text-align: left; }
    .support-fallback-list a { color: inherit; }
    .support-fallback-list code { overflow-wrap: anywhere; }
    .madlink-qr-toggle { overflow: hidden; }
    .madlink-qr-toggle svg { width: 32px; height: 32px; }
    .madlink-qr-fallback { color: inherit; }
    .madlink-social { flex-wrap: wrap; }
    .madlink-page :focus-visible, .bs-portal :focus-visible, .madlink-qr :focus-visible {
        outline: 2px solid currentColor;
        outline-offset: 4px;
    }
    @media (prefers-reduced-motion: reduce) {
        .support-btn, .support-item, .link-button, .madlink-qr-toggle { transition: none; }
    }
</style>
