<?php
declare(strict_types=1);

/* ───────── affichage commun ───────── */
function flash(string $msg, string $type = 'ok'): void { session_boot(); $_SESSION['flash'] = [$type, $msg]; }
function ui_head(string $title, ?array $u = null): void
{
    session_boot();
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
    $nav = [['dashboard', 'Tableau de bord'], ['pages', 'Pages'], ['projects', 'Projets'], ['docs', 'Documents'], ['media', 'Médias'], ['nav', 'Menu']];
    if ($u && $u['role'] === 'super_admin') { $nav = array_merge($nav, [['settings', 'Réglages'], ['veille', 'Veille'], ['users', 'Comptes'], ['audit', 'Journal'], ['backup', 'Sauvegarde']]); }
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex,nofollow">'
        . '<title>' . e($title) . ' — Admin portfolio</title><link rel="stylesheet" href="/assets/css/admin.css"></head><body class="adm">';
    echo '<header class="top"><a class="brand" href="/admin/"><span>_</span>ADMIN PORTFOLIO</a>';
    if ($u) {
        echo '<nav>';
        foreach ($nav as [$r, $l]) { echo '<a href="/admin/' . e($r) . '">' . e($l) . '</a>'; }
        echo '</nav><div class="who"><a href="/" target="_blank" rel="noopener">Voir le site</a> · <a href="/admin/profile">' . e($u['username']) . '</a>'
            . '<form method="post" action="/admin/logout" class="inline">' . csrf_field() . '<button class="link" type="submit">Déconnexion</button></form></div>';
    }
    echo '</header><main><h1>' . e($title) . '</h1>';
    if ($f) { echo '<p class="msg ' . ($f[0] === 'ok' ? 'ok' : 'err') . '">' . e($f[1]) . '</p>'; }
}
function ui_foot(): void { echo '</main><script src="/assets/js/admin.js"></script></body></html>'; }
function post_str(string $k, int $max = 500): string { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max); }
function post_int(string $k, int $def = 0): int { return isset($_POST[$k]) && is_numeric($_POST[$k]) ? (int)$_POST[$k] : $def; }
function get_id(string $k = 'id'): int { return isset($_GET[$k]) && ctype_digit((string)$_GET[$k]) ? (int)$_GET[$k] : 0; }
function lang_ok(string $l): string { return in_array($l, LANGS, true) ? $l : 'fr'; }
function opt(string $v, string $label, bool $sel): string { return '<option value="' . e($v) . '"' . ($sel ? ' selected' : '') . '>' . e($label) . '</option>'; }

/* ───────── connexion, 2FA, installation ───────── */
function admin_login(bool $post): void
{
    session_boot();
    try { $n = admins_count(); } catch (Throwable $e) { $n = 0; }     // base pas encore installée
    if ($n === 0) { redirect('/admin/setup'); }
    $err = '';
    if ($post) {
        csrf_check();
        $r = login_step1(post_str('username', 40), (string)($_POST['password'] ?? ''));
        if ($r === 'ok') { redirect('/admin/'); }
        if ($r === '2fa') { redirect('/admin/2fa'); }
        $err = $r === 'locked' ? 'Trop d\'essais. Réessaie dans quinze minutes.' : 'Identifiant ou mot de passe incorrect.';
    }
    ui_head('Connexion');
    if ($err) { echo '<p class="msg err">' . e($err) . '</p>'; }
    echo '<form method="post" class="card narrow" autocomplete="off">' . csrf_field()
        . '<label>Identifiant<input name="username" required maxlength="40" autocomplete="username" autofocus></label>'
        . '<label>Mot de passe<input type="password" name="password" required maxlength="200" autocomplete="current-password"></label>'
        . '<button class="btn" type="submit">Se connecter</button></form>';
    ui_foot();
}
function admin_2fa(bool $post): void
{
    session_boot();
    if (empty($_SESSION['pre2fa'])) { redirect('/admin/login'); }
    $err = '';
    if ($post) {
        csrf_check();
        $r = login_step2(post_str('code', 12));
        if ($r === 'ok') { redirect('/admin/'); }
        if ($r === 'expired') { redirect('/admin/login'); }
        $err = $r === 'locked' ? 'Trop d\'essais. Réessaie dans quinze minutes.' : 'Code incorrect.';
    }
    ui_head('Vérification en deux étapes');
    if ($err) { echo '<p class="msg err">' . e($err) . '</p>'; }
    echo '<form method="post" class="card narrow" autocomplete="off">' . csrf_field()
        . '<label>Code à 6 chiffres de ton application<input name="code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus autocomplete="one-time-code"></label>'
        . '<button class="btn" type="submit">Valider</button></form>';
    ui_foot();
}
function ensure_schema(): void
{
    $has = q("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='admins'")->fetchColumn();
    if ((int)$has === 0) {
        $sql = (string)file_get_contents(APP_ROOT . '/sql/schema.sql');
        foreach (array_filter(array_map('trim', preg_split('/;\s*\n/', $sql))) as $stmt) { db()->exec($stmt); }
    }
}
function ensure_content(): void
{
    if ((int)q('SELECT COUNT(*) FROM pages')->fetchColumn() === 0) { import_seed(APP_ROOT . '/sql/seed.json'); }
}
function admin_setup(bool $post): void
{
    session_boot();
    $key = (string)cfg('setup_key', '');
    $done = false;
    try { $done = admins_count() > 0; } catch (Throwable $e) { $done = false; }
    if ($done || strlen($key) < 24) { http_response_code(404); echo 'Introuvable.'; return; }
    $err = '';
    if ($post) {
        csrf_check();
        $user = post_str('username', 40); $pw = (string)($_POST['password'] ?? '');
        ensure_schema();                                  // crée seulement les tables vides (rien n'est importé avant la vérification de la clé)
        if (locked_out('setup')) { $err = 'Trop d\'essais. Réessaie plus tard.'; }
        elseif (!hash_equals($key, (string)($_POST['setup_key'] ?? ''))) { record_failure('setup'); $err = 'Clé d\'installation incorrecte.'; }
        elseif (!valid_username($user)) { $err = 'Identifiant : 3 à 40 caractères (lettres, chiffres, point, tiret).'; }
        elseif (($pe = password_error($pw, $user)) !== null) { $err = $pe; }
        elseif ($pw !== (string)($_POST['password2'] ?? '')) { $err = 'Les deux mots de passe ne sont pas identiques.'; }
        else {
            ensure_content();
            q('INSERT INTO admins (username, password_hash, role, active, must_change_password, created_at) VALUES (?,?,?,?,?,?)',
                [$user, hash_password($pw), 'super_admin', 1, 0, now()]);
            audit('setup', 'premier compte', ['id' => null, 'username' => $user]);
            flash('Compte créé. Connecte-toi.');
            redirect('/admin/login');
        }
    }
    ui_head('Installation — premier compte');
    if ($err) { echo '<p class="msg err">' . e($err) . '</p>'; }
    echo '<form method="post" class="card narrow" autocomplete="off">' . csrf_field()
        . '<label>Clé d\'installation<input type="password" name="setup_key" required maxlength="200"></label>'
        . '<label>Identifiant du super administrateur<input name="username" required maxlength="40"></label>'
        . '<label>Mot de passe (12 caractères minimum)<input type="password" name="password" required maxlength="200" autocomplete="new-password"></label>'
        . '<label>Confirmer<input type="password" name="password2" required maxlength="200" autocomplete="new-password"></label>'
        . '<button class="btn" type="submit">Créer le compte</button></form>';
    ui_foot();
}

