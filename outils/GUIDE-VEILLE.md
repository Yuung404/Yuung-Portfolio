# Guide — la veille dynamique du portfolio

La page **Veille** (`fr/veille.html`, `en/watch.html`) n'est plus statique. Elle se remplit toute seule à partir de fichiers de données, et je peux la modifier depuis le site.

## Ce que montre la page

1. **Ma méthode** : toutes mes sources, rangées en deux colonnes.
   - **Push** : l'information vient à moi (flux RSS, newsletter, alerte, notification, agrégateur automatique).
   - **Pull** : je vais la chercher (site, moteur de recherche, rapport, base de failles).
   - Pour chaque source : l'outil utilisé, la **fréquence** (toutes les heures, chaque jour, chaque semaine, chaque mois, au besoin) et une note.
   - Le bloc **Mon rythme** regroupe les sources par fréquence.
2. **Veille en direct** : les articles des 30 derniers jours, mis à jour toutes les heures par le robot (déjà en place depuis novembre).
3. **Journal de veille** : mes sessions (date, push ou pull, durée, ce que j'ai cherché, ce que j'ai retenu, sources utilisées).
4. **Historique** :
   - *Collecte par mois* : tout ce que le robot a récupéré depuis le 8 octobre 2026, mois par mois, avec un graphique par jour (clic sur une barre = les articles de ce jour), un filtre IA / failles exploitées et une recherche.
   - *Modifications de ma méthode* : chaque ajout, modification, suppression et session, avec la date.

## Où sont les données

| Fichier | Qui l'écrit | Contenu |
|---|---|---|
| `assets/data/methode-veille.json` | moi, via la page de gestion | sources, sessions, historique des modifications |
| `assets/data/veille.json` | le robot, toutes les heures | les 30 derniers jours |
| `assets/data/archives/AAAA-MM.json` | le robot | tout ce qui a été vu ce mois-là (jamais effacé) |
| `assets/data/archives/index.json` | le robot | compteurs par jour et par mois, passages du robot |

## Modifier ma veille : la page de gestion

Adresse : `https://yuung404.github.io/Yuung-Portfolio/fr/veille-gestion.html` (lien « ⚙ GÉRER MA VEILLE » en bas du bloc Méthode).

**Première fois : créer un jeton GitHub** (la page explique aussi les étapes)

1. GitHub › Settings › Developer settings › *Fine-grained tokens* › *Generate new token*.
2. *Repository access* : **Only select repositories** › `Yuung-Portfolio`.
3. *Permissions* › *Contents* : **Read and write**. Rien d'autre.
4. Copier le jeton, le coller dans la page, *Se connecter*.

Le jeton reste dans le navigateur (case « Se souvenir sur cet ordinateur »). Il ne peut toucher qu'au dépôt du portfolio. *Se déconnecter* l'efface.

**Ensuite** : remplir un formulaire et valider. La page envoie le fichier modifié à GitHub, qui crée un commit (par exemple « Veille (méthode) — ajout : Reddit r/netsec — PULL, chaque semaine »). GitHub Pages republie le site : c'est visible sur la page Veille en une minute environ.

Si le fichier a été modifié ailleurs entre-temps, GitHub refuse l'écrasement : la page recharge la dernière version et je refais ma modification.

Sans jeton, la page fonctionne en lecture seule, et le bouton *Télécharger une copie (JSON)* reste disponible.

## Le robot (GitHub Actions)

`.github/workflows/veille.yml` lance `outils/veille.py` toutes les heures. Le script :

1. lance d'abord les tests (`outils/test_veille.py`) ;
2. récupère les 9 flux RSS et le catalogue CISA ;
3. écrit `veille.json`, le flux RSS personnel et l'OPML ;
4. **archive** ce qu'il a vu dans `archives/` sans doublon (même lien ou même titre = même article, même CVE = même faille) et met à jour l'index.

Lancer les tests sur mon PC, depuis la racine du dépôt :

```
python -m unittest outils/test_veille.py -v
```

## Couleurs

La palette est dans `assets/css/style.css`, en haut (`:root`). Les verts sont volontairement doux : `--g3` pour les titres, `--g5` pour le texte courant, `--g6` et `--g7` pour les textes secondaires. Tous respectent un contraste d'au moins 4,5 sur le fond (norme d'accessibilité WCAG AA).
