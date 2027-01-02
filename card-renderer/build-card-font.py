#!/usr/bin/env python3
"""
Bakes the font behind the share cards (/og/{id}.png, App\\Libraries\\BanglaCardText).

PHP's GD draws one glyph per code point and cannot shape Bangla. So every letter
cluster (consonant or conjunct + vowel sign + chandrabindu) is shaped here with
HarfBuzz, and the result is stored as glyphs with positions. The glyphs get
private-use code points in a copy of the font, which GD can draw directly.

    pip install uharfbuzz fonttools
    python card-renderer/build-card-font.py

Writes public/assets/fonts/BarindCard-Bold.ttf and app/Libraries/Data/bangla_card_glyphs.json.
"""
import io
import json
import pathlib

import uharfbuzz as hb
from fontTools import subset
from fontTools.ttLib import TTFont
from fontTools.ttLib.tables._c_m_a_p import CmapSubtable

ROOT = pathlib.Path(__file__).resolve().parent.parent
SOURCE = ROOT / 'public/assets/fonts/NotoSerifBengali-Bold.ttf'
FONT_OUT = ROOT / 'public/assets/fonts/BarindCard-Bold.ttf'
MAP_OUT = ROOT / 'app/Libraries/Data/bangla_card_glyphs.json'

HASANTA, NUKTA, ZWJ = '\u09cd', '\u09bc', '\u200d'
RA, YA = '\u09b0', '\u09af'
CONSONANTS = [chr(c) for c in [*range(0x995, 0x9a9), *range(0x9aa, 0x9b1), 0x9b2, *range(0x9b6, 0x9ba)]]
CONSONANTS += [c + NUKTA for c in '\u09a1\u09a2\u09af']            # ড় ঢ় য়
INDEPENDENT = [chr(c) for c in [*range(0x985, 0x98c), 0x98f, 0x990, 0x993, 0x994]]
VOWEL_SIGNS = [''] + [chr(c) for c in [*range(0x9be, 0x9c4), 0x9c7, 0x9c8, 0x9cb, 0x9cc]]
SINGLES = [chr(c) for c in range(0x20, 0x7f)] + list('\u0981\u0982\u0983\u09ce\u0964\u0965\u09f3\u00a0‘’“”–—…•·°×÷%')
SINGLES += [chr(c) for c in range(0x9e6, 0x9f0)]

face = hb.Face(hb.Blob.from_file_path(str(SOURCE)))
font = hb.Font(face)


def shape(text):
    buf = hb.Buffer()
    buf.add_str(text)
    buf.direction, buf.script, buf.language = 'ltr', 'beng', 'bn'
    hb.shape(font, buf)
    glyphs, x = [], 0
    for info, pos in zip(buf.glyph_infos, buf.glyph_positions):
        glyphs.append((info.codepoint, x + pos.x_offset, pos.y_offset))
        x += pos.x_advance
    return x, glyphs


def gids(text):
    return sorted(g for g, _, _ in shape(text)[1])


HASANTA_GLYPH = next(iter(set(gids('\u0995' + HASANTA)) - set(gids('\u0995'))))


def joins(text):
    """Is the text one true conjunct, with no hasanta left visible?"""
    shaped = gids(text)
    return 0 not in shaped and HASANTA_GLYPH not in shaped


RALA_YA_BA = YA + RA + '\u09ac'
PLAIN = [c for c in CONSONANTS if NUKTA not in c]
pairs = [a + HASANTA + b for a in PLAIN for b in PLAIN if joins(a + HASANTA + b)]
pairs += [RA + HASANTA + '\u09a1' + NUKTA]                          # র্ড়
# A third letter goes under or after a pair; the spellings Bangla does not use (two of
# ya/ra/ba in a row, except র + য as in প্র্যাকটিস) would only make the map bigger.
triples = [
    a + HASANTA + p for p in pairs for a in PLAIN
    if p[0] not in (YA, RA) and not (p[0] in RALA_YA_BA and p[-1] in RALA_YA_BA) and joins(a + HASANTA + p)
]
triples += [p + HASANTA + YA for p in pairs if p[-1] == RA and p[0] not in RALA_YA_BA]
quads = [HASANTA.join(q) for q in ('রততয', 'নতরয', 'ষটরয', 'রদধব', 'রষটয', 'নসটর', 'রসটয')]
bases = CONSONANTS + INDEPENDENT + pairs + triples + [q for q in quads if joins(q)]
bases += [RA + ZWJ + HASANTA + YA] + [v + HASANTA + YA for v in '\u0985\u098f']  # র‍্য অ্য এ্য

clusters = {}
for base in bases:
    signs = [''] if base in INDEPENDENT else VOWEL_SIGNS
    for sign in signs:
        for bindu in ('', '\u0981'):
            if bindu and base.count(HASANTA) > 1:
                continue
            clusters[base + sign + bindu] = shape(base + sign + bindu)
for c in CONSONANTS:
    clusters[c + HASANTA] = shape(c + HASANTA)
for s in SINGLES:
    clusters[s] = shape(s)
ka_width, ka = shape('\u0995')
for s in '\u0981\u0982\u0983':       # ঁ ং ঃ alone get a dotted circle, so shape them after ক
    width, glyphs = shape('\u0995' + s)
    clusters[s] = (width - ka_width, [(g, x - ka_width, y) for g, x, y in glyphs[len(ka):]])
clusters = {text: shaped for text, shaped in clusters.items() if all(g for g, _, _ in shaped[1])}

used = sorted({g for _, glyphs in clusters.values() for g, _, _ in glyphs})
code = {g: 0xE000 + i for i, g in enumerate(used)}
assert len(used) < 0x1900, 'private use area is full'

tt = TTFont(SOURCE)
order = tt.getGlyphOrder()
names = {code[g]: order[g] for g in used}
opts = subset.Options(layout_features=[], name_IDs=['*'], notdef_outline=True, hinting=False, glyph_names=False)
opts.drop_tables += ['GSUB', 'GPOS', 'GDEF']
for table in tt['cmap'].tables[:]:
    tt['cmap'].tables.remove(table)
cmap = CmapSubtable.newSubtable(4)
cmap.platformID, cmap.platEncID, cmap.language, cmap.cmap = 3, 1, 0, names
tt['cmap'].tables.append(cmap)
for record in tt['name'].names:
    if record.nameID in (1, 3, 4, 6, 16):
        record.string = 'BarindCard-Bold' if record.nameID == 6 else 'Barind Card Bold'
sub = subset.Subsetter(opts)
sub.populate(unicodes=names.keys())
sub.subset(tt)
tt.save(FONT_OUT)

MAP_OUT.parent.mkdir(parents=True, exist_ok=True)
data = {
    'upem': face.upem,
    # cluster => [advance, code point, x, y, code point, x, y, ...] in font units
    'clusters': {t: [adv] + [n for g, x, y in gl for n in (code[g], x, y)] for t, (adv, gl) in sorted(clusters.items())},
}
MAP_OUT.write_text(json.dumps(data, ensure_ascii=False, separators=(',', ':')) + '\n', encoding='utf-8')
print(f'{len(pairs)} pairs, {len(triples)} triples, {len(quads)} quads, {len(clusters)} clusters, {len(used)} glyphs')
print(FONT_OUT.stat().st_size, 'bytes font,', MAP_OUT.stat().st_size, 'bytes map')
