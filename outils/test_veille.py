"""Tests de l'archivage de la veille (outils/veille.py → archiver).

Lancer depuis la racine du dépôt :   python -m unittest outils/test_veille.py -v
Aucun accès réseau : on fabrique de fausses collectes et on vérifie ce qui est écrit dans un dossier temporaire.
"""
import datetime as dt
import json
import os
import sys
import tempfile
import unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import veille  # noqa: E402

T0 = dt.datetime(2026, 12, 2, 10, 17, tzinfo=dt.timezone.utc)


def collecte(articles=(), kev=(), sources_ok=9):
    return {
        'articles': [dict({'source': 'Test', 'langue': 'fr', 'resume': 'résumé', 'tags': [], 'cve': []}, **a) for a in articles],
        'kev': [dict({'editeur': 'X', 'produit': 'Y', 'nom': 'Z', 'ia': False, 'rancongiciel': False, 'lien': 'https://nvd'}, **k) for k in kev],
        'sources': [{'ok': i < sources_ok} for i in range(10)],
    }


def lire(dossier, nom):
    with open(os.path.join(dossier, nom), encoding='utf-8') as f:
        return json.load(f)


class TestArchiver(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.dos = self.tmp.name

    def tearDown(self):
        self.tmp.cleanup()

    def test_range_par_mois(self):
        veille.archiver(collecte([
            {'titre': 'A', 'lien': 'https://a.fr/1', 'date': '2026-11-30T08:00:00+00:00', 'tags': ['ia']},
            {'titre': 'B', 'lien': 'https://a.fr/2', 'date': '2026-12-01T08:00:00+00:00'},
        ]), self.dos, T0)
        self.assertEqual([a['titre'] for a in lire(self.dos, '2026-11.json')['articles']], ['A'])
        self.assertEqual([a['titre'] for a in lire(self.dos, '2026-12.json')['articles']], ['B'])

    def test_pas_de_doublon_et_rien_ne_s_efface(self):
        c1 = collecte([{'titre': 'A', 'lien': 'https://a.fr/1?utm=x', 'date': '2026-12-01T08:00:00+00:00'}])
        c2 = collecte([{'titre': 'A bis', 'lien': 'https://a.fr/1/', 'date': '2026-12-01T08:00:00+00:00'},
                       {'titre': 'C', 'lien': 'https://a.fr/3', 'date': '2026-12-02T08:00:00+00:00'}])
        veille.archiver(c1, self.dos, T0)
        veille.archiver(c2, self.dos, T0 + dt.timedelta(hours=1))
        # la 3e collecte ne contient plus rien : l'archive garde quand même tout
        veille.archiver(collecte(), self.dos, T0 + dt.timedelta(hours=2))
        titres = [a['titre'] for a in lire(self.dos, '2026-12.json')['articles']]
        self.assertEqual(titres, ['C', 'A'])          # trié du plus récent au plus ancien, sans doublon

    def test_failles_dedoublonnees_par_cve(self):
        k = {'cve': 'CVE-2026-0001', 'date': '2026-12-01T00:00:00+00:00'}
        veille.archiver(collecte(kev=[k]), self.dos, T0)
        veille.archiver(collecte(kev=[k, {'cve': 'CVE-2026-0002', 'date': '2026-12-02T00:00:00+00:00', 'ia': True}]), self.dos, T0)
        self.assertEqual([x['cve'] for x in lire(self.dos, '2026-12.json')['kev']], ['CVE-2026-0002', 'CVE-2026-0001'])

    def test_index_compteurs_et_passages(self):
        c = collecte([{'titre': 'A', 'lien': 'https://a.fr/1', 'date': '2026-12-01T08:00:00+00:00', 'tags': ['ia']},
                      {'titre': 'B', 'lien': 'https://a.fr/2', 'date': '2026-12-01T09:00:00+00:00'}],
                     [{'cve': 'CVE-2026-0001', 'date': '2026-12-01T00:00:00+00:00', 'ia': True}], sources_ok=7)
        veille.archiver(c, self.dos, T0)
        veille.archiver(c, self.dos, T0 + dt.timedelta(hours=1))
        idx = lire(self.dos, 'index.json')
        self.assertEqual(idx['mois'], [{'mois': '2026-12', 'articles': 2, 'ia': 1, 'kev': 1, 'kev_ia': 1}])
        self.assertEqual(idx['jours']['2026-12-01'], {'articles': 2, 'ia': 1, 'kev': 1})
        self.assertEqual(idx['passages']['2026-12-02']['nb'], 2)
        self.assertEqual(idx['passages']['2026-12-02']['sources_ok'], 7)
        self.assertEqual(idx['depuis'], '2026-12-01')

    def test_fichier_inchange_non_reecrit(self):
        c = collecte([{'titre': 'A', 'lien': 'https://a.fr/1', 'date': '2026-12-01T08:00:00+00:00'}])
        self.assertEqual(veille.archiver(c, self.dos, T0), ['2026-12'])
        self.assertEqual(veille.archiver(c, self.dos, T0), [])   # rien de neuf → aucun mois réécrit


if __name__ == '__main__':
    unittest.main()
