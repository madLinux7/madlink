'use strict'
const { check } = require('./javascript.cjs')
const rejected = [
 'export function init(root) { root.addEventListener("click", () => { root.style = "background-image:url(https://example.invalid/leak)"; }); }',
 'export function init(root) { root.querySelector("style").textContent = "body{background:url(https://example.invalid/leak)}"; }',
 'export function init(root) { const entries=Object.entries(window); const pair=entries.find(entry => entry[0] === "fetch"); const f=pair[1]; root.addEventListener("click", () => f("https://example.invalid")); }',

 'function unused(fetch) {} fetch(\"https://example.invalid\")',
 'export function mount(root) { function unused(fetch) {} root.addEventListener(\"click\", () => fetch(\"https://example.invalid\")); }',
 'function unused(location) {} const w=window; w.location=\"https://example.invalid\"',
 'fetch("https://example.invalid")', 'window.fetch("https://example.invalid")',
 'const a = window; const f = a.fetch; f("https://example.invalid")',
 'const {fetch: f} = window; f("https://example.invalid")',
 'new XMLHttpRequest()', 'navigator.sendBeacon("/track")',
 'root.ownerDocument.cookie', 'root["owner" + "Document"]',
 'root.constructor.constructor("return window")()',
 'localStorage.setItem("id", "1")', 'parent.document',
 'const a = root; a.innerHTML = "bad"', 'import("https://example.invalid/a.js")',
 'const a = window; a.location = "https://example.invalid"',
 'root.querySelector("img").src = "https://example.invalid/pixel"',
 'Object.defineProperty(root, "secret", { get() { return window } })',
]
for (const source of rejected) {
 let failed = false
 try { check(source) } catch { failed = true }
 if (!failed) throw new Error(`Forbidden capability accepted: ${source}`)
}
for (const source of ['{fetch: null}', 'fetch(\"https://example.invalid\")']) {
 let rejected = false
 try { check(source, true, new Set(['fetch'])) } catch { rejected = true }
 if (!rejected) throw new Error('Alpine capability name accepted')
}
check('export function init(root) { root.classList.add("example-ready"); return () => root.classList.remove("example-ready"); }')
process.stdout.write(`${rejected.length} forbidden browser capabilities rejected.\n`)
