#!/bin/sh
# Déploiement du portfolio PHP sur un hébergement mutualisé (public_html) depuis la branche hostinger-php.
# Lancé depuis une tâche planifiée ou en SSH. Ne touche jamais à config.php (au-dessus de public_html)
# ni aux fichiers envoyés depuis l'administration (assets/uploads).
set -eu
SITE_DIR="${1:-$HOME/domains/valid-tan-antelope-89.hostingersite.com}"
BRANCH="${2:-hostinger-php}"
REPO="https://github.com/Yuung404/yuung-portfolio.git"
TMP="$SITE_DIR/_deploy_tmp"
{
  date -u +"%Y-%m-%dT%H:%M:%SZ début du déploiement ($BRANCH)"
  rm -rf "$TMP"
  git clone --quiet --depth 1 -b "$BRANCH" "$REPO" "$TMP"
  rm -rf "$TMP/.git"
  mkdir -p "$SITE_DIR/public_html"
  cp -a "$TMP"/. "$SITE_DIR/public_html"/
  rm -rf "$TMP"
  find "$SITE_DIR/public_html" -type d -exec chmod 755 {} +
  find "$SITE_DIR/public_html" -type f -exec chmod 644 {} +
  chmod 770 "$SITE_DIR/public_html/storage" "$SITE_DIR/public_html/storage/sessions" "$SITE_DIR/public_html/storage/logs" "$SITE_DIR/public_html/assets/uploads" "$SITE_DIR/public_html/assets/data" 2>/dev/null || true
  [ -f "$SITE_DIR/config.php" ] && echo "config.php présent" || echo "ATTENTION : config.php absent"
  echo "DEPLOY_OK"
} >> "$HOME/deploy.log" 2>&1
