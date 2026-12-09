<?php
// Copier ce fichier en config.php, UN DOSSIER AU-DESSUS de public_html (hors du site),
// puis remplir les valeurs. Ne jamais le mettre dans Git.
return [
    'db_host'   => 'localhost',
    'db_name'   => 'u000000000_portfolio',
    'db_user'   => 'u000000000_portfolio',
    'db_pass'   => '',
    'site_url'  => 'https://exemple.fr',      // sans barre finale
    // Clé aléatoire de 32 octets en base64 (chiffre les secrets 2FA) : php -r "echo base64_encode(random_bytes(32));"
    'app_key'   => '',
    // Clé de première installation (page /admin/setup). Longue et aléatoire ; inutile après la création du premier compte.
    'setup_key' => '',
    'env'       => 'prod',                    // 'dev' pour des erreurs détaillées dans le journal
    'ip_header' => null,                      // ex. 'HTTP_X_FORWARDED_FOR' seulement derrière un proxy de confiance
];
