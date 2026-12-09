<?php
declare(strict_types=1);
require_once __DIR__ . '/sanitize.php';

const LANGS = ['fr', 'en'];

function setting(string $key, string $lang = '', string $default = ''): string
{
    static $all = null;
    if ($all === null) {
        $all = [];
        foreach (q('SELECT skey, lang, svalue FROM settings')->fetchAll() as $r) { $all[$r['skey'] . '|' . $r['lang']] = $r['svalue']; }
    }
    return $all[$key . '|' . $lang] ?? ($all[$key . '|'] ?? $default);
}
function set_setting(string $key, string $lang, string $value): void
{
    q('INSERT INTO settings (skey, lang, svalue) VALUES (?,?,?) ON DUPLICATE KEY UPDATE svalue=VALUES(svalue)', [$key, $lang, $value]);
}

function page_by_slug(string $lang, string $slug): ?array
{
    $p = q('SELECT * FROM pages WHERE lang=? AND url_slug=? AND published=1', [$lang, $slug])->fetch();
    return $p ?: null;
}
function page_by_key(string $key, string $lang): ?array
{
    $p = q('SELECT * FROM pages WHERE page_key=? AND lang=?', [$key, $lang])->fetch();
    return $p ?: null;
}

/* ---------- fragments générés ---------- */
function render_docs(string $key, string $lang, int $idx): string
{
    $rows = q('SELECT * FROM documents WHERE page_key=? AND lang=? AND list_idx=? ORDER BY pos, id', [$key, $lang, $idx])->fetchAll();
    $h = '<div class="doc-list">' . "\n";
    foreach ($rows as $d) {
        $h .= '<div class="card doc-item"><span class="doc-icon">' . e($d['icon']) . '</span><span class="doc-name">' . e($d['name'])
            . '</span><span class="doc-size">' . e($d['size']) . '</span>';
        if ($d['kind'] === 'pdf') {
            $h .= '<button class="doc-link" data-pdf="' . e($d['file']) . '" data-title="' . e($d['title'] !== '' ? $d['title'] : $d['name']) . '" style="cursor:none;">' . e($d['label']) . '</button>';
        } else {
            $h .= '<a class="doc-link" href="' . e($d['file']) . '"' . ($d['kind'] === 'download' ? ' download' : '')
                . ($d['new_tab'] ? ' target="_blank" rel="noopener noreferrer"' : '') . ' style="cursor:none;">' . e($d['label']) . '</a>';
        }
        $h .= "</div>\n";
    }
    return $h . '</div>';
}
function render_projects(string $lang): string
{
    $h = '';
    foreach (q('SELECT * FROM projects WHERE lang=? AND published=1 ORDER BY pos, id', [$lang])->fetchAll() as $p) {
        $tags = '';
        foreach (array_filter(array_map('trim', explode(',', $p['tags']))) as $t) { $tags .= '<span class="tag">' . e($t) . '</span>'; }
        $cls = trim('card pj-card rv ' . $p['delay']);
        $st = preg_match('/^st-[a-z]+$/', $p['status_class']) ? $p['status_class'] : 'st-progress';
        $h .= '<div class="' . e($cls) . '"><div class="pj-accent"></div><div class="pj-num">' . e($p['num']) . '</div>'
            . '<img class="pj-img" src="' . e($p['img']) . '" alt="' . e($p['alt']) . '"><div class="pj-body">'
            . '<span class="pj-cat">' . e($p['cat']) . '</span><span class="pj-status ' . $st . '">' . e($p['status']) . '</span>'
            . '<h3 class="pj-title">' . e($p['title']) . '</h3><p class="pj-desc">' . e($p['descr']) . '</p>'
            . '<div class="pj-footer"><div class="pj-tags">' . $tags . '</div><a href="' . e($p['href']) . '" class="btn btn-p btn-sm">' . e($p['btn']) . '</a></div></div></div>' . "\n";
    }
    return $h;
}
function render_body(array $page): string
{
    $b = $page['body'];
    $b = preg_replace_callback('/<!--@docs:(\d+)-->/', fn($m) => render_docs($page['page_key'], $page['lang'], (int)$m[1]), $b);
    $b = str_replace('<!--@projects-->', render_projects($page['lang']), $b);
    return $b;
}
function render_nav(string $lang, string $currentKey): string
{
    $h = '<a href="index.html" class="nav-logo"><em>_</em>PORTFOLIO</a><div class="nav-links" id="nav-links">';
    foreach (q('SELECT n.label, p.url_slug, n.page_key FROM nav_items n JOIN pages p ON p.page_key=n.page_key AND p.lang=n.lang WHERE n.lang=? AND p.published=1 ORDER BY n.pos, n.id', [$lang])->fetchAll() as $n) {
        $active = ($n['page_key'] === $currentKey || ($n['page_key'] === 'projets' && str_starts_with($currentKey, 'projet-'))) ? ' class="active"' : '';
        $h .= '<a href="' . e($n['url_slug']) . '.html"' . $active . '>' . e($n['label']) . '</a>';
    }
    $other = $lang === 'fr' ? 'en' : 'fr';
    $alt = page_by_key($currentKey, $other);
    $target = $alt && $alt['published'] ? $alt['url_slug'] : 'index';
    $h .= '<a href="../' . $other . '/' . e($target) . '.html" class="nav-lang">' . ($lang === 'fr' ? '🇬🇧 EN' : '🇫🇷 FR') . '</a></div>';
    $h .= '<button class="nav-mobile-btn" type="button">≡ MENU</button>';
    return $h;
}
function asset_v(string $rel): string
{
    $f = APP_ROOT . '/' . $rel;
    return '/' . $rel . (is_file($f) ? '?v=' . filemtime($f) : '');
}
function render_page(array $p): void
{
    security_headers(false);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: public, max-age=0, must-revalidate');
    $lang = $p['lang'];
    $css = json_decode((string)$p['head_css'], true) ?: [];
    $scripts = json_decode((string)$p['scripts'], true) ?: [];
    $desc = $p['description'] ?: ($lang === 'fr' ? 'Portfolio BTS SIO SLAM — projets, compétences, veille et parcours.' : 'BTS SIO SLAM portfolio — projects, skills, tech watch and career.');
    $alt = page_by_key($p['page_key'], $lang === 'fr' ? 'en' : 'fr');
    include APP_ROOT . '/app/views/layout.php';
}
function not_found(): never
{
    http_response_code(404);
    security_headers(false);
    header('Content-Type: text/html; charset=UTF-8');
    include APP_ROOT . '/app/views/404.php';
    exit;
}

