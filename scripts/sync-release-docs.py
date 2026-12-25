"""Mantém manual e apresentação na mesma versão e com as mesmas notas."""
from argparse import ArgumentParser
from datetime import datetime
from html import escape
from pathlib import Path
import re

ROOT = Path(__file__).resolve().parents[1]
MONTHS = ("janeiro fevereiro março abril maio junho julho agosto setembro outubro novembro dezembro").split()
RELEASE_SECTION = r'<section id="novidades" tabindex="-1">.*?</section>'


def replace_one(source, pattern, replacement, description):
    if len(re.findall(pattern, source)) != 1:
        raise ValueError(f"{description}: marcador ausente ou duplicado.")
    return re.sub(pattern, lambda _: replacement, source, count=1)


def render(root):
    changelog = (root / "CHANGELOG.md").read_text(encoding="utf-8")
    heading = re.search(r"^## (\d+(?:\.\d+){2,3}(?:-rc\.\d+)?) [—-] (\d{2}/\d{2}/\d{4})\s*$", changelog, re.M)
    if not heading:
        raise ValueError("CHANGELOG.md precisa começar com uma versão e data válidas.")
    version, date = heading.groups()
    day = datetime.strptime(date, "%d/%m/%Y").date()
    section = re.split(r"^## ", changelog[heading.end():], maxsplit=1, flags=re.M)[0]
    bullets = re.findall(r"^- (.+)$", section, re.M)
    if not bullets or any(line.strip() and not line.startswith("- ") for line in section.splitlines()):
        raise ValueError("Use um item por linha no bloco mais recente do CHANGELOG.md.")
    for filename, pattern in (
        ("gamb-wp-static-guard.php", r"^\s*\* Version: (\d+\.\d+\.\d+(?:-rc\.\d+)?)$"),
        ("gamb-wp-static-guard.php", r"^define\( 'GAMB_STATIC_WP_VERSION', '(\d+\.\d+\.\d+(?:-rc\.\d+)?)' \);$"),
        ("src/class-gamb-options.php", r"^\s*const VERSION\s*= '(\d+\.\d+\.\d+(?:-rc\.\d+)?)';$"),
        ("readme.txt", r"^Stable tag: (\d+\.\d+\.\d+(?:-rc\.\d+)?)$"),
    ):
        if re.findall(pattern, (root / filename).read_text(encoding="utf-8"), re.M) != [version]:
            raise ValueError(f"{filename} não está na mesma versão que o CHANGELOG.md ({version}).")
    lines = "".join(f"<li>{escape(item)}</li>" for item in bullets)
    content = f'<section id="novidades" tabindex="-1"><h2>Novidades da versão {version}</h2><ul>{lines}</ul></section>'
    paths = ("assets/docs/manual.html", "docs/pages/index.html")
    out = {}
    for name in paths:
        file = root / name
        source = file.read_text(encoding="utf-8")
        if len(re.findall(RELEASE_SECTION, source, flags=re.S)) != 1:
            raise ValueError(f"{name}: inclua uma única seção com id novidades.")
        rendered = re.sub(RELEASE_SECTION, lambda _: content, source, count=1, flags=re.S)
        if name == paths[0]:
            rendered, count = re.subn(r"(?<=Versão )\d+(?:\.\d+){2,3}(?:-rc\.\d+)?", version, rendered)
            if not count:
                raise ValueError("Cabeçalho de versão do manual não encontrado.")
            rendered = replace_one(rendered, r"(?:acompanha as funções da versão|usa como referência(?: publicada)? a versão) \d+(?:\.\d+){2,3}(?:-rc\.\d+)?", f"usa como referência a versão {version}", "Referência do manual")
            rendered = replace_one(rendered, r"Referência: série \d+\.\d+", f"Referência: série {'.'.join(version.split('.')[:2])}", "Série do manual")
            rendered, dates = re.subn(r"Revisado em \d{2}/\d{2}/\d{4}", f"Revisado em {date}", rendered)
            if not dates:
                raise ValueError("Data do manual não encontrada.")
        else:
            desc = f"Versão {version} · {day.day} de {MONTHS[day.month - 1]} de {day.year}"
            rendered = replace_one(rendered, r"Versão \d+\.\d+\.\d+(?:-rc\.\d+)? · [^<]+", desc, "Cabeçalho da apresentação")
        out[file] = rendered
    return out


def main():
    parser = ArgumentParser(description=__doc__)
    parser.add_argument("--check", action="store_true", help="Falha se os HTMLs versionados não estiverem sincronizados.")
    args = parser.parse_args()
    written = []
    try:
        documents = render(ROOT)
        for path, expected in documents.items():
            if path.read_text(encoding="utf-8") != expected:
                written.append(path.relative_to(ROOT).as_posix())
                if not args.check:
                    path.write_text(expected, encoding="utf-8", newline="\n")
    except ValueError as exc:
        parser.exit(1, f"{exc}\n")
    if args.check and written:
        parser.exit(1, "Documentação desatualizada: " + ", ".join(written) + ". Execute python3 scripts/sync-release-docs.py e commite os HTMLs.\n")
    print("Manual e apresentação sincronizados com o CHANGELOG.md.")


if __name__ == "__main__":
    main()
