import copy
import io
import tarfile
import unittest
import pathlib
import subprocess
import tempfile
import json
import hashlib
from unittest.mock import patch
from catalog import parse, check_history, archive_files, history, CORE, repository_source, archive_source, inventory, prepare


def builtin():
    return 'schema_version = 1\n'+''.join(f'[{s}]\nname="{s}"\nrepo_url="{r}"\nversions=[{{theme_version=1,commit="'+('a'*40)+'"}]\n' for s,r in CORE.items())


class CatalogTests(unittest.TestCase):
    def test_additional_official_theme_is_allowed_but_core_remains_reserved(self):
        extra = '[extra]\nname="Extra"\nrepo_url="https://github.com/example/theme"\nversions=[{theme_version=1,commit="'+('a'*40)+'"}]\n'
        self.assertIn(('extra', 1), parse(builtin()+extra, 'schema_version=1\n'))
        for slug in CORE:
            with self.subTest(slug=slug), self.assertRaises(ValueError):
                official = 'schema_version=1\n'+''.join('['+block for block in builtin().split('[')[1:] if not block.startswith(slug+']'))
                moved = extra.replace('[extra]', '['+slug+']').replace('https://github.com/example/theme', CORE[slug])
                parse(official, 'schema_version=1\n'+moved)

    def test_unknown_catalog_fields_are_rejected(self):
        theme = '[example]\nname="Example"\nrepo_url="https://github.com/example/theme"\nversions=[{theme_version=1,commit="'+('a'*40)+'"}]\n'
        valid = 'schema_version=1\n'+theme
        self.assertEqual(4, len(parse(builtin(), valid)))
        for candidate in [valid+'unexpected="value"\n',
                          valid.replace('theme_version=1,', 'unexpected="value",theme_version=1,'),
                          'schema_version=1\nunexpected="value"\n'+theme]:
            with self.subTest(candidate=candidate), self.assertRaises(ValueError):
                parse(builtin(), candidate)

    def test_supported_repository_urls_and_archive_roots(self):
        commit = 'a'*40
        for url, root in [('https://github.com/author/theme', 'theme-'+commit),
                          ('https://codeberg.org/author/Theme', 'theme')]:
            with self.subTest(url=url):
                self.assertEqual(root, archive_source(url, commit)[1])
                community = 'schema_version=1\n[example]\nname="Example"\nrepo_url="'+url+'"\nversions=[{theme_version=1,commit="'+commit+'"}]'
                self.assertEqual(url, parse(builtin(), community)[('example', 1)]['repository_url'])
        for host in ['github.com', 'codeberg.org', 'gitlab.com']:
            for url in [f'http://{host}/a/b', f'https://{host}/a/b.git', f'https://{host}/a/b/',
                        f'https://user@{host}/a/b', f'https://{host}:443/a/b', f'https://{host}/a/b?x=1',
                        f'https://{host}/a/b#readme', f'https://{host}/a/../b', f'https://{host}/a/%2e%2e/b', f'https://{host}.evil.test/a/b']:
                with self.subTest(url=url), self.assertRaises(ValueError):
                    repository_source(url)
        for url in ['https://gitlab.com/a/b', 'https://gitlab.com/group/subgroup/theme', 'https://gitlab.example.com/a/b', 'https://github.com/a/b/c', 'https://codeberg.org/a/b/c']:
            with self.assertRaises(ValueError):
                repository_source(url)

    def test_gitlab_sources_are_rejected_before_download(self):
        for url in ['https://gitlab.com/group/theme', 'https://gitlab.com/group/subgroup/theme']:
            community = 'schema_version=1\n[example]\nname="Example"\nrepo_url="'+url+'"\nversions=[{theme_version=1,commit="'+('a'*40)+'"}]'
            with self.subTest(url=url), patch('catalog.download') as fetch:
                for operation in [lambda: parse(builtin(), community),
                                  lambda: archive_source(url, 'a'*40),
                                  lambda: inventory(url, 'a'*40)]:
                    with self.assertRaisesRegex(ValueError, 'Invalid repository'):
                        operation()
                fetch.assert_not_called()

    def provider_tree(self):
        return [dict(path=p, mode='100644', type='blob', size=1, sha='a'*40)
                for p in ['theme.toml', 'theme.blade.php', 'css.blade.php', 'LICENSE']]

    def test_provider_pagination(self):
        host = 'codeberg.org'
        tree = self.provider_tree()
        responses = [tree[:2], tree[2:], []]
        responses = [dict(tree=entries or None, page=i+1, total_count=4, truncated=i < 2) for i,entries in enumerate(responses)]
        with patch('catalog.download', side_effect=[json.dumps(r).encode() for r in responses]) as fetch:
            self.assertEqual({item['path']: 'a'*40 for item in tree}, inventory(f'https://{host}/author/theme', 'b'*40))
            self.assertEqual(3, fetch.call_count)
            self.assertIn('page=2', fetch.call_args_list[1].args[0])
            self.assertIn('b'*40, fetch.call_args_list[0].args[0])

    def test_maximum_inventory_can_end_on_empty_twelfth_page(self):
        tree = [dict(path='directory'+str(i), type='tree', mode='040000') for i in range(1020)]+self.provider_tree()
        host = 'codeberg.org'
        def response(url, limit):
            page = int(url.rsplit('page=', 1)[1])
            entries = tree[(page-1)*100:page*100]
            return json.dumps(dict(tree=entries or None, page=page, total_count=1024, truncated=bool(entries))).encode()
        with patch('catalog.download', side_effect=response) as fetch:
            self.assertEqual(4, len(inventory(f'https://{host}/author/theme', 'a'*40)))
            self.assertEqual(12, fetch.call_count)

    def test_unsafe_or_incomplete_provider_trees_fail_closed(self):
        host = 'codeberg.org'
        for failure in ['symlink', 'submodule', 'path', 'duplicate', 'hash', 'missing', 'oversized', 'malformed', 'endless', 'incomplete']:
            tree = self.provider_tree()
            if failure == 'symlink': tree[0]['mode'] = '120000'
            if failure == 'submodule': tree[0]['type'] = 'commit'
            if failure == 'path': tree[0]['path'] = '../escape'
            if failure == 'duplicate': tree.append(tree[0])
            if failure == 'hash': tree[0]['sha'] = 'short'
            if failure == 'missing': tree = []
            if failure == 'oversized': tree = tree*257
            if failure == 'malformed': tree = {'unexpected': True}
            def response(url, limit):
                return json.dumps(dict(tree=tree, total_count=len(tree)+(failure == 'incomplete'), page=1, truncated=failure == 'endless')).encode()
            with self.subTest(host=host, failure=failure), patch('catalog.download', side_effect=response), self.assertRaises(ValueError):
                inventory(f'https://{host}/author/theme', 'a'*40)

    def test_prepare_binds_provider_archives_to_inventory_and_manifest(self):
        url = 'https://codeberg.org/author/theme'
        commit = 'a'*40
        manifest = dict(slug='example', theme_version=1, repository_url=url)
        files = {'theme.toml': ('slug="example"\ntheme_version=1\nrepository_url="'+url+'"\n').encode(), 'theme.blade.php': b'<main/>', 'css.blade.php': b'', 'LICENSE': b'MIT'}
        community = ('schema_version=1\n[example]\nname="Example"\nrepo_url="'+url+'"\nversions=[{theme_version=1,commit="'+commit+'"}]').encode()
        archive_url, root = archive_source(url, commit)
        stream = io.BytesIO()
        with tarfile.open(fileobj=stream, mode='w:gz', format=tarfile.USTAR_FORMAT) as tar:
            for name, contents in files.items():
                member = tarfile.TarInfo(root+'/'+name)
                member.size = len(contents)
                tar.addfile(member, io.BytesIO(contents))
        hashes = {p:hashlib.sha1(b'blob '+str(len(b)).encode()+b'\0'+b).hexdigest() for p,b in files.items()}
        previous = parse(builtin(), 'schema_version=1')
        for tamper in [False, True]:
            expected = dict(hashes)
            if tamper: expected['LICENSE'] = 'b'*40
            with tempfile.TemporaryDirectory() as temp, patch('catalog.history', return_value=[previous]), patch('catalog.inventory', return_value=expected), patch('catalog.download', side_effect=[builtin().encode(), community, stream.getvalue()]) as fetch:
                if tamper:
                    with self.assertRaisesRegex(ValueError, 'Archive differs from commit'):
                        prepare('author/catalog', commit, pathlib.Path(temp), commit, pathlib.Path(temp))
                else:
                    prepare('author/catalog', commit, pathlib.Path(temp), commit, pathlib.Path(temp))
                    checks = json.loads((pathlib.Path(temp)/'checks.json').read_text())
                    self.assertEqual(hashes, checks[0]['files'])
                    self.assertEqual(url, checks[0]['repository_url'])
                self.assertEqual(archive_url, fetch.call_args.args[0])

    def test_integer_schema(self):
        entries = parse(builtin(), 'schema_version=1')
        self.assertEqual(3, len(entries))
        for bad in ['"1"', '1.0', '0', '-1', 'true']:
            with self.subTest(bad=bad), self.assertRaises(ValueError):
                parse(builtin().replace('theme_version=1', 'theme_version='+bad), 'schema_version=1')

    def test_duplicates_and_reserved_slugs(self):
        with self.assertRaises(ValueError):
            parse(builtin(), builtin())
        with self.assertRaises(ValueError):
            parse(builtin().replace('theme_version=1,commit="'+('a'*40)+'"}', 'theme_version=1,commit="'+('a'*40)+'"},{theme_version=1,commit="'+('b'*40)+'"}'), 'schema_version=1')
        with self.assertRaises(ValueError):
            parse(builtin()+'[aviditas]\nname="again"', 'schema_version=1')

    def test_removed_history_cannot_be_reused(self):
        original = parse(builtin(), 'schema_version=1')
        candidate = copy.deepcopy(original)
        check_history({}, [original])
        check_history(original, [{}, original])
        candidate[('aura',1)]['commit'] = 'b'*40
        with self.assertRaises(ValueError):
            check_history(candidate, [{}, original])

    def test_unpublished_invalid_pr_commits_do_not_poison_main_history(self):
        with tempfile.TemporaryDirectory() as temp:
            root = pathlib.Path(temp)
            def git(*args):
                return subprocess.check_output(['git', '-C', temp, *args], stderr=subprocess.PIPE).decode().strip()
            git('init', '-b', 'main')
            git('config', 'user.name', 'Test')
            git('config', 'user.email', 'test@example.invalid')
            (root/'builtin.toml').write_text(builtin())
            legacy = 'schema_version=1\n[example]\nname="Example"\nrepo_url="https://gitlab.com/group/subgroup/theme"\nversions=[{theme_version=1,commit="'+('a'*40)+'"}]'
            (root/'community.toml').write_text(legacy)
            git('add', '.'); git('commit', '-m', 'published')
            git('checkout', '-b', 'candidate')
            (root/'community.toml').write_text('broken = [')
            git('commit', '-am', 'unpublished invalid draft')
            (root/'community.toml').write_text('schema_version=1')
            git('commit', '-am', 'fix candidate')
            git('checkout', 'main'); git('merge', '--no-ff', 'candidate', '-m', 'reviewed merge')
            past = list(history(root, git('rev-parse', 'HEAD')))
            self.assertEqual(2, len(past))
            candidate = parse(builtin(), 'schema_version=1')
            check_history(candidate, past)
            reused = legacy.replace('https://gitlab.com/group/subgroup/theme', 'https://github.com/author/theme')
            with self.assertRaisesRegex(ValueError, 'Version was already assigned'):
                check_history(parse(builtin(), reused), past)

    def test_github_archive_and_hostile_entries(self):
        def archive(path, kind=tarfile.REGTYPE):
            stream = io.BytesIO()
            with tarfile.open(fileobj=stream,mode='w:gz',format=tarfile.PAX_FORMAT,pax_headers={'comment':'a'*40}) as tar:
                item=tarfile.TarInfo(path);item.size=1;item.type=kind
                tar.addfile(item,io.BytesIO(b'x'))
            return stream.getvalue()
        self.assertEqual({'file':b'x'}, archive_files(archive('repo-commit/file'),'repo-commit'))
        for path,kind in [('repo-commit/../escape',tarfile.REGTYPE),('repo-commit/link',tarfile.SYMTYPE),('other/file',tarfile.REGTYPE)]:
            with self.assertRaises(ValueError):archive_files(archive(path,kind),'repo-commit')


if __name__ == '__main__':
    unittest.main()
