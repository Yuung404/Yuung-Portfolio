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
  # Première installation : config.php est construit (hors du dossier public) à partir de $HOME/pf.secrets
  # (3 lignes : mot de passe MySQL, clé de chiffrement, clé d'installation), puis ce fichier est supprimé.
  # Reconstruit aussi un config.php existant tant que pf.secrets (3 lignes non vides) est présent.
  if [ -f "$HOME/pf.secrets" ] && [ "$(tr -d '\r' < "$HOME/pf.secrets" | grep -c .)" -ge 3 ]; then
    DBPASS=$(tr -d '\r' < "$HOME/pf.secrets" | grep . | sed -n 1p); APPKEY=$(tr -d '\r' < "$HOME/pf.secrets" | grep . | sed -n 2p); SETUPKEY=$(tr -d '\r' < "$HOME/pf.secrets" | grep . | sed -n 3p)
    DBN="${DB_NAME:-u447810633_portfolio}"; SITE_URL="${SITE_URL:-https://valid-tan-antelope-89.hostingersite.com}"
    umask 077
    printf "<?php\nreturn [\n 'db_host'=>'localhost','db_name'=>'%s','db_user'=>'%s','db_pass'=>'%s',\n 'site_url'=>'%s','app_key'=>'%s','setup_key'=>'%s','env'=>'prod','ip_header'=>null,\n];\n" \
      "$DBN" "$DBN" "$DBPASS" "$SITE_URL" "$APPKEY" "$SETUPKEY" > "$SITE_DIR/config.php"
    rm -f "$HOME/pf.secrets"; echo "config.php créé"
  fi
  [ -f "$SITE_DIR/config.php" ] && echo "config.php présent" || echo "ATTENTION : config.php absent"
  # Diagnostic sans secret, lisible sur /x.txt (supprimer ce fichier ensuite)
  /usr/bin/php "$SITE_DIR/public_html/tools/diag.php" > "$SITE_DIR/public_html/x.txt" 2>&1 || true
  echo "DEPLOY_OK"
} >> "$HOME/deploy.log" 2>&1
