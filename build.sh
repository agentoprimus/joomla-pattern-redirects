#!/bin/bash
# Makes dist/pkg_patternredirects_v<version>.zip
set -e
cd "$(dirname "$0")"
v=$(grep -oPm1 '(?<=<version>)[^<]+' pkg/pkg_patternredirects.xml)
for f in com_patternredirects/patternredirects.xml plg_system_patternredirects/patternredirects.xml; do grep -q "<version>$v</version>" $f || { echo "version differs in $f"; exit 1; }; done
rm -rf dist; mkdir -p dist
python3 - "dist/pkg_patternredirects_v$v.zip" <<'PY'
import io, os, sys, zipfile
def pack(out, folder, extra={}):
    with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
        for root, dirs, files in os.walk(folder):
            dirs.sort()
            for f in sorted(files):
                p = os.path.join(root, f)
                z.writestr(zipfile.ZipInfo(os.path.relpath(p, folder), (2026, 1, 1, 0, 0, 0)), open(p, 'rb').read(), zipfile.ZIP_DEFLATED)
        for name, data in extra.items():
            z.writestr(zipfile.ZipInfo(name, (2026, 1, 1, 0, 0, 0)), data)
parts = {}
for d in ('com_patternredirects', 'plg_system_patternredirects'):
    b = io.BytesIO(); pack(b, d); parts[d + '.zip'] = b.getvalue()
pack(sys.argv[1], 'pkg', parts)
PY
ls -l dist
