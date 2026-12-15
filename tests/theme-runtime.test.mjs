import assert from "node:assert/strict";
import { after, before, test } from "node:test";
import { createServer } from "node:http";
import { spawn } from "node:child_process";
import { mkdtemp, readFile, rm } from "node:fs/promises";
import { tmpdir } from "node:os";
import { join, resolve } from "node:path";

// Real Chromium + installed Alpine, without adding a browser-test dependency.
let server, browser, profile, debugOrigin, origin;
const sockets = new Set();
const root = resolve(import.meta.dirname, "..");
const script = `export function init({root}) {
    window.events.push('module-init');
    root.dataset.moduleReady = 'true';
    const listener = () => window.pings++;
    window.addEventListener('fixture-ping', listener);
    return () => { window.events.push('module-dispose');
        window.removeEventListener('fixture-ping', listener); };
}`;
const documentHtml = (
    alpine = false,
    modules = [],
    label = "initial",
    styles = [],
) => `<!DOCTYPE html>
<html lang="en" data-preview-page-id="fixture" data-requires-alpine="${alpine}" data-theme-scripts='${JSON.stringify(modules)}'>
<head>${styles.map((path) => `<link rel="stylesheet" data-theme-style href="${path}">`).join("")}</head>
<body><main data-preview-root data-label="${label}" ${alpine ? `x-data="{init() {window.events.push('alpine-init'); window.inits++}, destroy() {window.events.push('alpine-destroy'); window.destroys++}}"` : ""}>
<button id="counter" ${alpine ? '@click="window.clicks++"' : ""}>${label}</button></main></body></html>`;

before(async () => {
    profile = await mkdtemp(
        join(process.env.TMPDIR || tmpdir(), "madlink-browser-"),
    );
    server = createServer(async (request, response) => {
        const path = new URL(request.url, "http://localhost").pathname;
        let content,
            type = "text/javascript";
        if (path === "/" || path.startsWith("/initial-")) {
            type = "text/html";
            const failing = path.startsWith("/initial-");
            const modules = failing
                ? ["/theme-assets/fixture/rev/effects.js"]
                : [];
            if (path === "/initial-script")
                modules.push("/theme-assets/fixture/rev/missing.js");
            const styles =
                path === "/initial-style"
                    ? ["/theme-assets/fixture/rev/missing.css"]
                    : [];
            content = documentHtml(failing, modules, "initial", styles)
                .replace(
                    "</head>",
                    `<script type="importmap">{"imports":{"alpinejs":"/alpine.js"}}</script></head>`,
                )
                .replace(
                    "</body>",
                    `<script type="module" data-core-runtime>
                    window.events=[]; window.inits=0; window.destroys=0; window.pings=0; window.clicks=0;
                    window.runtime = await import('/theme-runtime.js');
                    window.mountResult = await window.runtime.mountThemeDocument();
                    window.ready = true;
                </script></body>`,
                );
        } else if (
            [
                "/theme-runtime.js",
                "/core-components.js",
                "/marketing-preferences.js",
                "/preview-bridge.js",
            ].includes(path)
        ) {
            content = await readFile(
                join(root, "resources/js", path.slice(1)),
                "utf8",
            );
        } else if (path === "/alpine.js") {
            content = await readFile(
                join(root, "node_modules/alpinejs/dist/module.esm.js"),
                "utf8",
            );
        } else if (path.endsWith("/effects.js")) content = script;
        else if (path.endsWith("/throws.js"))
            content =
                'export function init() { throw new Error("fixture initializer"); }';
        else if (path.endsWith("/slow.css")) {
            await new Promise((resolve) => setTimeout(resolve, 100));
            type = "text/css";
            content = "main { color: rgb(1, 2, 3) }";
        } else if (path.endsWith("/red.css")) {
            type = "text/css";
            content = "main { color: rgb(200, 0, 0) }";
        } else {
            response.writeHead(404);
            response.end("Not found");
            return;
        }
        response.writeHead(200, {
            "Content-Type": type,
            "Cache-Control": "no-store",
        });
        response.end(content);
    });
    await new Promise((resolve) => server.listen(0, "127.0.0.1", resolve));
    origin = `http://127.0.0.1:${server.address().port}`;
    browser = spawn(
        process.env.CHROMIUM_BIN || "chromium",
        [
            "--headless=new",
            "--disable-gpu",
            "--no-first-run",
            "--no-default-browser-check",
            "--remote-debugging-port=0",
            `--user-data-dir=${profile}`,
            "about:blank",
        ],
        { stdio: ["ignore", "ignore", "pipe"] },
    );
    const endpoint = await new Promise((resolve, reject) => {
        let text = "";
        const timer = setTimeout(
            () => reject(new Error("Chromium startup timed out")),
            15000,
        );
        browser.once("error", reject);
        browser.stderr.on("data", (chunk) => {
            text += chunk;
            const match = text.match(/DevTools listening on (ws:\/\/[^\s]+)/);
            if (match) {
                clearTimeout(timer);
                resolve(match[1]);
            }
        });
        browser.once("exit", (code) =>
            reject(new Error(`Chromium exited ${code}: ${text}`)),
        );
    });
    debugOrigin = endpoint.replace(/^ws:/, "http:").split("/devtools/")[0];
});

