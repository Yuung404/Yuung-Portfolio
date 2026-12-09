<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/content.php';
require __DIR__ . '/../app/upload.php';
require __DIR__ . '/../app/admin_ui.php';

security_headers(true);
header('Content-Type: text/html; charset=UTF-8');

try {
    $route = preg_match('/^[a-z0-9-]{0,30}$/', (string)($_GET['p'] ?? '')) ? (string)($_GET['p'] ?? '') : 'x';
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($route === '') { $route = 'dashboard'; }

    // Pages ouvertes sans connexion
    if ($route === 'login') { admin_login($post); exit; }
    if ($route === '2fa') { admin_2fa($post); exit; }
    if ($route === 'setup') { admin_setup($post); exit; }
    if ($route === 'logout') { if ($post) { csrf_check(); logout(); } redirect('/admin/login'); }

    $u = require_admin();
    // Compte au mot de passe provisoire : on ne peut rien faire d'autre que le changer
    if ($u['must_change_password'] && $route !== 'profile') { redirect('/admin/profile'); }
    if ($post) { csrf_check(); }

    $handlers = [
        'dashboard' => 'admin_dashboard', 'pages' => 'admin_pages', 'projects' => 'admin_projects', 'docs' => 'admin_docs',
        'media' => 'admin_media', 'nav' => 'admin_nav', 'profile' => 'admin_profile',
        'users' => 'admin_users', 'settings' => 'admin_settings', 'veille' => 'admin_veille', 'audit' => 'admin_audit', 'backup' => 'admin_backup',
    ];
    $superOnly = ['users', 'settings', 'veille', 'audit', 'backup'];
    if (!isset($handlers[$route])) { http_response_code(404); ui_head('Introuvable', $u); echo '<p>Page introuvable.</p>'; ui_foot(); exit; }
    if (in_array($route, $superOnly, true) && $u['role'] !== 'super_admin') { http_response_code(403); ui_head('Accès refusé', $u); echo '<p class="msg err">Cette section est réservée au super administrateur.</p>'; ui_foot(); exit; }
    $handlers[$route]($u, $post);
} catch (PDOException $e) {
    error_log('admin DB: ' . $e->getMessage());
    http_response_code(500);
    echo 'Erreur de base de données. Le détail est dans le journal du serveur.';
} catch (Throwable $e) {
    error_log('admin: ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    echo 'Une erreur est survenue. Le détail est dans le journal du serveur.';
}
