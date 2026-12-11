"""Build and verify the self-contained WordPress ZIP from this checkout."""
import argparse
import hashlib
import re
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo

ROOT = Path(__file__).resolve().parents[1]
SLUG = "redux-pods-importer"


def build(output):
    bootstrap = (ROOT / f"{SLUG}.php").read_text()
    version = re.search(r"^\s*\* Version: ([\w.-]+)$", bootstrap, re.M).group(1)
    if f"define('RPI_VERSION', '{version}')" not in bootstrap:
        raise ValueError("Plugin header and asset versions differ.")
    readme = (ROOT / "readme.txt").read_text()
    if f"Stable tag: {version}\n" not in readme:
        raise ValueError("Plugin header and readme versions differ.")
    package = output / f"{SLUG}-{version}.zip"
    output.mkdir(parents=True, exist_ok=True)
    paths = [ROOT / f"{SLUG}.php", ROOT / "readme.txt"]
    paths.extend(sorted((ROOT / "includes").glob("*.php")))
    paths.extend(ROOT / "assets" / name for name in
                 ("app.css", "app.js", "icon-32.png", "icon-128.png", "icon-512.png"))
    paths.extend(ROOT / "assets/fonts" / name for name in
                 ("geist.woff2", "jetbrains-mono.woff2", "Geist-OFL.txt", "JetBrainsMono-OFL.txt"))
    manifest = {f"{SLUG}/{path.relative_to(ROOT).as_posix()}": path.read_bytes() for path in paths}
    with ZipFile(package, "w") as archive:
        for name, contents in sorted(manifest.items()):
            entry = ZipInfo(name, date_time=(1980, 1, 1, 0, 0, 0))
            entry.create_system = 3
            entry.external_attr = 0o100644 << 16
            archive.writestr(entry, contents, compress_type=ZIP_DEFLATED)
    with ZipFile(package) as archive:
        if archive.testzip() or set(archive.namelist()) != set(manifest):
            raise ValueError("Invalid plugin ZIP.")
        if any(archive.read(name) != contents for name, contents in manifest.items()):
            raise ValueError("Packaged file differs from source.")
    print(f"{package}\n{len(manifest)} files verified; SHA-256 {hashlib.sha256(package.read_bytes()).hexdigest()}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output-dir", type=Path, default=ROOT / "dist")
    build(parser.parse_args().output_dir)
