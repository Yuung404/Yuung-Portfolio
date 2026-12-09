<?php
declare(strict_types=1);
/**
 * Synchronise les données de veille (publiées par GitHub Actions) vers assets/data/.
 * À lancer par tâche planifiée (cron) uniquement : php cron/sync_veille.php
 * Aucune exécution via le web (le dossier cron/ est interdit par .htaccess et ce script refuse tout appel non CLI).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

const BASE = 'https://raw.githubusercontent.com/Yuung404/Yuung-Portfolio/main/assets/data/';
$dir = dirname(__DIR__) . '/assets/data/';
$files = ['veille.json' => 'json', 'veille-syntheses.json' => 'json', 'veille-ia-cyber.xml' => 'xml', 'veille-sources.opml' => 'xml', 'archives/index.json' => 'json'];

function fetch(string $url): ?string
{
    $ctx = stream_context_create(['http' => ['timeout' => 20, 'user_agent' => 'portfolio-sync/1.0', 'follow_location' => 0], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $r = @file_get_contents($url, false, $ctx);
    return ($r === false || strlen($r) > 8000000) ? null : $r;
}
function valid(string $body, string $type): bool
{
    if ($type === 'json') { return is_array(json_decode($body, true)); }
    $prev = libxml_use_internal_errors(true);
    $ok = simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NONET) !== false;
    libxml_clear_errors(); libxml_use_internal_errors($prev);
    return $ok;
}
function store(string $dir, string $rel, string $body): bool
{
    $dest = $dir . $rel;
    if (!is_dir(dirname($dest))) { @mkdir(dirname($dest), 0755, true); }
    if (is_file($dest) && hash_equals(hash('sha256', (string)file_get_contents($dest)), hash('sha256', $body))) { return false; }
    $tmp = $dest . '.tmp' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $body, LOCK_EX) === false || !rename($tmp, $dest)) { @unlink($tmp); return false; }
    return true;
}

$changed = 0; $failed = 0;
foreach ($files as $rel => $type) {
    $body = fetch(BASE . $rel);
    if ($body === null || !valid($body, $type)) { fwrite(STDERR, "échec ou contenu invalide : $rel\n"); $failed++; continue; }
    if (store($dir, $rel, $body)) { $changed++; }
    if ($rel === 'archives/index.json') {
        $idx = json_decode($body, true);
        $months = [];
        foreach (($idx['mois'] ?? []) as $m) { if (is_array($m) && isset($m['mois']) && preg_match('/^\d{4}-\d{2}$/', (string)$m['mois'])) { $months[] = $m['mois'] . '.json'; } }
        foreach ($months as $i => $n) {
            // le mois en cours évolue encore : on le récupère à chaque fois ; les mois passés seulement s'ils manquent
            if ($i > 0 && is_file($dir . 'archives/' . $n)) { continue; }
            $b = fetch(BASE . 'archives/' . $n);
            if ($b !== null && valid($b, 'json') && store($dir, 'archives/' . $n, $b)) { $changed++; }
        }
    }
}
echo date('c') . " sync veille : $changed fichier(s) mis à jour, $failed échec(s)\n";
exit($failed > 0 && $changed === 0 ? 1 : 0);
