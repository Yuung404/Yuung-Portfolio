/* ══════════════════════════════════════════════════════════════
   VEILLE — PAGE DE GESTION (fr/veille-gestion.html)

   Rôle : modifier assets/data/methode-veille.json directement depuis
   le site, sans ouvrir VS Code.

   Comment ça marche :
     1. on lit le fichier avec l'API GitHub (GET /repos/…/contents/…),
        qui renvoie son contenu ET son « sha » (son empreinte de version) ;
     2. à chaque ajout / modification / suppression, on modifie les données
        en mémoire, on ajoute une ligne dans « historique », puis on renvoie
        le fichier complet à GitHub (PUT) avec le sha : GitHub crée un commit ;
     3. GitHub Pages republie le site : la page Veille est à jour en ~1 minute.
   Si le sha ne correspond plus (fichier modifié ailleurs entre-temps), GitHub
   refuse (erreur 409) : on recharge la dernière version au lieu d'écraser.

   Le jeton GitHub reste dans le navigateur (localStorage si « se souvenir »,
   sinon sessionStorage, effacé à la fermeture de l'onglet).
   Dépend de veille-commun.js (window.VC).
   ══════════════════════════════════════════════════════════════ */
(function () {
  const { FREQ, OUTILS, CATS, ACTIONS, MODES, lib, esc, lienSur, fmt, charger } = window.VC;
  const DEPOT = 'Yuung404/Yuung-Portfolio';
  const CHEMIN = 'assets/data/methode-veille.json';
  const API = `https://api.github.com/repos/${DEPOT}/contents/${CHEMIN}`;
  const CLE = 'veille-jeton-github';
  const $ = s => document.querySelector(s);

  let data = null;      // contenu de methode-veille.json
  let sha = null;       // version du fichier sur GitHub (obligatoire pour enregistrer)
  let jeton = localStorage.getItem(CLE) || sessionStorage.getItem(CLE) || '';
  let occupe = false;   // un enregistrement est en cours

  /* ── Petits utilitaires ─────────────────────────────────────── */
  // GitHub stocke le contenu en base64 ; ces deux fonctions gèrent bien les accents (UTF-8).
  const versBase64 = txt => {
    const o = new TextEncoder().encode(txt); let b = '';
    for (let i = 0; i < o.length; i += 0x8000) b += String.fromCharCode.apply(null, o.subarray(i, i + 0x8000));
    return btoa(b);
  };
  const depuisBase64 = b64 => new TextDecoder().decode(Uint8Array.from(atob(b64.replace(/\n/g, '')), c => c.charCodeAt(0)));
  const maintenant = () => new Date().toISOString().replace(/\.\d{3}Z$/, 'Z');
  const aujourdhui = () => { const d = new Date(); return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); };
  const slug = t => (t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 40) || 'source';

  function toast(msg, type = 'ok') {
    const t = $('#vg-toast');
    t.textContent = msg; t.className = 'on ' + type;
    clearTimeout(toast.t); toast.t = setTimeout(() => (t.className = ''), type === 'ko' ? 9000 : 5000);
  }

  function entetes() {
    return { Accept: 'application/vnd.github+json', 'X-GitHub-Api-Version': '2022-11-28', ...(jeton ? { Authorization: `Bearer ${jeton}` } : {}) };
  }

  /* ── Lecture / écriture sur GitHub ─────────────────────────── */
  async function lireDepuisGitHub() {
    const r = await fetch(API + '?ref=main&t=' + Date.now(), { headers: entetes(), cache: 'no-store' });
    if (!r.ok) throw new Error(r.status === 401 ? 'jeton refusé (401)' : `GitHub a répondu ${r.status}`);
    const j = await r.json();
    sha = j.sha;
    return JSON.parse(depuisBase64(j.content));
  }

  async function charge() {
    try {
      data = jeton ? await lireDepuisGitHub() : await charger('methode-veille.json');
    } catch (e) {
      toast('Lecture via GitHub impossible (' + e.message + '). Lecture seule.', 'ko');
      data = await charger('methode-veille.json');
    }
    if (!data) { toast('Impossible de charger methode-veille.json.', 'ko'); return; }
    data.sources = data.sources || []; data.sessions = data.sessions || []; data.historique = data.historique || [];
    tout();
  }

  // action : ajout | modif | suppression | session ; detail : phrase lisible pour l'historique
  async function enregistrer(action, detail, appliquer) {
    if (!jeton || !sha) { toast("Connecte-toi d'abord à GitHub (étape 1) pour enregistrer.", 'ko'); return false; }
    if (occupe) { toast('Un enregistrement est déjà en cours, patiente une seconde.', 'ko'); return false; }
    occupe = true; document.body.classList.add('vg-occupe');
    const copie = JSON.stringify(data);
    try {
      appliquer();
      data.historique.push({ date: maintenant(), action, detail });
      data.maj = maintenant();
      const r = await fetch(API, {
        method: 'PUT', headers: { ...entetes(), 'Content-Type': 'application/json' },
        body: JSON.stringify({ message: `Veille (méthode) — ${{ ajout: 'ajout', modif: 'modification', suppression: 'suppression', session: 'nouvelle session' }[action]} : ${detail}`, content: versBase64(JSON.stringify(data, null, 1) + '\n'), sha, branch: 'main' }),
      });
      if (r.status === 409 || r.status === 422) {
        data = JSON.parse(copie);
        await charge();
        throw new Error("le fichier a changé ailleurs entre-temps. J'ai rechargé la dernière version : refais ta modification");
      }
      if (!r.ok) throw new Error(r.status === 403 || r.status === 404 ? `accès refusé (${r.status}) : vérifie que le jeton a « Contents : Read and write » sur Yuung-Portfolio` : `GitHub a répondu ${r.status}`);
      sha = (await r.json()).content.sha;
      toast('✓ Enregistré. Visible sur la page Veille dans environ une minute.');
      tout();
      return true;
    } catch (e) {
      if (JSON.stringify(data) !== copie && !e.message.includes('rechargé')) data = JSON.parse(copie);
      toast('✕ Non enregistré : ' + e.message + '.', 'ko');
      tout();
      return false;
    } finally {
      occupe = false; document.body.classList.remove('vg-occupe');
    }
  }

  /* ── 1. Connexion ───────────────────────────────────────────── */
  async function connecter(nouveau) {
    jeton = nouveau.trim();
    const etat = $('#vg-etat');
    if (!jeton) return;
    etat.textContent = 'Vérification du jeton…'; etat.className = 'vg-etat';
    try {
      const r = await fetch(`https://api.github.com/repos/${DEPOT}`, { headers: entetes() });
      if (!r.ok) throw new Error(r.status === 401 ? 'jeton invalide ou expiré' : r.status === 404 ? "ce jeton n'a pas accès au dépôt Yuung-Portfolio" : `erreur ${r.status}`);
      const repo = await r.json();
      if (repo.permissions && !repo.permissions.push) throw new Error('ce jeton peut lire mais pas écrire (mets Contents : Read and write)');
      (($('#vg-souvenir').checked) ? localStorage : sessionStorage).setItem(CLE, jeton);
      etat.textContent = '✓ Connecté à GitHub : tes modifications seront publiées sur le portfolio.'; etat.className = 'vg-etat ok';
      $('#vg-jeton').value = ''; $('#vg-jeton').hidden = true; $('#vg-souvenir').parentElement.hidden = true;
      $('#vg-connecter').hidden = true; $('#vg-deconnecter').hidden = false;
      await charge();
    } catch (e) {
      jeton = ''; localStorage.removeItem(CLE); sessionStorage.removeItem(CLE);
      etat.textContent = '✕ ' + e.message + '.'; etat.className = 'vg-etat ko';
    }
  }
  $('#vg-connecter').onclick = () => connecter($('#vg-jeton').value);
  $('#vg-jeton').onkeydown = e => { if (e.key === 'Enter') connecter($('#vg-jeton').value); };
  $('#vg-deconnecter').onclick = () => {
    jeton = ''; sha = null; localStorage.removeItem(CLE); sessionStorage.removeItem(CLE);
    $('#vg-etat').textContent = 'Déconnecté. Le jeton a été effacé de ce navigateur.'; $('#vg-etat').className = 'vg-etat';
    $('#vg-jeton').hidden = false; $('#vg-souvenir').parentElement.hidden = false;
    $('#vg-connecter').hidden = false; $('#vg-deconnecter').hidden = true;
  };

  /* ── 2. Sources ─────────────────────────────────────────────── */
  const fS = $('#vg-form-source');
  const options = (table, filtre) => Object.entries(table).filter(([k, v]) => !filtre || filtre(k, v))
    .map(([k, v]) => `<option value="${k}">${esc(v.fr)}</option>`).join('');
  function remplirOutils() {
    const mode = fS.mode.value, avant = fS.outil.value;
    fS.outil.innerHTML = options(OUTILS, (k, v) => !v.mode || v.mode === mode);
    if ([...fS.outil.options].some(o => o.value === avant)) fS.outil.value = avant;
  }
  fS.frequence.innerHTML = options(FREQ);
  fS.categorie.innerHTML = options(CATS);
  fS.querySelectorAll('[name=mode]').forEach(r => r.onchange = remplirOutils);
  remplirOutils();
  fS.frequence.value = 'jour';

  function resetSource() {
    fS.reset(); fS.id.value = ''; remplirOutils(); fS.frequence.value = 'jour';
    $('#vg-src-ok').textContent = '＋ AJOUTER LA SOURCE'; $('#vg-src-annuler').hidden = true;
  }
  $('#vg-src-annuler').onclick = resetSource;

  fS.onsubmit = async e => {
    e.preventDefault();
    const v = {
      nom: fS.nom.value.trim(), url: fS.url.value.trim(), mode: fS.mode.value, outil: fS.outil.value,
      frequence: fS.frequence.value, categorie: fS.categorie.value, langue: fS.langue.value,
      actif: fS.actif.checked, note: fS.note.value.trim(),
    };
    if (!v.nom) return;
    const id = fS.id.value;
    let ok;
    if (id) {
      const s = data.sources.find(x => x.id === id);
      const chg = [];
      if (s.mode !== v.mode) chg.push(`${s.mode.toUpperCase()} → ${v.mode.toUpperCase()}`);
      if (s.frequence !== v.frequence) chg.push(`${lib(FREQ, s.frequence).toLowerCase()} → ${lib(FREQ, v.frequence).toLowerCase()}`);
      if ((s.actif !== false) !== v.actif) chg.push(v.actif ? 'réactivée' : 'mise en pause');
      ok = await enregistrer('modif', `${v.nom}${chg.length ? ' (' + chg.join(', ') + ')' : ''}`, () => Object.assign(s, v));
    } else {
      let nid = slug(v.nom), n = 2;
      while (data.sources.some(x => x.id === nid)) nid = slug(v.nom) + '-' + n++;
      ok = await enregistrer('ajout', `${v.nom} — ${v.mode.toUpperCase()}, ${lib(FREQ, v.frequence).toLowerCase()}`,
        () => data.sources.push({ id: nid, ...v, ajoute_le: aujourdhui() }));
    }
    if (ok) resetSource();
  };

  function rendreSources() {
    const ordre = Object.keys(FREQ);
    const l = [...data.sources].sort((a, b) => a.mode.localeCompare(b.mode) || ordre.indexOf(a.frequence) - ordre.indexOf(b.frequence) || a.nom.localeCompare(b.nom));
    $('#vg-sources').innerHTML = `<div class="vlv-count">${l.length} sources · ${l.filter(s => s.mode === 'push').length} push · ${l.filter(s => s.mode === 'pull').length} pull</div>
      <div class="vg-table">${l.map(s => `
        <div class="vg-li${s.actif === false ? ' off' : ''}">
          <span class="vm-mode ${esc(s.mode)}">${esc(MODES[s.mode]?.fr || s.mode)}</span>
          <span class="vg-li-nom"><a href="${esc(lienSur(s.url))}" target="_blank" rel="noopener noreferrer">${esc(s.nom)}</a>
            <small>${esc(lib(OUTILS, s.outil))}${s.actif === false ? ' · EN PAUSE' : ''}</small></span>
          <span class="vm-freq f-${esc(s.frequence)}">${esc(lib(FREQ, s.frequence))}</span>
          <span class="vg-li-act"><button data-ed="${esc(s.id)}" title="Modifier">✎</button><button data-del="${esc(s.id)}" title="Supprimer">✕</button></span>
        </div>`).join('')}</div>`;
    $('#vg-sources').querySelectorAll('[data-ed]').forEach(b => b.onclick = () => {
      const s = data.sources.find(x => x.id === b.dataset.ed);
      fS.id.value = s.id; fS.nom.value = s.nom; fS.url.value = s.url || '';
      fS.querySelector(`[name=mode][value=${s.mode}]`).checked = true; remplirOutils();
      fS.outil.value = s.outil; fS.frequence.value = s.frequence; fS.categorie.value = s.categorie || 'autre';
      fS.langue.value = s.langue || ''; fS.actif.checked = s.actif !== false; fS.note.value = s.note || '';
      $('#vg-src-ok').textContent = '✓ ENREGISTRER LES MODIFICATIONS'; $('#vg-src-annuler').hidden = false;
      fS.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    $('#vg-sources').querySelectorAll('[data-del]').forEach(b => b.onclick = () => {
      const s = data.sources.find(x => x.id === b.dataset.del);
      if (!confirm(`Supprimer la source « ${s.nom} » ?\nElle restera visible dans l'historique. Pour l'arrêter sans la supprimer, modifie-la et décoche « Source active ».`)) return;
      enregistrer('suppression', s.nom, () => { data.sources = data.sources.filter(x => x.id !== s.id); });
    });
  }

  /* ── 3. Sessions ────────────────────────────────────────────── */
  const fJ = $('#vg-form-session');
  fJ.date.value = aujourdhui();
  function choixSources(coches = []) {
    $('#vg-srcs-choix').innerHTML = data.sources.filter(s => s.actif !== false || coches.includes(s.id)).map(s =>
      `<label class="vg-check"><input type="checkbox" value="${esc(s.id)}"${coches.includes(s.id) ? ' checked' : ''}> ${esc(s.nom)}</label>`).join('');
  }
  function resetSession() {
    fJ.reset(); fJ.id.value = ''; fJ.date.value = aujourdhui(); choixSources();
    $('#vg-ses-ok').textContent = '＋ ENREGISTRER LA SESSION'; $('#vg-ses-annuler').hidden = true;
  }
  $('#vg-ses-annuler').onclick = resetSession;

  fJ.onsubmit = async e => {
    e.preventDefault();
    const v = {
      date: fJ.date.value, mode: fJ.mode.value, duree: Math.max(0, +fJ.duree.value || 0),
      sujet: fJ.sujet.value.trim(), retenu: fJ.retenu.value.trim(), lien: fJ.lien.value.trim(),
      sources: [...$('#vg-srcs-choix').querySelectorAll('input:checked')].map(i => i.value),
    };
    if (!v.sujet || !v.date) return;
    const id = fJ.id.value;
    const ok = id
      ? await enregistrer('modif', `session du ${fmt(v.date)} — ${v.sujet}`, () => Object.assign(data.sessions.find(x => x.id === id), v))
      : await enregistrer('session', `${fmt(v.date)} — ${v.sujet} (${v.mode.toUpperCase()}, ${v.duree} min)`,
        () => data.sessions.push({ id: 's-' + Date.now().toString(36), ...v }));
    if (ok) resetSession();
  };

  function rendreSessions() {
    const l = [...data.sessions].sort((a, b) => b.date.localeCompare(a.date));
    $('#vg-sessions').innerHTML = `<div class="vlv-count">${l.length} session${l.length > 1 ? 's notées' : ' notée'}</div><div class="vg-table">${l.map(s => `
      <div class="vg-li">
        <span class="vm-mode ${esc(s.mode)}">${esc((s.mode || '').toUpperCase())}</span>
        <span class="vg-li-nom">${esc(s.sujet)}<small>${esc(fmt(s.date))}${s.duree ? ` · ${+s.duree} min` : ''} · ${(s.sources || []).length} source(s)</small></span>
        <span></span>
        <span class="vg-li-act"><button data-sed="${esc(s.id)}" title="Modifier">✎</button><button data-sdel="${esc(s.id)}" title="Supprimer">✕</button></span>
      </div>`).join('')}</div>`;
    $('#vg-sessions').querySelectorAll('[data-sed]').forEach(b => b.onclick = () => {
      const s = data.sessions.find(x => x.id === b.dataset.sed);
      fJ.id.value = s.id; fJ.date.value = s.date; fJ.mode.value = s.mode; fJ.duree.value = s.duree || 0;
      fJ.sujet.value = s.sujet; fJ.retenu.value = s.retenu || ''; fJ.lien.value = s.lien || ''; choixSources(s.sources || []);
      $('#vg-ses-ok').textContent = '✓ ENREGISTRER LES MODIFICATIONS'; $('#vg-ses-annuler').hidden = false;
      fJ.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    $('#vg-sessions').querySelectorAll('[data-sdel]').forEach(b => b.onclick = () => {
      const s = data.sessions.find(x => x.id === b.dataset.sdel);
      if (!confirm(`Supprimer la session « ${s.sujet} » du ${fmt(s.date)} ?`)) return;
      enregistrer('suppression', `session du ${fmt(s.date)} — ${s.sujet}`, () => { data.sessions = data.sessions.filter(x => x.id !== s.id); });
    });
  }

  /* ── 4. Historique + copie de sauvegarde ───────────────────── */
  function rendreHistorique() {
    const l = [...data.historique].sort((a, b) => b.date.localeCompare(a.date));
    $('#vg-historique').innerHTML = `<div class="vh-modifs">${l.slice(0, 40).map(h => `
      <div class="vh-modif"><span class="vh-md">${esc(new Date(h.date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }))}</span>
      <span class="vh-act a-${esc(h.action)}">${esc(lib(ACTIONS, h.action))}</span><span class="vh-dt">${esc(h.detail)}</span></div>`).join('')}</div>
      ${l.length > 40 ? `<p class="vh-git">… et ${l.length - 40} plus anciennes (toutes visibles sur GitHub).</p>` : ''}`;
  }
  $('#vg-telecharger').onclick = () => {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([JSON.stringify(data, null, 1)], { type: 'application/json' }));
    a.download = `methode-veille-${aujourdhui()}.json`; a.click(); URL.revokeObjectURL(a.href);
  };

  function tout() { rendreSources(); choixSources([...$('#vg-srcs-choix').querySelectorAll('input:checked')].map(i => i.value)); rendreSessions(); rendreHistorique(); }

  /* ── Démarrage ─────────────────────────────────────────────── */
  window.addEventListener('beforeunload', e => { if (occupe) { e.preventDefault(); e.returnValue = ''; } });
  // la case « se souvenir » reflète l'endroit où le jeton était rangé
  $('#vg-souvenir').checked = !sessionStorage.getItem(CLE);
  if (jeton) connecter(jeton); else charge();
})();