after(async () => {
    for (const socket of sockets) socket.close();
    if (browser && browser.exitCode === null) {
        const exited = new Promise((resolve) => browser.once("exit", resolve));
        browser.kill();
        await exited;
    }
    if (server) await new Promise((resolve) => server.close(resolve));
    if (profile) await rm(profile, { recursive: true, force: true });
});

async function page(path = "/") {
    const target = await (
        await fetch(`${debugOrigin}/json/new?about:blank`, { method: "PUT" })
    ).json();
    const socket = new WebSocket(target.webSocketDebuggerUrl);
    sockets.add(socket);
    await new Promise((resolve, reject) => {
        socket.onopen = resolve;
        socket.onerror = reject;
    });
    let sequence = 0;
    const pending = new Map();
    socket.onmessage = ({ data }) => {
        const message = JSON.parse(data);
        const handler = pending.get(message.id);
        if (!handler) return;
        pending.delete(message.id);
        message.error
            ? handler.reject(new Error(JSON.stringify(message.error)))
            : handler.resolve(message.result);
    };
    function call(method, params) {
        return new Promise((resolve, reject) => {
            const id = ++sequence;
            pending.set(id, { resolve, reject });
            socket.send(JSON.stringify({ id, method, params }));
        });
    }
    async function evaluate(expression) {
        const result = await call("Runtime.evaluate", {
            expression,
            awaitPromise: true,
            returnByValue: true,
        });
        if (result.exceptionDetails)
            throw new Error(JSON.stringify(result.exceptionDetails));
        return result.result.value;
    }
    await call("Page.navigate", { url: origin + path });
    await evaluate(`new Promise((resolve,reject) => {
        let attempts=0; const timer=setInterval(() => {
            if(window.ready) {clearInterval(timer);resolve(true)}
            else if(++attempts>200) {clearInterval(timer);reject(new Error('bootstrap timed out'))}
        },20)
    })`);
    return {
        evaluate,
        async mount(html) {
            return evaluate(
                `runtime.mountThemeDocument(new DOMParser().parseFromString(${JSON.stringify(html)},'text/html'))`,
            );
        },
    };
}