/* ───────── tableau de bord ───────── */
function admin_dashboard(array $u, bool $post): void
{
    ui_head('Tableau de bord', $u);
    $c = fn(string $t) => (int)q("SELECT COUNT(*) FROM $t")->fetchColumn();
    echo '<div class="grid">';
    foreach ([['Pages', $c('pages'), 'pages'], ['Projets (cartes)', $c('projects'), 'projects'], ['Documents', $c('documents'), 'docs'], ['Médias envoyés', $c('media'), 'media']] as [$l, $n, $r]) {
        echo '<a class="stat" href="/admin/' . $r . '"><b>' . $n . '</b><span>' . e($l) . '</span></a>';
    }
    echo '</div><h2>Vérifications de sécurité</h2><ul class="checks">';
    $adm = q('SELECT username, totp_secret FROM admins WHERE id=?', [$u['id']])->fetch();
    $chk = [
        [is_https(), 'Connexion en HTTPS'],
        [!(bool)$u['must_change_password'], 'Mot de passe personnel (pas un mot de passe provisoire)'],
        [!empty($adm['totp_secret']), 'Double authentification activée sur ton compte (recommandé : menu Profil)'],
        [strlen((string)cfg('app_key', '')) >= 40, 'Clé de chiffrement des secrets configurée'],
        [!is_file(APP_ROOT . '/app/config.local.php') || cfg('env') === 'dev', 'Configuration en dehors du dossier public'],
    ];
    foreach ($chk as [$ok, $l]) { echo '<li class="' . ($ok ? 'ok' : 'warn') . '">' . ($ok ? '✓ ' : '⚠ ') . e($l) . '</li>'; }
    echo '</ul><h2>Dernières modifications</h2><table><tr><th>Date</th><th>Compte</th><th>Action</th><th>Détail</th></tr>';
    foreach (q('SELECT * FROM audit_log WHERE action NOT IN ("login_fail","login_locked") ORDER BY id DESC LIMIT 8')->fetchAll() as $r) {
        echo '<tr><td>' . e($r['at']) . '</td><td>' . e($r['username']) . '</td><td>' . e($r['action']) . '</td><td>' . e($r['detail']) . '</td></tr>';
    }
    echo '</table>';
    ui_foot();
}

/* ───────── pages ───────── */
function protect_tokens(string $h): string { return preg_replace('/<!--@(docs:\d+|projects)-->/', '[[@$1]]', $h); }
function restore_tokens(string $h): string { return preg_replace('/\[\[@(docs:\d+|projects)\]\]/', '<!--@$1-->', $h); }

