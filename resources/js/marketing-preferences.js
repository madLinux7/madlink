const storageKey = 'madlink.marketing-preferences';
const utmFields = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];
const baseTargets = new WeakMap();
let decision = null;
let decisionIsVolatile = false;
let attributionPending = false;
let attributedToken = null;

function config() {
    const data = document.body.dataset;
    return {
        strict: data.marketingStrict === 'true',
        preview: document.body.hasAttribute('data-preview-managed-body'),
        forward: data.marketingForward === 'true',
        version: Number(data.marketingVersion),
        utms: JSON.parse(data.marketingUtms || '{}'),
        token: data.marketingToken,
        attribution: data.marketingAttribution,
    };
}

function readDecision() {
    try {
        const value = JSON.parse(localStorage.getItem(storageKey));
        return value?.information_version === config().version
            && typeof value.statistics === 'boolean' && typeof value.forwarding === 'boolean'
            ? value : null;
    } catch {
        return null;
    }
}

function withUtms(target, utms) {
    const url = new URL(target, location.href);
    for (const field of utmFields) {
        if (typeof utms[field] === 'string' && !url.searchParams.has(field)) {
            url.searchParams.set(field, utms[field]);
        }
    }
    return url.href;
}

function applyDecision() {
    const state = config();
    if (state.preview || !state.strict) return;
    for (const link of document.querySelectorAll('a[data-link-id]')) {
        if (!baseTargets.has(link)) baseTargets.set(link, link.getAttribute('href'));
        const base = baseTargets.get(link);
        link.setAttribute('href', state.forward && decision?.forwarding ? withUtms(base, state.utms) : base);
    }
    if (decision?.statistics && state.token && attributedToken !== state.token && !attributionPending) {
        attributionPending = true;
        fetch(state.attribution, {
            method: 'POST', credentials: 'omit', keepalive: true,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ token: state.token, statistics_consent: true, information_version: state.version, ...state.utms }),
        }).then((response) => {
            if (response.ok) attributedToken = state.token;
        }).catch(() => {}).finally(() => { attributionPending = false; });
    }
}

function beacon(link) {
    const state = config();
    if (state.preview) return;
    const allowed = !state.strict || decision?.statistics === true;
    const payload = allowed ? {
        ...state.utms,
        ...(state.strict ? { statistics_consent: true, information_version: state.version } : {}),
    } : {};
    try {
        navigator.sendBeacon?.(`/go/${link.dataset.linkId}`, new Blob([JSON.stringify(payload)], { type: 'application/json' }));
    } catch {
        // Navigation remains available when the browser refuses the beacon.
    }
}

export function startPublicMarketing() {
    const sync = () => {
        if (config().preview) return;
        if (!decisionIsVolatile) decision = config().strict ? readDecision() : null;
        applyDecision();
        window.dispatchEvent(new CustomEvent('marketing-decision-changed'));
    };
    sync();
    window.addEventListener('pageshow', sync);
    window.addEventListener('storage', (event) => {
        if (event.key === storageKey || event.key === null) {
            decisionIsVolatile = false;
            sync();
        }
    });
    document.addEventListener('madlink-theme-mounted', sync);
    if (document.body.hasAttribute('data-marketing-redirect')) {
        const link = document.querySelector('a[data-link-id]');
        beacon(link);
        try { location.replace(link.href); } catch { /* The visible link remains usable. */ }
        return;
    }
    const track = (event) => {
        if (event.type === 'auxclick' && event.button !== 1) return;
        const link = event.target instanceof Element ? event.target.closest('a[data-link-id]') : null;
        if (link && /^[0-9A-HJKMNP-TV-Z]{26}$/i.test(link.dataset.linkId)) beacon(link);
    };
    document.addEventListener('click', track);
    document.addEventListener('auxclick', track);
}

export function registerMarketingPreferences(Alpine, sheetState) {
    Alpine.data('marketingPreferences', () => {
        const sheet = sheetState();
        let listener;
        return {
            ...sheet,
            banner: false,
            statistics: false,
            forwarding: false,
            storageFailed: false,
            init() {
                sheet.init.call(this);
                this.resetSelection();
                const state = config();
                this.banner = !state.preview && decision === null && utmFields.some((key) => typeof state.utms[key] === 'string');
                listener = () => {
                    this.resetSelection();
                    if (decision !== null) this.banner = false;
                };
                window.addEventListener('marketing-decision-changed', listener);
                this.$watch('open', (open) => { if (!open) this.resetSelection(); });
            },
            destroy() {
                window.removeEventListener('marketing-decision-changed', listener);
                sheet.destroy.call(this);
            },
            resetSelection() {
                this.statistics = decision?.statistics ?? false;
                this.forwarding = decision?.forwarding ?? false;
            },
            openPreferences() {
                this.resetSelection();
                this.banner = false;
                this.open = true;
            },
            dismissBanner() {
                this.banner = false;
                this.resetSelection();
            },
            saveChoice(choice) {
                if (config().preview) { this.closeSheet(); this.dismissBanner(); return; }
                decision = {
                    statistics: choice === 'all' || (choice === 'selected' && this.statistics),
                    forwarding: choice === 'all' || (choice === 'selected' && this.forwarding),
                    information_version: config().version,
                };
                try {
                    localStorage.setItem(storageKey, JSON.stringify(decision));
                    decisionIsVolatile = false;
                    this.storageFailed = false;
                } catch {
                    decisionIsVolatile = true;
                    this.storageFailed = true;
                }
                applyDecision();
                this.closeSheet();
                this.dismissBanner();
            },
        };
    });
}
