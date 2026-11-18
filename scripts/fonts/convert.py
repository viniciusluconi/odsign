# Converte os OTF (CFF) da PP Fraktion em TTF (contornos TrueType, para o DomPDF, a TCPDF e o iPhone) e gera os WOFF2 da
# web, recortados para o latino e o latino estendido (resources/fonts/README.md). Uso, com os OTF numa pasta à parte:
#   docker run --rm -v "<pasta dos OTF>:/src:ro" -v "$PWD/scripts/fonts:/c:ro" -v "$PWD/resources/fonts:/out" python:3.12-slim \
#     sh -c 'pip install -q fonttools==4.60.1 brotli==1.1.0 && python -I /c/convert.py /src /out'
# Depois, as fontes da TCPDF: php scripts/fonts/tcpdf.php (no contêiner do app).
import glob, os, sys
from fontTools.ttLib import TTFont, newTable
from fontTools.pens.cu2quPen import Cu2QuPen
from fontTools.pens.ttGlyphPen import TTGlyphPen
from fontTools import subset

SRC, OUT = sys.argv[1], sys.argv[2]

def otf_to_ttf(font):
    order = font.getGlyphOrder()
    gs = font.getGlyphSet()
    font['loca'] = newTable('loca')
    font['glyf'] = glyf = newTable('glyf')
    glyf.glyphOrder = order
    glyf.glyphs = {}
    for name in order:
        pen = TTGlyphPen(gs)
        gs[name].draw(Cu2QuPen(pen, 1.0, reverse_direction=True))
        glyf.glyphs[name] = pen.glyph()
    del font['CFF ']
    if 'VORG' in font: del font['VORG']
    glyf.compile(font)
    hmtx = font['hmtx']
    for name, g in glyf.glyphs.items():
        if hasattr(g, 'xMin'): hmtx[name] = (hmtx[name][0], g.xMin)
    font['maxp'] = maxp = newTable('maxp')
    maxp.tableVersion = 0x00010000
    for k in ('maxZones',): setattr(maxp, k, 1)
    for k in ('maxTwilightPoints', 'maxStorage', 'maxFunctionDefs', 'maxInstructionDefs', 'maxStackElements', 'maxSizeOfInstructions'): setattr(maxp, k, 0)
    maxp.maxComponentElements = max((len(getattr(g, 'components', []) or []) for g in glyf.glyphs.values()), default=0)
    maxp.compile(font)
    post = font['post']; post.formatType = 2.0; post.extraNames = []; post.mapping = {}; post.glyphOrder = order
    font.sfntVersion = '\x00\x01\x00\x00'
    return font

LATIN = ('U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+2074,'
         'U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD,U+0100-02AF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20C0,'
         'U+2113,U+2C60-2C7F,U+A720-A7FF')

for f in sorted(glob.glob(os.path.join(SRC, '*.[ot]tf'))):
    base = os.path.basename(f).split('-BF')[0]           # PPFraktionSans-Light
    font = TTFont(f)
    feats = sorted({fr.FeatureTag for t in ('GSUB', 'GPOS') if t in font for fr in font[t].table.FeatureList.FeatureRecord})
    hhea, head, os2 = font['hhea'], font['head'], font['OS/2']
    print(f"{base}: upm {head.unitsPerEm} hhea {hhea.ascent}/{hhea.descent}/{hhea.lineGap} typo {os2.sTypoAscender}/{os2.sTypoDescender}/{os2.sTypoLineGap} win {os2.usWinAscent}/{os2.usWinDescent} xh {getattr(os2,'sxHeight',0)} cap {getattr(os2,'sCapHeight',0)} · {' '.join(feats)}")
    if base.startswith('PPFraktionSans'):
        ttf = otf_to_ttf(TTFont(f)) if font.sfntVersion == 'OTTO' else TTFont(f)
        ttf.save(os.path.join(OUT, base + '.ttf'))
    opts = subset.Options(); opts.flavor = 'woff2'; opts.layout_features = ['*']; opts.name_IDs = ['*']; opts.name_languages = ['*']
    opts.notdef_outline = True; opts.glyph_names = False; opts.hinting = True
    sub = subset.Subsetter(opts); sub.populate(unicodes=subset.parse_unicodes(LATIN)); w = TTFont(f); sub.subset(w)
    subset.save_font(w, os.path.join(OUT, 'web', base + '.woff2'), opts)
print('ok')