function admin_pages(array $u, bool $post): void
{
    $id = get_id();
    if ($post) {
        $act = post_str('act', 20);
        if ($act === 'new') {
            $lang = lang_ok(post_str('lang', 2)); $key = post_str('page_key', 60); $slug = post_str('url_slug', 80); $title = post_str('title', 200);
            if (!preg_match('/^[a-z0-9-]{2,60}$/', $key) || !preg_match('/^[a-z0-9-]{2,80}$/', $slug) || $title === '') { flash('Clé, adresse (a-z, 0-9, tiret) et titre obligatoires.', 'err'); redirect('/admin/pages'); }
            if (q('SELECT 1 FROM pages WHERE (page_key=? AND lang=?) OR (url_slug=? AND lang=?)', [$key, $lang, $slug, $lang])->fetch()) { flash('Cette clé ou cette adresse existe déjà dans cette langue.', 'err'); redirect('/admin/pages'); }
            $tpl = q('SELECT * FROM pages WHERE page_key="contact" AND lang=?', [$lang])->fetch();
            q('INSERT INTO pages (page_key, lang, url_slug, title, hud_tl, hud_tr, hud_bl, hud_br, head_css, scripts, page_class, body, published, updated_at, updated_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$key, $lang, $slug, $title, $tpl['hud_tl'] ?? '', $tpl['hud_tr'] ?? '', $tpl['hud_bl'] ?? '', $tpl['hud_br'] ?? '', '[]', '[]', 'page-content page-wrap',
                 '<div class="wrap" style="padding-bottom:80px;"><div class="sec-hd rv"><span class="sec-tag">// NOUVELLE PAGE</span><h2 class="sec-title">' . e(mb_strtoupper($title)) . '</h2><div class="sec-line"></div></div></div>', 0, now(), $u['id']]);
            $newId = (int)db()->lastInsertId();      // à lire avant audit() : l'écriture du journal change la valeur
            audit('page_create', "$lang/$slug", $u);
            redirect('/admin/pages?id=' . $newId);
        }
        $pg = q('SELECT * FROM pages WHERE id=?', [post_int('id')])->fetch();
        if (!$pg) { flash('Page introuvable.', 'err'); redirect('/admin/pages'); }
        if ($act === 'delete') {
            if ($u['role'] !== 'super_admin') { http_response_code(403); exit('Accès refusé.'); }
            if (in_array($pg['page_key'], ['index', 'projets', 'contact'], true)) { flash('Cette page est indispensable au site : suppression refusée.', 'err'); redirect('/admin/pages?id=' . $pg['id']); }
            q('DELETE FROM pages WHERE id=?', [$pg['id']]);
            q('DELETE FROM nav_items WHERE lang=? AND page_key=?', [$pg['lang'], $pg['page_key']]);
            audit('page_delete', $pg['lang'] . '/' . $pg['url_slug'], $u);
            flash('Page supprimée.'); redirect('/admin/pages');
        }
        if ($act === 'restore') {
            $rev = q('SELECT * FROM page_revisions WHERE id=? AND page_id=?', [post_int('rev'), $pg['id']])->fetch();
            if ($rev) {
                q('INSERT INTO page_revisions (page_id, title, body, saved_at, saved_by) VALUES (?,?,?,?,?)', [$pg['id'], $pg['title'], $pg['body'], now(), $u['id']]);
                q('UPDATE pages SET title=?, body=?, updated_at=?, updated_by=? WHERE id=?', [$rev['title'], $rev['body'], now(), $u['id'], $pg['id']]);
                audit('page_restore', $pg['lang'] . '/' . $pg['url_slug'] . ' #' . $rev['id'], $u);
                flash('Version restaurée.');
            }
            redirect('/admin/pages?id=' . $pg['id']);
        }
        // enregistrement
        $title = post_str('title', 200);
        if ($title === '') { flash('Le titre est obligatoire.', 'err'); redirect('/admin/pages?id=' . $pg['id']); }
        $body = restore_tokens(sanitize_html(protect_tokens((string)($_POST['body'] ?? ''))));
        if (mb_strlen($body) > 400000) { flash('Contenu trop long.', 'err'); redirect('/admin/pages?id=' . $pg['id']); }
        $huds = [];
        foreach (['tl', 'tr', 'bl', 'br'] as $k) { $huds[$k] = mb_substr(sanitize_html((string)($_POST['hud_' . $k] ?? '')), 0, 300); }
        q('INSERT INTO page_revisions (page_id, title, body, saved_at, saved_by) VALUES (?,?,?,?,?)', [$pg['id'], $pg['title'], $pg['body'], now(), $u['id']]);
        q('DELETE FROM page_revisions WHERE page_id=? AND id NOT IN (SELECT id FROM (SELECT id FROM page_revisions WHERE page_id=? ORDER BY id DESC LIMIT 25) t)', [$pg['id'], $pg['id']]);
        $pub = isset($_POST['published']) && !in_array($pg['page_key'], ['index'], true) ? 1 : ($pg['page_key'] === 'index' ? 1 : 0);
        q('UPDATE pages SET title=?, description=?, hud_tl=?, hud_tr=?, hud_bl=?, hud_br=?, body=?, published=?, updated_at=?, updated_by=? WHERE id=?',
            [$title, post_str('description', 300) ?: null, $huds['tl'], $huds['tr'], $huds['bl'], $huds['br'], $body, $pub, now(), $u['id'], $pg['id']]);
        audit('page_edit', $pg['lang'] . '/' . $pg['url_slug'], $u);
        flash('Page enregistrée (une copie de l\'ancienne version est gardée).');
        redirect('/admin/pages?id=' . $pg['id']);
    }
    if ($id) {
        $pg = q('SELECT * FROM pages WHERE id=?', [$id])->fetch();
        if (!$pg) { redirect('/admin/pages'); }
        ui_head('Page : ' . $pg['lang'] . '/' . $pg['url_slug'], $u);
        echo '<p><a href="/admin/pages">← toutes les pages</a> · <a href="/' . e($pg['lang']) . '/' . e($pg['url_slug']) . '.html" target="_blank" rel="noopener">voir la page</a>'
            . ' · <a href="/admin/docs?page=' . (int)$pg['id'] . '">gérer ses documents</a></p>';
        echo '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$pg['id'] . '">'
            . '<label>Titre (onglet du navigateur)<input name="title" maxlength="200" required value="' . e($pg['title']) . '"></label>'
            . '<label>Description (moteurs de recherche)<input name="description" maxlength="300" value="' . e((string)$pg['description']) . '"></label>';
        foreach (['tl' => 'haut gauche', 'tr' => 'haut droite', 'bl' => 'bas gauche', 'br' => 'bas droite'] as $k => $l) {
            echo '<label>Écran HUD ' . e($l) . '<input name="hud_' . $k . '" maxlength="300" value="' . e($pg['hud_' . $k]) . '"></label>';
        }
        echo '<label class="chk"><input type="checkbox" name="published" value="1"' . ($pg['published'] ? ' checked' : '') . '> Page publiée</label>'
            . '<label>Contenu HTML <small>(les jetons <code>&lt;!--@docs:0--&gt;</code> et <code>&lt;!--@projects--&gt;</code> affichent les listes de documents et de projets gérées dans leurs menus)</small>'
            . '<textarea name="body" rows="32" spellcheck="false" class="code">' . e($pg['body']) . '</textarea></label>'
            . '<p class="hint">Le HTML est nettoyé à l\'enregistrement : scripts, formulaires, gestionnaires d\'événements et adresses dangereuses sont retirés.</p>'
            . '<button class="btn" type="submit" name="act" value="save">Enregistrer</button></form>';
        $revs = q('SELECT id, title, saved_at FROM page_revisions WHERE page_id=? ORDER BY id DESC LIMIT 10', [$pg['id']])->fetchAll();
        if ($revs) {
            echo '<h2>Anciennes versions</h2><table><tr><th>Enregistrée le</th><th>Titre</th><th></th></tr>';
            foreach ($revs as $r) {
                echo '<tr><td>' . e($r['saved_at']) . '</td><td>' . e($r['title']) . '</td><td><form method="post" class="inline">' . csrf_field()
                    . '<input type="hidden" name="id" value="' . (int)$pg['id'] . '"><input type="hidden" name="rev" value="' . (int)$r['id'] . '">'
                    . '<button class="link" name="act" value="restore" data-confirm="Restaurer cette version ?">restaurer</button></form></td></tr>';
            }
            echo '</table>';
        }
        if ($u['role'] === 'super_admin') {
            echo '<form method="post" class="danger">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$pg['id'] . '"><button class="btn red" name="act" value="delete" data-confirm="Supprimer définitivement cette page ?">Supprimer cette page</button></form>';
        }
        ui_foot(); return;
    }
    ui_head('Pages', $u);
    echo '<table><tr><th>Langue</th><th>Adresse</th><th>Titre</th><th>État</th><th>Modifiée</th><th></th></tr>';
    foreach (q('SELECT id, lang, url_slug, title, published, updated_at FROM pages ORDER BY page_key, lang')->fetchAll() as $r) {
        echo '<tr><td>' . e(strtoupper($r['lang'])) . '</td><td>' . e($r['url_slug']) . '.html</td><td>' . e($r['title']) . '</td><td>' . ($r['published'] ? 'publiée' : 'brouillon')
            . '</td><td>' . e($r['updated_at']) . '</td><td><a href="/admin/pages?id=' . (int)$r['id'] . '">modifier</a></td></tr>';
    }
    echo '</table><h2>Nouvelle page</h2><form method="post" class="card inline-grid">' . csrf_field() . '<input type="hidden" name="act" value="new">'
        . '<label>Langue<select name="lang"><option value="fr">FR</option><option value="en">EN</option></select></label>'
        . '<label>Clé commune FR/EN<input name="page_key" required pattern="[a-z0-9-]{2,60}" placeholder="projet-monprojet"></label>'
        . '<label>Adresse (sans .html)<input name="url_slug" required pattern="[a-z0-9-]{2,80}" placeholder="projet-monprojet"></label>'
        . '<label>Titre<input name="title" required maxlength="200"></label><button class="btn" type="submit">Créer (en brouillon)</button></form>';
    ui_foot();
}

