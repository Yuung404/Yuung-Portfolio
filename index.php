<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/content.php';

if (!is_file(dirname(APP_ROOT) . '/config.php') && !getenv('PORTFOLIO_CONFIG') && !is_file(APP_ROOT . '/app/config.local.php')) {
    http_response_code(503); header('Content-Type: text/plain; charset=UTF-8'); exit('Site en cours d\'installation.');
}
$route = $_GET['r'] ?? 'home';
try {
    if ($route === 'page') {
        $lang = (string)($_GET['lang'] ?? ''); $slug = (string)($_GET['slug'] ?? '');
        if (!in_array($lang, LANGS, true) || !preg_match('/^[a-z0-9-]{1,80}$/', $slug)) { not_found(); }
        $p = page_by_slug($lang, $slug);
        if (!$p) { not_found(); }
        render_page($p);
    } elseif ($route === 'sitemap') {
        security_headers(false);
        sitemap();
    } else {
        security_headers(false);
        header('Content-Type: text/html; charset=UTF-8');
        include APP_ROOT . '/app/views/splash.php';
    }
} catch (PDOException $e) {
    error_log('DB: ' . $e->getMessage());
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Service momentanément indisponible. Merci de réessayer dans quelques minutes.');
}
