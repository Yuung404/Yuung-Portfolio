/* ══════════════════════════════════════════════════════════════
   VEILLE — MÉTHODE, JOURNAL ET HISTORIQUE (partie dynamique)
   Lit :
     - assets/data/methode-veille.json : mes sources (push / pull), leur
       fréquence, mes sessions de veille et l'historique des modifications.
       Ce fichier se modifie depuis la page veille-gestion.html.
     - assets/data/archives/index.json et archives/AAAA-MM.json : tout ce que
       le robot a collecté, mois par mois (écrit par outils/veille.py).
   Remplit trois zones de veille.html : #veille-methode, #veille-journal,
   #veille-historique. Bilingue grâce à <html lang="fr|en">.
   Dépend de veille-commun.js (window.VC).
   ══════════════════════════════════════════════════════════════ */
(function () {
  const { EN, MODES, FREQ, OUTILS, CATS, ACTIONS, lib, esc, lienSur, fmt, fmtMois, charger } = window.VC;
  const zM = document.getElementById('veille-methode');
  const zJ = document.getElementById('veille-journal');
  const zH = document.getElementById('veille-historique');
  if (!zM && !zJ && !zH) return;

  const T = EN ? {
    err: '// DATA UNAVAILABLE FOR NOW — try again later.', none: 'Nothing here yet.',
    actives: 'active sources', sessions: n => n > 1 ? 'logged sessions' : 'logged session', depuis: 'history since', freq: 'Frequency', tool: 'Tool',
    rythme: 'MY RHYTHM', note: 'Note', visiter: 'open', ajout: 'added',
    filtreTous: 'ALL', min: 'min', srcUsed: 'Sources', kept: 'What I kept', searched: 'What I looked for',
    tabs: { collecte: 'COLLECTED BY MONTH', modifs: 'CHANGES TO MY METHOD' },
    search: 'Filter: title, CVE, source…', fAll: 'ALL', fIa: 'AI ONLY', fKev: 'EXPLOITED FLAWS',
    jour: 'Click a bar to see that day', tousJours: 'whole month', more: 'Show more',
    items: n => `${n} items`, robot: (n, j) => `The robot ran ${n} times over ${j} days (counted since the history started).`,
    git: 'Every change is also kept in Git — see the full history on GitHub', gerer: '⚙ MANAGE MY WATCH',
    art: 'articles', ia: 'on AI', kev: 'exploited flaws',
  } : {
    err: '// DONNÉES INDISPONIBLES POUR LE MOMENT — réessaie plus tard.', none: 'Rien pour le moment.',
    actives: 'sources actives', sessions: n => n > 1 ? 'sessions notées' : 'session notée', depuis: 'historique depuis le', freq: 'Fréquence', tool: 'Outil',
    rythme: 'MON RYTHME', note: 'Note', visiter: 'ouvrir', ajout: 'ajoutée le',
    filtreTous: 'TOUTES', min: 'min', srcUsed: 'Sources', kept: "Ce que j'ai retenu", searched: "Ce que j'ai cherché",
    tabs: { collecte: 'COLLECTE PAR MOIS', modifs: 'MODIFICATIONS DE MA MÉTHODE' },
    search: 'Filtrer : titre, CVE, source…', fAll: 'TOUT', fIa: 'IA SEULEMENT', fKev: 'FAILLES EXPLOITÉES',
    jour: 'Clique sur une barre pour voir ce jour-là', tousJours: 'tout le mois', more: 'Afficher plus',
    items: n => `${n} éléments`, robot: (n, j) => `Le robot est passé ${n} fois sur ${j} jours (comptés depuis le début de l'historique).`,
    git: "Chaque modification est aussi gardée dans Git — voir l'historique complet sur GitHub", gerer: '⚙ GÉRER MA VEILLE',
    art: 'articles', ia: "sur l'IA", kev: 'failles exploitées',
  };
  const ORDRE_FREQ = Object.keys(FREQ);
  let M = null, IDX = null;

  /* ── 1. MÉTHODE : push / pull + rythme ─────────────────────── */
  function carteSource(s) {
    return `<div class="vm-src">
      <div class="vm-src-top">
        <a href="${esc(lienSur(s.url))}" target="_blank" rel="noopener noreferrer" class="vm-src-nom">${esc(s.nom)}</a>
        <span class="vm-freq f-${esc(s.frequence)}">${esc(lib(FREQ, s.frequence))}</span>
      </div>
      <div class="vm-src-meta">${esc(lib(OUTILS, s.outil))} · ${esc(lib(CATS, s.categorie))}${s.langue ? ' · ' + esc(s.langue.toUpperCase()) : ''}</div>
      ${s.note ? `<p class="vm-src-note">${esc(s.note)}</p>` : ''}
    </div>`;
  }

  function rendreMethode() {
    const actives = M.sources.filter(s => s.actif !== false);
    const parMode = m => actives.filter(s => s.mode === m)
      .sort((a, b) => ORDRE_FREQ.indexOf(a.frequence) - ORDRE_FREQ.indexOf(b.frequence) || a.nom.localeCompare(b.nom));
    const colonne = m => {
      const l = parMode(m);
      return `<div class="card vm-col vm-${m}">
        <div class="vm-col-hd"><span class="vm-mode ${m}">${MODES[m][EN ? 'en' : 'fr']}</span>
          <h4>${esc(MODES[m].titre[EN ? 'en' : 'fr'])}</h4><b>${l.length}</b></div>
        <p class="vm-col-aide">${esc(MODES[m].aide[EN ? 'en' : 'fr'])}</p>
        <div class="vm-list">${l.length ? l.map(carteSource).join('') : `<p class="vlv-empty">${T.none}</p>`}</div>
      </div>`;
    };
    // Rythme : une ligne par fréquence utilisée, avec les sources concernées
    const rythme = ORDRE_FREQ.map(f => {
      const l = actives.filter(s => s.frequence === f);
      if (!l.length) return '';
      return `<div class="vm-ry-row"><span class="vm-freq f-${f}">${esc(lib(FREQ, f))}</span>
        <span class="vm-ry-list">${l.map(s => `<span class="vm-ry-it ${s.mode}" title="${esc(MODES[s.mode]?.[EN ? 'en' : 'fr'] || '')}">${esc(s.nom)}</span>`).join('')}</span></div>`;
    }).join('');

    zM.innerHTML = `
      <div class="vm-stats">
        <span><b>${actives.length}</b> ${T.actives}</span>
        <span><b>${parMode('push').length}</b> push</span>
        <span><b>${parMode('pull').length}</b> pull</span>
        <span><b>${(M.sessions || []).length}</b> ${T.sessions((M.sessions || []).length)}</span>
        ${IDX ? `<span>${T.depuis} <b>${esc(fmt(IDX.depuis))}</b></span>` : ''}
      </div>
      <div class="vm-cols">${colonne('push')}${colonne('pull')}</div>
      <div class="card vm-rythme"><h4 class="vm-sub">// ${T.rythme}</h4>${rythme || `<p class="vlv-empty">${T.none}</p>`}</div>
      <div class="vm-gerer"><a href="${EN ? '../fr/' : ''}veille-gestion.html">${T.gerer}</a></div>`;
  }

  /* ── 2. JOURNAL : mes sessions de veille ───────────────────── */
  let jMode = 'tous', jLim = 6;
  function rendreJournal() {
    const noms = Object.fromEntries(M.sources.map(s => [s.id, s.nom]));
    const toutes = [...(M.sessions || [])].sort((a, b) => b.date.localeCompare(a.date));
    const l = toutes.filter(s => jMode === 'tous' || s.mode === jMode);
    const total = l.reduce((t, s) => t + (+s.duree || 0), 0);
    zJ.innerHTML = `
      <div class="vlv-tabs">${['tous', 'push', 'pull'].map(m => `<button class="vlv-tab${m === jMode ? ' on' : ''}" data-m="${m}">${m === 'tous' ? T.filtreTous : m.toUpperCase()} <b>${m === 'tous' ? toutes.length : toutes.filter(s => s.mode === m).length}</b></button>`).join('')}</div>
      <div class="vlv-count">${T.items(l.length)}${total ? ` · ${Math.floor(total / 60)} h ${String(total % 60).padStart(2, '0')}` : ''}</div>
      <div class="vm-timeline">${l.length ? l.slice(0, jLim).map(s => `
        <div class="vm-sess">
          <div class="vm-sess-date">${esc(fmt(s.date))}<span class="vm-mode ${esc(s.mode)}">${esc((s.mode || '').toUpperCase())}</span>${s.duree ? `<span class="vm-dur">${+s.duree} ${T.min}</span>` : ''}</div>
          <div class="card vm-sess-body">
            <h4>${s.lien ? `<a href="${esc(lienSur(s.lien))}" target="_blank" rel="noopener noreferrer">${esc(s.sujet)}</a>` : esc(s.sujet)}</h4>
            ${s.retenu ? `<p><span>${T.kept} :</span> ${esc(s.retenu)}</p>` : ''}
            ${(s.sources || []).length ? `<div class="vm-sess-src">${T.srcUsed} : ${s.sources.map(id => `<span>${esc(noms[id] || id)}</span>`).join('')}</div>` : ''}
          </div>
        </div>`).join('') : `<p class="vlv-empty">${T.none}</p>`}</div>
      ${l.length > jLim ? `<div class="vlv-more"><button class="btn btn-g btn-sm">${T.more} (${l.length - jLim})</button></div>` : ''}`;
    zJ.querySelectorAll('.vlv-tab').forEach(b => b.onclick = () => { jMode = b.dataset.m; jLim = 6; rendreJournal(); });
    const plus = zJ.querySelector('.vlv-more button');
    if (plus) plus.onclick = () => { jLim += 6; rendreJournal(); };
  }

  /* ── 3. HISTORIQUE : collecte mois par mois + modifications ── */
  const H = { onglet: 'collecte', mois: null, arch: {}, filtre: 'all', q: '', jour: null, lim: 15 };

  async function archive(mois) {
    if (!H.arch[mois]) H.arch[mois] = await charger(`archives/${mois}.json`) || { articles: [], kev: [] };
    return H.arch[mois];
  }

  function graphe(mois) {
    const [a, m] = mois.split('-').map(Number);
    const nb = new Date(a, m, 0).getDate();
    const jours = Array.from({ length: nb }, (_, i) => `${mois}-${String(i + 1).padStart(2, '0')}`);
    const val = jours.map(j => IDX.jours[j] || { articles: 0, ia: 0, kev: 0 });
    const max = Math.max(1, ...val.map(v => v.articles + v.kev));
    return `<div class="vh-chart" role="img" aria-label="${esc(fmtMois(mois))}">${jours.map((j, i) => {
      const v = val[i], h = (v.articles + v.kev) / max * 100, hi = v.ia / max * 100, hk = v.kev / max * 100;
      return `<button class="vh-bar${H.jour === j ? ' on' : ''}" data-j="${j}" title="${esc(fmt(j))} — ${v.articles} ${T.art}, ${v.ia} ${T.ia}, ${v.kev} ${T.kev}">
        <span class="vh-b" style="height:${h}%"><span class="vh-kev" style="height:${h ? hk / h * 100 : 0}%"></span><span class="vh-ia" style="height:${h ? hi / h * 100 : 0}%"></span></span>
        <span class="vh-d">${i + 1}</span></button>`;
    }).join('')}</div>
    <div class="vh-legend"><span class="lg-a">${T.art}</span><span class="lg-i">${T.ia}</span><span class="lg-k">${T.kev}</span> · ${T.jour}${H.jour ? ` · <button class="vh-reset">${T.tousJours}</button>` : ''}</div>`;
  }

  async function rendreHistorique() {
    const tabs = `<div class="vlv-tabs">${Object.keys(T.tabs).map(k => `<button class="vlv-tab${k === H.onglet ? ' on' : ''}" data-o="${k}">${T.tabs[k]}</button>`).join('')}</div>`;
    if (H.onglet === 'modifs') {
      const l = [...(M.historique || [])].sort((a, b) => b.date.localeCompare(a.date));
      zH.innerHTML = tabs + `<div class="vh-modifs">${l.length ? l.map(h => `
        <div class="vh-modif"><span class="vh-md">${esc(fmt(h.date))}</span><span class="vh-act a-${esc(h.action)}">${esc(lib(ACTIONS, h.action))}</span><span class="vh-dt">${esc(h.detail)}</span></div>`).join('') : `<p class="vlv-empty">${T.none}</p>`}</div>
        <p class="vh-git"><a href="https://github.com/Yuung404/Yuung-Portfolio/commits/main/assets/data/methode-veille.json" target="_blank" rel="noopener noreferrer">↗ ${T.git}</a></p>`;
    } else if (!IDX || !IDX.mois.length) {
      zH.innerHTML = tabs + `<p class="vlv-empty">${T.none}</p>`;
    } else {
      H.mois = H.mois || IDX.mois[0].mois;
      const info = IDX.mois.find(x => x.mois === H.mois) || IDX.mois[0];
      const arc = await archive(H.mois);
      const q = H.q.trim().toLowerCase();
      let items = H.filtre === 'kev'
        ? arc.kev.map(k => ({ k, d: k.date, txt: [k.cve, k.editeur, k.produit, k.nom].join(' ') }))
        : arc.articles.filter(a => H.filtre === 'all' || (a.tags || []).includes('ia')).map(a => ({ a, d: a.date, txt: [a.titre, a.source, (a.cve || []).join(' ')].join(' ') }));
      if (H.jour) items = items.filter(i => i.d.startsWith(H.jour));
      if (q) items = items.filter(i => i.txt.toLowerCase().includes(q));
      const passages = Object.values(IDX.passages || {});
      zH.innerHTML = tabs + `
        <div class="vh-mois">${IDX.mois.map(x => `<button class="vh-m${x.mois === H.mois ? ' on' : ''}" data-m="${x.mois}">${esc(fmtMois(x.mois))}<small>${x.articles} · ${x.kev}</small></button>`).join('')}</div>
        <div class="vm-stats"><span><b>${info.articles}</b> ${T.art}</span><span><b>${info.ia}</b> ${T.ia}</span><span><b>${info.kev}</b> ${T.kev}</span></div>
        ${graphe(H.mois)}
        <div class="vh-tools">
          <div class="vlv-tabs">${[['all', T.fAll], ['ia', T.fIa], ['kev', T.fKev]].map(([k, l]) => `<button class="vlv-tab${k === H.filtre ? ' on' : ''}" data-f="${k}">${l}</button>`).join('')}</div>
          <input class="vlv-search" type="search" placeholder="${T.search}" value="${esc(H.q)}" aria-label="${T.search}">
        </div>
        <div class="vlv-count">${T.items(items.length)}${H.jour ? ' · ' + esc(fmt(H.jour)) : ''}</div>
        <div class="vh-list">${items.length ? items.slice(0, H.lim).map(i => i.k
          ? `<a class="vh-it" href="${esc(lienSur(i.k.lien))}" target="_blank" rel="noopener noreferrer"><span class="vh-it-d">${esc(fmt(i.k.date))}</span><span class="vlv-cve">${esc(i.k.cve)}</span><span class="vh-it-t">${esc(i.k.editeur)} — ${esc(i.k.produit)} : ${esc(i.k.nom)}</span>${i.k.rancongiciel ? '<span class="vlv-tag ransom">RANSOM</span>' : ''}</a>`
          : `<a class="vh-it" href="${esc(lienSur(i.a.lien))}" target="_blank" rel="noopener noreferrer"><span class="vh-it-d">${esc(fmt(i.a.date))}</span><span class="vh-it-s">${esc(i.a.source)}</span><span class="vh-it-t">${esc(i.a.titre)}</span>${(i.a.tags || []).includes('ia') ? '<span class="vlv-tag ia">IA</span>' : ''}</a>`).join('') : `<p class="vlv-empty">${T.none}</p>`}</div>
        ${items.length > H.lim ? `<div class="vlv-more"><button class="btn btn-g btn-sm">${T.more} (${items.length - H.lim})</button></div>` : ''}
        ${passages.length ? `<p class="vh-git">${T.robot(passages.reduce((t, p) => t + p.nb, 0), passages.length)}</p>` : ''}`;
      zH.querySelectorAll('.vh-m').forEach(b => b.onclick = () => { H.mois = b.dataset.m; H.jour = null; H.lim = 15; rendreHistorique(); });
      zH.querySelectorAll('.vh-bar').forEach(b => b.onclick = () => { H.jour = H.jour === b.dataset.j ? null : b.dataset.j; H.lim = 15; rendreHistorique(); });
      zH.querySelectorAll('[data-f]').forEach(b => b.onclick = () => { H.filtre = b.dataset.f; H.lim = 15; rendreHistorique(); });
      const reset = zH.querySelector('.vh-reset'); if (reset) reset.onclick = () => { H.jour = null; rendreHistorique(); };
      const plus = zH.querySelector('.vlv-more button'); if (plus) plus.onclick = () => { H.lim += 15; rendreHistorique(); };
      const champ = zH.querySelector('.vlv-search');
      champ.oninput = async () => {
        H.q = champ.value; H.lim = 15; const pos = champ.selectionStart;
        await rendreHistorique();
        const c = zH.querySelector('.vlv-search'); c.focus(); c.setSelectionRange(pos, pos);
      };
    }
    zH.querySelectorAll('[data-o]').forEach(b => b.onclick = () => { H.onglet = b.dataset.o; rendreHistorique(); });
  }

  async function demarrer() {
    [M, IDX] = await Promise.all([charger('methode-veille.json'), charger('archives/index.json')]);
    if (!M) { [zM, zJ, zH].forEach(z => z && (z.innerHTML = `<p class="vlv-empty">${T.err}</p>`)); return; }
    M.sources = M.sources || [];
    if (zM) rendreMethode();
    if (zJ) rendreJournal();
    if (zH) rendreHistorique();
  }
  demarrer();
})();
