#!/usr/bin/env python3
"""Trusted catalog gate. Candidate documents and Git objects are data only."""
import argparse
import hashlib
import io
import json
import pathlib
import re
import subprocess
import tarfile
import tomllib
import urllib.request

CORE = {slug: f'https://github.com/madLinux7/{slug}-madlink-theme' for slug in ('aviditas', 'humilis', 'aura')}
HASH = r'[a-f0-9]{40}'
PATH = r'[a-zA-Z0-9_-][a-zA-Z0-9_.-]*(?:/[a-zA-Z0-9_-][a-zA-Z0-9_.-]*)*'
REPO = r'https://(github\.com|codeberg\.org)/([A-Za-z0-9_-][A-Za-z0-9_.-]*(?:/[A-Za-z0-9_-][A-Za-z0-9_.-]*)+)'
LIMIT = 30 * 1024 * 1024


def require(condition, message):
    if not condition:
        raise ValueError(message)


def parse(builtin, community, *, historical=False):
    entries = {}
    slugs = set()
    for kind, text in [('official', builtin), ('community', community)]:
        document = tomllib.loads(text)
        require(type(document.pop('schema_version', None)) is int and tomllib.loads(text)['schema_version'] == 1, 'schema_version must be 1')
        for slug, theme in document.items():
            require(re.fullmatch(r'[a-z][a-z0-9]*(?:-[a-z0-9]+)*', slug) and len(slug) <= 64 and slug not in slugs, 'Invalid/duplicate slug')
            slugs.add(slug)
            require(kind == 'official' or slug not in CORE, 'Reserved builtin slug')
            require(type(theme) is dict and set(theme) == {'name', 'repo_url', 'versions'}, 'Invalid theme fields')
            require(type(theme['name']) is str and theme['name'].strip() and len(theme['name'].encode()) <= 200, 'Invalid name')
            repository = theme['repo_url']
            if historical and type(repository) is str and re.fullmatch(r'https://gitlab\.com/'+PATH, repository):
                segments = repository.removeprefix('https://gitlab.com/').split('/')
                require(len(segments) >= 2 and not any(s.endswith('.git') for s in segments), 'Invalid historical repository')
            else:
                repository_source(repository)
            if slug in CORE:
                require(repository == CORE[slug], 'Builtin repository mismatch')
            require(type(theme['versions']) is list and theme['versions'], 'Missing versions')
            for version in theme['versions']:
                require(type(version) is dict and set(version) == {'theme_version', 'commit'}, 'Invalid version fields')
                number, commit = version['theme_version'], version['commit']
                require(type(number) is int and 0 < number <= 9223372036854775807, 'Version must be a positive integer')
                require(type(commit) is str and re.fullmatch(HASH, commit), 'Full commit required')
                key = (slug, number)
                require(key not in entries, 'Duplicate version')
                entries[key] = dict(slug=slug, theme_version=number, commit=commit, repository_url=repository)
    require(set(CORE) <= slugs and len(entries) <= 2000, 'Missing builtin or oversized catalog')
    return entries


def check_history(entries, historical):
    for old in historical:
        for key, entry in entries.items():
            if key in old:
                require((entry['commit'], entry['repository_url']) == (old[key]['commit'], old[key]['repository_url']), 'Version was already assigned in catalog history: '+str(key))


def git(repository, *args):
    return subprocess.check_output(['git', '-c', 'safe.directory='+str(repository), '--no-replace-objects', '-C', str(repository), *args], stderr=subprocess.PIPE)


def history(repository, revision):
    require(re.fullmatch(HASH, revision), 'Exact trusted base commit required')
    require(git(repository, 'rev-parse', '--is-shallow-repository').strip() == b'false', 'Complete catalog history required')
    for commit in git(repository, 'rev-list', '--first-parent', revision).decode().splitlines():
        names = git(repository, 'ls-tree', '--name-only', commit).decode().splitlines()
        if 'builtin.toml' in names and 'community.toml' in names:
            yield parse(git(repository, 'show', commit+':builtin.toml').decode(), git(repository, 'show', commit+':community.toml').decode(), historical=True)
        # Earlier string-version JSON catalogs cannot reserve integer versions.


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        raise ValueError('Unexpected download redirect')


def download(url, limit):
    with urllib.request.build_opener(NoRedirect).open(urllib.request.Request(url, headers={'User-Agent': 'madlink-theme-checker/1'}), timeout=30) as response:
        require(response.status == 200, 'Unexpected download status')
        data = response.read(limit+1)
    require(len(data) <= limit, 'Download limit exceeded')
    return data


def repository_source(url):
    match = re.fullmatch(REPO, url) if type(url) is str else None
    require(match is not None, 'Invalid repository')
    host, path = match.groups()
    segments = path.split('/')
    require(len(segments) == 2 and not any(s.endswith('.git') for s in segments), 'Invalid repository')
    return host, path


def archive_source(repository, commit):
    host, path = repository_source(repository)
    require(re.fullmatch(HASH, commit), 'Full commit required')
    name = path.split('/')[-1]
    if host == 'github.com':
        return f'https://codeload.github.com/{path}/tar.gz/{commit}', name+'-'+commit
    if host == 'codeberg.org':
        return f'https://codeberg.org/api/v1/repos/{path}/archive/{commit}.tar.gz', name.lower()


