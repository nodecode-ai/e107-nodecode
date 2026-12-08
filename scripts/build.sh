#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DIST_DIR="${ROOT_DIR}/dist"
OUT_ZIP="${DIST_DIR}/nodecode_ai.zip"

mkdir -p "${DIST_DIR}"
rm -f "${OUT_ZIP}"

(
	cd "${ROOT_DIR}"
	python3 -c '
import os, zipfile
out_zip = "dist/nodecode_ai.zip"
src_dir = "nodecode_ai"
with zipfile.ZipFile(out_zip, "w", compression=zipfile.ZIP_DEFLATED) as zf:
    for r, dirs, files in os.walk(src_dir):
        dirs.sort()
        files.sort()
        zf.writestr(r.rstrip("/") + "/", "")
        for fn in files:
            full = os.path.join(r, fn)
            zf.write(full, full)
print(f"Built {out_zip} ({os.path.getsize(out_zip)} bytes)")
'
)
