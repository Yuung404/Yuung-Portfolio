#!/usr/bin/env python3
"""Lit le portfolio statique (branche main) et produit sql/seed.json : pages, cartes projets, documents.
Usage : python3 tools/migrate_static.py /chemin/vers/yuung-portfolio
Le script est rejouable : il ne modifie jamais le dépôt statique."""
import sys, re, json, glob, os, html
from bs4 import BeautifulSoup, Comment

SRC = sys.argv[1] if len(sys.argv) > 1 else '/home/claude/yuung-portfolio'
OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'sql', 'seed.json')

EN_OF = {'competences':'skills','projets':'projects','veille':'watch'}
def en_slug(fr):
    if fr in EN_OF: return EN_OF[fr]
    if fr.startswith('projet-'): return 'project-' + fr[len('projet-'):]
    return fr
FR_OF = {v:k for k,v in EN_OF.items()}
def fr_slug(en):
    if en in FR_OF: return FR_OF[en]
    if en.startswith('project-'): return 'projet-' + en[len('project-'):]
    return en

pages, projects, documents = [], [], []
PDF_RE = re.compile(r"^openPDF\('([^']*)',\s*'(.*)'\)\s*;?$", re.S)

def inner(tag): return ''.join(str(c) for c in tag.children)

def strip_comments(root):
    for c in root.find_all(string=lambda t: isinstance(t, Comment)): c.extract()

def convert_handlers(root):
    for t in root.find_all(attrs={'onclick': True}):
        v = t['onclick'].strip()
        m = PDF_RE.match(v)
        if m:
            del t['onclick']; t['data-pdf'] = m.group(1); t['data-title'] = m.group(2).replace("\\'", "'")
        elif v.startswith('closePDF'):
            del t['onclick']; t['data-close-pdf'] = ''
        else:
            raise SystemExit('onclick inconnu : ' + v[:80])
    for t in root.find_all(True):
        for a in list(t.attrs):
            if a.lower().startswith('on'):
                raise SystemExit('gestionnaire inattendu ' + a)

for path in sorted(glob.glob(SRC + '/fr/*.html') + glob.glob(SRC + '/en/*.html')):
    lang = os.path.basename(os.path.dirname(path))
    url_slug = os.path.basename(path)[:-5]
    if url_slug == 'veille-gestion':   # page de gestion par jeton GitHub : remplacée par l'admin PHP
        continue
    key = url_slug if lang == 'fr' else fr_slug(url_slug)
    soup = BeautifulSoup(open(path, encoding='utf-8').read(), 'html.parser')
    title = soup.title.string.strip()
    head_css = [l['href'] for l in soup.find_all('link', rel='stylesheet') if 'style.css' not in l['href']]
    head_css = [h for h in head_css if 'googleapis' not in h]
    scripts = [s['src'] for s in soup.find_all('script', src=True) if not s['src'].endswith('/script.js')]
    hud = {}
    for c in ('tl', 'tr', 'bl', 'br'):
        d = soup.select_one('.hud.' + c); hud[c] = inner(d).strip() if d else ''
    pc = soup.select_one('.page-content')
    for f in pc.find_all('footer', recursive=False): f.extract()
    strip_comments(pc)
    convert_handlers(pc)

    # listes de documents -> jetons
    n = 0
    for lst in pc.select('.doc-list'):
        for pos, it in enumerate(lst.select('.doc-item')):
            a = it.select_one('.doc-link')
            icon = it.select_one('.doc-icon').get_text(strip=True)
            name = it.select_one('.doc-name').get_text(' ', strip=True)
            size = it.select_one('.doc-size').get_text(strip=True)
            label = a.get_text(strip=True)
            if a.name == 'button':
                kind, file, ttl = 'pdf', a['data-pdf'], a['data-title']
            elif a.has_attr('download'):
                kind, file, ttl = 'download', a['href'], ''
            else:
                kind, file, ttl = 'link', a['href'], ''
            documents.append(dict(page=key, lang=lang, list=n, pos=pos, icon=icon, name=name, size=size,
                                  kind=kind, file=file, title=ttl, label=label,
                                  new_tab=int(a.get('target') == '_blank')))
        lst.replace_with(Comment('@docs:%d' % n)); n += 1

    # cartes projets -> jeton
    grid = pc.select_one('.pj-grid')
    if grid and key == 'projets':
        for pos, card in enumerate(grid.select('.pj-card')):
            st = card.select_one('.pj-status')
            href = card.select_one('.pj-footer a')['href']
            slug = href.split('?')[0][:-5]
            delay = [c for c in card['class'] if re.fullmatch(r'd\d', c)]
            projects.append(dict(lang=lang, pos=pos, num=card.select_one('.pj-num').get_text(strip=True),
                img=card.select_one('.pj-img')['src'], alt=card.select_one('.pj-img').get('alt', ''),
                cat=card.select_one('.pj-cat').get_text(strip=True),
                status=st.get_text(strip=True), status_class=[c for c in st['class'] if c.startswith('st-')][0],
                title=card.select_one('.pj-title').get_text(strip=True),
                desc=re.sub(r'\s+', ' ', card.select_one('.pj-desc').get_text(' ', strip=True)),
                tags=[t.get_text(strip=True) for t in card.select('.pj-tags .tag')],
                href=href, btn=card.select_one('.pj-footer a').get_text(strip=True),
                delay=delay[0] if delay else '', published=1))
        grid.clear(); grid.append(Comment('@projects'))

    body = inner(pc)
    body = re.sub(r'\n\s*\n+', '\n', body)
    page_cls = ' '.join(pc.get('class', []))
    pages.append(dict(key=key, lang=lang, url_slug=url_slug, title=title, head_css=head_css, scripts=scripts,
                      hud=hud, page_class=page_cls, body=body, published=1,
                      html_lang_attrs=''))

# page d'accueil / splash (racine)
root = BeautifulSoup(open(SRC + '/index.html', encoding='utf-8').read(), 'html.parser')
for t in root.find_all(attrs={'onclick': True}):
    m = re.match(r"sessionStorage\.setItem\('splashSeen','1'\)", t['onclick'])
    assert m, t['onclick']
    del t['onclick']; t['data-splash-seen'] = ''
strip_comments(root)
splash = dict(title=root.title.string.strip(), body=inner(root.body).replace('<script src="assets/js/script.js"></script>', '').strip())

json.dump(dict(pages=pages, projects=projects, documents=documents, splash=splash), open(OUT, 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
print('pages', len(pages), 'projets', len(projects), 'documents', len(documents))