const effects = "/theme-assets/fixture/revision/effects.js";
test("runtime is lazy; repeated swaps dispose/init once with one Alpine instance", async () => {
    const tab = await page();
    assert.equal(await tab.evaluate("typeof window.Alpine"), "undefined");
    await tab.mount(documentHtml(true, [effects], "one"));
    await tab.evaluate(
        'window.firstAlpine=window.Alpine; document.querySelector("#counter").click()',
    );
    for (let i = 0; i < 4; i++)
        await tab.mount(documentHtml(true, [effects], `swap-${i}`));
    assert.deepEqual(
        await tab.evaluate(`({inits,destroys,clicks,same:window.firstAlpine===window.Alpine,
        order:events.slice(0,2), scripts:document.querySelectorAll('[data-core-runtime]').length})`),
        {
            inits: 5,
            destroys: 4,
            clicks: 1,
            same: true,
            order: ["module-init", "alpine-init"],
            scripts: 1,
        },
    );
    await tab.evaluate(
        `window.dispatchEvent(new Event('fixture-ping'));document.querySelector('#counter').click()`,
    );
    assert.deepEqual(await tab.evaluate("({pings,clicks})"), {
        pings: 1,
        clicks: 2,
    });
    await tab.mount(documentHtml(false, [], "plain"));
    await tab.evaluate(`window.dispatchEvent(new Event('fixture-ping'))`);
    assert.equal(await tab.evaluate("pings"), 1);
    assert.equal(await tab.evaluate("destroys"), 5);
});

test("superseded stylesheet preparation never activates or commits stale content", async () => {
    const tab = await page();
    const slow = documentHtml(true, [effects], "stale", [
        "/theme-assets/fixture/old/slow.css",
    ]);
    const fast = documentHtml(true, [effects], "latest", [
        "/theme-assets/fixture/new/red.css",
    ]);

    // Start both preparations in the same task, without awaiting the first.
    const result = await tab.evaluate(`(async()=>{
        const first=runtime.mountThemeDocument(new DOMParser().parseFromString(${JSON.stringify(slow)},'text/html'));
        const second=runtime.mountThemeDocument(new DOMParser().parseFromString(${JSON.stringify(fast)},'text/html'));
        return [await first, await second];
    })()`);
    assert.deepEqual(result, [false, true]);
    assert.deepEqual(
        await tab.evaluate(`({label:document.querySelector('main').dataset.label,
        color:getComputedStyle(document.querySelector('main')).color,
        staged:document.querySelectorAll('[data-theme-staged]').length,
        styles:document.querySelectorAll('[data-theme-style]').length})`),
        { label: "latest", color: "rgb(200, 0, 0)", staged: 0, styles: 1 },
    );
});

test("resource failure keeps current DOM and listeners; init failure unwinds modules", async () => {
    const tab = await page();
    await tab.mount(documentHtml(true, [effects], "good"));
    assert.equal(
        await tab.mount(
            documentHtml(true, [effects], "bad", [
                "/theme-assets/fixture/bad/missing.css",
            ]),
        ),
        false,
    );
    assert.equal(
        await tab.evaluate('document.querySelector("main").dataset.label'),
        "good",
    );
    assert.equal(
        await tab.evaluate(
            'Boolean(document.querySelector("[data-theme-diagnostic]"))',
        ),
        true,
    );
    await tab.mount(
        documentHtml(
            true,
            [effects, "/theme-assets/fixture/rev/throws.js"],
            "init-fails",
        ),
    );
    assert.equal(
        await tab.evaluate(
            'Boolean(document.querySelector("[data-theme-diagnostic]"))',
        ),
        true,
    );
    assert.equal(await tab.evaluate("inits"), 2);
    await tab.evaluate(`window.dispatchEvent(new Event('fixture-ping'))`);
    assert.equal(await tab.evaluate("pings"), 0);
    await tab.mount(documentHtml(false, [], "recovered"));
    assert.equal(
        await tab.evaluate(
            'Boolean(document.querySelector("[data-theme-diagnostic]"))',
        ),
        false,
    );
});

