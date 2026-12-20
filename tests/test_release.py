import hashlib
import tempfile
import unittest
import zipfile
from pathlib import Path
from tools.build_release import PLUGIN, build, plugin_files, plugin_version


class ReleaseTest(unittest.TestCase):
    def test_version_consistency(self):
        self.assertRegex(plugin_version(), r'^\d+\.\d+\.\d+$')

    def test_exact_plugin_files_and_repeatable_zip(self):
        with tempfile.TemporaryDirectory() as tmp:
            first = build(Path(tmp) / 'one')
            second = build(Path(tmp) / 'two')
            self.assertEqual(hashlib.sha256(first.read_bytes()).digest(), hashlib.sha256(second.read_bytes()).digest())
            paths = {'iMP/' + f.relative_to(PLUGIN).as_posix(): f for f in plugin_files()}
            with zipfile.ZipFile(first) as z:
                self.assertIsNone(z.testzip())
                self.assertCountEqual(z.namelist(), paths)
                for name, file in paths.items():
                    self.assertEqual(z.read(name), file.read_bytes(), name)

    def test_cannot_package_into_plugin_directory(self):
        with self.assertRaises(ValueError):
            build(PLUGIN / 'dist')

    def test_version_mismatch_is_rejected(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            (root / 'iMP.php').write_text("<?php\n * Version: 1.0.0\n define('JMPAI_VERSION', '2.0.0');", encoding='utf-8')
            (root / 'readme.txt').write_text('Stable tag: 1.0.0\n', encoding='utf-8')
            with self.assertRaises(ValueError):
                plugin_version(root)


if __name__ == '__main__':
    unittest.main()
