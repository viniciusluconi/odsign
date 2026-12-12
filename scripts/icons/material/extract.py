"""Extrai os desenhos dos Material Symbols Outlined (Google, Apache 2.0) usados pelo ODSign.

Uso (fora do build; o resultado fica no repositório em resources/icons/material-symbols):
    python3 -I scripts/icons/material/extract.py <MaterialSymbolsOutlined[FILL,GRAD,opsz,wght].ttf> <codepoints>

Instancia a fonte variável oficial (google/material-design-icons, pasta variablefont) nos eixos do console do Firebase
(FILL 0, GRAD 0 e o peso de WGHT, 300 desde 12/12/2026 (400 antes, o do Firebase); os nomes terminados em _fill com FILL 1, do mesmo glifo) em três tamanhos ópticos (opsz 20, 24 e 48) e grava um SVG por nome com o viewBox padrão
dos Material Symbols (0 -960 960 960). Os nomes saem de scripts/icons/map.json (material e materialExtras).
Depende do fontTools (pip install fonttools).
"""
import json
import re
import pathlib
import sys

from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen
from fontTools.ttLib import TTFont
from fontTools.varLib import instancer

ROOT = pathlib.Path(__file__).resolve().parents[3]
OUT = ROOT / 'resources/icons/material-symbols'
SIZES = (20, 24, 48)
# Peso dos traços (eixo wght): 300 em todo o app desde 12/12/2026, no lugar dos 400 do console do Firebase.
WGHT = 300


def names():
    data = json.loads((ROOT / 'scripts/icons/map.json').read_text())
    return sorted(set(data['material'].values()) | set(data.get('materialExtras', {}).values()))


def main(ttf, codepoints):
    points = {}
    for line in pathlib.Path(codepoints).read_text().splitlines():
        if line.strip():
            name, code = line.split()
            points[name] = int(code, 16)
    wanted = names()
    base = lambda n: n.removesuffix('_fill')
    missing = [n for n in wanted if base(n) not in points]
    if missing:
        raise SystemExit(f'nomes inexistentes nos Material Symbols: {missing}')
    for size in SIZES:
        fonts = {fill: instancer.instantiateVariableFont(TTFont(ttf), {'FILL': fill, 'GRAD': 0, 'opsz': size, 'wght': WGHT}) for fill in (0, 1)}
        target = OUT / str(size)
        target.mkdir(parents=True, exist_ok=True)
        for old in target.glob('*.svg'):
            old.unlink()
        for name in wanted:
            font = fonts[1 if name.endswith('_fill') else 0]
            glyphs = font.getGlyphSet()
            pen = SVGPathPen(glyphs)
            glyphs[font.getBestCmap()[points[base(name)]]].draw(TransformPen(pen, (1, 0, 0, -1, 0, 0)))
            d = re.sub(r'(\d)\.0(?!\d)', r'\1', pen.getCommands())
            (target / f'{name}.svg').write_text(
                f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="{d}"/></svg>\n')
    print(f'{len(wanted)} ícones em {len(SIZES)} tamanhos ópticos')


if __name__ == '__main__':
    main(sys.argv[1], sys.argv[2])
