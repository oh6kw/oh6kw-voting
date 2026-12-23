// Hallinnan pienet apurit. Sivut toimivat pääosin ilmankin tätä.
'use strict';

(function () {
    const id = function (x) { return document.getElementById(x); };

    document.addEventListener('click', function (ev) {
        const n = ev.target.closest('[data-vahvista]');
        if (n && !window.confirm(n.dataset.vahvista)) ev.preventDefault();
    });

    // Valmistelulomake
    const kohdat = id('kohdat');
    let muokattu = false;
    if (kohdat) {
        id('valmistelu').addEventListener('input', function () { muokattu = true; });
        const numeroi = function () {
            const kaikki = kohdat.querySelectorAll('.kohta');
            kaikki.forEach(function (k, i) {
                k.querySelector('legend').textContent = A.t('Question') + ' ' + (i + 1);
                k.querySelectorAll('[name]').forEach(function (f) { f.name = f.name.replace(/^kohta\[\d+\]/, 'kohta[' + i + ']'); });
                k.querySelector('.poistaKohta').hidden = kaikki.length < 2;
            });
            id('lisaaKohta').hidden = kaikki.length >= Number(kohdat.dataset.max);
        };
        id('lisaaKohta').addEventListener('click', function () {
            const uusi = kohdat.lastElementChild.cloneNode(true);
            uusi.querySelectorAll('input, textarea').forEach(function (f) { f.value = f.type === 'number' ? '1' : ''; });
            kohdat.appendChild(uusi);
            muokattu = true;
            numeroi();
            uusi.querySelector('input').focus();
        });
        kohdat.addEventListener('click', function (ev) {
            if (!ev.target.classList.contains('poistaKohta')) return;
            ev.target.closest('.kohta').remove();
            muokattu = true;
            numeroi();
        });
        numeroi();
    }

    // Live-tiedot
    if (document.body.dataset.sivu === 'hallinta') {
        A.pidaHereilla();
        const muuttui = function (teksti) {
            const p = id('muuttui');
            p.textContent = teksti;
            p.hidden = false;
        };
        A.live('hallinta', function (t) {
            if (t.kirjautunut === false) { muuttui(A.t('Your login has expired. Reload the page and log in.')); return; }
            if (!t.ok) return;
            if (t.id !== document.body.dataset.id || t.tila !== document.body.dataset.tila) {
                // Keskeneräistä lomaketta ei pyyhitä.
                if (muokattu) muuttui(A.t('The vote was changed on another device. Reload the page.'));
                else location.replace(location.pathname + '?page=admin');
                return;
            }
            if (t.tila === 'open') A.maara(id('maara'), t.maara, t.lasna);
            const loki = id('loki');
            if (loki) {
                const ipt = {};
                t.loki.forEach(function (r) { ipt[r.ip] = (ipt[r.ip] || 0) + 1; });
                loki.replaceChildren.apply(loki, t.loki.length ? t.loki.map(function (r) {
                    return A.el('li', '', [A.el('strong', '', r.nimi), ' ', A.el('span', ipt[r.ip] > 1 ? 'tupla' : 'himmea', r.ip), ' ', r.aika]);
                }) : [A.el('li', '', A.t('No entries.'))]);
            }
        });
    }

    // Tulostus ja laput
    if (id('tulosta')) id('tulosta').addEventListener('click', function () { window.print(); });
    document.querySelectorAll('.lappu').forEach(function (l) {
        const qr = l.querySelector('.qr');
        qr.appendChild(A.qr(A.osoite() + '#k=' + qr.dataset.koodi));
        l.querySelector('.osoite').textContent = A.osoite().replace(/^https?:\/\//, '');
    });

    // Asennus
    if (id('lataaConfig')) {
        id('lataaConfig').addEventListener('click', function () {
            const a = document.createElement('a');
            a.href = URL.createObjectURL(new Blob([id('config').value], { type: 'application/octet-stream' }));
            a.download = 'config.php';
            document.body.appendChild(a);
            a.click();
            a.remove();
        });
    }
})();
