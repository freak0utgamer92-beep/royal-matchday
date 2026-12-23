"""Test the actual worker run-loop without importing PBF libraries or making requests."""
import ast
import contextlib
import io
from pathlib import Path
from types import SimpleNamespace
from urllib.error import HTTPError
import unittest

source = Path(__file__).resolve().parents[1] / 'tools/ground-regional/worker.py'
tree = ast.parse(source.read_text(encoding='utf-8'))
worker = next(n for n in tree.body if isinstance(n, ast.ClassDef) and n.name == 'Worker')
run = next(n for n in worker.body if isinstance(n, ast.FunctionDef) and n.name == 'run')


class StopTest(BaseException):
    pass


class RetryTests(unittest.TestCase):
    def run_function(self, sleeps):
        namespace = {'time': SimpleNamespace(sleep=sleeps.append), 'HTTPError': HTTPError}
        exec(compile(ast.Module(body=[run], type_ignores=[]), str(source), 'exec'), namespace)
        return namespace['run']

    def test_continuous_worker_survives_claim_and_fail_api_errors(self):
        sleeps, actions = [], []
        def api(action, **kwargs):
            actions.append(action)
            if len(actions) == 1:
                raise RuntimeError('Worker-API claim: HTTP 503')
            if len(actions) == 2:
                return {'task': {'task_key': 'fixture', 'lease': 'fixture', 'kind': 'locate'}}
            if action == 'fail':
                raise RuntimeError('Worker-API fail: HTTP 503')
            raise StopTest
        def process(task):
            raise ValueError('Controlled PBF processing failure')
        instance = SimpleNamespace(args=SimpleNamespace(once=False), api=api, process=process)
        with contextlib.redirect_stdout(io.StringIO()) as output:
            with self.assertRaises(StopTest):
                self.run_function(sleeps)(instance)
        self.assertEqual(actions, ['claim', 'claim', 'fail', 'claim'])
        self.assertEqual(sleeps, [30])
        self.assertIn('Fehlerstatus konnte nicht übertragen werden', output.getvalue())

    def test_once_still_reports_failure(self):
        def api(*args, **kwargs):
            raise RuntimeError('Worker-API claim: HTTP 403')
        instance = SimpleNamespace(args=SimpleNamespace(once=True), api=api)
        with self.assertRaisesRegex(RuntimeError, '403'):
            self.run_function([])(instance)


if __name__ == '__main__':
    unittest.main()
