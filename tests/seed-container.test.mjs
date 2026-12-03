import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, writeFileSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { test } from 'node:test';

const script = resolve(import.meta.dirname, 'seed-container.sh');
const run = (...args) => spawnSync('bash', [script, ...args], { encoding: 'utf8' });

test('help describes the default directory without starting Docker', () => {
    const result = run('--help');
    assert.equal(result.status, 0, result.stderr);
    assert.match(result.stdout, /\/tmp\/madlink-isolated/);
    assert.match(result.stdout, /seed-container-screenshots/);
    assert.match(result.stdout, /--rm/);
});

function cleanupFixture(ownerMatches = true) {
    const root = mkdtempSync(join(tmpdir(), 'madlink-seed-cleanup-'));
    const destination = join(root, 'isolated data');
    const bin = join(root, 'bin');
    mkdirSync(destination);
    mkdirSync(bin);
    writeFileSync(join(destination, '.madlink-seed-container'), resolve(import.meta.dirname, '..') + '\n');
    writeFileSync(join(destination, 'database.sqlite'), 'isolated database');
    writeFileSync(join(root, 'screenshot.png'), 'keep screenshot');
    writeFileSync(join(root, 'container'), 'running');
    writeFileSync(join(bin, 'docker'), `#!/usr/bin/env bash
set -eu
case "$1" in
    info)
        if [[ "+" == "+" && "\${FAKE_UNOWNED:-0}" == 1 ]]; then
            mkdir -p "$FAKE_OWNER"
            printf 'unrelated' > "$FAKE_OWNER/keep.txt"
        fi
        ;;
    container)
        [[ "$2" == ls ]]
        if [[ "\${FAKE_RACE:-0}" == 1 ]]; then
            mkdir -p "$FAKE_OWNER"
            flock -n "$FAKE_OWNER/.lock" touch "$FAKE_ROOT/race-acquired" || true
        fi
        [[ ! -f "$FAKE_ROOT/container" ]] || echo fixture-id
        ;;
    inspect) printf '%s\\n' "$FAKE_OWNER" ;;
    rm) [[ "$*" == *--volumes* ]] && rm "$FAKE_ROOT/container" ;;
    *) echo "Unexpected Docker operation: $*" >&2; exit 99 ;;
esac
`, { mode: 0o755 });
    return {
        root, destination,
        remove: (extraEnv = {}) => spawnSync('bash', [script, '-d', destination, '--rm'], {
            encoding: 'utf8',
            env: { ...process.env, PATH: `${bin}:${process.env.PATH}`, FAKE_ROOT: root, FAKE_OWNER: ownerMatches ? destination : '/unrelated', ...extraEnv },
        }),
    };
}

test('--rm removes its container and data while preserving screenshots', () => {
    const fixture = cleanupFixture();
    try {
        const result = fixture.remove();
        assert.equal(result.status, 0, result.stderr);
        assert.equal(existsSync(fixture.destination), false);
        assert.equal(existsSync(join(fixture.root, 'container')), false);
        assert.equal(readFileSync(join(fixture.root, 'screenshot.png'), 'utf8'), 'keep screenshot');
        const repeated = fixture.remove();
        assert.equal(repeated.status, 0, repeated.stderr);
        assert.equal(existsSync(fixture.destination), false);
    } finally {
        rmSync(fixture.root, { recursive: true, force: true });
    }
});

test('--rm locks an initially missing directory before touching Docker containers', () => {
    const fixture = cleanupFixture();
    try {
        rmSync(fixture.destination, { recursive: true });
        const result = fixture.remove({ FAKE_RACE: '1' });
        assert.equal(result.status, 0, result.stderr);
        assert.equal(existsSync(join(fixture.root, 'race-acquired')), false);
        assert.equal(existsSync(fixture.destination), false);
    } finally {
        rmSync(fixture.root, { recursive: true, force: true });
    }
});

test('--rm preserves unrelated data that appears before it obtains the lock', () => {
    const fixture = cleanupFixture();
    try {
        rmSync(fixture.destination, { recursive: true });
        const result = fixture.remove({ FAKE_UNOWNED: '1' });
        assert.notEqual(result.status, 0);
        assert.equal(readFileSync(join(fixture.destination, 'keep.txt'), 'utf8'), 'unrelated');
        assert.equal(existsSync(join(fixture.root, 'container')), true);
    } finally {
        rmSync(fixture.root, { recursive: true, force: true });
    }
});

test('--rm refuses to delete an unrelated container or its data', () => {
    const fixture = cleanupFixture(false);
    try {
        const result = fixture.remove();
        assert.notEqual(result.status, 0);
        assert.match(result.stderr, /unrelated container/);
        assert.equal(readFileSync(join(fixture.destination, 'database.sqlite'), 'utf8'), 'isolated database');
        assert.equal(existsSync(join(fixture.root, 'container')), true);
    } finally {
        rmSync(fixture.root, { recursive: true, force: true });
    }
});

test('--rm requires the ownership marker before deleting any data', () => {
    const fixture = cleanupFixture();
    try {
        rmSync(join(fixture.destination, '.madlink-seed-container'));
        const result = fixture.remove();
        assert.notEqual(result.status, 0);
        assert.match(result.stderr, /not empty|ownership marker/);
        assert.equal(readFileSync(join(fixture.destination, 'database.sqlite'), 'utf8'), 'isolated database');
        assert.equal(existsSync(join(fixture.root, 'container')), true);
    } finally {
        rmSync(fixture.root, { recursive: true, force: true });
    }
});

test('invalid arguments and unsafe destinations fail before setup', () => {
    for (const args of [['--unknown'], ['-d'], ['-d', '/'], ['-d', resolve(import.meta.dirname, '..')]]) {
        const result = run(...args);
        assert.notEqual(result.status, 0);
        assert.match(result.stderr, /Error:/);
    }
});

test('an unrelated nonempty destination is preserved', () => {
    const destination = mkdtempSync(join(tmpdir(), 'madlink-seed-cli-'));
    try {
        writeFileSync(join(destination, 'keep.txt'), 'untouched');
        const result = run('-d', destination);
        assert.notEqual(result.status, 0);
        assert.match(result.stderr, /not empty/);
        assert.equal(readFileSync(join(destination, 'keep.txt'), 'utf8'), 'untouched');
    } finally {
        rmSync(destination, { recursive: true, force: true });
    }
});
