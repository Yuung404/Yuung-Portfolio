<?php /** @var array $p @var string $lang @var array $css @var array $scripts @var string $desc @var ?array $alt */
$base = rtrim((string)cfg('site_url', ''), '/');
$fontCss = 'https://fonts.googleapis.com/css2?family=Share+Tech+Mono&family=Orbitron:wght@400;700;900&family=Inter:wght@300;400;500&display=swap';
?><!DOCTYPE html>
<html lang="<?= e($lang) ?>" translate="no">
<head>
  <meta charset="UTF-8"><meta name="google" content="notranslate">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($p['title']) ?></title>
  <meta name="description" content="<?= e($desc) ?>">
  <meta name="theme-color" content="#08130f">
<?php if ($base): ?>
  <link rel="canonical" href="<?= e($base . '/' . $lang . '/' . $p['url_slug'] . '.html') ?>">
<?php if ($alt && $alt['published']): ?>
  <link rel="alternate" hreflang="<?= $lang === 'fr' ? 'en' : 'fr' ?>" href="<?= e($base . '/' . $alt['lang'] . '/' . $alt['url_slug'] . '.html') ?>">
<?php endif; endif; ?>
  <link href="<?= e($fontCss) ?>" rel="stylesheet">
<?php foreach ($css as $href): if (preg_match('#^(https://cdn\.jsdelivr\.net/|\.\./assets/)#', $href)): ?>
  <link rel="stylesheet" href="<?= e($href) ?>">
<?php endif; endforeach; ?>
  <link rel="stylesheet" href="<?= e(asset_v('assets/css/style.css')) ?>">
</head>
<body>
  <div id="cur-ring"></div>
  <div id="cur-dot"></div>
  <canvas id="mx-canvas"></canvas>
  <div id="mx-vignette"></div>
  <div id="mx-grid"></div>
  <div class="hud tl"><?= $p['hud_tl'] ?></div>
  <div class="hud tr"><?= $p['hud_tr'] ?></div>
  <div class="hud bl"><?= $p['hud_bl'] ?></div>
  <div class="hud br"><?= $p['hud_br'] ?></div>
  <nav id="main-nav"><?= render_nav($lang, $p['page_key']) ?></nav>

  <div id="pdf-modal">
    <div class="pdf-bar">
      <span class="pdf-name" id="pdf-name">Document</span>
      <button class="pdf-close" type="button" data-close-pdf>✕ <?= $lang === 'fr' ? 'FERMER' : 'CLOSE' ?></button>
    </div>
    <iframe id="pdf-frame" title="<?= $lang === 'fr' ? 'Visionneur PDF' : 'PDF viewer' ?>"></iframe>
  </div>

  <div class="<?= e($p['page_class']) ?>">
<?= render_body($p) ?>

    <footer>
      <div class="f-brand"><?= e(setting('footer_brand')) ?></div>
      <div class="f-copy"><?= e(setting('footer_copy')) ?></div>
      <div class="f-live"><div class="ldot"></div><?= e(setting('footer_live', $lang)) ?></div>
    </footer>
  </div>
  <script src="<?= e(asset_v('assets/js/script.js')) ?>"></script>
<?php foreach ($scripts as $s): if (preg_match('#^\.\./assets/js/[a-z0-9\-]+\.js$#', $s)): ?>
  <script src="<?= e(asset_v(substr($s, 3))) ?>"></script>
<?php endif; endforeach; ?>
</body>
</html>
