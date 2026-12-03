import { registerCoreComponents } from './core-components.js';

let alpinePromise = null;
let alpineStarted = false;
let disposers = [];
let generation = 0;
let commitQueue = Promise.resolve();
const preparations = new Set();

function alpineRuntime() {
    alpinePromise ??= import('alpinejs').then(({ default: Alpine }) => {
        registerCoreComponents(Alpine);
        window.Alpine = Alpine;
        return Alpine;
    });
    return alpinePromise;
}

function localUrl(value) {
    const url = new URL(value, location.href);
    if (url.origin !== location.origin || !url.pathname.startsWith('/theme-assets/')) {
        throw new Error('Invalid theme resource URL.');
    }
    return url.href;
}

function reportFailure(error) {
    console.error('madlink theme lifecycle:', error);
    showThemeDiagnostic(document.documentElement.lang === 'de'
        ? 'Das Theme konnte nicht vollständig aktualisiert werden.'
        : 'The theme could not be fully refreshed.');
}

export function showThemeDiagnostic(message) {
    let notice = document.querySelector('[data-theme-diagnostic]');
    if (!message) {
        notice?.remove();
        return;
    }
    if (!notice) {
        notice = document.createElement('aside');
        notice.dataset.themeDiagnostic = '';
        notice.setAttribute('role', 'status');
        notice.style.cssText = 'position:fixed;inset:auto 12px 12px;z-index:2147483647;padding:12px;background:#251b20;color:#fff;border:1px solid #c77;border-radius:8px;font:14px system-ui';
        document.body.append(notice);
    }
    notice.textContent = message;
}

function disposeTheme() {
    for (const dispose of disposers.reverse()) {
        try { dispose(); } catch (error) { console.error('madlink theme cleanup:', error); }
    }
    disposers = [];
}

function initializeTheme(modules) {
    const root = document.querySelector('[data-preview-root]');
    const diagnostics = JSON.parse(document.documentElement.dataset.themeDiagnostics || '[]');
    if (diagnostics.length || !root) {
        if (diagnostics.length) showThemeDiagnostic(diagnostics.join(' '));
        return;
    }
    const context = Object.freeze({
        root,
        isPreview: document.body.hasAttribute('data-preview-managed-body'),
        locale: document.documentElement.lang === 'de' ? 'de' : 'en',
    });
    try {
        for (const module of modules) {
            const dispose = module.init(context);
            if (typeof dispose !== 'function') throw new Error('Theme init() must return a synchronous disposer.');
            disposers.push(dispose);
        }
    } catch (error) {
        disposeTheme();
        reportFailure(error);
    }
}

function stageStyles(parsed, staged) {
    return Promise.all([...parsed.head.querySelectorAll('link[data-theme-style]')].map((source) => {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = localUrl(source.getAttribute('href'));
        link.media = 'not all';
        link.dataset.themeStyle = '';
        link.dataset.themeStaged = '';
        return new Promise((resolve, reject) => {
            const timer = setTimeout(() => finish(new Error('Theme stylesheet load timed out.')), 15000);
            const finish = (error) => {
                clearTimeout(timer);
                link.onload = null;
                link.onerror = null;
                error ? reject(error) : resolve();
            };
            staged.set(source, {
                node: link,
                dispose: () => {
                    finish(new Error('Theme stylesheet preparation cancelled.'));
                    link.remove();
                },
            });
            link.onload = () => finish();
            link.onerror = () => finish(new Error('Theme stylesheet could not be loaded.'));
            document.head.append(link);
        });
    }));
}

function syncAttributes(target, source) {
    for (const attribute of [...target.attributes]) target.removeAttribute(attribute.name);
    for (const attribute of source.attributes) target.setAttribute(attribute.name, attribute.value);
}

async function prepare(parsed, staged) {
    const values = JSON.parse(parsed.documentElement.dataset.themeScripts || '[]');
    if (!Array.isArray(values) || values.some((value) => typeof value !== 'string')) {
        throw new Error('Invalid theme module metadata.');
    }
    const modules = [];
    const stylesReady = stageStyles(parsed, staged);
    // Observe failures immediately even while ordered imports are pending.
    const styles = stylesReady.then(() => null, (error) => error);
    for (const value of values) {
        const module = await import(/* @vite-ignore */ localUrl(value));
        if (typeof module.init !== 'function') throw new Error('Theme module has no init() export.');
        modules.push(module);
    }
    const styleError = await styles;
    if (styleError) throw styleError;
    const Alpine = parsed.documentElement.dataset.requiresAlpine === 'true'
        ? await alpineRuntime()
        : window.Alpine;
    return { modules, Alpine };
}