test("local refresh reacts to invalid and recovered states with unchanged package bytes", async () => {
    const tab = await page();
    const result = await tab.evaluate(`(async () => {
        const {startDevelopmentRefresh} = await import('/preview-bridge.js');
        document.documentElement.dataset.themeRevision = 'same-bytes';
        document.documentElement.dataset.themeRefreshUrl = '/fixture-state';
        let calls = 0, refreshes = 0, diagnosed = false;
        const originalFetch = window.fetch;
        window.fetch = async () => {
            calls++;
            if(calls === 3) diagnosed = Boolean(document.querySelector('[data-theme-diagnostic]'));
            return {ok:true,status:200,json:async()=>({data:{revision:'same-bytes',valid:calls !== 2,errors:['prefix collision']}})};
        };
        startDevelopmentRefresh(() => {refreshes++});
        await new Promise((resolve,reject) => {
            let tries=0; const timer=setInterval(()=>{
                if(refreshes) {clearInterval(timer); resolve()}
                else if(++tries>250) {clearInterval(timer); reject(new Error('refresh did not recover'))}
            },20);
        });
        window.dispatchEvent(new PageTransitionEvent('pagehide'));
        window.fetch = originalFetch;
        return {refreshes,diagnosed,cleared:!document.querySelector('[data-theme-diagnostic]')};
    })()`);
    assert.deepEqual(result, { refreshes: 1, diagnosed: true, cleared: true });
});

test("initial resource failures diagnose theme loading but still start shared Alpine", async () => {
    for (const path of ["/initial-style", "/initial-script"]) {
        const tab = await page(path);
        assert.deepEqual(
            await tab.evaluate(`({mounted:mountResult, inits, modules:events.filter(e=>e==='module-init').length,
            diagnostic:!!document.querySelector('[data-theme-diagnostic]'), alpine:!!window.Alpine})`),
            {
                mounted: false,
                inits: 1,
                modules: 0,
                diagnostic: true,
                alpine: true,
            },
        );
    }
});

test("queued old attribute mutations are drained before teardown, never on detached nodes", async () => {
    const tab = await page();
    await tab.mount(documentHtml(true, [], "old"));
    const replacement = documentHtml(true, [], "replacement");
    const result = await tab.evaluate(`(async()=>{
        const outgoing = document.querySelector('main');
        window.detachedInits=0; window.liveScopes=0; let checks=0;
        const mounted = await runtime.mountThemeDocument(new DOMParser().parseFromString(${JSON.stringify(replacement)},'text/html'),()=>{
            if(++checks===2) {
                outgoing.setAttribute('x-data', '{init(){window.liveScopes++;if(!this.$el.isConnected)window.detachedInits++},destroy(){window.liveScopes--}}');
                outgoing.setAttribute('x-on:fixture-ping.window', 'window.pings++');
            }
            return true;
        });
        await new Promise(resolve=>setTimeout(resolve,0));
        window.dispatchEvent(new Event('fixture-ping'));
        return {mounted,detachedInits,liveScopes,pings};
    })()`);
    assert.deepEqual(result, {
        mounted: true,
        detachedInits: 0,
        liveScopes: 0,
        pings: 0,
    });
});

test("failed theme selection watches the requested package rather than the mounted one", async () => {
    const tab = await page();
    const result = await tab.evaluate(`(async()=>{
        const {startDevelopmentRefresh} = await import('/preview-bridge.js');
        document.documentElement.dataset.themeSlug='old-theme';
        document.documentElement.dataset.themeRevision='old-revision';
        document.documentElement.dataset.themeRefreshUrl='/theme-development/old-theme';
        let calls=0, refreshes=0; const urls=[];
        window.fetch=async url=>{urls.push(url);calls++;return {ok:true,status:200,json:async()=>({data:{revision: 'new-revision',valid:calls>1,errors:['invalid edit']}})}};
        startDevelopmentRefresh(()=>{refreshes++});
        document.dispatchEvent(new CustomEvent('madlink-theme-watch',{detail:'new-theme'}));
        await new Promise((resolve,reject)=>{let tries=0;const timer=setInterval(()=>{
            if(refreshes){clearInterval(timer);resolve()}else if(++tries>200){clearInterval(timer);reject(new Error('no recovery'))}
        },20)});
        window.dispatchEvent(new PageTransitionEvent('pagehide'));
        return {urls,refreshes,mounted:document.documentElement.dataset.themeSlug};
    })()`);
    assert.deepEqual(result, {
        urls: ["/theme-development/new-theme", "/theme-development/new-theme"],
        refreshes: 1,
        mounted: "old-theme",
    });
});

