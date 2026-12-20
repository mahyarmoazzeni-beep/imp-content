#!/usr/bin/env python3
"""Build a full-install WordPress ZIP (not an internal delta package)."""
import argparse
import hashlib
from pathlib import Path
import re
import zipfile

ROOT = Path(__file__).resolve().parents[1]
PLUGIN = ROOT / 'iMP'


def plugin_version(plugin=PLUGIN):
    source = (plugin / 'iMP.php').read_text(encoding='utf-8')
    readme = (plugin / 'readme.txt').read_text(encoding='utf-8')
    header = re.search(r'^\s*\*\s*Version:\s*([0-9]+\.[0-9]+\.[0-9]+)\s*$', source, re.M)
    constant = re.search(r"define\(\s*'JMPAI_VERSION'\s*,\s*'([^']+)'\s*\)", source)
    stable = re.search(r'^Stable tag:\s*(\S+)\s*$', readme, re.M)
    if not all((header, constant, stable)) or len({header[1], constant[1], stable[1]}) != 1:
        raise ValueError('Plugin header, JMPAI_VERSION and stable tag must match')
    return header[1]


def plugin_files(plugin=PLUGIN):
    files = []
    for path in sorted(plugin.rglob('*')):
        if path.is_symlink():
            raise ValueError(f'Symlink not allowed: {path}')
        if path.is_file():
            rel = path.relative_to(plugin)
            if any(part.startswith('.') for part in rel.parts):
                raise ValueError(f'Hidden file not allowed: {rel}')
            files.append(path)
    if not files:
        raise ValueError('Plugin is empty')
    return files


def build(output, plugin=PLUGIN):
    version = plugin_version(plugin)
    output = Path(output).resolve()
    if output == plugin.resolve() or plugin.resolve() in output.parents:
        raise ValueError('Write the ZIP outside the plugin directory')
    files = plugin_files(plugin)
    output.mkdir(parents=True, exist_ok=True)
    archive = output / f'iMP-{version}-full.zip'
    with zipfile.ZipFile(archive, 'w', compression=zipfile.ZIP_DEFLATED) as z:
        for path in files:
            info = zipfile.ZipInfo('iMP/' + path.relative_to(plugin).as_posix(), (2020, 1, 1, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.create_system = 3
            info.external_attr = 0o100644 << 16
            z.writestr(info, path.read_bytes())
    with zipfile.ZipFile(archive) as z:
        if z.testzip() is not None:
            raise ValueError('ZIP checksum verification failed')
    return archive


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output', type=Path, default=ROOT / 'dist')
    args = parser.parse_args()
    archive = build(args.output)
    print(f'{archive}\nSHA-256: {hashlib.sha256(archive.read_bytes()).hexdigest()}')
