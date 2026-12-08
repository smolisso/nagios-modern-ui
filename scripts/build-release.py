#!/usr/bin/env python3
"""Build the share/-rooted ZIP required by the browser updater."""
from hashlib import sha256
from pathlib import Path
import os
import re
import tempfile
from zipfile import ZIP_DEFLATED, ZipFile


ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / "share"
ARCHIVE = ROOT / "share.zip"
SAFE_PATH = re.compile(r"share/(?:[A-Za-z0-9_.-]+/)*[A-Za-z0-9_.-]+")


def main():
    files = sorted(path for path in SOURCE.rglob("*") if path.is_file() and path.name != "config.php")
    for path in files:
        name = path.relative_to(ROOT).as_posix()
        if path.is_symlink() or not SAFE_PATH.fullmatch(name) or any(part in (".", "..") for part in name.split("/")):
            raise ValueError(f"Unsafe source path: {name}")
    expected = [path.relative_to(ROOT).as_posix() for path in files]
    required = {"share/" + name for name in ("index.php", "side.php", "modern_ui_update.php", "modern_ui_updater.inc.php", "modern_ui_version.txt")}
    if not required.issubset(expected):
        raise ValueError("Missing required updater files")
    handle, temporary = tempfile.mkstemp(prefix=".share-release-", suffix=".zip", dir=ROOT)
    os.close(handle)
    try:
        with ZipFile(temporary, "w", ZIP_DEFLATED) as archive:
            for path, name in zip(files, expected):
                archive.write(path, name)
        with ZipFile(temporary) as archive:
            if archive.testzip() is not None or archive.namelist() != expected:
                raise ValueError("Release archive integrity check failed")
            for path, name in zip(files, expected):
                if archive.read(name) != path.read_bytes():
                    raise ValueError(f"Release/source mismatch: {name}")
        os.chmod(temporary, 0o644)
        os.replace(temporary, ARCHIVE)
    finally:
        if os.path.exists(temporary):
            os.unlink(temporary)
    print(f"Built {ARCHIVE.name}: {len(files)} files under share/; SHA-256 {sha256(ARCHIVE.read_bytes()).hexdigest()}")


if __name__ == "__main__":
    main()