test("scheduling follows inclusive boundaries, canonical mounts, foreground, reconnect and teardown", async () => {
    const tab = await page();
    await tab.evaluate(`(async () => { window.scheduling = await import('/preview-bridge.js');
        window.clock = 0; window.scheduledTimers = new Map(); window.timerId = 0;
        Date.now = () => window.clock;
        window.originalTimeout = window.setTimeout;
        window.originalClearTimeout = window.clearTimeout;
        window.setTimeout = (callback, delay) => {const id = ++window.timerId; window.scheduledTimers.set(id, {callback, delay}); return id};
        window.clearTimeout = id => window.scheduledTimers.delete(id);
        document.body.dataset.previewSchedules = JSON.stringify({now:1000, links:{button:{start:1100,end:1200},tile:{start:null,end:999},top:{start:1001,end:null},plain:{start:null,end:null}}});
        document.body.insertAdjacentHTML('beforeend', '<section data-preview-links><a data-preview-link-id="button">Button</a><a data-preview-link-id="tile">Tile</a><a data-preview-link-id="top">Top</a><a data-preview-link-id="plain">Plain</a><template><a data-preview-link-id="tile"></a></template></section>');
        window.stopScheduling = window.scheduling.startPreviewScheduling().dispose; })()`);
    const marked = () =>
        tab.evaluate(
            `[...document.querySelectorAll('[data-preview-time-excluded]')].map(node=>node.dataset.previewLinkId)`,
        );
    assert.deepEqual(await marked(), ["button", "tile", "top"]);
    assert.equal(await tab.evaluate("document.querySelectorAll('[data-preview-schedule-warning] svg').length"), 3);
    assert.equal(
        await tab.evaluate("[...scheduledTimers.values()][0].delay"),
        1,
    );
    await tab.evaluate(
        `clock=100; [...scheduledTimers.values()][0].callback()`,
    );
    assert.deepEqual(await marked(), ["tile"]); // exactly start
    await tab.evaluate(`clock=200; window.dispatchEvent(new Event('online'))`);
    assert.deepEqual(await marked(), ["tile"]); // exactly end
    await tab.evaluate(
        `clock=201; document.dispatchEvent(new Event('visibilitychange'))`,
    );
    assert.deepEqual(await marked(), ["button", "tile"]);
    await tab.evaluate(
        `document.body.dataset.previewSchedules = JSON.stringify({now:5000,links:{button:{start:9999999999999,end:null}}}); document.dispatchEvent(new Event('madlink-theme-mounted'))`,
    );
    assert.deepEqual(await marked(), ["button"]);
    assert.equal(await tab.evaluate("scheduledTimers.size"), 1);
    assert.equal(
        await tab.evaluate("[...scheduledTimers.values()][0].delay"),
        2147483647,
    );
    await tab.evaluate(
        `document.body.dataset.previewSchedules = JSON.stringify({now:5000,links:{}}); document.dispatchEvent(new Event('madlink-theme-mounted'))`,
    );
    assert.deepEqual(await marked(), []);
    assert.equal(await tab.evaluate("scheduledTimers.size"), 0);
    assert.equal(await tab.evaluate("document.querySelectorAll('[data-preview-schedule-warning]').length"), 0);
    await tab.evaluate(
        `stopScheduling(); document.dispatchEvent(new Event('madlink-theme-mounted')); window.dispatchEvent(new Event('online'))`,
    );
    assert.equal(await tab.evaluate("scheduledTimers.size"), 0);
    assert.equal(await tab.evaluate("document.querySelectorAll('[data-preview-schedule-warning]').length"), 0);
});

