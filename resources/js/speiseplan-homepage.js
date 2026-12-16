/*
 * Speisepläne der Mensa als Tabelle auf einer fremden Seite (Schul-Homepage).
 *
 *   <div id="mensa-speiseplan" data-anzahl="10"></div>
 *   <script src="https://INTRANET/mensa-speiseplan/einbinden" defer></script>
 *
 * Schrift und Linkfarbe kommen von der Homepage. Texte werden nur per textContent gesetzt.
 */
(function () {
    'use strict';

    var skript = document.currentScript;
    if (!skript) return;
    var basis = skript.src.replace(/\/einbinden.*$/, '');

    function el(name, text, klasse) {
        var e = document.createElement(name);
        if (text) e.textContent = text;
        if (klasse) e.className = klasse;
        return e;
    }

    function link(text, href, neuesFenster) {
        var a = el('a', text);
        a.href = href;
        if (neuesFenster) { a.target = '_blank'; a.rel = 'noopener'; }
        return a;
    }

    function stil() {
        var s = el('style');
        s.textContent =
            '.msp-tab{width:100%;border-collapse:collapse;border:0;margin:0}' +
            '.msp-tab td{padding:6px 4px;border:0;border-top:1px solid #e5e5e5;vertical-align:middle;text-align:left;background:none}' +
            '.msp-tab tr.msp-aktuell .msp-name{font-weight:bold}' +
            '.msp-tab td.msp-links{text-align:right;white-space:nowrap}' +
            '.msp-links a{margin-left:12px}' +
            '.msp-pdf{display:inline-block;margin-right:8px;padding:1px 4px;border-radius:2px;background:#b3261e;color:#fff;font:bold 10px/1.4 sans-serif}' +
            '.msp-zeit{margin-left:8px;color:#666;font-size:.9em;font-weight:normal}' +
            '.msp-tab tr.msp-details td{border-top:0;padding:0 4px 12px 36px}' +
            '.msp-tag{margin-top:8px;font-weight:bold}' +
            '@media(max-width:600px){.msp-tab tr.msp-woche td{display:block}.msp-tab tr.msp-woche td.msp-links{border-top:0;padding-top:0;text-align:left}' +
            '.msp-links a{margin:0 12px 0 0}.msp-zeit{display:block;margin-left:0}.msp-tab tr.msp-details td{padding-left:4px}}';
        document.head.appendChild(s);
    }

    function details(woche) {
        var zelle = el('td');
        zelle.colSpan = 2;
        woche.tage.forEach(function (t) {
            zelle.appendChild(el('div', t.tag, 'msp-tag'));
            if (t.hinweis) zelle.appendChild(el('div', t.hinweis));
            t.angebote.forEach(function (a) {
                zelle.appendChild(el('div', a.titel + ': ' + a.gerichte.join(', ')));
            });
            if (!t.hinweis && !t.angebote.length) zelle.appendChild(el('div', '–'));
        });
        return zelle;
    }

    function zeichnen(ziel, wochen) {
        ziel.textContent = '';
        if (!wochen.length) {
            ziel.appendChild(el('p', 'Zurzeit ist kein Speiseplan veröffentlicht.'));
            return;
        }
        var tabelle = el('table', '', 'msp-tab');
        var koerper = el('tbody');
        wochen.forEach(function (w) {
            var url = basis + '/' + w.jahr + '/' + w.kw;

            var zeile = el('tr', '', 'msp-woche' + (w.aktuell ? ' msp-aktuell' : ''));
            var name = el('td', '', 'msp-name');
            name.appendChild(el('span', 'PDF', 'msp-pdf'));
            name.appendChild(link(w.titel, url, true));
            name.appendChild(el('span', w.zeitraum + (w.aktuell ? ' · diese Woche' : ''), 'msp-zeit'));

            var info = el('tr', '', 'msp-details');
            info.style.display = 'none';
            info.appendChild(details(w));

            var auf = link('Details', '#');
            auf.setAttribute('role', 'button');
            auf.setAttribute('aria-expanded', 'false');
            auf.addEventListener('click', function (ev) {
                ev.preventDefault();
                var zu = info.style.display === 'none';
                info.style.display = zu ? '' : 'none';
                auf.setAttribute('aria-expanded', zu ? 'true' : 'false');
            });

            var links = el('td', '', 'msp-links');
            links.appendChild(link('Vorschau', url, true));
            links.appendChild(auf);
            links.appendChild(link('Download', url + '?download=1'));

            zeile.appendChild(name);
            zeile.appendChild(links);
            koerper.appendChild(zeile);
            koerper.appendChild(info);
        });
        tabelle.appendChild(koerper);
        ziel.appendChild(tabelle);
    }

    function start() {
        var ziel = document.getElementById('mensa-speiseplan');
        if (!ziel) {
            // Kein Platzhalter vorhanden: direkt an der Stelle des Scripts anzeigen.
            ziel = el('div');
            skript.parentNode.insertBefore(ziel, skript.nextSibling);
        }
        stil();
        var anzahl = parseInt(ziel.getAttribute('data-anzahl') || '10', 10) || 10;
        fetch(basis + '/liste?anzahl=' + anzahl)
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) { zeichnen(ziel, d.wochen); })
            .catch(function () {
                ziel.textContent = 'Der Speiseplan ist gerade nicht erreichbar. Bitte später noch einmal versuchen.';
            });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