/* ───────── projets (cartes de la page Projets) ───────── */
function valid_href(string $h): bool
{
    return (bool)preg_match('#^[A-Za-z0-9_\-./]{1,150}(\?[A-Za-z0-9_=&.\-]{1,40})?$#', $h) && !str_contains($h, '..') && !preg_match('#^\w+:#', $h);
}
function valid_img(string $i): bool
{
    return (bool)preg_match('#^(\.\./|/)?assets/(images|uploads)/[A-Za-z0-9_\-./]+\.(svg|png|jpe?g|webp)$#i', $i) && !str_contains(preg_replace('#^\.\./#', '', $i), '..');
}
function admin_projects(array $u, bool $post): void
{
    $id = get_id();
    if ($post) {
        $act = post_str('act', 12);
        $pid = post_int('id');
        if ($act === 'delete') { q('DELETE FROM projects WHERE id=?', [$pid]); audit('project_delete', "#$pid", $u); flash('Carte supprimée.'); redirect('/admin/projects'); }
        $d = [lang_ok(post_str('lang', 2)), post_int('pos'), post_str('num', 8), post_str('img', 200), post_str('alt', 200), post_str('cat', 100), post_str('status', 100),
              post_str('status_class', 20), post_str('title', 150), post_str('descr', 1000), post_str('tags', 300), post_str('href', 160), post_str('btn', 40) ?: 'VOIR →', post_str('delay', 4)];
        $err = null;
        if ($d[3] === '' || !valid_img($d[3])) { $err = 'Image invalide (dossier assets/images ou assets/uploads, SVG/PNG/JPEG/WebP).'; }
        elseif (!valid_href($d[11])) { $err = 'Lien invalide : adresse relative du site uniquement (ex. projet-spoudazo.html).'; }
        elseif (!in_array($d[7], ['st-success', 'st-progress', 'st-planned'], true)) { $err = 'Statut visuel invalide.'; }
        elseif (!in_array($d[13], ['', 'd1', 'd2', 'd3', 'd4'], true)) { $err = 'Délai d\'animation invalide.'; }
        elseif ($d[8] === '' || $d[9] === '' || $d[5] === '' || $d[6] === '') { $err = 'Titre, catégorie, statut et description sont obligatoires.'; }
        if ($err) { flash($err, 'err'); redirect('/admin/projects' . ($pid ? '?id=' . $pid : '?id=0&new=1')); }
        $pub = isset($_POST['published']) ? 1 : 0;
        if ($pid) {
            q('UPDATE projects SET lang=?,pos=?,num=?,img=?,alt=?,cat=?,status=?,status_class=?,title=?,descr=?,tags=?,href=?,btn=?,delay=?,published=? WHERE id=?', [...$d, $pub, $pid]);
            audit('project_edit', "#$pid " . $d[8], $u);
        } else {
            q('INSERT INTO projects (lang,pos,num,img,alt,cat,status,status_class,title,descr,tags,href,btn,delay,published) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$d, $pub]);
            audit('project_create', $d[8], $u);
        }
        flash('Carte enregistrée.'); redirect('/admin/projects');
    }
    if ($id || isset($_GET['new'])) {
        $p = $id ? q('SELECT * FROM projects WHERE id=?', [$id])->fetch() : false;
        if ($id && !$p) { redirect('/admin/projects'); }
        $p = $p ?: ['id' => 0, 'lang' => 'fr', 'pos' => 99, 'num' => '', 'img' => '../assets/images/projet-1.svg', 'alt' => '', 'cat' => '', 'status' => '', 'status_class' => 'st-progress', 'title' => '', 'descr' => '', 'tags' => '', 'href' => '', 'btn' => 'VOIR →', 'delay' => '', 'published' => 1];
        ui_head($id ? 'Carte : ' . $p['title'] : 'Nouvelle carte projet', $u);
        echo '<p><a href="/admin/projects">← toutes les cartes</a></p><form method="post" class="card inline-grid">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$p['id'] . '">'
            . '<label>Langue<select name="lang">' . opt('fr', 'FR', $p['lang'] === 'fr') . opt('en', 'EN', $p['lang'] === 'en') . '</select></label>'
            . '<label>Ordre<input type="number" name="pos" value="' . (int)$p['pos'] . '"></label>'
            . '<label>Numéro affiché<input name="num" maxlength="8" value="' . e($p['num']) . '"></label>'
            . '<label>Image<input name="img" maxlength="200" value="' . e($p['img']) . '"></label>'
            . '<label>Texte alternatif<input name="alt" maxlength="200" value="' . e($p['alt']) . '"></label>'
            . '<label>Catégorie<input name="cat" maxlength="100" value="' . e($p['cat']) . '"></label>'
            . '<label>Statut (texte)<input name="status" maxlength="100" value="' . e($p['status']) . '"></label>'
            . '<label>Statut (couleur)<select name="status_class">' . opt('st-success', 'réussi (vert)', $p['status_class'] === 'st-success') . opt('st-progress', 'en cours', $p['status_class'] === 'st-progress') . opt('st-planned', 'prévu', $p['status_class'] === 'st-planned') . '</select></label>'
            . '<label>Titre<input name="title" maxlength="150" value="' . e($p['title']) . '"></label>'
            . '<label class="wide">Description<textarea name="descr" rows="4" maxlength="1000">' . e($p['descr']) . '</textarea></label>'
            . '<label>Étiquettes (séparées par des virgules)<input name="tags" maxlength="300" value="' . e($p['tags']) . '"></label>'
            . '<label>Lien (page du site)<input name="href" maxlength="160" value="' . e($p['href']) . '"></label>'
            . '<label>Texte du bouton<input name="btn" maxlength="40" value="' . e($p['btn']) . '"></label>'
            . '<label>Animation<select name="delay">' . implode('', array_map(fn($x) => opt($x, $x ?: 'aucun délai', $p['delay'] === $x), ['', 'd1', 'd2', 'd3', 'd4'])) . '</select></label>'
            . '<label class="chk"><input type="checkbox" name="published" value="1"' . ($p['published'] ? ' checked' : '') . '> Visible</label>'
            . '<button class="btn" type="submit" name="act" value="save">Enregistrer</button></form>';
        if ($id) { echo '<form method="post" class="danger">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><button class="btn red" name="act" value="delete" data-confirm="Supprimer cette carte ?">Supprimer</button></form>'; }
        ui_foot(); return;
    }
    ui_head('Projets', $u);
    echo '<p><a class="btn" href="/admin/projects?new=1">+ Nouvelle carte</a></p><table><tr><th>Langue</th><th>Ordre</th><th>N°</th><th>Titre</th><th>Statut</th><th>Visible</th><th></th></tr>';
    foreach (q('SELECT id, lang, pos, num, title, status, published FROM projects ORDER BY lang, pos, id')->fetchAll() as $r) {
        echo '<tr><td>' . e(strtoupper($r['lang'])) . '</td><td>' . (int)$r['pos'] . '</td><td>' . e($r['num']) . '</td><td>' . e($r['title']) . '</td><td>' . e($r['status']) . '</td><td>' . ($r['published'] ? 'oui' : 'non')
            . '</td><td><a href="/admin/projects?id=' . (int)$r['id'] . '">modifier</a></td></tr>';
    }
    echo '</table>';
    ui_foot();
}

/* ───────── documents ───────── */
function record_media(array $up, string $orig, array $u): void
{
    q('INSERT INTO media (path, orig_name, mime, bytes, uploaded_at, uploaded_by) VALUES (?,?,?,?,?,?)', [$up['path'], mb_substr($orig, 0, 200), $up['mime'], $up['bytes'], now(), $u['id']]);
    audit('upload', $up['path'] . ' (' . $up['mime'] . ')', $u);
}
function admin_docs(array $u, bool $post): void
{
    $pageId = get_id('page');
    if ($post) {
        $act = post_str('act', 12); $did = post_int('id');
        $back = '/admin/docs?page=' . post_int('page_id');
        if ($act === 'delete') { q('DELETE FROM documents WHERE id=?', [$did]); audit('doc_delete', "#$did", $u); flash('Document retiré de la liste.'); redirect($back); }
        $pg = q('SELECT page_key, lang FROM pages WHERE id=?', [post_int('page_id')])->fetch();
        if (!$pg) { redirect('/admin/docs'); }
        $kind = in_array($_POST['kind'] ?? '', ['pdf', 'download', 'link'], true) ? $_POST['kind'] : 'pdf';
        $file = post_str('file', 300);
        try {
            if (!empty($_FILES['upload']['name'])) {
                $up = save_upload($_FILES['upload'], ['pdf']);
                record_media($up, (string)$_FILES['upload']['name'], $u);
                $file = '/' . $up['path'];
            } elseif ($kind === 'link') {
                if (!preg_match('#^(https://[A-Za-z0-9.\-]+(/[^\s"<>\']*)?|[A-Za-z0-9_\-./]+\.html(\?[A-Za-z0-9_=&.\-]+)?)$#', $file)) { throw new RuntimeException('Lien invalide (https:// ou page du site).'); }
            } else {
                $sp = site_file_path($file);
                if ($sp === null) { throw new RuntimeException('Fichier introuvable. Envoie un PDF ou indique un chemin existant (assets/docs/… ou assets/uploads/…).'); }
                $file = (str_starts_with($file, '../') ? '../' : '/') . $sp;
            }
            $name = post_str('name', 300);
            if ($name === '') { throw new RuntimeException('Le nom est obligatoire.'); }
            $vals = [$pg['page_key'], $pg['lang'], post_int('list_idx'), post_int('pos'), post_str('icon', 16) ?: '📄', $name, post_str('size', 30), $kind, $file, post_str('title', 300), post_str('label', 40) ?: 'OUVRIR', isset($_POST['new_tab']) ? 1 : 0];
            if ($did) {
                q('UPDATE documents SET page_key=?,lang=?,list_idx=?,pos=?,icon=?,name=?,size=?,kind=?,file=?,title=?,label=?,new_tab=? WHERE id=?', [...$vals, $did]);
                audit('doc_edit', "#$did $name", $u);
            } else {
                q('INSERT INTO documents (page_key,lang,list_idx,pos,icon,name,size,kind,file,title,label,new_tab) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', $vals);
                audit('doc_create', $name, $u);
            }
            flash('Document enregistré.');
        } catch (RuntimeException $ex) { flash($ex->getMessage(), 'err'); }
        redirect($back);
    }
    if (!$pageId) {
        ui_head('Documents', $u);
        echo '<p>Choisis une page : les documents s\'affichent là où elle contient un jeton <code>&lt;!--@docs:N--&gt;</code>.</p><table><tr><th>Page</th><th>Langue</th><th>Documents</th><th></th></tr>';
        foreach (q('SELECT p.id, p.lang, p.url_slug, (SELECT COUNT(*) FROM documents d WHERE d.page_key=p.page_key AND d.lang=p.lang) n FROM pages p WHERE p.body LIKE "%<!--@docs:%" ORDER BY p.page_key, p.lang')->fetchAll() as $r) {
            echo '<tr><td>' . e($r['url_slug']) . '</td><td>' . e(strtoupper($r['lang'])) . '</td><td>' . (int)$r['n'] . '</td><td><a href="/admin/docs?page=' . (int)$r['id'] . '">gérer</a></td></tr>';
        }
        echo '</table>'; ui_foot(); return;
    }
    $pg = q('SELECT * FROM pages WHERE id=?', [$pageId])->fetch();
    if (!$pg) { redirect('/admin/docs'); }
    $edit = get_id('doc') ? q('SELECT * FROM documents WHERE id=? AND page_key=? AND lang=?', [get_id('doc'), $pg['page_key'], $pg['lang']])->fetch() : false;
    ui_head('Documents : ' . $pg['lang'] . '/' . $pg['url_slug'], $u);
    echo '<p><a href="/admin/docs">← pages</a></p><table><tr><th>Liste</th><th>Ordre</th><th>Nom</th><th>Type</th><th>Fichier</th><th></th></tr>';
    foreach (q('SELECT * FROM documents WHERE page_key=? AND lang=? ORDER BY list_idx, pos, id', [$pg['page_key'], $pg['lang']])->fetchAll() as $r) {
        echo '<tr><td>' . (int)$r['list_idx'] . '</td><td>' . (int)$r['pos'] . '</td><td>' . e($r['name']) . '</td><td>' . e($r['kind']) . '</td><td>' . e($r['file']) . '</td><td><a href="/admin/docs?page=' . $pageId . '&doc=' . (int)$r['id'] . '">modifier</a></td></tr>';
    }
    $d = $edit ?: ['id' => 0, 'list_idx' => 0, 'pos' => 99, 'icon' => '📄', 'name' => '', 'size' => '', 'kind' => 'pdf', 'file' => '', 'title' => '', 'label' => 'OUVRIR', 'new_tab' => 0];
    echo '</table><h2>' . ($edit ? 'Modifier' : 'Ajouter') . ' un document</h2><form method="post" enctype="multipart/form-data" class="card inline-grid">' . csrf_field()
        . '<input type="hidden" name="id" value="' . (int)$d['id'] . '"><input type="hidden" name="page_id" value="' . $pageId . '">'
        . '<label>Liste n°<input type="number" name="list_idx" value="' . (int)$d['list_idx'] . '" min="0"></label>'
        . '<label>Ordre<input type="number" name="pos" value="' . (int)$d['pos'] . '"></label>'
        . '<label>Icône<input name="icon" maxlength="16" value="' . e($d['icon']) . '"></label>'
        . '<label class="wide">Nom affiché<input name="name" maxlength="300" required value="' . e($d['name']) . '"></label>'
        . '<label>Taille affichée<input name="size" maxlength="30" value="' . e($d['size']) . '"></label>'
        . '<label>Type<select name="kind">' . opt('pdf', 'PDF (visionneuse)', $d['kind'] === 'pdf') . opt('download', 'Téléchargement', $d['kind'] === 'download') . opt('link', 'Lien', $d['kind'] === 'link') . '</select></label>'
        . '<label class="wide">Chemin du fichier ou lien<input name="file" maxlength="300" value="' . e($d['file']) . '"></label>'
        . '<label class="wide">… ou envoyer un PDF (25 Mo max, sans script)<input type="file" name="upload" accept="application/pdf"></label>'
        . '<label class="wide">Titre de la visionneuse<input name="title" maxlength="300" value="' . e($d['title']) . '"></label>'
        . '<label>Texte du bouton<input name="label" maxlength="40" value="' . e($d['label']) . '"></label>'
        . '<label class="chk"><input type="checkbox" name="new_tab" value="1"' . ($d['new_tab'] ? ' checked' : '') . '> Nouvel onglet (liens)</label>'
        . '<button class="btn" type="submit" name="act" value="save">Enregistrer</button></form>';
    if ($edit) {
        echo '<form method="post" class="danger">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$d['id'] . '"><input type="hidden" name="page_id" value="' . $pageId . '"><button class="btn red" name="act" value="delete" data-confirm="Retirer ce document de la liste ?">Retirer de la liste</button></form>';
    }
    ui_foot();
}

/* ───────── médias ───────── */
function admin_media(array $u, bool $post): void
{
    if ($post) {
        $act = post_str('act', 10);
        if ($act === 'delete') {
            $m = q('SELECT * FROM media WHERE id=?', [post_int('id')])->fetch();
            if ($m && preg_match('#^assets/uploads/\d{4}/[a-f0-9]{24}\.(pdf|png|jpg|webp)$#', $m['path'])) {
                @unlink(APP_ROOT . '/' . $m['path']);
                q('DELETE FROM media WHERE id=?', [$m['id']]);
                audit('media_delete', $m['path'], $u); flash('Fichier supprimé.');
            }
            redirect('/admin/media');
        }
        try {
            $up = save_upload($_FILES['upload'] ?? [], ['pdf', 'image']);
            record_media($up, (string)$_FILES['upload']['name'], $u);
            flash('Envoyé : /' . $up['path']);
        } catch (RuntimeException $ex) { flash($ex->getMessage(), 'err'); }
        redirect('/admin/media');
    }
    ui_head('Médias', $u);
    echo '<form method="post" enctype="multipart/form-data" class="card narrow">' . csrf_field()
        . '<label>Envoyer un PDF, PNG, JPEG ou WebP<input type="file" name="upload" required accept="application/pdf,image/png,image/jpeg,image/webp"></label>'
        . '<p class="hint">Le contenu est vérifié (type réel, scripts dans les PDF), les images sont ré-encodées, le nom est remplacé par un nom aléatoire.</p><button class="btn" type="submit">Envoyer</button></form>'
        . '<table><tr><th>Chemin à utiliser</th><th>Nom d\'origine</th><th>Taille</th><th>Date</th><th></th></tr>';
    foreach (q('SELECT * FROM media ORDER BY id DESC LIMIT 200')->fetchAll() as $r) {
        echo '<tr><td><code>/' . e($r['path']) . '</code></td><td>' . e($r['orig_name']) . '</td><td>' . e((string)round($r['bytes'] / 1024)) . ' Ko</td><td>' . e($r['uploaded_at'])
            . '</td><td><form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$r['id'] . '"><button class="link" name="act" value="delete" data-confirm="Supprimer ce fichier ?">supprimer</button></form></td></tr>';
    }
    echo '</table>'; ui_foot();
}

/* ───────── menu ───────── */
function admin_nav(array $u, bool $post): void
{
    if ($post) {
        $act = post_str('act', 10);
        if ($act === 'add') {
            $key = post_str('page_key', 60);
            if (q('SELECT 1 FROM pages WHERE page_key=? AND lang=?', [$key, lang_ok(post_str('lang', 2))])->fetch() && post_str('label', 40) !== '') {
                q('INSERT INTO nav_items (lang,pos,label,page_key) VALUES (?,?,?,?)', [lang_ok(post_str('lang', 2)), post_int('pos', 99), post_str('label', 40), $key]);
                audit('nav_add', post_str('label', 40), $u); flash('Entrée ajoutée.');
            } else { flash('Page inconnue ou libellé vide.', 'err'); }
        } elseif ($act === 'delete') { q('DELETE FROM nav_items WHERE id=?', [post_int('id')]); audit('nav_delete', '#' . post_int('id'), $u); flash('Entrée retirée.'); }
        elseif ($act === 'save') {
            if (post_str('label', 40) !== '') { q('UPDATE nav_items SET label=?, pos=? WHERE id=?', [post_str('label', 40), post_int('pos'), post_int('id')]); audit('nav_edit', '#' . post_int('id'), $u); flash('Entrée enregistrée.'); }
        }
        redirect('/admin/nav');
    }
    ui_head('Menu de navigation', $u);
    foreach (LANGS as $l) {
        echo '<h2>' . strtoupper($l) . '</h2><table><tr><th>Ordre</th><th>Libellé</th><th>Page</th><th></th></tr>';
        foreach (q('SELECT * FROM nav_items WHERE lang=? ORDER BY pos, id', [$l])->fetchAll() as $r) {
            echo '<tr><form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$r['id'] . '"><td><input type="number" name="pos" value="' . (int)$r['pos'] . '" class="sm"></td>'
                . '<td><input name="label" maxlength="40" value="' . e($r['label']) . '"></td><td>' . e($r['page_key']) . '</td><td><button class="link" name="act" value="save">enregistrer</button> '
                . '<button class="link" name="act" value="delete" data-confirm="Retirer du menu ?">retirer</button></td></form></tr>';
        }
        echo '</table>';
    }
    echo '<h2>Ajouter une entrée</h2><form method="post" class="card inline-grid">' . csrf_field() . '<input type="hidden" name="act" value="add">'
        . '<label>Langue<select name="lang"><option value="fr">FR</option><option value="en">EN</option></select></label><label>Clé de page<input name="page_key" required placeholder="veille"></label>'
        . '<label>Libellé<input name="label" required maxlength="40"></label><label>Ordre<input type="number" name="pos" value="99"></label><button class="btn" type="submit">Ajouter</button></form>';
    ui_foot();
}

/* ───────── profil : mot de passe et double authentification ───────── */
function admin_profile(array $u, bool $post): void
{
    $me = q('SELECT * FROM admins WHERE id=?', [$u['id']])->fetch();
    if ($post) {
        $act = post_str('act', 12);
        if ($act === 'password') {
            $new = (string)($_POST['new'] ?? '');
            if (!password_verify((string)($_POST['current'] ?? ''), $me['password_hash'])) { flash('Mot de passe actuel incorrect.', 'err'); }
            elseif (($pe = password_error($new, $me['username'])) !== null) { flash($pe, 'err'); }
            elseif ($new !== (string)($_POST['new2'] ?? '')) { flash('Les deux nouveaux mots de passe sont différents.', 'err'); }
            elseif (password_verify($new, $me['password_hash'])) { flash('Choisis un mot de passe différent de l\'ancien.', 'err'); }
            else {
                q('UPDATE admins SET password_hash=?, must_change_password=0 WHERE id=?', [hash_password($new), $u['id']]);
                session_regenerate_id(true); audit('password_change', '', $u); flash('Mot de passe changé.');
            }
        } elseif ($act === 'totp_start') {
            $_SESSION['totp_new'] = b32_encode(random_bytes(20)); flash('Ajoute la clé dans ton application, puis valide avec un code.');
        } elseif ($act === 'totp_confirm') {
            $s = $_SESSION['totp_new'] ?? '';
            if ($s && totp_verify($s, post_str('code', 12))) {
                q('UPDATE admins SET totp_secret=? WHERE id=?', [secret_box($s), $u['id']]); unset($_SESSION['totp_new']);
                audit('2fa_enable', '', $u); flash('Double authentification activée.');
            } else { flash('Code incorrect.', 'err'); }
        } elseif ($act === 'totp_off') {
            $secret = $me['totp_secret'] ? secret_open($me['totp_secret']) : null;
            if (password_verify((string)($_POST['current'] ?? ''), $me['password_hash']) && $secret && totp_verify($secret, post_str('code', 12))) {
                q('UPDATE admins SET totp_secret=NULL WHERE id=?', [$u['id']]); audit('2fa_disable', '', $u); flash('Double authentification désactivée.');
            } else { flash('Mot de passe ou code incorrect.', 'err'); }
        }
        redirect('/admin/profile');
    }
    ui_head('Mon profil', $u);
    if ($me['must_change_password']) { echo '<p class="msg err">Ton mot de passe est provisoire : change-le avant de continuer.</p>'; }
    echo '<h2>Mot de passe</h2><form method="post" class="card narrow" autocomplete="off">' . csrf_field() . '<input type="hidden" name="act" value="password">'
        . '<label>Mot de passe actuel<input type="password" name="current" required autocomplete="current-password"></label>'
        . '<label>Nouveau (12 caractères minimum)<input type="password" name="new" required autocomplete="new-password"></label>'
        . '<label>Confirmer<input type="password" name="new2" required autocomplete="new-password"></label><button class="btn" type="submit">Changer</button></form>'
        . '<h2>Double authentification (TOTP)</h2>';
    if ($me['totp_secret']) {
        echo '<p class="msg ok">Activée.</p><form method="post" class="card narrow">' . csrf_field() . '<input type="hidden" name="act" value="totp_off">'
            . '<label>Mot de passe<input type="password" name="current" required></label><label>Code actuel<input name="code" inputmode="numeric" maxlength="7" required></label>'
            . '<button class="btn red" type="submit">Désactiver</button></form>';
    } elseif (!empty($_SESSION['totp_new'])) {
        $s = $_SESSION['totp_new'];
        echo '<form method="post" class="card narrow">' . csrf_field() . '<input type="hidden" name="act" value="totp_confirm"><p>Dans ton application d\'authentification (FreeOTP, Aegis, Google Authenticator…), ajoute un compte « saisie manuelle », type basé sur le temps :</p>'
            . '<p class="secret">' . e(chunk_split($s, 4, ' ')) . '</p><p class="hint">Adresse otpauth : <code>otpauth://totp/Portfolio:' . e($me['username']) . '?secret=' . e($s) . '&amp;issuer=Portfolio</code></p>'
            . '<label>Code à 6 chiffres<input name="code" inputmode="numeric" maxlength="7" required></label><button class="btn" type="submit">Activer</button></form>';
    } else {
        echo '<p>Non activée. Recommandé.</p><form method="post">' . csrf_field() . '<button class="btn" name="act" value="totp_start" type="submit">Configurer</button></form>';
    }
    ui_foot();
}

/* ───────── comptes ───────── */
function random_password(): string
{
    $a = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $s = '';
    for ($i = 0; $i < 18; $i++) { $s .= $a[random_int(0, strlen($a) - 1)]; }
    return $s . random_int(10, 99) . '!';
}
function admin_users(array $u, bool $post): void
{
    if ($post) {
        $act = post_str('act', 12); $tid = post_int('id');
        $t = $tid ? q('SELECT * FROM admins WHERE id=?', [$tid])->fetch() : false;
        $supers = (int)q("SELECT COUNT(*) FROM admins WHERE role='super_admin' AND active=1")->fetchColumn();
        if ($act === 'create') {
            $name = post_str('username', 40); $role = ($_POST['role'] ?? '') === 'super_admin' ? 'super_admin' : 'editor';
            if (!valid_username($name) || q('SELECT 1 FROM admins WHERE username=?', [$name])->fetch()) { flash('Identifiant invalide ou déjà pris.', 'err'); }
            else {
                $pw = random_password();
                q('INSERT INTO admins (username, password_hash, role, active, must_change_password, created_at) VALUES (?,?,?,?,?,?)', [$name, hash_password($pw), $role, 1, 1, now()]);
                audit('user_create', "$name ($role)", $u); flash("Compte $name créé. Mot de passe provisoire (affiché une seule fois) : $pw");
            }
        } elseif ($t) {
            $last = $t['role'] === 'super_admin' && (int)$t['active'] === 1 && $supers <= 1;
            if ($act === 'reset') {
                $pw = random_password();
                q('UPDATE admins SET password_hash=?, must_change_password=1 WHERE id=?', [hash_password($pw), $tid]);
                audit('user_reset', $t['username'], $u); flash('Nouveau mot de passe provisoire pour ' . $t['username'] . ' (affiché une seule fois) : ' . $pw);
            } elseif ($act === 'toggle') {
                if ($last || $tid === (int)$u['id']) { flash('Impossible de désactiver ton propre compte ou le dernier super administrateur.', 'err'); }
                else { q('UPDATE admins SET active=1-active WHERE id=?', [$tid]); audit('user_toggle', $t['username'], $u); flash('État modifié.'); }
            } elseif ($act === 'role') {
                $role = $t['role'] === 'super_admin' ? 'editor' : 'super_admin';
                if ($last) { flash('Il doit rester au moins un super administrateur.', 'err'); }
                else { q('UPDATE admins SET role=? WHERE id=?', [$role, $tid]); audit('user_role', $t['username'] . ' → ' . $role, $u); flash('Rôle modifié.'); }
            } elseif ($act === 'no2fa') {
                q('UPDATE admins SET totp_secret=NULL WHERE id=?', [$tid]); audit('user_2fa_reset', $t['username'], $u); flash('Double authentification retirée.');
            } elseif ($act === 'delete') {
                if ($last || $tid === (int)$u['id']) { flash('Impossible de supprimer ton propre compte ou le dernier super administrateur.', 'err'); }
                else { q('DELETE FROM admins WHERE id=?', [$tid]); audit('user_delete', $t['username'], $u); flash('Compte supprimé.'); }
            }
        }
        redirect('/admin/users');
    }
    ui_head('Comptes', $u);
    echo '<table><tr><th>Identifiant</th><th>Rôle</th><th>Actif</th><th>2FA</th><th>Dernière connexion</th><th></th></tr>';
    foreach (q('SELECT * FROM admins ORDER BY id')->fetchAll() as $r) {
        $b = fn(string $a, string $l, string $c = '') => '<button class="link" name="act" value="' . $a . '"' . ($c ? ' data-confirm="' . e($c) . '"' : '') . '>' . $l . '</button> ';
        echo '<tr><td>' . e($r['username']) . '</td><td>' . e($r['role']) . '</td><td>' . ($r['active'] ? 'oui' : 'non') . '</td><td>' . ($r['totp_secret'] ? 'oui' : 'non') . '</td><td>' . e((string)$r['last_login_at']) . '</td><td>'
            . '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$r['id'] . '">'
            . $b('reset', 'nouveau mot de passe', 'Générer un nouveau mot de passe provisoire ?') . $b('toggle', $r['active'] ? 'désactiver' : 'activer') . $b('role', 'changer le rôle', 'Changer le rôle ?')
            . ($r['totp_secret'] ? $b('no2fa', 'retirer 2FA', 'Retirer la double authentification ?') : '') . $b('delete', 'supprimer', 'Supprimer ce compte ?') . '</form></td></tr>';
    }
    echo '</table><h2>Nouveau compte</h2><form method="post" class="card inline-grid" autocomplete="off">' . csrf_field() . '<input type="hidden" name="act" value="create">'
        . '<label>Identifiant<input name="username" required maxlength="40"></label><label>Rôle<select name="role"><option value="editor">éditeur (contenu)</option><option value="super_admin">super administrateur</option></select></label>'
        . '<button class="btn" type="submit">Créer</button></form><p class="hint">Un mot de passe provisoire aléatoire est généré : la personne doit le changer à sa première connexion.</p>';
    ui_foot();
}

/* ───────── réglages ───────── */
function admin_settings(array $u, bool $post): void
{
    $fields = [['splash_title', '', 'Titre de la page d\'accueil (choix de langue)'], ['splash_body', '', 'Texte de la page d\'accueil'], ['footer_brand', '', 'Marque du pied de page'],
               ['footer_copy', '', 'Copyright'], ['footer_live', 'fr', 'État affiché (FR)'], ['footer_live', 'en', 'État affiché (EN)']];
    if ($post) {
        foreach ($fields as [$k, $l, $_]) {
            $v = mb_substr(trim((string)($_POST[$k . '_' . $l] ?? '')), 0, 600);
            if ($k === 'splash_body') { $v = sanitize_html($v); }
            set_setting($k, $l, $k === 'splash_body' ? $v : strip_tags($v));
        }
        audit('settings', '', $u); flash('Réglages enregistrés.'); redirect('/admin/settings');
    }
    ui_head('Réglages', $u);
    echo '<form method="post" class="card">' . csrf_field();
    foreach ($fields as [$k, $l, $label]) {
        echo '<label>' . e($label) . '<input name="' . e($k . '_' . $l) . '" maxlength="600" value="' . e(setting($k, $l)) . '"></label>';
    }
    echo '<button class="btn" type="submit">Enregistrer</button></form>'; ui_foot();
}

/* ───────── veille : méthode ───────── */
function admin_veille(array $u, bool $post): void
{
    $file = APP_ROOT . '/assets/data/methode-veille.json';
    if ($post) {
        $raw = (string)($_POST['json'] ?? '');
        $d = strlen($raw) < 500000 ? json_decode($raw, true) : null;
        if (!is_array($d)) { flash('JSON invalide ou trop gros : rien n\'a été enregistré.', 'err'); redirect('/admin/veille'); }
        $out = json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $tmp = $file . '.tmp' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $out, LOCK_EX) === false || !@rename($tmp, $file)) { @unlink($tmp); flash('Écriture impossible (droits du dossier).', 'err'); redirect('/admin/veille'); }
        audit('veille_edit', 'methode-veille.json', $u); flash('Méthode de veille enregistrée.'); redirect('/admin/veille');
    }
    ui_head('Veille : méthode', $u);
    echo '<p class="hint">Les fiches, synthèses et flux de veille sont synchronisés automatiquement depuis GitHub (tâche planifiée). Seule la méthode se modifie ici.</p>'
        . '<form method="post" class="card">' . csrf_field() . '<textarea name="json" rows="30" spellcheck="false" class="code">' . e((string)@file_get_contents($file)) . '</textarea><button class="btn" type="submit">Enregistrer</button></form>';
    ui_foot();
}

