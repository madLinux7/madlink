#!/usr/bin/env node
import { spawn } from 'node:child_process';
import { mkdtemp, mkdir, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';

const [configPath, outputPath, colorScheme = 'light'] = process.argv.slice(2);
if (!configPath || !outputPath || !['light', 'dark'].includes(colorScheme)) {
    console.error('Usage: node tests/seed-container-screenshots.mjs CONFIG_JSON OUTPUT_DIR [light|dark]');
    process.exit(2);
}
const config = JSON.parse(await readFile(configPath, 'utf8'));
const origin = new URL(config.baseUrl);
if (!['127.0.0.1', 'localhost', '[::1]'].includes(origin.hostname)
    || !['http:', 'https:'].includes(origin.protocol) || origin.username || origin.password) {
    throw new Error('Screenshot target must be a loopback HTTP origin.');
}
if (!config.email || !config.password) throw new Error('Screenshot login credentials are missing.');
const baseUrl = origin.origin;
const output = resolve(outputPath);
await mkdir(output, { recursive: true });
const results = [];
let browser, socket, profile, sequence = 0, blockedRequests = 0, interrupted = false;
let viewport = { width: 1440, height: 1000 };
const pending = new Map();
const inflight = new Set();
let apiFailures = [];
let lastNetworkChange = Date.now();
let documentStatus = null, mainFrameId = null, expectedPath = null;
const visible = `(element) => Boolean(element && element.getClientRects().length && getComputedStyle(element).visibility !== 'hidden')`;
for (const signal of ['SIGINT', 'SIGTERM']) process.once(signal, () => {
    interrupted = true;
    socket?.close();
    browser?.kill('SIGTERM');
});

function call(method, params = {}) {
    if (interrupted) return Promise.reject(new Error('Screenshot run interrupted.'));
    return new Promise((resolve, reject) => {
        const id = ++sequence;
        const timer = setTimeout(() => {
            pending.delete(id);
            reject(new Error(`Chromium command timed out: ${method}`));
        }, 20000);
        pending.set(id, {
            resolve: value => { clearTimeout(timer); resolve(value); },
            reject: error => { clearTimeout(timer); reject(error); },
        });
        socket.send(JSON.stringify({ id, method, params }));
    });
}

async function evaluate(expression) {
    const response = await call('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
    if (response.exceptionDetails) {
        throw new Error(response.exceptionDetails.exception?.description ?? response.exceptionDetails.text);
    }
    return response.result.value;
}

async function waitFor(expression, description, timeout = 15000) {
    const deadline = Date.now() + timeout;
    do {
        try { if (await evaluate(expression)) return; }
        catch (error) {
            if (!/context|navigat|Cannot find/i.test(error.message)) throw error;
        }
        await delay(100);
    } while (Date.now() < deadline);
    throw new Error(`Timed out waiting for ${description}`);
}

async function ready() {
    await waitFor(`document.readyState === 'complete' && document.body?.innerText.trim().length > 0`, 'page content');
    await evaluate(`Promise.race([document.fonts.ready, new Promise(resolve => setTimeout(resolve, 5000))])`);
    const deadline = Date.now() + 8000;
    while ((inflight.size || Date.now() - lastNetworkChange < 350) && Date.now() < deadline) await delay(100);
    await evaluate(`Promise.race([Promise.all([...document.images].filter(image => image.loading !== 'lazy').map(image => image.complete ? Promise.resolve() : new Promise(resolve => {image.addEventListener('load', resolve, {once:true});image.addEventListener('error', resolve, {once:true})}))), new Promise(resolve => setTimeout(resolve, 3000))])`);
    await delay(350);
}

async function navigate(path, authenticated = false) {
    if (!path.startsWith('/') || path.startsWith('//')) throw new Error('Expected a local route.');
    expectedPath = new URL(path, baseUrl).pathname;
    documentStatus = null;
    inflight.clear();
    const response = await call('Page.navigate', { url: baseUrl + path });
    mainFrameId = response.frameId;
    if (response.errorText) throw new Error(`Navigation failed: ${response.errorText}`);
    await waitFor(`location.pathname === ${JSON.stringify(new URL(path, baseUrl).pathname)}`, path);
    await ready();
    if (documentStatus >= 400) throw new Error(`Document returned HTTP ${documentStatus}`);
    if (!await evaluate(`navigator.language.startsWith('en')`)) throw new Error('Chromium did not apply the requested English locale.');
    if (authenticated) {
        await waitFor(`Boolean(document.querySelector('.editor-layout')) && !document.querySelector('.loading-screen, .error-screen')`, 'authenticated dashboard');
    }
    const current = await evaluate('location.pathname');
    if (current !== expectedPath) throw new Error(`Unexpected redirect from ${expectedPath} to ${current}`);
    if (await evaluate(`Boolean(document.querySelector('.error-screen')) || /^\s*(500|503|Server Error|Internal Server Error)\b/i.test(document.body.innerText)`)) {
        throw new Error('Application rendered an error page.');
    }
}

async function exists(selector) {
    return evaluate(`[...document.querySelectorAll(${JSON.stringify(selector)})].some(${visible})`);
}

async function click(selector, text) {
    const expression = `(() => {
        const element = [...document.querySelectorAll(${JSON.stringify(selector)})].find(element => (${visible})(element) && !element.disabled ${text ? `&& (element.textContent.trim() === ${JSON.stringify(text)} || element.getAttribute('title') === ${JSON.stringify(text)})` : ''});
        if (!element) return false;
        element.scrollIntoView({block: 'center', behavior: 'instant'});
        element.click(); return true;
    })()`;
    await waitFor(expression, `clickable ${text ?? selector}`);
    await delay(350);
}

async function fill(selector, value) {
    await waitFor(`Boolean(document.querySelector(${JSON.stringify(selector)}))`, selector);
    await evaluate(`(() => {
        const element = document.querySelector(${JSON.stringify(selector)});
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(element, ${JSON.stringify(value)});
        element.dispatchEvent(new Event('input', {bubbles: true}));
        element.dispatchEvent(new Event('change', {bubbles: true}));
    })()`);
}

async function screenshot(name) {
    await ready();
    if (await evaluate(`document.documentElement.classList.contains('dark')`) !== (colorScheme === 'dark')) {
        throw new Error(`Dashboard did not apply ${colorScheme} mode.`);
    }
    if (apiFailures.length) throw new Error(`API request failed: ${apiFailures.join(', ')}`);
    const current = await evaluate('location.pathname');
    if (current !== expectedPath) throw new Error(`Unexpected redirect from ${expectedPath} to ${current}`);
    const { data } = await call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
    const file = `${name.replace(/[^a-zA-Z0-9_-]/g, '-')}.png`;
    await writeFile(join(output, file), Buffer.from(data, 'base64'));
    return file;
}

async function capture(name, action, options = {}) {
    const record = { name, viewport: { ...viewport }, status: 'failed' };
    apiFailures = [];
    try {
        await action();
        if (options.selector) await waitFor(`[...document.querySelectorAll(${JSON.stringify(options.selector)})].some(${visible})`, options.selector);
        record.path = await evaluate('location.pathname');
        record.file = await screenshot(name);
        record.status = 'captured';
        console.log(`Captured ${name}`);
    } catch (error) {
        record.error = error.message.replaceAll(config.password, '[redacted]').replaceAll(config.email, '[login]');
        console.error(`Failed ${name}: ${record.error}`);
    }
    results.push(record);
    return record.status === 'captured';
}

function skip(name, reason) {
    results.push({ name, status: 'skipped', reason });
    console.log(`Skipped ${name}: ${reason}`);
}

async function route(name, path, authenticated = true) {
    const captured = await capture(name, () => navigate(path, authenticated));
    if (!captured || !authenticated) return;
    const scrollable = await evaluate(`(() => {
        const element = [...document.querySelectorAll('.editor-panel')].find(element => (${visible})(element) && element.scrollHeight > element.clientHeight + 120);
        if (!element) return false;
        element.scrollTop = element.scrollHeight; return true;
    })()`);
    if (scrollable) await capture(`${name}-bottom`, async () => {});
}

async function dialog(name, path, trigger, selector = '[role="dialog"]') {
    await capture(name, async () => { await navigate(path, true); await trigger(); }, { selector });
}

async function setViewport(width, height) {
    viewport = { width, height };
    await call('Emulation.setDeviceMetricsOverride', { ...viewport, deviceScaleFactor: 1, mobile: width < 600 });
}

async function startBrowser() {
    profile = await mkdtemp(join(tmpdir(), 'madlink-seed-chromium-'));
    browser = spawn(process.env.CHROMIUM_BIN || 'chromium', [
        '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
        '--disable-background-networking', '--disable-component-update', '--disable-sync',
        '--lang=en-US', '--remote-debugging-address=127.0.0.1', '--remote-debugging-port=0',
        `--user-data-dir=${profile}`, 'about:blank',
    ], { stdio: ['ignore', 'ignore', 'pipe'] });
    const endpoint = await new Promise((resolve, reject) => {
        let stderr = '';
        const timer = setTimeout(() => reject(new Error('Chromium startup timed out.')), 20000);
        browser.once('error', error => { clearTimeout(timer); reject(error); });
        browser.once('exit', code => { clearTimeout(timer); reject(new Error(`Chromium exited ${code}: ${stderr.slice(-1500)}`)); });
        browser.stderr.on('data', chunk => {
            stderr = (stderr + chunk).slice(-5000);
            const match = stderr.match(/DevTools listening on (ws:\/\/[^\s]+)/);
            if (match) { clearTimeout(timer); resolve(match[1]); }
        });
    });
    const debugOrigin = endpoint.replace(/^ws:/, 'http:').split('/devtools/')[0];
    const target = await (await fetch(`${debugOrigin}/json/new?about:blank`, { method: 'PUT', signal: AbortSignal.timeout(10000) })).json();
    socket = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('Chromium connection timed out.')), 10000);
        socket.onopen = () => { clearTimeout(timer); resolve(); };
        socket.onerror = () => { clearTimeout(timer); reject(new Error('Chromium connection failed.')); };
    });
    socket.onmessage = ({ data }) => {
        const message = JSON.parse(data);
        if (message.id) {
            const handler = pending.get(message.id);
            if (!handler) return;
            pending.delete(message.id);
            message.error ? handler.reject(new Error(message.error.message)) : handler.resolve(message.result);
        } else if (message.method === 'Fetch.requestPaused') {
            const url = new URL(message.params.request.url);
            const allowed = url.origin === baseUrl || ['data:', 'blob:'].includes(url.protocol);
            if (!allowed) blockedRequests++;
            void call(allowed ? 'Fetch.continueRequest' : 'Fetch.failRequest', {
                requestId: message.params.requestId, ...(!allowed ? { errorReason: 'BlockedByClient' } : {}),
            }).catch(() => {});
        } else if (message.method === 'Network.requestWillBeSent') {
            inflight.add(message.params.requestId); lastNetworkChange = Date.now();
        } else if (['Network.loadingFinished', 'Network.loadingFailed'].includes(message.method)) {
            inflight.delete(message.params.requestId); lastNetworkChange = Date.now();
        } else if (message.method === 'Network.responseReceived') {
            const { response, type, frameId } = message.params;
            if (type === 'Document' && frameId === mainFrameId) documentStatus = response.status;
            const url = new URL(response.url);
            const anonymousProbe = url.pathname === '/api/v1/me' && response.status === 401;
            if (url.origin === baseUrl && url.pathname.startsWith('/api/v1/') && response.status >= 400 && !anonymousProbe) {
                apiFailures.push(`${response.status} ${url.pathname}`);
            }
        } else if (message.method === 'Page.javascriptDialogOpening') {
            void call('Page.handleJavaScriptDialog', { accept: message.params.type === 'beforeunload' }).catch(() => {});
        }
    };
    socket.onclose = () => {
        for (const handler of pending.values()) handler.reject(new Error('Chromium connection closed.'));
        pending.clear();
    };
    await call('Page.enable');
    await call('Runtime.enable');
    await call('Network.enable');
    await call('Fetch.enable', { patterns: [{ urlPattern: '*' }] });
    await call('Emulation.setLocaleOverride', { locale: 'en-US' });
    await call('Network.setUserAgentOverride', { userAgent: await evaluate('navigator.userAgent'), acceptLanguage: 'en-US,en;q=0.9' });
    await call('Network.setExtraHTTPHeaders', { headers: { 'Accept-Language': 'en-US,en;q=0.9' } });
    await call('Emulation.setEmulatedMedia', { features: [
        { name: 'prefers-reduced-motion', value: 'reduce' }, { name: 'prefers-color-scheme', value: colorScheme },
    ] });
    await setViewport(1440, 1000);
}