test('scheduling restores important custom opacity and disposes active warnings and timers', async () => {
    const tab = await page();
    await tab.evaluate(`(async () => {
        const {startPreviewScheduling} = await import('/preview-bridge.js');
        window.scheduleTimers = new Map(); let id = 0;
        window.setTimeout = (callback, delay) => {scheduleTimers.set(++id, {callback,delay}); return id};
        window.clearTimeout = id => scheduleTimers.delete(id);
        document.body.dataset.previewSchedules = JSON.stringify({now:1000,links:{scheduled:{start:2000,end:null}}});
        document.body.insertAdjacentHTML('beforeend', '<section data-preview-links><a id="scheduled" data-preview-link-id="scheduled" style="opacity:1!important; color:red">Scheduled</a></section>');
        window.schedule = startPreviewScheduling();
    })()`);
    assert.equal(await tab.evaluate("getComputedStyle(document.querySelector('#scheduled')).opacity"), '0.33');
    assert.equal(await tab.evaluate('scheduleTimers.size'), 1);
    assert.equal(await tab.evaluate("document.querySelectorAll('[data-preview-schedule-warning] svg').length"), 1);
    await tab.evaluate('schedule.dispose()');
    assert.deepEqual(await tab.evaluate(`({timers:scheduleTimers.size,warnings:document.querySelectorAll('[data-preview-schedule-warning]').length,
        marker:document.querySelector('#scheduled').hasAttribute('data-preview-time-excluded'),
        opacity:document.querySelector('#scheduled').style.getPropertyValue('opacity'),priority:document.querySelector('#scheduled').style.getPropertyPriority('opacity'),
        color:document.querySelector('#scheduled').style.color})`), {timers:0,warnings:0,marker:false,opacity:'1',priority:'important',color:'red'});
    await tab.evaluate(`window.dispatchEvent(new Event('online')); document.dispatchEvent(new Event('madlink-theme-mounted'))`);
    assert.equal(await tab.evaluate('scheduleTimers.size'), 0);
});

test('scheduling warning geometry follows core transform transitions', async () => {
    const tab = await page();
    const shell = await readFile(join(root, 'resources/views/pages/show.blade.php'), 'utf8');
    const marker = shell.indexOf('body[data-preview-managed-body]');
    const css = shell.slice(shell.lastIndexOf('<style>', marker) + 7, shell.indexOf('</style>', marker));
    await tab.evaluate(`(async () => {
        const {startPreviewScheduling} = await import('/preview-bridge.js');
        document.body.setAttribute('data-preview-managed-body','');
        document.head.insertAdjacentHTML('beforeend', ${JSON.stringify('<style>'+css+'</style>')});
        document.body.dataset.previewSchedules = JSON.stringify({now:Date.now(),links:{moving:{start:Date.now()+3600000,end:null}}});
        document.body.insertAdjacentHTML('beforeend', '<section data-preview-links><a id="moving" data-preview-link-id="moving" style="display:block;width:200px;height:60px;transition:transform .1s">Moving</a></section>');
        window.schedule = startPreviewScheduling();
    })()`);
    await tab.evaluate(`document.querySelector('#moving').style.transform='translateY(40px)'; new Promise(resolve=>setTimeout(resolve,200))`);
    const geometry = await tab.evaluate(`({link:document.querySelector('#moving').getBoundingClientRect().top, warning:document.querySelector('[data-preview-schedule-warning]').getBoundingClientRect().top})`);
    assert.ok(Math.abs(geometry.link - geometry.warning) < 1, JSON.stringify(geometry));
    await tab.evaluate('schedule.dispose()');
});

