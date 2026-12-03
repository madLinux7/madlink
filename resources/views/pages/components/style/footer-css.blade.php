<style>
    .madlink-footer {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 24px;
        font-family: var(--font-body);
        font-style: var(--font-body-style);
        font-synthesis: var(--font-body-synthesis);
        font-weight: var(--font-body-weight);
        font-size: 14px;
        color: rgba(255, 255, 255, 0.6);
    }

    .madlink-footer :is(a, button) {
        color: inherit;
        font: inherit;
        padding: 0;
        border: 0;
        background: transparent;
        text-decoration: none;
        transition: color 0.15s ease;
    }

    .madlink-footer :is(a, button):hover {
        color: rgba(255, 255, 255, 0.9);
        cursor: pointer;
    }

    .madlink-footer-wrapper {
        margin-top: auto;
    }

    .madlink-footer-splitter {
        display: none;
    }
</style>
