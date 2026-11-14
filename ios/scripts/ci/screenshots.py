#!/usr/bin/env python3
"""Dá nome às capturas exportadas pelo xcresulttool (export attachments): cada arquivo vira <nome do anexo>.png.

Uso: screenshots.py <pasta exportada> <pasta de saída>
O manifest.json do Xcode 16+ é uma lista de testes, cada um com "attachments" (exportedFileName e
suggestedHumanReadableName). Só os anexos com nome (os do XCTAttachment do ODSignUITests) são copiados.
"""
import json
import pathlib
import re
import shutil
import sys


def main() -> int:
    source, target = pathlib.Path(sys.argv[1]), pathlib.Path(sys.argv[2])
    target.mkdir(parents=True, exist_ok=True)
    manifest = json.loads((source / "manifest.json").read_text())
    copied = 0
    for test in manifest:
        for attachment in test.get("attachments", []):
            name = attachment.get("suggestedHumanReadableName") or ""
            match = re.match(r"^(\d\d-[a-z-]+)", name)
            exported = source / attachment.get("exportedFileName", "")
            if match and exported.is_file():
                shutil.copy(exported, target / f"{match.group(1)}.png")
                copied += 1
    print(f"{copied} capturas em {target}")
    return 0 if copied else 1


if __name__ == "__main__":
    sys.exit(main())