test('scheduling canonical replacement uses receipt time and discards old nodes and warnings', async () => {
    const tab = await page();
    const canonical = documentHtml().replace('<body>', `<body data-preview-managed-body data-preview-schedules='${JSON.stringify({now:1000,links:{'draft-key':{start:1100,end:1200}}})}'>`)
        .replace('</main>', '<section data-preview-links><a id="replacement" data-preview-link-id="draft-key" style="opacity:.8!important">Replacement</a></section></main>');
    await tab.evaluate(`(async () => {
        const {startPreviewScheduling} = await import('/preview-bridge.js');
        window.clock = 0; Date.now = () => clock;
        window.scheduleTimers = new Map(); let id = 0;
        window.setTimeout = (callback,delay) => {scheduleTimers.set(++id,{callback,delay});return id};
        window.clearTimeout = id => scheduleTimers.delete(id);
        document.body.dataset.previewSchedules = JSON.stringify({now:1000,links:{'draft-key':{start:1100,end:1200}}});
        document.body.insertAdjacentHTML('beforeend', '<section data-preview-links><a id="old" data-preview-link-id="draft-key">Old</a></section>');
        window.oldNode = document.querySelector('#old'); window.schedule = startPreviewScheduling();
        const parsed = new DOMParser().parseFromString(${JSON.stringify(canonical)},'text/html');
        schedule.receive(parsed); clock=150;
        window.replaced = await runtime.mountThemeDocument(parsed);
    })()`);
    assert.deepEqual(await tab.evaluate(`({replaced,oldConnected:oldNode.isConnected,
        warnings:document.querySelectorAll('[data-preview-schedule-warning]').length,
        opacity:getComputedStyle(document.querySelector('#replacement')).opacity,
        timers:scheduleTimers.size,delay:[...scheduleTimers.values()][0].delay})`),
        {replaced:true,oldConnected:false,warnings:1,opacity:'1',timers:1,delay:51});
    await tab.evaluate(`clock=201; [...scheduleTimers.values()][0].callback()`);
    assert.equal(await tab.evaluate("getComputedStyle(document.querySelector('#replacement')).opacity"), '0.33');
    assert.equal(await tab.evaluate("document.querySelectorAll('[data-preview-schedule-warning]').length"), 1);
    await tab.evaluate('schedule.dispose()');
    assert.equal(await tab.evaluate('scheduleTimers.size'), 0);
});

test('scheduling active windows use success decoration and full opacity through both boundaries', async () => {
    const tab = await page();
    const shell = await readFile(join(root, 'resources/views/pages/show.blade.php'), 'utf8');
    const marker = shell.indexOf('body[data-preview-managed-body]');
    const css = shell.slice(shell.lastIndexOf('<style>', marker) + 7, shell.indexOf('</style>', marker));
    await tab.evaluate(`(async () => {
        const {startPreviewScheduling} = await import('/preview-bridge.js');
        window.clock = 0; Date.now = () => clock;
        window.scheduleTimers = new Map(); let id = 0;
        window.setTimeout = (callback,delay) => {scheduleTimers.set(++id,{callback,delay});return id};
        window.clearTimeout = id => scheduleTimers.delete(id);
        document.body.setAttribute('data-preview-managed-body','');
        document.head.insertAdjacentHTML('beforeend', ${JSON.stringify('<style>'+css+'</style>')});
        document.body.dataset.previewSchedules = JSON.stringify({now:1000,links:{scheduled:{start:1100,end:1200},plain:{start:null,end:null}}});
        document.body.insertAdjacentHTML('beforeend', '<section data-preview-links><a id="scheduled" data-preview-link-id="scheduled" style="opacity:.4!important">Scheduled</a><a id="plain" data-preview-link-id="plain">Plain</a></section>');
        window.schedule = startPreviewScheduling();
    })()`);
    assert.equal(await tab.evaluate("getComputedStyle(document.querySelector('#scheduled')).opacity"), '0.33');
    await tab.evaluate(`clock=100; [...scheduleTimers.values()][0].callback()`);
    assert.deepEqual(await tab.evaluate(`({active:document.querySelector('#scheduled').hasAttribute('data-preview-time-active'),
        state:document.querySelector('[data-preview-schedule-warning]').dataset.previewScheduleState,
        opacity:getComputedStyle(document.querySelector('#scheduled')).opacity,
        color:getComputedStyle(document.querySelector('[data-preview-schedule-warning]')).borderColor,
        expected:getComputedStyle(document.body).getPropertyValue('--success').trim(),
        plain:document.querySelector('#plain').hasAttribute('data-preview-time-active')})`),
        {active:true,state:'active',opacity:'1',color:'oklch(0.525 0.154 150.069)',expected:'oklch(0.525 0.154 150.069)',plain:false});
    await tab.evaluate(`clock=200; window.dispatchEvent(new Event('online'))`);
    assert.equal(await tab.evaluate("document.querySelector('#scheduled').hasAttribute('data-preview-time-active')"), true);
    await tab.evaluate(`clock=201; [...scheduleTimers.values()][0].callback()`);
    assert.equal(await tab.evaluate("getComputedStyle(document.querySelector('#scheduled')).opacity"), '0.33');
    assert.equal(await tab.evaluate("document.querySelector('[data-preview-schedule-warning]').dataset.previewScheduleState"), 'excluded');
    await tab.evaluate(`document.body.dataset.previewSchedules=JSON.stringify({now:2000,links:{}});document.dispatchEvent(new Event('madlink-theme-mounted'))`);
    assert.equal(await tab.evaluate("document.querySelectorAll('[data-preview-schedule-warning]').length"), 0);
    assert.equal(await tab.evaluate("document.querySelector('#scheduled').style.opacity"), '0.4');
    await tab.evaluate('schedule.dispose()');
});

