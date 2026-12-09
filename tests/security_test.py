#!/usr/bin/env python3
"""Tests fonctionnels et de sécurité du portfolio PHP (à lancer contre un site de test ou, en lecture seule, contre la production).
Usage : python3 tests/security_test.py URL [--full] avec variables ADMIN_USER / ADMIN_PASS (compte existant, uniquement avec --full).
--full : tests d'écriture (édition de page, envoi de fichiers, comptes) — réservé à une base de TEST."""
import os, re, sys, time, base64, hmac, hashlib, struct, io, glob, json
import requests

BASE = sys.argv[1].rstrip('/')
FULL = '--full' in sys.argv
USER, PASS = os.environ.get('ADMIN_USER', ''), os.environ.get('ADMIN_PASS', '')
SESS_DIR = os.environ.get('SESS_DIR', '')
res = []
def check(name, ok, info=''):
    res.append((ok, name, info)); print(('  OK   ' if ok else '  FAIL ') + name + (f'  [{info}]' if info and not ok else ''))
def sess(): s = requests.Session(); s.headers['User-Agent'] = 'pf-test'; return s
def tok(html):
    m = re.search(r'name="_csrf" value="([^"]+)"', html); return m.group(1) if m else ''
def login(s, u, p, code=None):
    r = s.get(BASE + '/admin/login', allow_redirects=False); t = tok(r.text)
    r = s.post(BASE + '/admin/login', data={'_csrf': t, 'username': u, 'password': p}, allow_redirects=False)
    return r
