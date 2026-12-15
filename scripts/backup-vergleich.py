#!/usr/bin/env python3
"""Vergleicht zwei Baukalkulation-Backups (ZIP): alt gegen neu.
Aufruf:  python scripts/backup-vergleich.py ALT.zip NEU.zip
Meldet je Datenbereich/Tabelle: Anzahl alt/neu, fehlende, neue und geänderte Datensätze.
Ein Datenverlust zeigt sich als "FEHLT" (Datensatz nur im alten Backup)."""
import hashlib
import json
import os
import sqlite3
import sys
import tempfile
import zipfile


def lade(pfad, ziel):
    with zipfile.ZipFile(pfad) as z:
        z.extractall(ziel)
    daten = {'manifest': {}, 'json': None, 'db': None, 'dateien': {}}
    for wurzel, _, namen in os.walk(ziel):
        for n in namen:
            voll = os.path.join(wurzel, n)
            rel = os.path.relpath(voll, ziel).replace('\\', '/')
            if n == 'manifest.json':
                daten['manifest'] = json.load(open(voll, encoding='utf-8'))
            elif n == 'baukalkulation.json':
                daten['json'] = json.load(open(voll, encoding='utf-8'))
            elif n == 'database.sqlite':
                daten['db'] = voll
            else:
                daten['dateien'][rel] = os.path.getsize(voll)
    return daten


def schluessel(eintrag, i):
    if isinstance(eintrag, dict):
        for k in ('id', 'uuid', 'clientUuid', 'entryId', 'username', 'nummer', 'name'):
            if eintrag.get(k) not in (None, ''):
                return f'{k}={eintrag[k]}'
    return f'#{i}'


def hashwert(v):
    return hashlib.sha1(json.dumps(v, sort_keys=True, ensure_ascii=False, default=str).encode()).hexdigest()


def vergleiche_liste(alt, neu):
    a = {schluessel(e, i): hashwert(e) for i, e in enumerate(alt)}
    n = {schluessel(e, i): hashwert(e) for i, e in enumerate(neu)}
    fehlt = sorted(set(a) - set(n))
    neu_ = sorted(set(n) - set(a))
    geaendert = sorted(k for k in set(a) & set(n) if a[k] != n[k])
    return len(alt), len(neu), fehlt, neu_, geaendert


def bereiche_json(d):
    out = {}
    if isinstance(d, dict) and isinstance(d.get('data'), dict):
        d = d['data']
    if not isinstance(d, dict):
        return out
    for k, v in d.items():
        if isinstance(v, list):
            out[k] = v
        elif isinstance(v, dict):
            if v and all(isinstance(x, (dict, list)) for x in v.values()):
                out[k] = [dict(_key=kk, _wert=vv) for kk, vv in v.items()]
            else:
                out[k] = [v]
        else:
            out[k] = [v]
    return out


def tabellen(db):
    if not db:
        return {}
    con = sqlite3.connect(db)
    con.row_factory = sqlite3.Row
    erg = {}
    for (t,) in con.execute("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'"):
        spalten = [r[1] for r in con.execute(f'PRAGMA table_info("{t}")')]
        pk = [r[1] for r in con.execute(f'PRAGMA table_info("{t}")') if r[5]]
        zeilen = {}
        for i, row in enumerate(con.execute(f'SELECT * FROM "{t}"')):
            r = dict(row)
            k = '|'.join(str(r[p]) for p in pk) if pk else f'#{i}'
            zeilen[k] = r
        erg[t] = (spalten, zeilen)
    con.close()
    return erg


def zeige(titel, na, nn, fehlt, neu_, geaendert, beispiele=5):
    status = 'OK' if not fehlt else 'FEHLT!'
    print(f'  {titel:<40} alt {na:>6}  neu {nn:>6}  fehlt {len(fehlt):>4}  neu {len(neu_):>4}  geändert {len(geaendert):>4}  {status}')
    if fehlt:
        print('      fehlende:', ', '.join(fehlt[:beispiele]) + (' …' if len(fehlt) > beispiele else ''))


def main():
    if len(sys.argv) != 3:
        print(__doc__)
        sys.exit(2)
    with tempfile.TemporaryDirectory() as ta, tempfile.TemporaryDirectory() as tn:
        alt, neu = lade(sys.argv[1], ta), lade(sys.argv[2], tn)
        print('Manifest alt:', json.dumps(alt['manifest'], ensure_ascii=False))
        print('Manifest neu:', json.dumps(neu['manifest'], ensure_ascii=False))
        verlust = False

        if alt['json'] is not None or neu['json'] is not None:
            print('\nDatenbereiche (baukalkulation.json):')
            ba, bn = bereiche_json(alt['json']), bereiche_json(neu['json'])
            for k in sorted(set(ba) | set(bn)):
                r = vergleiche_liste(ba.get(k, []), bn.get(k, []))
                verlust |= bool(r[2])
                zeige(k, *r)

        if alt['db'] or neu['db']:
            print('\nDatenbank-Tabellen (database.sqlite):')
            ta_, tn_ = tabellen(alt['db']), tabellen(neu['db'])
            for t in sorted(set(ta_) | set(tn_)):
                sa, za = ta_.get(t, ([], {}))
                sn, zn = tn_.get(t, ([], {}))
                fehlt = sorted(set(za) - set(zn))
                neu_ = sorted(set(zn) - set(za))
                geaendert = sorted(k for k in set(za) & set(zn) if hashwert(za[k]) != hashwert(zn[k]))
                verlust |= bool(fehlt)
                zeige(t, len(za), len(zn), fehlt, neu_, geaendert)
                weg = sorted(set(sa) - set(sn))
                if weg and sn:
                    verlust = True
                    print('      Spalten entfernt:', ', '.join(weg))

        fa, fn = alt['dateien'], neu['dateien']
        fehlende_dateien = sorted(set(fa) - set(fn))
        print(f'\nWeitere Dateien: alt {len(fa)}, neu {len(fn)}, fehlen {len(fehlende_dateien)}')
        for f in fehlende_dateien[:10]:
            print('   fehlt:', f)
        verlust |= bool(fehlende_dateien)

        print('\nERGEBNIS:', 'Datensätze fehlen im neuen Backup – bitte prüfen!' if verlust else 'Kein Datenverlust: alle alten Datensätze sind im neuen Backup enthalten.')
        sys.exit(1 if verlust else 0)


if __name__ == '__main__':
    main()