def commit_tree(repository, commit):
    host, path = repository_source(repository)
    require(re.fullmatch(HASH, commit), 'Full commit required')
    items, total = [], None
    for page in range(1, 13):
        if host == 'github.com':
            url = f'https://api.github.com/repos/{path}/git/trees/{commit}?recursive=1'
        elif host == 'codeberg.org':
            url = f'https://codeberg.org/api/v1/repos/{path}/git/trees/{commit}?recursive=true&per_page=100&page={page}'
        response = json.loads(download(url, 2*1024*1024))
        require(type(response) is dict, 'Invalid inventory')
        entries = response.get('tree')
        # Codeberg returns tree: null on the final empty page.
        if host == 'codeberg.org' and 'tree' in response and entries is None and response.get('truncated') is False:
            entries = []
        require(type(entries) is list and type(response.get('truncated')) is bool, 'Incomplete inventory')
        if host == 'github.com':
            require(response['truncated'] is False, 'Incomplete inventory')
        if host == 'codeberg.org':
            if total is None:
                total = response.get('total_count')
            require(type(total) is int and 0 <= total <= 1024 and type(response.get('page')) is int and response['page'] == page and response.get('total_count') == total, 'Incomplete inventory')
        for entry in entries:
            require(type(entry) is dict, 'Invalid inventory entry')
            items.append(entry)
        require(len(items) <= 1024, 'Oversized inventory')
        if response['truncated'] is False:
            require(total is None or len(items) == total, 'Incomplete inventory')
            return items
        require(entries, 'Incomplete inventory')
    raise ValueError('Inventory pagination exceeds limits')


def inventory(repository, commit):
    files, seen, total = {}, set(), 0
    for item in commit_tree(repository, commit):
        path = item.get('path')
        require(type(path) is str and re.fullmatch(PATH, path) and path.count('/') <= 32 and path not in seen, 'Unsafe or duplicate path')
        seen.add(path)
        if item.get('type') == 'tree' and item.get('mode') == '040000':
            continue
        require(item.get('type') == 'blob' and item.get('mode') in ('100644', '100755'), 'Links/submodules forbidden')
        size = item.get('size')
        require(type(size) is int and 0 <= size <= 5*1024*1024 and type(item.get('sha')) is str and re.fullmatch(HASH, item['sha']), 'Invalid file')
        total += size
        files[path] = item['sha']
    require('theme.json' not in files, 'Legacy theme.json is not supported')
    require(total <= 25*1024*1024 and len(files) <= 256 and {'theme.toml', 'theme.blade.php', 'css.blade.php', 'LICENSE'} <= files.keys(), 'Invalid inventory')
    return files


def archive_files(data, root):
    # No filesystem extraction. PHP's strict archive reader is the second gate.
    files = {}
    with tarfile.open(fileobj=io.BytesIO(data), mode='r:gz') as tar:
        total = count = 0
        seen = set()
        for member in tar:
            count += 1
            require(count <= 1024 and member.name not in seen and re.fullmatch(PATH, member.name.rstrip('/')), 'Unsafe/duplicate archive path')
            seen.add(member.name)
            require(member.name == root or member.name.startswith(root+'/'), 'Wrong archive root')
            require(not any(k != 'comment' for k in member.pax_headers), 'Unsupported archive extension')
            if member.isdir():
                require(member.size == 0, 'Directory contents')
                continue
            require(member.isfile() and 0 <= member.size <= 5*1024*1024, 'Linked/oversized archive file')
            total += member.size
            require(total <= 25*1024*1024 and len(files) < 256, 'Archive limit exceeded')
            relative = member.name[len(root)+1:]
            require(relative, 'Invalid root file')
            files[relative] = tar.extractfile(member).read()
    return files


def prepare(candidate_repo, candidate_commit, base_repo, base_commit, output):
    require(re.fullmatch(r'[A-Za-z0-9_-]+/[A-Za-z0-9_-][A-Za-z0-9_.-]*', candidate_repo) and re.fullmatch(HASH, candidate_commit), 'Invalid candidate source')
    documents = [download(f'https://raw.githubusercontent.com/{candidate_repo}/{candidate_commit}/{name}.toml', 5*1024*1024).decode() for name in ('builtin', 'community')]
    entries = parse(*documents)
    past = list(history(base_repo, base_commit))
    check_history(entries, past)
    previous = past[0] if past else {}
    output.mkdir(parents=True, exist_ok=True)
    checks = []
    for key, entry in entries.items():
        if previous.get(key) == entry:
            continue
        repository, commit = entry['repository_url'], entry['commit']
        files = inventory(repository, commit)
        url, root = archive_source(repository, commit)
        data = download(url, LIMIT)
        contents = archive_files(data, root)
        require({p: hashlib.sha1(b'blob '+str(len(b)).encode()+b'\0'+b).hexdigest() for p,b in contents.items()} == files, 'Archive differs from commit')
        require('theme.json' not in contents, 'Legacy theme.json is not supported')
        manifest = tomllib.loads(contents['theme.toml'].decode('utf-8'))
        require(type(manifest['theme_version']) is int and manifest['theme_version'] == entry['theme_version'] and manifest['slug'] == entry['slug'] and manifest['repository_url'] == entry['repository_url'], 'Manifest mismatch')
        index = len(checks)
        (output/f'{index}.tar.gz').write_bytes(data)
        checks.append(dict(entry, archive_sha256=hashlib.sha256(data).hexdigest(), files=files))
    (output/'checks.json').write_text(json.dumps(checks))
    print(f'{len(checks)} new commit packages require isolated checks. Source and browser acceptance must be documented on the PR before maintainer merge.')


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--candidate-repository', required=True)
    p.add_argument('--candidate-commit', required=True)
    p.add_argument('--base-repository', type=pathlib.Path, required=True)
    p.add_argument('--base-commit', required=True)
    p.add_argument('--output', type=pathlib.Path, required=True)
    a = p.parse_args()
    prepare(a.candidate_repository, a.candidate_commit, a.base_repository, a.base_commit, a.output)
