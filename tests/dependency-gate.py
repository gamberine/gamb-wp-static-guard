import runpy
from pathlib import Path
import unittest

gate = runpy.run_path(str(Path(__file__).parents[1] / "scripts/dependency-gate.py"))


class DependencyGate(unittest.TestCase):
    def test_unrelated_and_nonproduction(self):
        self.assertFalse(gate["additions"](
            {"src/a.php": b"<?php curl_exec($h);"},
            {"src/a.php": b"<?php curl_exec($h); echo 'ok';", "tests/package.json": b"{}"},
        ))

    def test_dependency_indicators(self):
        cases = [
            ("composer.json", b"", b'{"require":{"vendor/helper":"^2"}}'),
            ("package-lock.json", b"old", b"new"),
            ("src/vendor/lib.php", b"", b"<?php"),
            ("gamb-wp-static-guard.php", b"* Requires PHP: 7.4", b"* Requires PHP: 8.1"),
            ("gamb-wp-static-guard.php", b"* Requires at least: 6.2", b"* Requires at least: 6.8"),
            ("gamb-wp-static-guard.php", b"", b"* Requires Plugins: helper"),
            ("src/a.php", b"", b"extension_loaded('intl');"),
            ("src/a.php", b"", b"new ZipArchive();"),
            ("src/a.php", b"", b'wp_remote_get("https://service.example/api");'),
            ("assets/a.js", b"fetch(a);", b"fetch(a); fetch(b);"),
        ]
        for path, before, after in cases:
            with self.subTest(path=path, after=after):
                self.assertTrue(gate["additions"]({path: before} if before else {}, {path: after}))


if __name__ == "__main__":
    unittest.main()
