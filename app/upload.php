<?php
declare(strict_types=1);

const UPLOAD_MAX_PDF = 25 * 1024 * 1024;
const UPLOAD_MAX_IMG = 6 * 1024 * 1024;

/**
 * Enregistre un fichier envoyé depuis l'admin. Retourne ['path'=>'assets/uploads/2026/xxxx.pdf','mime'=>…,'bytes'=>…] ou lève RuntimeException.
 * Contrôles : erreur d'envoi, taille, type réel lu dans le contenu (jamais l'extension ni le type annoncé),
 * PDF sans script embarqué, images relues et ré-encodées (métadonnées et code caché supprimés), nom aléatoire.
 */
function save_upload(array $f, array $kinds = ['pdf', 'image']): array
{
    if (!isset($f['error']) || is_array($f['error']) || $f['error'] !== UPLOAD_ERR_OK) { throw new RuntimeException('Envoi impossible (code ' . (int)($f['error'] ?? -1) . ').'); }
    if (!is_uploaded_file($f['tmp_name'])) { throw new RuntimeException('Fichier non reçu par HTTP.'); }
    $size = (int)$f['size'];
    if ($size <= 0) { throw new RuntimeException('Fichier vide.'); }
    $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 16);
    $dir = APP_ROOT . '/assets/uploads/' . date('Y');
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) { throw new RuntimeException('Dossier d\'envoi non accessible en écriture.'); }
    $name = bin2hex(random_bytes(12));

    if (in_array('pdf', $kinds, true) && str_starts_with($head, '%PDF-')) {
        if ($size > UPLOAD_MAX_PDF) { throw new RuntimeException('PDF trop gros (25 Mo au plus).'); }
        $raw = (string)file_get_contents($f['tmp_name']);
        if (preg_match('#/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|OpenAction)\b#', $raw)) {
            throw new RuntimeException('PDF refusé : il contient un script, un fichier embarqué ou une action automatique.');
        }
        $dest = "$dir/$name.pdf";
        if (!move_uploaded_file($f['tmp_name'], $dest)) { throw new RuntimeException('Enregistrement impossible.'); }
        chmod($dest, 0644);
        return ['path' => 'assets/uploads/' . date('Y') . "/$name.pdf", 'mime' => 'application/pdf', 'bytes' => $size];
    }
    if (in_array('image', $kinds, true)) {
        if ($size > UPLOAD_MAX_IMG) { throw new RuntimeException('Image trop grosse (6 Mo au plus).'); }
        $info = @getimagesize($f['tmp_name']);
        $map = [IMAGETYPE_PNG => ['png', 'image/png'], IMAGETYPE_JPEG => ['jpg', 'image/jpeg'], IMAGETYPE_WEBP => ['webp', 'image/webp']];
        if (!$info || !isset($map[$info[2]])) { throw new RuntimeException('Format refusé : PDF, PNG, JPEG ou WebP uniquement.'); }
        if ($info[0] > 6000 || $info[1] > 6000) { throw new RuntimeException('Image trop grande (6000 px au plus).'); }
        [$ext, $mime] = $map[$info[2]];
        $src = match ($info[2]) { IMAGETYPE_PNG => @imagecreatefrompng($f['tmp_name']), IMAGETYPE_JPEG => @imagecreatefromjpeg($f['tmp_name']), default => @imagecreatefromwebp($f['tmp_name']) };
        if (!$src) { throw new RuntimeException('Image illisible.'); }
        $dest = "$dir/$name.$ext";
        imagealphablending($src, false); imagesavealpha($src, true);
        $ok = match ($ext) { 'png' => imagepng($src, $dest, 6), 'jpg' => imagejpeg($src, $dest, 88), default => imagewebp($src, $dest, 88) };
        imagedestroy($src);
        if (!$ok) { throw new RuntimeException('Enregistrement impossible.'); }
        chmod($dest, 0644);
        return ['path' => 'assets/uploads/' . date('Y') . "/$name.$ext", 'mime' => $mime, 'bytes' => (int)filesize($dest)];
    }
    throw new RuntimeException('Format refusé : ' . (in_array('image', $kinds, true) ? 'PDF, PNG, JPEG ou WebP' : 'PDF') . ' uniquement.');
}

/** Un chemin « assets/docs/… » ou « assets/uploads/… » qui existe vraiment, sans remontée de dossier. */
function site_file_path(string $p): ?string
{
    $p = ltrim(preg_replace('#^\.\./#', '', trim($p)), '/');
    if (!preg_match('#^assets/(docs|uploads|images)/[A-Za-z0-9_\-./ %()]+$#', $p) || str_contains($p, '..')) { return null; }
    if (preg_match('#\.(php|phtml|phar|htaccess|sh|py|pl|cgi)$#i', $p)) { return null; }
    return is_file(APP_ROOT . '/' . $p) ? $p : null;
}
