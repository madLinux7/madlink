'use strict'
// Checker integration checks, executed only in the same isolated container as package reviews.
const { spawnSync } = require('node:child_process')
const { mkdtempSync, rmSync, existsSync, readFileSync } = require('node:fs')
const { join } = require('node:path')
const { tmpdir } = require('node:os')
const assert = require('node:assert/strict')
const root = mkdtempSync(join(tmpdir(), 'browser-checks-'))
const content = 'Theme review &lt;safe&gt; Example link'
const mount = 'setTimeout(() => document.dispatchEvent(new Event("madlink-theme-mounted")), 150)'
const resources = { '/favicon.ico': { type: 'image/svg+xml', body: Buffer.from('<svg xmlns="http://www.w3.org/2000/svg"/>').toString('base64') } }
const cases = [
  { name: 'mounted', body: content, script: mount, pass: true },
  { name: 'missing-content', body: 'Missing required content', script: mount, error: /required content/ },
  { name: 'external-resource', body: content + '<img src="https://outside.invalid/leak">', script: mount, error: /outside its closed map/ },
  { name: 'local-file-resource', body: content + '<img src="/private-file">', script: mount, error: /outside its closed map/ },
  { name: 'diagnostic', body: content + '<div data-theme-diagnostic>Mount failed</div>', script: mount, error: /Theme runtime did not mount|required content/ },
  { name: 'mount-timeout', body: content, script: '', error: /Theme runtime did not mount/ },
  { name: 'missing-browser', body: content, script: mount, executable: '/missing/chromium', error: /ENOENT/ },
]
try {
  for (const fixture of cases) {
    const output = join(root, fixture.name)
    const result = spawnSync(process.execPath, [join(__dirname, 'browser.cjs'), fixture.executable || 'chromium-browser'], {
      input: JSON.stringify({ html: `<!doctype html><html><head><link rel="icon" href="/favicon.ico"></head><body>${fixture.body}<script>${fixture.script}</script></body></html>`, resources, output }),
      encoding: 'utf8', timeout: 25000,
    })
    assert.ifError(result.error)
    assert.equal(result.signal, null, `${fixture.name} was killed`)
    if (fixture.pass) {
      assert.equal(result.status, 0, result.stderr)
      for (const width of [1280, 390]) assert.ok(existsSync(`${output}-${width}.png`))
    } else {
      assert.equal(result.status, 1, `${fixture.name} should fail: ${result.stderr}`)
      assert.match(result.stderr, fixture.error, `${fixture.name} failed for the wrong reason`)
    }
  }
  assert.match(readFileSync('/sys/fs/cgroup/pids.events', 'utf8'), /^max 0$/m, 'Chromium exhausted the sandbox process limit')
  process.stdout.write(`${cases.length} isolated browser readiness, resource and failure checks passed.\n`)
} finally {
  rmSync(root, { recursive: true, force: true })
}