/* ---------- sitemap ---------- */
function sitemap(): void
{
    header('Content-Type: application/xml; charset=UTF-8');
    $base = rtrim((string)cfg('site_url', ''), '/');
    echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    echo '<url><loc>' . e($base) . '/</loc></url>';
    foreach (q('SELECT lang, url_slug, updated_at FROM pages WHERE published=1 ORDER BY lang, url_slug')->fetchAll() as $r) {
        echo '<url><loc>' . e($base . '/' . $r['lang'] . '/' . $r['url_slug'] . '.html') . '</loc><lastmod>' . e(substr($r['updated_at'], 0, 10)) . '</lastmod></url>';
    }
    echo '</urlset>';
}

/* ---------- import des données initiales ---------- */
function import_seed(string $file): array
{
    $d = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    $pdo = db(); $n = ['pages' => 0, 'projects' => 0, 'documents' => 0];
    $pdo->beginTransaction();
    try {
        foreach (['page_revisions','documents','projects','nav_items','pages'] as $t) { $pdo->exec("DELETE FROM $t"); }
        $ins = $pdo->prepare('INSERT INTO pages (page_key, lang, url_slug, title, hud_tl, hud_tr, hud_bl, hud_br, head_css, scripts, page_class, body, published, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($d['pages'] as $p) {
            $ins->execute([$p['key'], $p['lang'], $p['url_slug'], $p['title'], $p['hud']['tl'], $p['hud']['tr'], $p['hud']['bl'], $p['hud']['br'],
                json_encode($p['head_css']), json_encode($p['scripts']), $p['page_class'], $p['body'], 1, now()]);
            $n['pages']++;
        }
        $ins = $pdo->prepare('INSERT INTO projects (lang,pos,num,img,alt,cat,status,status_class,title,descr,tags,href,btn,delay,published) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,1)');
        foreach ($d['projects'] as $p) {
            $ins->execute([$p['lang'], $p['pos'], $p['num'], $p['img'], $p['alt'], $p['cat'], $p['status'], $p['status_class'], $p['title'], $p['desc'], implode(', ', $p['tags']), $p['href'], $p['btn'], $p['delay']]);
            $n['projects']++;
        }
        $ins = $pdo->prepare('INSERT INTO documents (page_key,lang,list_idx,pos,icon,name,size,kind,file,title,label,new_tab) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($d['documents'] as $x) {
            $ins->execute([$x['page'], $x['lang'], $x['list'], $x['pos'], $x['icon'], $x['name'], $x['size'], $x['kind'], $x['file'], $x['title'], $x['label'], $x['new_tab']]);
            $n['documents']++;
        }
        $navs = [
            'fr' => [['ACCUEIL','index'],['COMPÉTENCES','competences'],['PROJETS','projets'],['VEILLE','veille'],['CERTIFICATIONS','certifications'],['CARRIÈRE','experience'],['CONTACT','contact']],
            'en' => [['HOME','index'],['SKILLS','competences'],['PROJECTS','projets'],['TECH WATCH','veille'],['CERTIFICATIONS','certifications'],['CAREER','experience'],['CONTACT','contact']],
        ];
        $ins = $pdo->prepare('INSERT INTO nav_items (lang,pos,label,page_key) VALUES (?,?,?,?)');
        foreach ($navs as $lang => $items) { foreach ($items as $i => $it) { $ins->execute([$lang, $i, $it[0], $it[1]]); } }
        set_setting('splash_title', '', $d['splash']['title']);
        set_setting('splash_body', '', $d['splash']['body']);
        set_setting('footer_brand', '', 'YK_PORTFOLIO');
        set_setting('footer_copy', '', '© 2026 BTS SIO');
        set_setting('footer_live', 'fr', 'DISPONIBLE');
        set_setting('footer_live', 'en', 'AVAILABLE');
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    return $n;
}