function initializeAlpine(Alpine) {
    if (!Alpine) return;
    if (!alpineStarted) {
        Alpine.start();
        alpineStarted = true;
    } else {
        Alpine.initTree(document.body);
    }
}

async function commitWithAlpine(Alpine, isCurrent, commit) {
    const previous = commitQueue;
    let release;
    commitQueue = new Promise((resolve) => { release = resolve; });
    await previous;
    const observing = alpineStarted;
    Alpine ??= window.Alpine;
    try {
        if (!isCurrent()) return false;
        if (observing) {
            Alpine.deferMutations();
            Alpine.stopObservingMutations();
            // stopObservingMutations queues existing records into a microtask.
            // Drain them against the still-live old tree before destroying it.
            await Promise.resolve();
            Alpine.flushAndStopDeferringMutations();
        }
        if (!isCurrent()) return false;
        commit(Alpine, observing);
        return true;
    } finally {
        if (observing) Alpine.startObservingMutations();
        release();
    }
}

export function invalidateThemeRender() {
    generation += 1;
    for (const cancel of preparations) cancel();
    preparations.clear();
}

export function themeRenderGeneration() {
    return generation;
}

export async function patchThemeDocument(patch, isCurrent) {
    const currentGeneration = generation;
    const stillCurrent = () => currentGeneration === generation && isCurrent();
    try {
        return await commitWithAlpine(window.Alpine, stillCurrent, (Alpine, observing) => {
            disposeTheme();
            if (observing) Alpine.destroyTree(document.body);
            patch();
            initializeTheme([]);
            initializeAlpine(Alpine);
        });
    } catch (error) {
        if (stillCurrent()) reportFailure(error);
        return false;
    }
}

export async function mountThemeDocument(parsed = document, isCurrent = () => true) {
    invalidateThemeRender();
    const currentGeneration = generation;
    const initial = parsed === document;
    const staged = new Map();
    const cleanup = () => {
        for (const resource of staged.values()) resource.dispose();
        staged.clear();
    };
    preparations.add(cleanup);
    const stillCurrent = () => currentGeneration === generation && isCurrent();
    try {
        const { modules, Alpine } = await prepare(parsed, staged);
        if (!stillCurrent()) return false;
        const scroll = { left: window.scrollX, top: window.scrollY };
        const committed = await commitWithAlpine(Alpine, stillCurrent, (Alpine, observing) => {
            disposeTheme();
            if (initial) {
                for (const [source, resource] of staged) {
                    resource.node.media = source.getAttribute('media') || 'all';
                    delete resource.node.dataset.themeStaged;
                    source.replaceWith(resource.node);
                }
                staged.clear();
            } else {
                if (observing) Alpine.destroyTree(document.body);
                // Only core runtime script nodes survive. Parsed scripts are never replayed.
                const persistent = [...document.querySelectorAll('script[data-core-runtime]')];
                parsed.querySelectorAll('script').forEach((node) => node.remove());
                const head = [...parsed.head.childNodes].map((node) => {
                    const ready = staged.get(node);
                    if (!ready) return node;
                    ready.node.media = node.getAttribute('media') || 'all';
                    delete ready.node.dataset.themeStaged;
                    staged.delete(node);
                    return ready.node;
                });
                syncAttributes(document.documentElement, parsed.documentElement);
                syncAttributes(document.head, parsed.head);
                syncAttributes(document.body, parsed.body);
                document.head.replaceChildren(...head);
                document.body.replaceChildren(...parsed.body.childNodes, ...persistent);
            }
            showThemeDiagnostic('');
            initializeTheme(modules);
            initializeAlpine(Alpine);
        });
        if (!committed || !stillCurrent()) return false;
        if (!initial) window.scrollTo(scroll);
        document.dispatchEvent(new CustomEvent('madlink-theme-mounted'));
        return true;
    } catch (error) {
        if (stillCurrent()) {
            reportFailure(error);
            if (initial && document.documentElement.dataset.requiresAlpine === 'true') {
                try {
                    const Alpine = await alpineRuntime();
                    await commitWithAlpine(Alpine, stillCurrent, () => initializeAlpine(Alpine));
                } catch (coreError) {
                    if (stillCurrent()) reportFailure(coreError);
                }
            }
        }
        return false;
    } finally {
        preparations.delete(cleanup);
        cleanup();
    }
}