async function run() {
    await startBrowser();
    for (const [name, path] of [
        ['auth-login', '/dashboard/login'], ['auth-forgot-password', '/dashboard/forgot-password'],
        ['auth-reset-password', '/dashboard/reset-password?token=screenshot&email=screenshot%40example.invalid'], ['auth-invitation', '/dashboard/invitation'],
    ]) await route(name, path, false);
    skip('initial-setup', 'The supplied backup is already initialized; setup redirects to login.');
    skip('dialog-page-content-conflict', 'Requires a concurrent saved page change and a conflicting save; the capture run does not manufacture persistence conflicts.');
    skip('security-enrollment', 'Authenticator and passkey enrollment require changing account security; existing security settings are captured instead.');
    skip('security-recovery-codes', 'Recovery codes appear after security enrollment or regeneration; the capture run does not generate or expose account recovery secrets.');
    await navigate('/dashboard/login');
    await fill('#email', config.email);
    await fill('#password', config.password);
    await click('form button[type="submit"]');
    await waitFor(`Boolean(document.querySelector('.editor-layout'))`, 'successful login');
    const pages = await evaluate(`fetch('/api/v1/pages', {headers: {Accept:'application/json'}}).then(async response => {if (!response.ok) throw new Error('Page discovery failed: '+response.status); return (await response.json()).data})`);
    if (!Array.isArray(pages)) throw new Error('Page discovery returned an invalid response.');
    const page = pages[0];
    const editor = page ? `/dashboard/${encodeURIComponent(page.slug)}` : null;
    if (page) {
        for (const section of ['profile', 'links', 'design', 'support', 'analytics', 'legal']) {
            await route(`editor-${section}`, `${editor}/${section}`);
        }
    } else skip('page-editor-and-preview', 'The database contains no accessible page.');
    const settings = [
        'settings/user', 'settings/api-tokens', 'settings/media', 'settings/global', 'settings/about-and-licenses',
        'employee', 'invite', 'invites', 'all-invites', 'settings/page-assignment',
        'settings/account-management', 'settings/security-audit', 'settings/legal/imprint',
        'settings/legal/privacy', 'settings/legal/terms', 'settings/legal/cancellation', 'settings/legal/infrastructure',
    ];
    for (const path of settings) await route(path.replaceAll('/', '-'), `/dashboard/${path}`);
    if (page) {
        await dialog('dialog-page-switcher-create', `${editor}/profile`, () => click('.topbar__title-trigger'));
        await dialog('dialog-page-delete-confirmation', `${editor}/profile`, async () => {
            await click('.topbar__title-trigger'); await click('.page-item-actions .text-danger');
        }, '.delete-confirm');
        await dialog('dialog-profile-import', `${editor}/profile`, () => click('.setup-section button'));
        await dialog('dialog-media-picker', `${editor}/profile`, () => click('.image-upload__actions [aria-haspopup="dialog"]'), '.media-picker');
        await dialog('dialog-image-cropper', `${editor}/profile`, async () => {
            await click('.image-upload__actions [aria-haspopup="dialog"]');
            await click('.picker-gallery__item');
            await click('.media-picker__actions .btn-secondary');
        }, '.crop-dialog-content');
        await dialog('dialog-link-import', `${editor}/links`, () => click('.import-section button'));
        await dialog('link-edit-expanded', `${editor}/links`, () => click('.link-item__disclosure'), '.link-editor-panel');
        await dialog('link-create-wizard', `${editor}/links`, () => click('#add-link-btn'), '.link-item:last-child');
        await dialog('dialog-unsaved-changes', `${editor}/profile`, async () => {
            await fill('#title', `${page.title} screenshot draft`);
            await delay(500);
            await click('.side-nav__item--settings');
        }, '.unsaved-dialog');
        await dialog('dialog-theme-defaults', `${editor}/design`, () => click('button[title="Restore Defaults"]'));
        await dialog('dialog-marketplace-catalog', `${editor}/design`, () => click('.theme-card--marketplace'), '.marketplace-dialog .catalog-grid');
        await dialog('dialog-marketplace-detail', `${editor}/design`, () => click('.theme-card__info'), '.detail-dialog .detail');
    }
    await dialog('dialog-media-preview', '/dashboard/settings/media', () => click('.media-gallery__preview'), '.media-preview');
    await dialog('dialog-media-delete', '/dashboard/settings/media', async () => {
        await click('.media-gallery__name input:not(:disabled)');
        await click('.media-gallery__bulk .btn-danger');
    }, '.media-delete');
    await navigate('/dashboard/settings/legal/privacy', true);
    if (await exists('.legal-list-item')) {
        await capture('dialog-privacy-preview', async () => {
            await click('.legal-list-item');
            await click('.form-actions .btn-secondary', 'Preview');
        }, { selector: '.privacy-preview' });
    } else skip('dialog-privacy-preview', 'No privacy document exists in the supplied backup.');

    if (page && !page.theme_faulty) {
        for (const mode of ['desktop', 'mobile']) {
            await capture(`live-preview-${mode}`, async () => {
                await navigate(`${editor}/profile`, true);
                const full = mode === 'desktop';
                if (await evaluate(`document.querySelector('#page-preview-mode').getAttribute('aria-checked') === 'true'`) !== full) {
                    await click('#page-preview-mode');
                }
                await waitFor(`Boolean(document.querySelector('.phone-frame--${full ? 'full' : 'mobile'}'))`, `${mode} preview mode`);
                await waitFor(`Boolean(document.querySelector('.preview-pane iframe')?.contentDocument?.querySelector('[data-preview-root]'))`, 'rendered theme preview');
            });
        }
    } else skip('live-preview', page ? 'The first database page has no available theme.' : 'The database contains no page to preview.');
    await setViewport(390, 844);
    if (page) {
        for (const section of ['profile', 'links', 'design', 'support', 'analytics', 'legal']) {
            await route(`mobile-editor-${section}`, `${editor}/${section}`);
        }
        await dialog('mobile-navigation', `${editor}/profile`, () => click('.topbar__hamburger'), '.side-nav-content-dialog');
        if (!page.theme_faulty) {
            await dialog('mobile-preview-sheet', `${editor}/profile`, async () => {
                await click('.topbar__fab');
                await waitFor(`Boolean(document.querySelector('.preview-sheet iframe')?.contentDocument?.querySelector('[data-preview-root]'))`, 'rendered mobile theme preview');
            }, '.preview-sheet');
        }
    }
    await route('mobile-settings-user', '/dashboard/settings/user');
    await route('mobile-settings-api-tokens', '/dashboard/settings/api-tokens');
    await route('mobile-settings-media', '/dashboard/settings/media');
    for (const section of ['imprint', 'privacy', 'infrastructure']) {
        await route(`mobile-settings-legal-${section}`, `/dashboard/settings/legal/${section}`);
    }
    await route('mobile-settings-account-management', '/dashboard/settings/account-management');
}

