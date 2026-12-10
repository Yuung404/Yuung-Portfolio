<?php
// Diagnostic d'installation (ligne de commande uniquement) : n'affiche JAMAIS de secret.
// Utilisé par tools/hostinger-deploy.sh, qui écrit le résultat dans public_html/x.txt (à supprimer ensuite).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
$cfgFile = dirname($root) . '/config.php';
echo 'config.php hors du dossier public : ', is_file($cfgFile) ? 'oui' : 'NON', "\n";
echo 'PHP : ', PHP_VERSION, ' ; pdo_mysql : ', extension_loaded('pdo_mysql') ? 'oui' : 'NON',
     ' ; sodium : ', extension_loaded('sodium') ? 'oui' : 'NON', ' ; gd : ', extension_loaded('gd') ? 'oui' : 'NON',
     ' ; mbstring : ', extension_loaded('mbstring') ? 'oui' : 'NON', "\n";
if (!is_file($cfgFile)) { exit; }
$c = include $cfgFile;
if (!is_array($c)) { echo "config.php ne renvoie pas un tableau\n"; exit; }
foreach (['db_host', 'db_name', 'db_user', 'site_url', 'env'] as $k) { echo $k, ' = ', (string)($c[$k] ?? '(absent)'), "\n"; }
foreach (['db_pass', 'app_key', 'setup_key'] as $k) { echo 'longueur de ', $k, ' = ', strlen((string)($c[$k] ?? '')), "\n"; }
try {
    $pdo = new PDO('mysql:host=' . ($c['db_host'] ?? 'localhost') . ';dbname=' . ($c['db_name'] ?? ''), (string)($c['db_user'] ?? ''), (string)($c['db_pass'] ?? ''));
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "connexion base : OK\n";
    $n = (int)$pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn();
    echo 'tables dans la base : ', $n, "\n";
    if ($n > 0) {
        try { echo 'comptes admin : ', (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn(), "\n"; } catch (Throwable $e) { echo "table admins absente\n"; }
        try { echo 'pages : ', (int)$pdo->query('SELECT COUNT(*) FROM pages')->fetchColumn(), "\n"; } catch (Throwable $e) { echo "table pages absente\n"; }
    }
} catch (Throwable $e) {
    echo 'connexion base : ECHEC - ', $e->getMessage(), "\n";
}
$sf = (getenv('HOME') ?: '') . '/pf.secrets';
echo 'pf.secrets : ', is_file($sf) ? 'présent (' . count(file($sf, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) . ' ligne(s))' : 'absent', "\n";
