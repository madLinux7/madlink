"""Run the actual catalog workflow gate against temporary Git repositories.

Usage: python3 check_catalog_workflow.py /path/to/catalog/.github/workflows/check.yml
"""
import os
import pathlib
import subprocess
import sys
import tempfile
import textwrap
import unittest


class CatalogWorkflowTests(unittest.TestCase):
    def test_changed_file_gate(self):
        workflow = WORKFLOW.read_text()
        gate = workflow.split('      - name: Allow only community.toml changes\n', 1)[1]
        script = textwrap.dedent(gate.split('        run: |\n', 1)[1].split('      - name:', 1)[0])
        cases = ('community', 'other', 'both', 'rename', 'delete-other', 'add-other',
                 'newline-name', 'workflow', 'stale-head', 'base-advanced', 'empty')
        for case in cases:
            with self.subTest(case=case), tempfile.TemporaryDirectory() as temporary:
                root = pathlib.Path(temporary)
                origin, checkout, runner = root/'origin', root/'checkout', root/'runner'
                origin.mkdir()
                runner.mkdir()

                def git(*args, cwd=origin):
                    return subprocess.check_output(['git', '-C', str(cwd), *args], stderr=subprocess.PIPE).decode().strip()

                git('init', '-b', 'main')
                git('config', 'user.name', 'Test')
                git('config', 'user.email', 'test@example.invalid')
                (origin/'community.toml').write_text('schema_version=1\n')
                (origin/'README.md').write_text('Original\n')
                git('add', '.')
                git('commit', '-m', 'base')
                base = git('rev-parse', 'HEAD')
                git('checkout', '-b', 'candidate')
                if case in ('community', 'both', 'stale-head', 'base-advanced'):
                    (origin/'community.toml').write_text('schema_version=1\n# change\n')
                if case in ('other', 'both'):
                    (origin/'README.md').write_text('Changed\n')
                if case == 'rename':
                    git('mv', 'README.md', 'renamed.md')
                if case == 'delete-other':
                    (origin/'README.md').unlink()
                if case in ('add-other', 'newline-name', 'workflow'):
                    name = {'add-other': 'extra', 'newline-name': 'community.toml\nextra',
                            'workflow': '.github/workflows/check.yml'}[case]
                    path = origin/name
                    path.parent.mkdir(parents=True, exist_ok=True)
                    path.write_text('untrusted content')
                git('add', '-A')
                git('commit', '--allow-empty', '-m', 'candidate')
                head = git('rev-parse', 'HEAD')
                git('update-ref', 'refs/pull/1/head', head)
                git('checkout', 'main')
                if case == 'base-advanced':
                    (origin/'README.md').write_text('Unrelated upstream change\n')
                    git('commit', '-am', 'advance base')
                    base = git('rev-parse', 'HEAD')
                git('clone', '--no-local', str(origin), str(checkout))
                result = subprocess.run(['bash', '-e', '-o', 'pipefail', '-c', script], cwd=checkout,
                                        env={**os.environ, 'PR_NUMBER': '1', 'BASE_SHA': base,
                                             'CANDIDATE_SHA': base if case == 'stale-head' else head,
                                             'RUNNER_TEMP': str(runner)}, capture_output=True, text=True)
                self.assertEqual(result.returncode == 0, case in ('community', 'base-advanced'),
                                 result.stdout+result.stderr)


if __name__ == '__main__':
    if len(sys.argv) != 2:
        sys.exit('Usage: check_catalog_workflow.py /path/to/catalog/.github/workflows/check.yml')
    WORKFLOW = pathlib.Path(sys.argv[1])
    unittest.main(argv=[sys.argv[0]])
