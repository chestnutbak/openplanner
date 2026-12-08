import hashlib
import datetime
import json
import os
from pathlib import Path
import re
import subprocess
import zipfile


tag = os.environ["RELEASE_TAG"]
if not re.fullmatch(r"[0-9]{4}-[0-9]{2}-[0-9]{2}(?:\.(?:[2-9]|[1-9][0-9]{1,5}))?", tag):
    raise SystemExit("Release tags must use YYYY-MM-DD or YYYY-MM-DD.N (N >= 2).")
try:
    datetime.date.fromisoformat(tag[:10])
except ValueError as error:
    raise SystemExit("Release tag contains an invalid date.") from error

root = Path(__file__).resolve().parent.parent
entries = subprocess.check_output(["git", "ls-files", "-s", "-z"], cwd=root).split(b"\0")
files = {}
for entry in filter(None, entries):
    metadata, raw_path = entry.split(b"\t", 1)
    mode, _, stage = metadata.split()
    path = raw_path.decode("utf-8")
    if stage != b"0" or mode not in (b"100644", b"100755"):
        raise SystemExit(f"Unsupported tracked file: {path}")
    if path.startswith((".github/", "tests/", "docs/")) or path in (".gitignore", "AGENTS.md"):
        continue
    if path in ("config.local.php", "release-manifest.json") or path.startswith("storage/"):
        raise SystemExit(f"Private or reserved release path: {path}")
    data = (root / path).read_bytes()
    files[path] = hashlib.sha256(data).hexdigest()

archive = root / f"openplanner-{tag}.zip"
with zipfile.ZipFile(archive, "x", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as output:
    for path in sorted(files):
        output.write(root / path, path)
    manifest = json.dumps({"version": tag, "files": files}, sort_keys=True, separators=(",", ":"))
    output.writestr("release-manifest.json", manifest + "\n")
