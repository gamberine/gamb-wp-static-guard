"""Verifica geração, idempotência e falhas de metadados de uma release."""
from pathlib import Path
from tempfile import TemporaryDirectory
import re
import runpy
import shutil

root = Path(__file__).resolve().parents[1]
script = runpy.run_path(str(root / "scripts/sync-release-docs.py"))
render = script["render"]

for path, expected in render(root).items():
    assert path.read_text(encoding="utf-8") == expected, path

files = [
    "gamb-wp-static-guard.php", "src/class-gamb-options.php", "readme.txt",
    "CHANGELOG.md", "assets/docs/manual.html", "docs/pages/index.html",
]
with TemporaryDirectory() as scratch:
    fixture = Path(scratch)
    for file in files:
        path = fixture / file
        path.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(root / file, path)
    changelog_path = fixture / "CHANGELOG.md"
    original = changelog_path.read_text(encoding="utf-8")
    header = re.search(r"^## (\d+(?:\.\d+){2,3}(?:-rc\.\d+)?) [—-] (\d{2}/\d{2}/\d{4})$", original, re.M).group(0)
    changelog_path.write_text(original.replace(header, header + "\n\n- Detalhe visível <teste> & seguro.", 1), encoding="utf-8")
    rendered = render(fixture)
    assert len(rendered) == 2
    for path, html in rendered.items():
        assert "<li>Detalhe visível &lt;teste&gt; &amp; seguro.</li>" in html
        path.write_text(html, encoding="utf-8")
    assert render(fixture) == rendered
    changelog_path.write_text(changelog_path.read_text(encoding="utf-8").replace(header, header.replace(" - ", " — "), 1), encoding="utf-8")
    assert render(fixture) == rendered
    manual = fixture / "assets/docs/manual.html"
    current = re.search(r"^## (\d+(?:\.\d+){2,3}(?:-rc\.\d+)?)", original, re.M).group(1)
    manual.write_text(manual.read_text(encoding="utf-8").replace("Versão " + current, "Versão 5.6.2.3").replace("a versão " + current, "a versão 5.6.2.3"), encoding="utf-8")
    assert render(fixture) == rendered
    readme = fixture / "readme.txt"
    readme.write_text(re.sub(r"^Stable tag: .*", "Stable tag: 0.0.0", readme.read_text(encoding="utf-8"), flags=re.M), encoding="utf-8")
    try:
        render(fixture)
    except ValueError as error:
        assert "readme.txt" in str(error)
    else:
        raise AssertionError("Não aceitar uma versão divergente no readme.")
print("Sincronização dos dois HTMLs, escapa de texto, idempotência e conflito de versão aprovados.")
