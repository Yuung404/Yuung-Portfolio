<?php
declare(strict_types=1);

/**
 * Nettoyage du HTML saisi dans l'admin (liste blanche).
 * Les balises, attributs et adresses non prévus sont supprimés ; tout gestionnaire d'événement (onclick…) aussi.
 */
const SAN_TAGS = [
    'div','span','p','br','hr','h1','h2','h3','h4','h5','h6','strong','b','em','i','u','small','sub','sup','code','pre','blockquote',
    'ul','ol','li','a','img','button','section','article','header','footer','nav','table','thead','tbody','tr','th','td',
    'svg','path','circle','rect','line','polyline','polygon','g',
];
const SAN_ATTR_GLOBAL = ['class','id','style','title','role','lang','aria-label','aria-hidden','data-text'];
const SAN_ATTR_TAG = [
    'a' => ['href','target','rel','download'],
    'img' => ['src','alt','width','height','loading'],
    'button' => ['type','data-pdf','data-title','data-close-pdf'],
    'td' => ['colspan','rowspan'], 'th' => ['colspan','rowspan','scope'],
    'svg' => ['viewbox','xmlns','width','height','fill','stroke','stroke-width','stroke-linecap','stroke-linejoin','aria-hidden','focusable'],
    'path' => ['d','fill','stroke','stroke-width','stroke-linecap','stroke-linejoin','fill-rule','clip-rule'],
    'circle' => ['cx','cy','r','fill','stroke','stroke-width'],
    'rect' => ['x','y','width','height','rx','ry','fill','stroke','stroke-width'],
    'line' => ['x1','y1','x2','y2','stroke','stroke-width','stroke-linecap'],
    'polyline' => ['points','fill','stroke','stroke-width'], 'polygon' => ['points','fill','stroke','stroke-width'],
    'g' => ['fill','stroke','stroke-width','transform'],
];
// Jamais conservés, avec leur contenu
const SAN_DROP_WITH_CONTENT = ['script','style','iframe','frame','frameset','object','embed','applet','link','meta','base','form','input','textarea','select','option','noscript','template','audio','video','source','math'];

function san_url_ok(string $u, bool $img = false): bool
{
    $u = trim(html_entity_decode($u, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $u = preg_replace('/[\x00-\x20\x7f]+/', '', $u);       // espaces et caractères de contrôle cachés dans le schéma
    if ($u === '') { return true; }
    if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $u)) {
        if ($img) { return (bool)preg_match('#^(https://|data:image/(png|jpe?g|gif|webp);base64,)#i', $u); }
        return (bool)preg_match('#^(https?:|mailto:|tel:)#i', $u);
    }
    return !str_starts_with($u, '//');                      // chemin du site uniquement (pas d'adresse sans schéma vers un autre site)
}
function san_style_ok(string $s): bool
{
    $s = strtolower(html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    return !preg_match('/(url\s*\(|expression|javascript|@import|behavior|binding|\\\\|<|>|image-set|-moz-|-webkit-image)/', $s);
}

function sanitize_html(string $html): string
{
    if (trim($html) === '') { return ''; }
    $prev = libxml_use_internal_errors(true);
    $doc = new DOMDocument('1.0', 'UTF-8');
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="__san">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors(); libxml_use_internal_errors($prev);
    $root = $doc->getElementById('__san');
    if (!$root) { return ''; }
    san_walk($root);
    $out = '';
    foreach ($root->childNodes as $c) { $out .= $doc->saveHTML($c); }
    return trim($out);
}
function san_walk(DOMNode $node): void
{
    $kids = [];
    foreach ($node->childNodes as $c) { $kids[] = $c; }
    foreach ($kids as $c) {
        if ($c instanceof DOMComment) { $c->parentNode->removeChild($c); continue; }
        if (!($c instanceof DOMElement)) { continue; }
        $name = strtolower($c->tagName);
        if (in_array($name, SAN_DROP_WITH_CONTENT, true)) { $node->removeChild($c); continue; }
        if (!in_array($name, SAN_TAGS, true)) {          // balise inconnue : on garde le texte, pas la balise
            san_walk($c);
            while ($c->firstChild) { $node->insertBefore($c->firstChild, $c); }
            $node->removeChild($c);
            continue;
        }
        $allowed = array_merge(SAN_ATTR_GLOBAL, SAN_ATTR_TAG[$name] ?? []);
        foreach (iterator_to_array($c->attributes) as $a) {
            $an = strtolower($a->name); $av = $a->value;
            $keep = in_array($an, $allowed, true);
            if ($keep && $an === 'style') { $keep = san_style_ok($av); }
            if ($keep && ($an === 'href')) { $keep = san_url_ok($av); }
            if ($keep && ($an === 'src')) { $keep = san_url_ok($av, true); }
            if ($keep && ($an === 'class' || $an === 'id')) { $keep = (bool)preg_match('/^[A-Za-z0-9_\- :]{0,200}$/', $av); }
            if ($keep && $an === 'target') { $keep = $av === '_blank'; }
            if ($keep && $an === 'data-pdf') { $keep = (bool)preg_match('#^(\.\./|/)?assets/[A-Za-z0-9_\-./%]+\.pdf$#i', $av) && !str_contains(str_replace('../assets/', 'assets/', $av), '..'); }
            if (!$keep) { $c->removeAttribute($a->name); }
        }
        if ($name === 'a' && $c->getAttribute('target') === '_blank') { $c->setAttribute('rel', 'noopener noreferrer'); }
        san_walk($c);
    }
}
