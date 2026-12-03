'use strict'
// Trusted checker orchestration. Candidate code runs only in Chromium, inside the outer sandbox.
const { spawn } = require('node:child_process')
const { readFileSync, writeFileSync, mkdtempSync, rmSync } = require('node:fs')
const { tmpdir } = require('node:os')
const { join } = require('node:path')

async function capture(input, executable) {
  const profile = mkdtempSync(join(tmpdir(), 'theme-review-'))
  // The explicit target below owns the page; an unused startup renderer can exhaust the process budget.
  const browser = spawn(executable, [
    '--headless=new', '--no-startup-window', '--no-sandbox', '--remote-debugging-pipe', `--user-data-dir=${profile}`,
    '--disable-dev-shm-usage', '--disable-background-networking', '--disable-extensions',
    '--disable-gpu', '--disable-software-rasterizer', '--renderer-process-limit=2', '--num-raster-threads=1',
    '--disable-quic', '--no-first-run', '--host-resolver-rules=MAP * ~NOTFOUND',
  ], { stdio: ['ignore', 'ignore', 'pipe', 'pipe', 'pipe'], env: {
    ...process.env, XDG_CONFIG_HOME: profile, XDG_CACHE_HOME: profile,
  } })
  let sequence = 0
  let browserErrors = ''
  let buffer = ''
  let failure
  let sessionId
  let loaded
  let loadTimer
  const pending = new Map()
  const blocked = new Set()
  function fail(error) {
    failure = error
    for (const { reject, timer } of pending.values()) { clearTimeout(timer); reject(error) }
    pending.clear()
    if (loaded) { clearTimeout(loadTimer); loaded.reject(error); loaded = undefined }
  }
  function send(method, params = {}, target = sessionId) {
    if (failure) return Promise.reject(failure)
    const id = ++sequence
    return new Promise((resolve, reject) => {
      const timer = setTimeout(() => { pending.delete(id); reject(new Error(`CDP timeout: ${method}`)) }, 10000)
      pending.set(id, { resolve, reject, timer })
      browser.stdio[3].write(JSON.stringify({ id, method, params, ...(target ? { sessionId: target } : {}) }) + '\0')
    })
  }
  browser.on('error', fail)
  browser.stderr.on('data', chunk => { browserErrors = (browserErrors + chunk.toString()).slice(0, 8192) })
  browser.on('exit', (code, signal) => fail(new Error(`Chromium exited (${code ?? signal}): ${browserErrors}`)))
  browser.stdio[3].on('error', fail)
  browser.stdio[4].on('error', fail)
  browser.stdio[4].setEncoding('utf8')
  browser.stdio[4].on('data', chunk => {
    buffer += chunk
    let end
    while ((end = buffer.indexOf('\0')) !== -1) {
      const data = buffer.slice(0, end)
      buffer = buffer.slice(end + 1)
      let message
      try { message = JSON.parse(data) } catch { fail(new Error('Invalid CDP response')); return }
      if (message.id) {
        const request = pending.get(message.id)
        if (!request) continue
        pending.delete(message.id)
        clearTimeout(request.timer)
        if (message.error) request.reject(new Error(message.error.message))
        else request.resolve(message.result)
      } else if (message.sessionId === sessionId) {
        if (message.method === 'Page.loadEventFired' && loaded) {
          clearTimeout(loadTimer); loaded.resolve(); loaded = undefined
        }
        if (message.method === 'Fetch.requestPaused') {
          const { requestId, request } = message.params
          const path = request.url.startsWith('https://theme-review.invalid/')
            ? request.url.slice('https://theme-review.invalid'.length) : null
          const resource = path === '/' ? { body: Buffer.from(input.html).toString('base64'), type: 'text/html; charset=UTF-8' }
            : (Object.hasOwn(input.resources, path) ? input.resources[path] : null)
          const response = resource && request.method === 'GET'
            ? send('Fetch.fulfillRequest', { requestId, responseCode: 200,
              responseHeaders: [{ name: 'Content-Type', value: resource.type }], body: resource.body })
            : (blocked.add(request.url), send('Fetch.failRequest', { requestId, errorReason: 'BlockedByClient' }))
          response.catch(fail)
        }
      }
    }
  })
  try {
    const { targetId } = await send('Target.createTarget', { url: 'about:blank' })
    ;({ sessionId } = await send('Target.attachToTarget', { targetId, flatten: true }))
    await send('Page.enable')
    await send('Page.addScriptToEvaluateOnNewDocument', { source: 'window.__themeReviewMounted = false; document.addEventListener("madlink-theme-mounted", () => { window.__themeReviewMounted = true; }, { once: true });' })
    await send('Network.setBypassServiceWorker', { bypass: true })
    await send('Network.setCacheDisabled', { cacheDisabled: true })
    await send('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' }] })
    for (const [width, height] of [[1280, 900], [390, 844]]) {
      await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: false })
      const navigation = new Promise((resolve, reject) => {
        loaded = { resolve, reject }
        loadTimer = setTimeout(() => { loaded = undefined; reject(new Error('Page load timed out')) }, 10000)
      })
      await Promise.all([navigation, send('Page.navigate', { url: 'https://theme-review.invalid/' })])
      const evaluation = await send('Runtime.evaluate', { awaitPromise: true, returnByValue: true,
        expression: '(async () => { const deadline = performance.now() + 8000; while (!window.__themeReviewMounted) { if (performance.now() > deadline || document.querySelector("[data-theme-diagnostic]")) throw new Error("Theme runtime did not mount"); await new Promise(resolve => setTimeout(resolve, 20)); } await document.fonts.ready; window.scrollTo(0, 100); window.dispatchEvent(new Event("resize")); await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))); return { text: document.body.textContent, fonts: Array.from(document.fonts).every(font => font.status !== "error"), diagnostic: !!document.querySelector("[data-theme-diagnostic]") }; })()' })
      const result = evaluation.result?.value
      if (evaluation.exceptionDetails) throw new Error(`Browser initialization failed: ${evaluation.exceptionDetails.exception?.description || evaluation.exceptionDetails.text}`)
      if (!result?.fonts || result.diagnostic || !result.text.includes('Theme review <safe>') || !result.text.includes('Example link')) {
        throw new Error('Browser did not preserve required content or load its fonts')
      }
      const screenshot = await send('Page.captureScreenshot', { format: 'png' })
      writeFileSync(`${input.output}-${width}.png`, Buffer.from(screenshot.data, 'base64'))
      if (failure) throw failure
      if (blocked.size) throw new Error(`Browser requested resources outside its closed map: ${[...blocked].join(', ')}`)
    }
  } finally {
    clearTimeout(loadTimer)
    if (!failure) {
      try { await send('Browser.close', {}, null) } catch { /* Chromium may close the pipe before acknowledging shutdown. */ }
    }
    browser.kill('SIGTERM')
    await new Promise(resolve => {
      if (browser.exitCode !== null || browser.signalCode !== null) { resolve(); return }
      const timer = setTimeout(() => browser.kill('SIGKILL'), 1000)
      browser.once('exit', () => { clearTimeout(timer); resolve() })
    })
    rmSync(profile, { recursive: true, force: true })
  }
}

capture(JSON.parse(readFileSync(0, 'utf8')), process.argv[2]).catch(error => {
  process.stderr.write(`${error.message}\n`)
  process.exitCode = 1
})
