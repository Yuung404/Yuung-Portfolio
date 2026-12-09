/* ══════════════════════════════════════════════════════════════
   VEILLE — outils communs
   Partagés par la page Veille (veille-methode.js) et la page de
   gestion (veille-gestion.js) : libellés des modes, fréquences et
   outils, chargement des fichiers JSON, échappement du HTML.
   Tout est rangé dans window.VC pour ne pas polluer la page.
   ══════════════════════════════════════════════════════════════ */
window.VC = (function () {
  const EN = document.documentElement.lang === 'en';

  // Push = l'information vient à moi ; Pull = je vais la chercher.
  const MODES = {
    push: { fr: 'PUSH', en: 'PUSH', titre: { fr: "L'info vient à moi", en: 'Information comes to me' },
      aide: { fr: "Flux RSS, newsletters, alertes et notifications : je reçois l'information sans la demander.",
              en: 'RSS feeds, newsletters, alerts and notifications: information reaches me without asking.' } },
    pull: { fr: 'PULL', en: 'PULL', titre: { fr: 'Je vais la chercher', en: 'I go and look for it' },
      aide: { fr: "Sites, moteurs de recherche, rapports et bases de failles : je cherche moi-même, quand j'en ai besoin.",
              en: 'Websites, search engines, reports and vulnerability databases: I search myself when I need to.' } },
  };

  // Fréquences, de la plus rapide à la plus lente (l'ordre sert au tri).
  const FREQ = {
    'temps-reel': { fr: 'Temps réel', en: 'Real time' },
    heure: { fr: 'Toutes les heures', en: 'Every hour' },
    jour: { fr: 'Chaque jour', en: 'Every day' },
    semaine: { fr: 'Chaque semaine', en: 'Every week' },
    quinzaine: { fr: 'Toutes les 2 semaines', en: 'Every 2 weeks' },
    mois: { fr: 'Chaque mois', en: 'Every month' },
    ponctuel: { fr: 'Au besoin', en: 'When needed' },
  };

  const OUTILS = {
    rss: { fr: 'Lecteur RSS (Feedly, Inoreader…)', en: 'RSS reader (Feedly, Inoreader…)', mode: 'push' },
    newsletter: { fr: 'Newsletter par e-mail', en: 'Email newsletter', mode: 'push' },
    alerte: { fr: 'Alerte par mots-clés (Google Alertes…)', en: 'Keyword alert (Google Alerts…)', mode: 'push' },
    notif: { fr: 'Notifications (LinkedIn, X, Discord…)', en: 'Notifications (LinkedIn, X, Discord…)', mode: 'push' },
    podcast: { fr: 'Podcast / chaîne vidéo (abonnement)', en: 'Podcast / video channel (subscription)', mode: 'push' },
    robot: { fr: 'Agrégateur automatique du portfolio', en: 'Portfolio automatic aggregator', mode: 'push' },
    site: { fr: 'Visite du site', en: 'Website visit', mode: 'pull' },
    recherche: { fr: 'Moteur de recherche', en: 'Search engine', mode: 'pull' },
    reseau: { fr: 'Réseau social / forum (recherche)', en: 'Social network / forum (search)', mode: 'pull' },
    rapport: { fr: 'Rapport / publication officielle', en: 'Report / official publication', mode: 'pull' },
    autre: { fr: 'Autre', en: 'Other', mode: '' },
  };

  const CATS = {
    ia: { fr: "Sécurité de l'IA", en: 'AI security' },
    actu: { fr: 'Actualité cyber', en: 'Cyber news' },
    alerte: { fr: 'Alertes et failles', en: 'Alerts and flaws' },
    autre: { fr: 'Autre', en: 'Other' },
  };

  const ACTIONS = {
    ajout: { fr: 'AJOUT', en: 'ADDED' }, modif: { fr: 'MODIF', en: 'EDITED' },
    suppression: { fr: 'SUPPR', en: 'REMOVED' }, session: { fr: 'SESSION', en: 'SESSION' },
  };

  const lib = (table, cle) => (table[cle] ? table[cle][EN ? 'en' : 'fr'] : cle || '—');
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const lienSur = u => /^https?:\/\//i.test(u || '') ? u : '#';
  const fmt = iso => new Date(iso.length === 10 ? iso + 'T12:00:00' : iso)
    .toLocaleDateString(EN ? 'en-GB' : 'fr-FR', { day: '2-digit', month: 'short', year: 'numeric' });
  const fmtMois = m => new Date(m + '-15T12:00:00').toLocaleDateString(EN ? 'en-GB' : 'fr-FR', { month: 'long', year: 'numeric' });

  // Le site est servi depuis GitHub Pages (chemin relatif) ; si ça échoue, on lit la copie brute sur GitHub.
  const BASE = '../assets/data/';
  const RAW = 'https://raw.githubusercontent.com/Yuung404/Yuung-Portfolio/main/assets/data/';
  async function charger(fichier) {
    for (const url of [BASE + fichier, RAW + fichier]) {
      try {
        const r = await fetch(url + '?t=' + Date.now(), { cache: 'no-store' });
        if (r.ok) return await r.json();
      } catch (e) { /* adresse suivante */ }
    }
    return null;
  }

  return { EN, MODES, FREQ, OUTILS, CATS, ACTIONS, lib, esc, lienSur, fmt, fmtMois, charger };
})();