/* ───────── journal et sauvegarde ───────── */
function admin_audit(array $u, bool $post): void
{
    ui_head('Journal d\'activité', $u);
    echo '<table><tr><th>Date</th><th>Compte</th><th>Action</th><th>Détail</th><th>IP</th></tr>';
    foreach (q('SELECT * FROM audit_log ORDER BY id DESC LIMIT 300')->fetchAll() as $r) {
        echo '<tr><td>' . e($r['at']) . '</td><td>' . e($r['username']) . '</td><td>' . e($r['action']) . '</td><td>' . e($r['detail']) . '</td><td>' . e($r['ip']) . '</td></tr>';
    }
    echo '</table>'; ui_foot();
}
function admin_backup(array $u, bool $post): void
{
    if ($post) {
        $out = ['exported_at' => now()];
        foreach (['pages', 'projects', 'documents', 'nav_items', 'settings', 'media'] as $t) { $out[$t] = q("SELECT * FROM $t")->fetchAll(); }
        audit('backup', '', $u);
        header('Content-Type: application/json; charset=UTF-8');
        header('Content-Disposition: attachment; filename="portfolio-' . date('Ymd-His') . '.json"');
        header('Cache-Control: no-store');
        echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    ui_head('Sauvegarde', $u);
    echo '<p>Exporte le contenu du site (pages, projets, documents, menu, réglages) en un fichier JSON. Les comptes et mots de passe ne sont jamais exportés.</p>'
        . '<form method="post">' . csrf_field() . '<button class="btn" type="submit">Télécharger la sauvegarde</button></form>'; ui_foot();
}