const escapeHtml = value => String(value).replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[character]);
try {
    await run();
} catch (error) {
    results.push({ name: 'runner', status: 'failed', error: error.message.replaceAll(config.password, '[redacted]').replaceAll(config.email, '[login]') });
    console.error(`Screenshot run failed: ${results.at(-1).error}`);
} finally {
    if (socket?.readyState === WebSocket.OPEN) await call('Browser.close').catch(() => {});
    socket?.close();
    if (browser && browser.exitCode === null && browser.signalCode === null) {
        browser.kill('SIGTERM');
        await Promise.race([new Promise(resolve => browser.once('exit', resolve)), delay(3000)]);
        if (browser.exitCode === null && browser.signalCode === null) {
            browser.kill('SIGKILL');
            await new Promise(resolve => browser.once('exit', resolve));
        }
    }
    if (profile) {
        try {
            await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 });
        } catch (error) {
            results.push({ name: 'browser-cleanup', status: 'failed', error: error.message });
        }
    }
    const summary = Object.fromEntries(['captured', 'failed', 'skipped'].map(status => [status, results.filter(result => result.status === status).length]));
    await writeFile(join(output, 'manifest.json'), JSON.stringify({ createdAt: new Date().toISOString(), baseUrl, colorScheme, summary, blockedExternalRequests: blockedRequests, views: results }, null, 2) + '\n');
    await writeFile(join(output, 'index.html'), `<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>madlink isolated screenshots</title><style>body{font:16px system-ui;margin:32px;background:#f3f4f6;color:#18212c}main{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:24px}article{padding:16px;background:white;border-radius:12px}img{max-width:100%;height:auto;border:1px solid #ddd}h2{font-size:16px;overflow-wrap:anywhere}.failed{border:2px solid #c33}.skipped{color:#626873}</style><h1>madlink isolated screenshots</h1><p>${summary.captured} captured · ${summary.failed} failed · ${summary.skipped} inapplicable</p><main>${results.map(result => `<article class="${result.status}"><h2>${escapeHtml(result.name)}</h2>${result.file ? `<a href="${escapeHtml(result.file)}"><img loading="lazy" src="${escapeHtml(result.file)}" alt="${escapeHtml(result.name)}"></a>` : `<p>${escapeHtml(result.error ?? result.reason)}</p>`}</article>`).join('')}</main></html>\n`);
    console.log(`Screenshots: ${summary.captured} captured, ${summary.failed} failed, ${summary.skipped} skipped. ${join(output, 'index.html')}`);
    process.exitCode = summary.failed ? 1 : 0;
}