def totp(secret_b32, t=None):
    key = base64.b32decode(secret_b32.replace(' ', '').upper() + '=' * (-len(secret_b32.replace(' ', '')) % 8))
    c = int((t or time.time()) // 30)
    h = hmac.new(key, struct.pack('>Q', c), hashlib.sha1).digest(); o = h[-1] & 15
    return '%06d' % ((struct.unpack('>I', h[o:o + 4])[0] & 0x7fffffff) % 1000000)

print('== En-têtes et fichiers internes ==')
for path in ['/', '/fr/index.html', '/en/projects.html', '/admin/login']:
    r = requests.get(BASE + path, allow_redirects=False)
    h = {k.lower(): v for k, v in r.headers.items()}
    check(f'{path} : pas de X-Powered-By', 'x-powered-by' not in h)
    check(f'{path} : version serveur masquée', not re.search(r'\d', h.get('server', '')), h.get('server'))
    if r.status_code == 200:
        check(f'{path} : CSP présente sans unsafe-eval ni script en ligne', 'content-security-policy' in h and 'unsafe-eval' not in h['content-security-policy'] and "script-src 'self'" in h['content-security-policy'])
        check(f'{path} : nosniff + anti-iframe', h.get('x-content-type-options') == 'nosniff' and h.get('x-frame-options') == 'DENY')
for p in ['/app/config.sample.php', '/app/bootstrap.php', '/sql/schema.sql', '/sql/seed.json', '/storage/logs/app.log', '/tools/migrate_static.py', '/cron/sync_veille.php',
          '/tests/security_test.py', '/.git/config', '/.gitignore', '/app/views/layout.php', '/admin/index.php.bak', '/config.php', '/app/config.local.php']:
    r = requests.get(BASE + p, allow_redirects=False); check(f'accès refusé : {p}', r.status_code in (403, 404), r.status_code)
r = requests.get(BASE + '/admin/', allow_redirects=False); check('admin sans session : redirection vers la connexion', r.status_code in (301, 302, 303) and 'login' in r.headers.get('Location', ''), r.status_code)
for p in ['/admin/pages', '/admin/users', '/admin/media', '/admin/backup']:
    r = requests.get(BASE + p, allow_redirects=False); check(f'{p} sans session : redirigé', r.status_code in (302, 303) and 'login' in r.headers.get('Location', ''), r.status_code)
r = requests.get(BASE + '/fr/%2e%2e/app/bootstrap.php', allow_redirects=False); check('traversée de dossier refusée', r.status_code in (400, 403, 404), r.status_code)
r = requests.get(BASE + "/fr/x'%20OR%201=1--.html"); check('URL piégée (SQLi) : 404 propre', r.status_code == 404, r.status_code)
r = requests.get(BASE + '/fr/index.html?lang=<script>alert(1)</script>'); check('paramètre XSS non reflété', '<script>alert(1)</script>' not in r.text)
r = requests.post(BASE + '/admin/login', data={'username': 'a', 'password': 'b'}); check('POST sans jeton CSRF refusé', r.status_code == 400, r.status_code)
r = requests.options(BASE + '/'); check('OPTIONS/TRACE : pas de TRACE', requests.request('TRACE', BASE + '/').status_code in (403, 405, 501))
r = requests.get(BASE + '/assets/data/methode-veille.json'); check('JSON de veille publics et non mis en cache durablement', r.status_code == 200 and 'no-cache' in r.headers.get('Cache-Control', '').lower() or 'max-age=0' in r.headers.get('Cache-Control', ''), r.headers.get('Cache-Control'))
r = requests.get(BASE + '/sitemap.xml'); check('sitemap.xml valide', r.status_code == 200 and '<urlset' in r.text)

if not FULL:
    print('\nTests en lecture seule terminés.'); bad = [x for x in res if not x[0]]; print(f'{len(res)-len(bad)}/{len(res)} réussis'); sys.exit(1 if bad else 0)

print('== Connexion, sessions, verrouillage ==')
s = sess(); r = s.get(BASE + '/admin/login'); sid0 = s.cookies.get('pfsid') or s.cookies.get('__Host-pfsid')
r = login(s, "' OR '1'='1", "' OR '1'='1"); check("injection SQL dans l'identifiant : refusée", r.status_code == 200 and 'incorrect' in r.text)
r = login(s, 'admin.test', 'mauvais'); check('mauvais mot de passe : message générique', 'Identifiant ou mot de passe incorrect' in r.text)
r = login(s, 'inconnu.xyz', 'mauvais'); check('compte inconnu : même message (pas d\'énumération)', 'Identifiant ou mot de passe incorrect' in r.text)
r = login(sess(), 'admin.test', PASS); 
s = sess(); s.get(BASE + '/admin/login'); sid_before = s.cookies.get('pfsid') or s.cookies.get('__Host-pfsid')
r = login(s, USER, PASS); sid_after = s.cookies.get('pfsid') or s.cookies.get('__Host-pfsid')
check('connexion correcte (redirection)', r.status_code in (302, 303), r.status_code)
check('identifiant de session renouvelé après connexion (anti fixation)', sid_before != sid_after)
ck = [c for c in s.cookies if c.name in ('pfsid', '__Host-pfsid')][0]
sc = r.headers.get('Set-Cookie', '')
check('cookie de session : HttpOnly + SameSite=Strict', 'httponly' in sc.lower() and 'samesite=strict' in sc.lower(), sc)
r = s.get(BASE + '/admin/'); check('tableau de bord accessible', r.status_code == 200 and 'Tableau de bord' in r.text)
check('admin : CSP stricte, pas de style/script en ligne', "style-src 'self'" in r.headers.get('Content-Security-Policy', '') and 'unsafe-inline' not in r.headers.get('Content-Security-Policy', '') and not re.search(r'<script(?![^>]*src)', r.text) and ' style="' not in r.text)
check('admin : pas de mise en cache', 'no-store' in r.headers.get('Cache-Control', ''))
r = s.get(BASE + '/admin/logout', allow_redirects=False); r2 = s.get(BASE + '/admin/'); check('GET /admin/logout ne déconnecte pas', r2.status_code == 200)
r = s.post(BASE + '/admin/pages', data={'act': 'new'}); check('action admin sans jeton CSRF refusée', r.status_code == 400)
r = s.post(BASE + '/admin/pages', data={'_csrf': tok(s.get(BASE + '/admin/pages').text), 'act': 'new', 'lang': 'fr', 'page_key': 'x', 'url_slug': 'x', 'title': 't'}, headers={'Sec-Fetch-Site': 'cross-site'}); check('requête inter-sites (Sec-Fetch-Site) refusée', r.status_code == 400)

print('== Contenu : XSS et assainissement ==')
html = s.get(BASE + '/admin/pages').text
t = tok(html)
m = re.search(r'/admin/pages\?id=(\d+)', html)
r = s.post(BASE + '/admin/pages', data={'_csrf': t, 'act': 'new', 'lang': 'fr', 'page_key': 'zz-test', 'url_slug': 'zz-test', 'title': 'Test <b>x</b>'}, allow_redirects=False)
pid = re.search(r'id=(\d+)', r.headers.get('Location', '')).group(1)
evil = ('<h2 onclick="alert(1)">T</h2><script>alert(1)</script><img src=x onerror=alert(1)><a href="javascript:alert(1)">j</a>'
        '<iframe src="https://evil.example"></iframe><form action="https://evil.example"><input></form><svg onload=alert(1)></svg>'
        '<a href=" jav&#x61;script:alert(1)">k</a><div style="background:url(javascript:alert(1))">s</div><a href="https://ok.example" target="_blank">ok</a>'
        '<button data-pdf="../../etc/passwd">p</button><button data-pdf="../assets/docs/projet-1/x.pdf">q</button><p>texte légitime</p><!--@docs:0-->')
f = s.get(BASE + f'/admin/pages?id={pid}'); t = tok(f.text)
r = s.post(BASE + '/admin/pages', data={'_csrf': t, 'act': 'save', 'id': pid, 'title': 'Test', 'description': '', 'hud_tl': '<script>x</script>HUD', 'hud_tr': '', 'hud_bl': '', 'hud_br': '', 'body': evil, 'published': '1'}, allow_redirects=False)
pr = requests.get(BASE + '/fr/zz-test.html')
check('page de test enregistrée et publiée (sinon les contrôles suivants ne prouvent rien)', pr.status_code == 200 and 'texte légitime' in pr.text, f'{pr.status_code} save={r.status_code} {r.headers.get("Location")}')
db = pr.text
body = db[db.find('<main') if '<main' in db else 0:]
for bad, label in [('<script>alert', 'balise script'), ('onerror', 'gestionnaire onerror'), ('onclick', 'gestionnaire onclick'), ('onload', 'gestionnaire onload'), ('javascript:', 'URL javascript:'),
                   ('<iframe src="https://evil', 'iframe externe'), ('<form action="https://evil', 'formulaire externe'), ('../../etc/passwd', 'data-pdf avec remontée de dossier'), ('url(javascript', 'style url(javascript)')]:
    check(f'XSS stocké neutralisé : {label}', bad not in body)
check('contenu légitime conservé', 'texte légitime' in body and 'rel="noopener' in body)
check('jeton de liste de documents conservé', 'doc-list' in body)
check('page publique : balises HUD nettoyées', '<script>x</script>' not in db)

print('== Envoi de fichiers ==')
def up(name, data, ctype):
    t = tok(s.get(BASE + '/admin/media').text)
    r = s.post(BASE + '/admin/media', data={'_csrf': t}, files={'upload': (name, data, ctype)}, allow_redirects=True)
    return r.text
php = b'<?php system($_GET["c"]); ?>'
check('fichier .php refusé', 'Format refusé' in up('shell.php', php, 'application/x-php'))
check('PHP déguisé en PNG refusé', 'Format refusé' in up('a.png', php, 'image/png') or 'illisible' in up('a.png', php, 'image/png'))
check('PHP déguisé en PDF refusé', 'Format refusé' in up('a.pdf', php, 'application/pdf'))
check('GIF/SVG refusés', 'Format refusé' in up('a.svg', b'<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', 'image/svg+xml'))
check('PDF avec JavaScript refusé', 'refusé' in up('j.pdf', b'%PDF-1.4\n1 0 obj<</Type/Catalog/OpenAction<</S/JavaScript/JS(app.alert(1))>>>>endobj\ntrailer<<>>\n%%EOF', 'application/pdf'))
good = b'%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF'
out = up('ok.pdf', good, 'application/pdf'); m = re.search(r'/(assets/uploads/\d{4}/[a-f0-9]{24}\.pdf)', out)
check('PDF sain accepté (nom aléatoire)', bool(m))
if m:
    r = requests.get(BASE + '/' + m.group(1)); check('PDF servi avec le bon type', r.status_code == 200 and 'pdf' in r.headers.get('Content-Type', ''), r.headers.get('Content-Type'))
    check('PDF : protection anti-iframe externe', 'frame-ancestors' in r.headers.get('Content-Security-Policy', '') or r.headers.get('X-Frame-Options', '') in ('SAMEORIGIN', 'DENY'))
png = b'\x89PNG\r\n\x1a\n' + base64.b64decode('AAAADUlIRFIAAAABAAAAAQgGAAAAHxXG1AAAAApJREFUeJxjYAAAAAIAAXHqCdsAAAAASUVORK5CYII=')
try:
    from PIL import Image
    b = io.BytesIO(); Image.new('RGBA', (4, 4), (0, 255, 0, 255)).save(b, 'PNG'); png = b.getvalue() + b'<?php system("id"); ?>'
except Exception: pass
out = up('i.png', png, 'image/png'); m2 = re.search(r'/(assets/uploads/\d{4}/[a-f0-9]{24}\.png)', out)
if m2:
    raw = requests.get(BASE + '/' + m2.group(1)).content
    check('image ré-encodée : code PHP caché supprimé', b'<?php' not in raw)
for p in ['/assets/uploads/', '/assets/uploads/2026/', '/assets/docs/']:
    r = requests.get(BASE + p); check(f'liste de dossier interdite : {p}', r.status_code in (403, 404), r.status_code)
for p in ['/assets/uploads/.htaccess', '/assets/docs/.htaccess']:
    r = requests.get(BASE + p); check(f'.htaccess non lisible : {p}', r.status_code in (403, 404), r.status_code)

print('== Documents, chemins ==')
html = s.get(BASE + '/admin/docs').text; mm = re.search(r'/admin/docs\?page=(\d+)', html)
t = tok(s.get(BASE + f'/admin/docs?page={mm.group(1)}').text)
for fp in ['../../app/config.sample.php', '/etc/passwd', 'assets/docs/../../app/bootstrap.php', 'assets/docs/x.php']:
    r = s.post(BASE + '/admin/docs', data={'_csrf': t, 'act': 'save', 'id': 0, 'page_id': mm.group(1), 'kind': 'pdf', 'file': fp, 'name': 'x', 'list_idx': 0, 'pos': 99}); check(f'chemin de document refusé : {fp}', 'introuvable' in r.text.lower() or 'Fichier introuvable' in r.text)
r = s.post(BASE + '/admin/docs', data={'_csrf': t, 'act': 'save', 'id': 0, 'page_id': mm.group(1), 'kind': 'link', 'file': 'javascript:alert(1)', 'name': 'x', 'list_idx': 0, 'pos': 99}); check('lien javascript: refusé', 'Lien invalide' in r.text)

print('== Comptes et rôles ==')
t = tok(s.get(BASE + '/admin/users').text)
r = s.post(BASE + '/admin/users', data={'_csrf': t, 'act': 'create', 'username': 'editeur.test', 'role': 'editor'}, allow_redirects=True)
m = re.search(r'provisoire[^:]*:\s*([A-Za-z0-9!]+)', r.text); tmp = m.group(1) if m else ''
check('création d\'un éditeur avec mot de passe provisoire', bool(tmp))
e = sess(); r = login(e, 'editeur.test', tmp); r2 = e.get(BASE + '/admin/pages', allow_redirects=False)
check('mot de passe provisoire : tout redirige vers le profil', r2.status_code in (302, 303) and 'profile' in r2.headers.get('Location', ''), r2.headers.get('Location'))
t = tok(e.get(BASE + '/admin/profile').text)
r = e.post(BASE + '/admin/profile', data={'_csrf': t, 'act': 'password', 'current': tmp, 'new': 'court', 'new2': 'court'}, allow_redirects=True); check('mot de passe faible refusé', 'au moins 12' in r.text)
NEWPW = 'Editeur-Test#2026-ok'
t = tok(e.get(BASE + '/admin/profile').text)
r = e.post(BASE + '/admin/profile', data={'_csrf': t, 'act': 'password', 'current': tmp, 'new': NEWPW, 'new2': NEWPW}, allow_redirects=True); check('mot de passe personnel accepté', 'Mot de passe changé' in r.text)
for p in ['/admin/users', '/admin/settings', '/admin/audit', '/admin/backup', '/admin/veille']:
    r = e.get(BASE + p, allow_redirects=False); check(f'éditeur : {p} interdit (403)', r.status_code == 403, r.status_code)
r = e.get(BASE + '/admin/pages'); check('éditeur : peut modifier les pages', r.status_code == 200)
check('éditeur : pas de bouton de suppression de page', 'Supprimer cette page' not in e.get(BASE + f'/admin/pages?id={pid}').text)
t = tok(e.get(BASE + f'/admin/pages?id={pid}').text)
r = e.post(BASE + '/admin/pages', data={'_csrf': t, 'act': 'delete', 'id': pid}); check('éditeur : suppression de page refusée (403)', r.status_code == 403, r.status_code)
t = tok(s.get(BASE + f'/admin/pages?id={pid}').text)
r = s.post(BASE + '/admin/pages', data={'_csrf': t, 'act': 'delete', 'id': pid}, allow_redirects=True); check('super admin : suppression de la page de test', requests.get(BASE + '/fr/zz-test.html').status_code == 404)
# protection du dernier super admin
t = tok(s.get(BASE + '/admin/users').text); uid = re.search(r'name="id" value="(\d+)"', s.get(BASE + '/admin/users').text).group(1)
r = s.post(BASE + '/admin/users', data={'_csrf': t, 'act': 'delete', 'id': uid}, allow_redirects=True); check('impossible de supprimer le dernier super admin / soi-même', 'Impossible' in r.text)

print('== Double authentification ==')
t = tok(s.get(BASE + '/admin/profile').text)
r = s.post(BASE + '/admin/profile', data={'_csrf': t, 'act': 'totp_start'}, allow_redirects=True)
sec = re.search(r'class="secret">([A-Z2-7 ]+)<', r.text).group(1).strip()
t = tok(r.text)
r = s.post(BASE + '/admin/profile', data={'_csrf': t, 'act': 'totp_confirm', 'code': '000000'}, allow_redirects=True); check('2FA : mauvais code refusé', 'Code incorrect' in r.text)
t = tok(s.get(BASE + '/admin/profile').text)
r = s.post(BASE + '/admin/profile', data={'_csrf': t, 'act': 'totp_confirm', 'code': totp(sec)}, allow_redirects=True); check('2FA : activation avec un bon code', 'activée' in r.text.lower())
s2 = sess(); r = login(s2, USER, PASS); check('2FA : le mot de passe seul ne suffit plus', 'twofa' in r.headers.get('Location', '') or '2fa' in r.headers.get('Location', ''), r.headers.get('Location'))
r = s2.get(BASE + '/admin/', allow_redirects=False); check('2FA : tableau de bord inaccessible avant le code', r.status_code in (302, 303))
t = tok(s2.get(BASE + '/admin/2fa').text)
r = s2.post(BASE + '/admin/2fa', data={'_csrf': t, 'code': '123456'}, allow_redirects=True); check('2FA : mauvais code refusé', 'Code incorrect' in r.text)
t = tok(s2.get(BASE + '/admin/2fa').text)
r = s2.post(BASE + '/admin/2fa', data={'_csrf': t, 'code': totp(sec)}, allow_redirects=False); check('2FA : bon code accepté', r.status_code in (302, 303) and s2.get(BASE + '/admin/', allow_redirects=False).status_code == 200)
# retrait pour le reste
t = tok(s2.get(BASE + '/admin/profile').text)
s2.post(BASE + '/admin/profile', data={'_csrf': t, 'act': 'totp_off', 'current': PASS, 'code': totp(sec)}, allow_redirects=True)
check('2FA : désactivation', 'désactivée' in s2.get(BASE + '/admin/profile').text or 'Non activée' in s2.get(BASE + '/admin/profile').text)

print('== Expiration et déconnexion ==')
t = tok(s2.get(BASE + '/admin/').text)
ck = s2.cookies.get('pfsid') or s2.cookies.get('__Host-pfsid')
r = s2.post(BASE + '/admin/logout', data={'_csrf': t}, allow_redirects=False)
old = requests.Session(); old.cookies.set('pfsid', ck); old.cookies.set('__Host-pfsid', ck)
check('déconnexion : l\'ancien cookie ne donne plus accès', old.get(BASE + '/admin/', allow_redirects=False).status_code in (302, 303))
if SESS_DIR:
    s3 = sess(); login(s3, USER, PASS); ck3 = s3.cookies.get('pfsid') or s3.cookies.get('__Host-pfsid'); fn = os.path.join(SESS_DIR, 'sess_' + ck3)
    if os.path.exists(fn):
        d = open(fn).read(); d2 = re.sub(r'last\|i:\d+;', 'last|i:%d;' % (int(time.time()) - 4000), d); open(fn, 'w').write(d2)
        check('session inactive depuis plus de 30 min : expirée', s3.get(BASE + '/admin/', allow_redirects=False).status_code in (302, 303))
    s4 = sess(); login(s4, USER, PASS); ck4 = s4.cookies.get('pfsid') or s4.cookies.get('__Host-pfsid'); fn = os.path.join(SESS_DIR, 'sess_' + ck4)
    if os.path.exists(fn):
        d = open(fn).read(); d2 = re.sub(r'login_at\|i:\d+;', 'login_at|i:%d;' % (int(time.time()) - 30000), d); open(fn, 'w').write(d2)
        check('session ouverte depuis plus de 8 h : expirée', s4.get(BASE + '/admin/', allow_redirects=False).status_code in (302, 303))
s5 = sess(); login(s5, USER, PASS); check('autre navigateur (User-Agent différent) : session refusée', requests.get(BASE + '/admin/', cookies=s5.cookies, headers={'User-Agent': 'autre'}, allow_redirects=False).status_code in (302, 303))

print('== Verrouillage anti force brute (dernier test) ==')
sx = sess()
for i in range(6): r = login(sx, USER, 'faux-' + str(i))
check('verrouillage après plusieurs échecs', 'Trop d' in r.text, r.text[:80])
r = login(sx, USER, PASS); check('verrouillé : même le bon mot de passe est refusé', 'Trop d' in r.text)

bad = [x for x in res if not x[0]]
print(f'\n{len(res)-len(bad)}/{len(res)} tests réussis')
for ok, n, i in bad: print('ÉCHEC :', n, i)
sys.exit(1 if bad else 0)
