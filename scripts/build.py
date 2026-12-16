"""Gera um pacote WordPress determinístico contendo somente a distribuição."""
from pathlib import Path
import hashlib
import re
import subprocess
import sys
import zipfile

root = Path(__file__).resolve().parents[1]
subprocess.run([sys.executable, str(root / "scripts/sync-release-docs.py")], check=True)
version = re.search(r"Version:\s*(\d+\.\d+\.\d+(?:-[A-Za-z0-9.-]+)?)", (root / "gamb-wp-static-guard.php").read_text(encoding="utf-8")).group(1)
logo = root / "assets/gamb-wp-static-guard-logo.svg"
current_logo = logo.read_text(encoding="utf-8")
versioned_logo, count = re.subn(
    r'(<text id="gamb-logo-version"[^>]*>)[^<]*(</text>)',
    lambda match: match[1] + version + match[2],
    current_logo,
)
if count != 1:
    raise ValueError("Elemento de versão ausente ou duplicado na marca.")
if versioned_logo != current_logo:
    logo.write_text(versioned_logo, encoding="utf-8", newline="\n")

output = root / "dist"
output.mkdir(exist_ok=True)
package = output / f"gamb-wp-static-guard-{version}.zip"
paths = [root / name for name in ("gamb-wp-static-guard.php", "index.php", "readme.txt", "LICENSE")]
for directory in ("src", "assets", "bin"):
    allowed = {"src": {".php"}, "assets": {".css", ".js", ".html", ".svg"}, "bin": {".php", ".ps1"}}
    paths.extend(
        p for p in (root / directory).rglob("*")
        if p.is_file() and p.suffix.lower() in allowed[directory]
        and all(not part.startswith(".") for part in p.relative_to(root).parts)
    )
with zipfile.ZipFile(package, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
    for path in sorted(paths):
        if path.is_symlink():
            raise ValueError(f"Link simbólico não permitido: {path.name}")
        info = zipfile.ZipInfo("gamb-wp-static-guard/" + path.relative_to(root).as_posix(), (2020, 1, 1, 0, 0, 0))
        info.compress_type = zipfile.ZIP_DEFLATED
        info.external_attr = 0o100644 << 16
        archive.writestr(info, path.read_bytes())
digest = hashlib.sha256(package.read_bytes()).hexdigest()
(output / "SHA256SUMS").write_text(f"{digest}  {package.name}\n", encoding="ascii")
print(f"{package.name}: {digest}")