const previewDrag = (data) => `(async () => {
    const {startPreviewBridge} = await import('/preview-bridge.js');
    startPreviewBridge();
    const data = new DataTransfer(); ${data}
    const fire = type => {
        const event = new DragEvent(type, {bubbles: true, cancelable: true, dataTransfer: data});
        document.querySelector('#counter').dispatchEvent(event);
        return event.defaultPrevented;
    };
    return {dragover: fire('dragover'), drop: fire('drop')};
})()`;

test('preview mode cancels the dragover and the drop of a dragged file', async () => {
    const tab = await page();
    assert.deepEqual(
        await tab.evaluate(previewDrag(`data.items.add(new File(['x'], 'photo.png', {type: 'image/png'}));`)),
        {dragover: true, drop: true},
    );
});

test('preview mode leaves a drag without files alone', async () => {
    const tab = await page();
    assert.deepEqual(
        await tab.evaluate(previewDrag(`data.setData('text/plain', 'dragged text');`)),
        {dragover: false, drop: false},
    );
});

const profileImageClick = (startBridge) => `(async () => {
    const {startPreviewBridge} = await import('/preview-bridge.js');
    document.body.insertAdjacentHTML('beforeend', '<img id="avatar" data-preview-profile-image alt=""><section data-preview-links><a id="link" data-preview-link-id="first" href="#">First</a></section>');
    window.posted = [];
    const channel = new MessageChannel();
    channel.port1.onmessage = ({data}) => window.posted.push(data);
    ${
        startBridge
            ? `startPreviewBridge();
    window.postMessage({type: 'madlink-preview-connect', pageId: 'fixture'}, location.origin, [channel.port2]);`
            : `for (const target of [window, MessagePort.prototype])
        target.postMessage = (data) => window.posted.push(data);`
    }
    window.settle = () => new Promise(resolve => setTimeout(resolve, 50));
    window.clickOn = async (selector) => {
        await settle();
        window.posted.length = 0;
        const event = new MouseEvent('click', {bubbles: true, cancelable: true});
        document.querySelector(selector).dispatchEvent(event);
        await settle();
        return {posted: [...window.posted], defaultPrevented: event.defaultPrevented};
    };
})()`;

test('preview mode posts the avatar click for the profile image and only the link click for a link', async () => {
    const tab = await page();
    await tab.evaluate(profileImageClick(true));
    assert.deepEqual((await tab.evaluate(`clickOn('#avatar')`)).posted, [
        {type: 'madlink-preview-avatar-click', pageId: 'fixture'},
    ]);
    assert.deepEqual((await tab.evaluate(`clickOn('#link')`)).posted, [
        {type: 'madlink-preview-link-click', pageId: 'fixture', linkKey: 'first'},
    ]);
});

test('without the preview bridge a click on the profile image posts nothing and changes nothing', async () => {
    const tab = await page();
    await tab.evaluate(profileImageClick(false));
    const before = await tab.evaluate('document.documentElement.outerHTML');
    assert.deepEqual(await tab.evaluate(`clickOn('#avatar')`), {posted: [], defaultPrevented: false});
    assert.equal(await tab.evaluate('document.documentElement.outerHTML'), before);
});
