(function (global) {
  const weekdayFields = [
    'sollstundenMo',
    'sollstundenDi',
    'sollstundenMi',
    'sollstundenDo',
    'sollstundenFr',
    'sollstundenSa',
    'sollstundenSo',
  ];

  function isoWeekday(dateValue) {
    let date;
    if (dateValue instanceof Date) {
      date = new Date(dateValue.getTime());
    } else if (typeof dateValue === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(dateValue)) {
      date = new Date(dateValue + 'T00:00:00');
      const localDate = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
      if (Number.isNaN(date.getTime()) || localDate !== dateValue) return null;
    } else {
      return null;
    }

    if (Number.isNaN(date.getTime())) return null;
    const weekday = date.getDay();
    return weekday === 0 ? 7 : weekday;
  }

  function numericValue(value) {
    if (typeof value === 'boolean' || value === null || value === undefined) return null;
    if (typeof value !== 'number' && typeof value !== 'string') return null;
    const normalized = String(value).trim();
    if (!/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/.test(normalized)) return null;
    const number = Number(normalized);
    return Number.isFinite(number) ? number : null;
  }

  function legacyWorkdays(user) {
    const raw = user && user.arbeitstage;
    const days = [];
    if (raw && typeof raw === 'object') {
      Object.entries(raw).forEach(([key, enabled]) => {
        const day = Number(key);
        if (enabled && Number.isInteger(day) && day >= 1 && day <= 7) days.push(day);
      });
    } else if (typeof raw === 'string') {
      raw.split(',').forEach(value => {
        const day = Number(value.trim());
        if (Number.isInteger(day) && day >= 1 && day <= 7) days.push(day);
      });
    }
    if (days.length) return new Set(days);

    const configuredDays = numericValue(user && user.sollTageWoche);
    const count = Math.min(7, Math.max(0, configuredDays === null ? 5 : Math.trunc(configuredDays)));
    return new Set(Array.from({ length: count }, (_, index) => index + 1));
  }

  function bkTagesSoll(user, isoDatumOderDate) {
    if (!user || typeof user !== 'object') return 0;
    const weekday = isoWeekday(isoDatumOderDate);
    if (weekday === null) return 0;

    if (user.sollzeitJeWochentag === true || Number(user.sollzeitJeWochentag) === 1) {
      const value = numericValue(user[weekdayFields[weekday - 1]]);
      return value === null ? 0 : value;
    }

    if (!legacyWorkdays(user).has(weekday)) return 0;
    const dailySoll = numericValue(user.sollstundenTag ?? user.sollTag);
    return dailySoll === null ? 8 : dailySoll;
  }

  function bkIstStundenEintrag(user, entry, customTypen) {
    if (!entry || typeof entry !== 'object') return 0;
    const type = entry.typ;
    const hours = numericValue(entry.stunden) ?? 0;
    if (type === 'arbeit') return hours;
    if (type === 'urlaub') return bkTagesSoll(user, entry.datum) * bkTagesanteil(entry);
    if (type === 'krank' || type === 'feiertag') return bkTagesSoll(user, entry.datum);
    if (type === 'abwesend' || type === 'gleitzeit' || type === 'sonstig') return 0;

    const custom = Array.isArray(customTypen) ? customTypen : [];
    const definition = custom.find(item => (typeof item === 'string' ? item : item && item.value) === type);
    if (typeof definition === 'string') return hours;
    if (!definition || definition.isArbeit === false) return 0;
    return definition.istGleichSoll === true ? bkTagesSoll(user, entry.datum) : hours;
  }

  // Zu speichernde Stunden eines erfassten Eintrags. Nicht mit den Ist-Stunden verwechseln:
  // „Abwesend“ und „Sonstig“ als Zeitspanne dokumentieren die eingegebene Dauer, zählen
  // aber 0 h ins Ist. Alle übrigen Typen speichern ihre Ist-Stunden.
  function bkGespeicherteStunden(user, entry, customTypen, zeitspanne) {
    if (!entry || typeof entry !== 'object') return 0;
    if (entry.typ === 'abwesend' || (entry.typ === 'sonstig' && zeitspanne === true)) {
      return numericValue(entry.stunden) ?? 0;
    }
    return bkIstStundenEintrag(user, entry, customTypen);
  }

  function dateKeyFromParts(year, month, day) {
    return `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
  }

  function localDateFromKey(value) {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return null;
    const year = Number(value.slice(0, 4));
    const month = Number(value.slice(5, 7));
    const day = Number(value.slice(8, 10));
    const date = new Date(year, month - 1, day);
    if (
      Number.isNaN(date.getTime())
      || date.getFullYear() !== year
      || date.getMonth() !== month - 1
      || date.getDate() !== day
    ) {
      return null;
    }
    return date;
  }

  function dateKey(date) {
    return dateKeyFromParts(date.getFullYear(), date.getMonth() + 1, date.getDate());
  }

  function addDaysKey(value, days) {
    const date = localDateFromKey(value);
    if (!date) return null;
    date.setDate(date.getDate() + days);
    return dateKey(date);
  }

  function todayKey() {
    return dateKey(new Date());
  }

  function easterSundayKey(year) {
    const a = year % 19;
    const b = Math.floor(year / 100);
    const c = year % 100;
    const d = Math.floor(b / 4);
    const e = b % 4;
    const f = Math.floor((b + 8) / 25);
    const g = Math.floor((b - f + 1) / 3);
    const h = (19 * a + b - d - g + 15) % 30;
    const i = Math.floor(c / 4);
    const k = c % 4;
    const l = (32 + 2 * e + 2 * i - h - k) % 7;
    const m = Math.floor((a + 11 * h + 22 * l) / 451);
    const month = Math.floor((h + l - 7 * m + 114) / 31);
    const day = ((h + l - 7 * m + 114) % 31) + 1;
    return dateKeyFromParts(year, month, day);
  }

  function normalizeCustomFeiertage(customFeiertage) {
    let raw = customFeiertage ?? [];
    if (typeof raw === 'string') {
      try {
        const decoded = JSON.parse(raw);
        raw = Array.isArray(decoded) ? decoded : [];
      } catch (error) {
        raw = [];
      }
    }
    return Array.isArray(raw) ? raw : [];
  }

  function bkFeiertage(jahr, customFeiertage) {
    const year = Number(jahr);
    if (!Number.isInteger(year)) return new Map();
    const easter = easterSundayKey(year);
    const entries = [
      [dateKeyFromParts(year, 1, 1), 'Neujahr'],
      [dateKeyFromParts(year, 1, 6), 'Heilige Drei Könige'],
      [addDaysKey(easter, -2), 'Karfreitag'],
      [addDaysKey(easter, 1), 'Ostermontag'],
      [dateKeyFromParts(year, 5, 1), 'Tag der Arbeit'],
      [addDaysKey(easter, 39), 'Christi Himmelfahrt'],
      [addDaysKey(easter, 50), 'Pfingstmontag'],
      [addDaysKey(easter, 60), 'Fronleichnam'],
      [dateKeyFromParts(year, 8, 15), 'Mariä Himmelfahrt'],
      [dateKeyFromParts(year, 10, 3), 'Tag der Deutschen Einheit'],
      [dateKeyFromParts(year, 11, 1), 'Allerheiligen'],
      [dateKeyFromParts(year, 12, 25), '1. Weihnachtstag'],
      [dateKeyFromParts(year, 12, 26), '2. Weihnachtstag'],
    ];

    const holidays = new Map(entries);
    normalizeCustomFeiertage(customFeiertage).forEach(custom => {
      if (!custom || typeof custom !== 'object') return;
      const datum = String(custom.datum ?? '');
      if (!localDateFromKey(datum) || Number(datum.slice(0, 4)) !== year) return;
      const name = String(custom.name ?? '').trim();
      holidays.set(datum, name !== '' ? name : 'Feiertag');
    });

    return new Map(Array.from(holidays.entries()).sort(([left], [right]) => left.localeCompare(right)));
  }

  function bkVirtuelleFeiertage(entries, user, jahr, monat, customFeiertage) {
    const monatPrefix = typeof monat === 'string' && /^\d{4}-\d{2}$/.test(monat) ? `${monat}-` : null;
    const sourceEntries = Array.isArray(entries) ? entries : [];
    const entryDates = new Set(
      sourceEntries
        .map(entry => (entry && typeof entry === 'object' ? entry.datum : null))
        .filter(datum => typeof datum === 'string'),
    );
    const result = sourceEntries.slice(0, 0);

    bkFeiertage(jahr, customFeiertage).forEach((name, datum) => {
      if (monatPrefix && !datum.startsWith(monatPrefix)) return;
      const stunden = bkTagesSoll(user, datum);
      if (stunden <= 0 || entryDates.has(datum)) return;
      result.push({
        datum,
        typ: 'feiertag',
        stunden,
        bemerkung: name,
        _virtual: true,
      });
    });

    return result;
  }

  function roundLikePhp(value) {
    const sign = value < 0 ? -1 : 1;
    return sign * (Math.round(Math.abs(value) * 100 + Number.EPSILON) / 100);
  }

  function bkGleitzeitSaldo(entries, user, jahr, buchungen, options) {
    const year = Number(jahr);
    if (!Number.isInteger(year)) return 0;
    let start = dateKeyFromParts(year, 1, 1);
    const jahrEnde = dateKeyFromParts(year, 12, 31);
    let stichtag = options && localDateFromKey(options.heute) ? options.heute : todayKey();
    if (stichtag > jahrEnde) stichtag = jahrEnde;

    const startdatum = options && localDateFromKey(options.startdatum) ? options.startdatum : null;
    if (startdatum !== null && startdatum > start) start = startdatum;
    if (start > stichtag) return 0;

    const username = user && typeof user === 'object' ? user.username : null;
    const customTypen = options && Array.isArray(options.customTypen) ? options.customTypen : [];
    const feiertage = bkFeiertage(year, options && options.customFeiertage);
    const entryDates = new Set();
    let ist = 0;

    (Array.isArray(entries) ? entries : []).forEach(entry => {
      if (!entry || typeof entry !== 'object') return;
      if (username && entry.username !== undefined && entry.username !== username) return;
      const datum = typeof entry.datum === 'string' ? entry.datum : '';
      if (!localDateFromKey(datum) || datum < start || datum > stichtag) return;
      entryDates.add(datum);
      ist += bkIstStundenEintrag(user, entry, customTypen);
    });

    let soll = 0;
    for (let datum = start; datum !== null && datum <= stichtag; datum = addDaysKey(datum, 1)) {
      const tagesSoll = bkTagesSoll(user, datum);
      soll += tagesSoll;
      if (tagesSoll > 0 && feiertage.has(datum) && !entryDates.has(datum)) {
        ist += tagesSoll;
      }
    }

    (Array.isArray(buchungen) ? buchungen : []).forEach(buchung => {
      if (!buchung || typeof buchung !== 'object') return;
      if (username && buchung.username !== undefined && buchung.username !== username) return;
      const datum = typeof buchung.datum === 'string' ? buchung.datum : '';
      if (!localDateFromKey(datum) || datum < start || datum > stichtag) return;
      ist += numericValue(buchung.betrag) ?? 0;
    });

    return roundLikePhp(ist - soll);
  }

  function bkUrlaubsanspruch(user, jahr) {
    let raw = user && typeof user === 'object' ? user.urlaubstageProJahr : undefined;
    if (typeof raw === 'string') {
      try {
        const decoded = JSON.parse(raw);
        raw = decoded && typeof decoded === 'object' ? decoded : {};
      } catch (error) {
        raw = {};
      }
    }
    if (!raw || typeof raw !== 'object') return 30;

    const key = String(jahr);
    if (!Object.prototype.hasOwnProperty.call(raw, key)) return 30;
    const value = numericValue(raw[key]);
    return value === null ? 30 : value;
  }

  // Tagesanteil eines Urlaubseintrags: 0.5 = halber Tag, sonst 1 (auch für alle anderen Typen).
  function bkTagesanteil(entry) {
    if (!entry || typeof entry !== 'object' || entry.typ !== 'urlaub') return 1;
    const anteil = numericValue(entry.tagesanteil);
    return anteil !== null && Math.abs(anteil - 0.5) < 0.001 ? 0.5 : 1;
  }

  // Summe der Urlaubstage (halbe Tage zählen 0,5); optional nur für ein Jahr.
  function bkUrlaubTage(entries, jahr) {
    const prefix = jahr === undefined || jahr === null || jahr === '' ? '' : String(jahr);
    return (Array.isArray(entries) ? entries : []).reduce((summe, entry) => {
      if (!entry || entry.typ !== 'urlaub') return summe;
      if (prefix && !(typeof entry.datum === 'string' && entry.datum.startsWith(prefix))) return summe;
      return summe + bkTagesanteil(entry);
    }, 0);
  }

  // Urlaubsanspruch-Eingabe: Komma erlaubt, auf 0,5-Schritte gerundet, nie negativ; leer/ungültig = Standard.
  function bkUrlaubstageEingabe(value, standard = 30) {
    const number = numericValue(String(value ?? '').trim().replace(',', '.'));
    if (number === null) return standard;
    return Math.max(0, Math.round(number * 2) / 2);
  }

  function bkFormatTage(value) {
    const number = Number(value) || 0;
    return String(Math.round(number * 2) / 2).replace('.', ',');
  }

  function formatHours(value) {
    const rounded = Math.round(value * 100) / 100;
    return `${String(Number(rounded.toFixed(2))).replace('.', ',')} h`;
  }

  function dayRangeLabel(startIndex, endIndex) {
    const labels = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
    return startIndex === endIndex ? labels[startIndex] : `${labels[startIndex]}–${labels[endIndex]}`;
  }

  function groupDayLabels(dayValues) {
    const groups = [];
    let start = 0;
    for (let index = 1; index <= dayValues.length; index += 1) {
      const current = dayValues[index];
      const previous = dayValues[index - 1];
      if (index < dayValues.length && current.index === previous.index + 1 && current.value === previous.value) continue;
      groups.push({ start, end: index - 1, value: previous.value });
      start = index;
    }
    return groups;
  }

  function bkSollBeschreibung(user) {
    if (!user || typeof user !== 'object') return 'kein Soll';

    if (user.sollzeitJeWochentag === true || Number(user.sollzeitJeWochentag) === 1) {
      const dayValues = weekdayFields
        .map((field, index) => ({ index, value: numericValue(user[field]) ?? 0 }))
        .filter(day => day.value > 0);
      if (!dayValues.length) return 'kein Soll';

      return groupDayLabels(dayValues)
        .map(group => `${dayRangeLabel(dayValues[group.start].index, dayValues[group.end].index)} ${formatHours(group.value)}`)
        .join(' · ');
    }

    const soll = numericValue(user.sollstundenTag ?? user.sollTag);
    const stunden = soll === null ? 8 : soll;
    const days = Array.from(legacyWorkdays(user)).sort((left, right) => left - right);
    if (stunden <= 0 || !days.length) return 'kein Soll';

    const dayValues = days.map(day => ({ index: day - 1, value: stunden }));
    const labels = groupDayLabels(dayValues)
      .map(group => dayRangeLabel(dayValues[group.start].index, dayValues[group.end].index))
      .join(', ');
    return `${formatHours(stunden)}/Tag (${labels})`;
  }

  // Ist/Soll-Prüfung über einen Zeitraum – gleiche Regeln wie App\Services\IstSollPruefung (PHP):
  // fehlend = Soll-Tag ohne Buchung (kein Feiertag); abweichung = gebuchter Tag mit Ist < Soll
  // (Mehrstunden sind kein Fehler),
  // außer er enthält Gleitzeit/Abwesend/Sonstiges (erklärte Differenz). Ausgleich: Befunde einer Kalenderwoche
  // entfallen, wenn die Woche Ist ≥ Soll erreicht; alle entfallen, wenn der Zeitraum (Monat) Ist ≥ Soll erreicht.
  const ERKLAERTE_TYPEN = ['gleitzeit', 'abwesend', 'sonstig'];
  function bkIstSollPruefung(entries, user, von, bis, options) {
    const result = { von, bis, soll: 0, ist: 0, diff: 0, fehlend: [], abweichung: [] };
    if (!localDateFromKey(von) || !localDateFromKey(bis) || von > bis) return result;
    const customTypen = options && Array.isArray(options.customTypen) ? options.customTypen : [];
    const customFeiertage = options ? options.customFeiertage : undefined;
    const username = user && typeof user === 'object' ? user.username : null;
    const istJeTag = new Map();
    const erklaert = new Set();
    (Array.isArray(entries) ? entries : []).forEach(entry => {
      if (!entry || typeof entry !== 'object' || entry._virtual) return;
      if (username && entry.username !== undefined && entry.username !== username) return;
      const datum = typeof entry.datum === 'string' ? entry.datum : '';
      if (datum < von || datum > bis) return;
      istJeTag.set(datum, (istJeTag.get(datum) || 0) + bkIstStundenEintrag(user, entry, customTypen));
      if (ERKLAERTE_TYPEN.includes(entry.typ)) erklaert.add(datum);
    });
    const feiertagCache = {};
    let soll = 0, ist = 0;
    const wochenSaldo = new Map();
    const kw = d => addDaysKey(d, -(isoWeekday(d) - 1));
    const saldo = (d, v) => wochenSaldo.set(kw(d), (wochenSaldo.get(kw(d)) || 0) + v);
    for (let datum = von; datum !== null && datum <= bis; datum = addDaysKey(datum, 1)) {
      const jahr = Number(datum.slice(0, 4));
      if (!feiertagCache[jahr]) feiertagCache[jahr] = bkFeiertage(jahr, customFeiertage);
      const tagesSoll = bkTagesSoll(user, datum);
      soll += tagesSoll;
      saldo(datum, -tagesSoll);
      if (!istJeTag.has(datum)) {
        if (tagesSoll > 0 && feiertagCache[jahr].has(datum)) { ist += tagesSoll; saldo(datum, tagesSoll); }
        else if (tagesSoll > 0) result.fehlend.push(datum);
        continue;
      }
      const tagesIst = istJeTag.get(datum);
      ist += tagesIst;
      saldo(datum, tagesIst);
      const diff = roundLikePhp(tagesIst - tagesSoll);
      if (diff <= -0.01 && !erklaert.has(datum)) {
        result.abweichung.push({ datum, soll: roundLikePhp(tagesSoll), ist: roundLikePhp(tagesIst), diff });
      }
    }
    result.soll = roundLikePhp(soll);
    result.ist = roundLikePhp(ist);
    result.diff = roundLikePhp(ist - soll);
    const offen = d => result.diff <= -0.01 && roundLikePhp(wochenSaldo.get(kw(d)) || 0) <= -0.01;
    result.fehlend = result.fehlend.filter(offen);
    result.abweichung = result.abweichung.filter(a => offen(a.datum));
    return result;
  }

  // Übersicht für die Mobile-Stundenerfassung: laufende Woche und laufender Monat jeweils bis
  // heute – heute zählt erst mit, sobald dafür gebucht wurde (sonst bis gestern).
  function bkIstSollUebersicht(entries, user, options) {
    const heute = options && localDateFromKey(options.heute) ? options.heute : todayKey();
    const username = user && typeof user === 'object' ? user.username : null;
    const heuteGebucht = (Array.isArray(entries) ? entries : []).some(e => e && !e._virtual && e.datum === heute
      && (!username || e.username === undefined || e.username === username));
    const bis = heuteGebucht ? heute : addDaysKey(heute, -1);
    const wt = isoWeekday(heute);
    const wocheVon = addDaysKey(heute, -(wt - 1));
    const monatVon = heute.slice(0, 8) + '01';
    return {
      heute,
      bis,
      woche: bkIstSollPruefung(entries, user, wocheVon, bis, options),
      monat: bkIstSollPruefung(entries, user, monatVon, bis, options),
      // Befundliste über Woche ∪ Monat (wie Prüfzeitraum der Mitarbeiter-Stundenmail)
      gesamt: bkIstSollPruefung(entries, user, wocheVon < monatVon ? wocheVon : monatVon, bis, options),
    };
  }

  // HTML-Karte „Ist / Soll“ für mobile.html und mobile_light.html (identische Darstellung).
  function bkIstSollKarteHtml(uebersicht) {
    const esc = v => String(v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const h = n => (Number(n) || 0).toFixed(2).replace('.', ',') + ' h';
    const vz = n => (n > 0 ? '+' : n < 0 ? '−' : '±') + h(Math.abs(n));
    const tagDe = d => ['', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'][isoWeekday(d)] + ' ' + d.slice(8, 10) + '.' + d.slice(5, 7) + '.';
    const w = uebersicht.woche, m = uebersicht.monat;
    const zeile = (label, z) => {
      const ok = z.diff > -0.01; // Ist ≥ Soll
      const farbe = ok ? '#28A745' : '#FF3B30';
      return `<div class="bk-istsoll-zeile" style="display:flex;align-items:center;gap:8px;padding:6px 0;border-top:1px solid rgba(128,128,128,.18)">
        <div style="flex:1;font-weight:600;font-size:.86rem">${esc(label)}</div>
        <div style="font-size:.82rem;text-align:right;line-height:1.25">Ist ${h(z.ist)}<br><span style="opacity:.7">Soll ${h(z.soll)}</span></div>
        <div style="min-width:78px;text-align:right;font-weight:700;color:${farbe}">${ok ? '✓ ' : ''}${vz(z.diff)}</div>
      </div>`;
    };
    const { fehlend, abweichung: abw } = uebersicht.gesamt;
    const befunde = fehlend.length + abw.length;
    const ok = befunde === 0 && w.diff > -0.01 && m.diff > -0.01;
    const kopf = ok
      ? '<span style="color:#28A745">✓ Ist ≥ Soll</span>'
      : `<span style="color:#FF3B30">⚠ ${befunde ? befunde + ' Tag(e) prüfen' : 'Ist < Soll'}</span>`;
    let liste = '';
    if (befunde) {
      liste = `<details class="bk-istsoll-details" style="margin-top:6px"><summary style="cursor:pointer;font-size:.82rem;font-weight:600">Tage anzeigen</summary><ul style="margin:6px 0 0;padding-left:18px;font-size:.82rem">`
        + fehlend.map(d => `<li>${tagDe(d)} – keine Buchung</li>`).join('')
        + abw.map(a => `<li>${tagDe(a.datum)} – Ist ${h(a.ist)} / Soll ${h(a.soll)} (${vz(a.diff)})</li>`).join('')
        + '</ul></details>';
    }
    const bisText = uebersicht.bis === uebersicht.heute ? 'bis heute' : 'bis gestern';
    return `<div class="bk-istsoll-karte" style="border-radius:12px;padding:10px 12px;margin-bottom:10px;background:var(--surface,#fff);border:1px solid rgba(128,128,128,.25)">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:2px">
        <div style="font-weight:700">Ist / Soll <span style="font-weight:400;font-size:.78rem;opacity:.7">(${bisText})</span></div>
        <div style="font-weight:700;font-size:.88rem">${kopf}</div>
      </div>
      ${zeile('Woche', w)}${zeile('Monat', m)}${liste}
    </div>`;
  }

  global.bkTagesSoll = bkTagesSoll;
  global.bkIstSollKarteHtml = bkIstSollKarteHtml;
  global.bkIstSollPruefung = bkIstSollPruefung;
  global.bkIstSollUebersicht = bkIstSollUebersicht;
  global.bkIstStundenEintrag = bkIstStundenEintrag;
  global.bkGespeicherteStunden = bkGespeicherteStunden;
  global.bkFeiertage = bkFeiertage;
  global.bkVirtuelleFeiertage = bkVirtuelleFeiertage;
  global.bkGleitzeitSaldo = bkGleitzeitSaldo;
  global.bkUrlaubsanspruch = bkUrlaubsanspruch;
  global.bkTagesanteil = bkTagesanteil;
  global.bkUrlaubTage = bkUrlaubTage;
  global.bkUrlaubstageEingabe = bkUrlaubstageEingabe;
  global.bkFormatTage = bkFormatTage;
  global.bkSollBeschreibung = bkSollBeschreibung;
})(window);
