#!/usr/bin/env python3
"""Décale toutes les teintes vertes (menthe « Matrix ») vers un vert émeraude Debian, sans toucher aux autres couleurs.
À lancer UNE fois sur les fichiers copiés depuis le portfolio statique (un fichier repère évite un second passage)."""
import re, colorsys, glob, os, sys
ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..')
MARK = os.path.join(ROOT, 'assets', '.recolore-debian')
if os.path.exists(MARK): sys.exit('Déjà recoloré.')
SHIFT = 16 / 360          # +16° de teinte : du menthe (≈140°) vers l'émeraude Debian (≈156°)

def shift(r, g, b):
    h, l, s = colorsys.rgb_to_hls(r / 255, g / 255, b / 255)
    if 85 / 360 <= h <= 175 / 360 and s > 0.12:
        h = min(h + SHIFT, 175 / 360); s = min(1.0, s * 1.06)
        r, g, b = colorsys.hls_to_rgb(h, l, s)
        return tuple(round(x * 255) for x in (r, g, b))
    return r, g, b

def hexsub(m):
    t = m.group(1)
    full = t if len(t) == 6 else ''.join(c * 2 for c in t)
    r, g, b = shift(int(full[0:2], 16), int(full[2:4], 16), int(full[4:6], 16))
    out = '%02x%02x%02x' % (r, g, b)
    return '#' + (out if len(t) == 6 else out)           # un #abc devient #aabbcc : même rendu
def rgbsub(m):
    r, g, b = (int(m.group(i)) for i in (2, 3, 4))
    r, g, b = shift(r, g, b)
    return '%s(%d,%d,%d%s' % (m.group(1), r, g, b, m.group(5) or '')
HEX = re.compile(r'#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b')
RGB = re.compile(r'(rgba?)\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(,\s*[\d.]+\s*)?(?=\))')
def recolor(txt):
    return RGB.sub(lambda m: rgbsub(m) if True else m.group(0), HEX.sub(hexsub, txt))

files = glob.glob(ROOT + '/assets/css/*.css') + glob.glob(ROOT + '/assets/js/*.js') + glob.glob(ROOT + '/assets/images/*.svg') + [ROOT + '/sql/seed.json']
for f in files:
    s = open(f, encoding='utf-8').read(); n = recolor(s)
    if n != s: open(f, 'w', encoding='utf-8').write(n); print('recoloré', os.path.relpath(f, ROOT))
open(MARK, 'w').write('ok')
