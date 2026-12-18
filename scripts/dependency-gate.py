"""Default-deny review gate for production dependency indicators."""
import argparse
from collections import Counter
import re
import subprocess
import sys


def git(*args):
    return subprocess.check_output(["git", *args])


def production(path):
    return not path.startswith((".", "docs/", "tests/", "scripts/"))


def indicators(files):
    out = Counter()
    for path, body in files.items():
        if not production(path):
            continue
        leaf = path.rsplit("/", 1)[-1]
        if leaf in {"composer.json", "composer.lock", "package.json", "package-lock.json",
                    "pnpm-lock.yaml", "yarn.lock", "bun.lock", "bun.lockb"}:
            import hashlib
            out[("package metadata", path, hashlib.sha256(body).hexdigest())] = 1
        if {"vendor", "node_modules"}.intersection(path.split("/")[:-1]):
            import hashlib
            out[("bundled dependency file", path, hashlib.sha256(body).hexdigest())] = 1
        if not path.endswith((".php", ".js", ".css", ".txt")):
            continue
        text = body.decode("utf-8", errors="replace")
        if leaf in {"gamb-wp-static-guard.php", "readme.txt"}:
            for name, value in re.findall(
                r"(?im)^[ \t]*\*?[ \t]*(Requires PHP|Requires at least|Requires Plugins):[ \t]*([^\r\n]+)",
                text,
            ):
                out[("runtime declaration", path, name.lower(), value.strip())] += 1
        if path.endswith(".txt"):
            continue
        for symbol, target in re.findall(
            r"\b(extension_loaded|function_exists|class_exists)\s*\(\s*['\"]([^'\"]+)['\"]",
            text,
        ):
            out[("runtime capability check", symbol, target.lower())] += 1
        for symbol in re.findall(
            r"\b(DOMDocument|HTMLDocument|DOMXPath|ZipArchive|PclZip|SimpleXMLElement|PDO"
            r"|mysqli|mb_\w+|curl_\w+|openssl_\w+|sodium_\w+)\b", text
        ):
            out[("runtime symbol", symbol.lower())] = 1
        for host in re.findall(r"https?://([a-z0-9][a-z0-9.-]*)(?=[:/'\"\s?#]|$)", text, re.I):
            out[("literal external host", host.lower())] = 1
        for call in re.findall(
            r"\b((?:wp_safe_|wp_)remote_(?:get|post|head|request)|curl_exec|"
            r"stream_socket_client|fetch|XMLHttpRequest|sendBeacon)\s*\(", text
        ):
            out[("network call site", call)] += 1
    return out


def changed_files(base, head):
    for raw in git("diff", "--no-renames", "--name-only", "-z", base, head, "--").split(b"\0"):
        if raw:
            yield raw.decode("utf-8")


def snapshot(ref, paths):
    available = set(git("ls-tree", "-r", "--name-only", "-z", ref).decode("utf-8").split("\0"))
    return {p: git("show", f"{ref}:{p}") for p in paths if p in available and production(p)}


def additions(before, after):
    return indicators(after) - indicators(before)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("base")
    parser.add_argument("head")
    args = parser.parse_args()
    paths = list(changed_files(args.base, args.head))
    changes = additions(snapshot(args.base, paths), snapshot(args.head, paths))
    for key in sorted(changes):
        print("Dependency review required:", " | ".join(key))
    if changes:
        print("Default gate blocked. Follow the documented owner approval process; PR markers do not waive this check.")
    else:
        print("No new dependency indicators detected. Manual review is still required.")
    return bool(changes)


if __name__ == "__main__":
    sys.exit(main())
