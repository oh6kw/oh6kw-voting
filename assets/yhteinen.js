// Yhteiset osat: muisti, verkkopyynnöt, live-päivitys, näytön hereilläpito ja tulokset.
'use strict';

const A = {};

/** Käännös. Avain on englanninkielinen teksti, {x} korvataan arvolla. */
A.t = (function () {
    let sanat = {};
    try { sanat = JSON.parse(document.getElementById('sanat').textContent); } catch (e) { /* englanti */ }
    return function (teksti, arvot) {
        return (sanat[teksti] || teksti).replace(/\{(\w+)\}/g, function (koko, k) {
            return arvot && k in arvot ? String(arvot[k]) : koko;
        });
    };
})();

// Vanhemmat puhelimet (iOS 13, Android ennen 2020 loppua)
if (!Element.prototype.replaceChildren) {
    Element.prototype.replaceChildren = function () {
        while (this.firstChild) this.removeChild(this.firstChild);
        for (let i = 0; i < arguments.length; i++) this.appendChild(arguments[i]);
    };
}

/** Luo elementin. Teksti menee aina tekstinä, ei HTML:nä. */
A.el = function (tagi, luokka, sisalto) {
    const e = document.createElement(tagi);
    if (luokka) e.className = luokka;
    [].concat(sisalto === undefined || sisalto === null ? [] : sisalto).forEach(function (s) {
        e.appendChild(s instanceof Node ? s : document.createTextNode(String(s)));
    });
    return e;
};

/** Puhelimen muisti. Jos selain estää sen, tiedot säilyvät sivun ajan. */
A.muisti = (function () {
    const vara = {};
    const etu = 'aanestys:' + location.pathname.replace(/index\.php$/, '') + ':';
    return {
        hae: function (avain) {
            try {
                const t = localStorage.getItem(etu + avain);
                if (t !== null) return JSON.parse(t);
            } catch (e) { /* estetty */ }
            return Object.prototype.hasOwnProperty.call(vara, avain) ? vara[avain] : null;
        },
        aseta: function (avain, arvo) {
            vara[avain] = arvo;
            try { localStorage.setItem(etu + avain, JSON.stringify(arvo)); return true; } catch (e) { return false; }
        },
        poista: function (avain) {
            delete vara[avain];
            try { localStorage.removeItem(etu + avain); } catch (e) { /* estetty */ }
        }
    };
})();

/** JSON-pyyntö aikarajalla. Hylätään, jos vastaus ei ole kunnollinen: silloin yritetään uudelleen. */
A.pyynto = async function (api, data) {
    const katkaisin = new AbortController();
    const kello = setTimeout(function () { katkaisin.abort(); }, 10000);
    try {
        const asetukset = { cache: 'no-store', credentials: 'same-origin', signal: katkaisin.signal, headers: { 'Accept': 'application/json' } };
        if (data) {
            asetukset.method = 'POST';
            asetukset.headers['Content-Type'] = 'application/json';
            asetukset.headers['X-Aanestys'] = '1';
            asetukset.body = JSON.stringify(data);
        }
        const v = await fetch(location.pathname + '?api=' + api + '&lang=' + document.documentElement.lang, asetukset);
        if (!v.ok) throw new Error('HTTP ' + v.status);
        const j = await v.json();
        if (!j || typeof j.ok !== 'boolean') throw new Error('Outo vastaus');
        return j;
    } finally {
        clearTimeout(kello);
    }
};

/** Kysyy tilaa toistuvasti. Kun puhelin herää tai verkko palaa, kysytään heti. */
A.live = function (api, kasittele) {
    const vali = Number(document.body.dataset.vali) || 2000;
    const tausta = Number(document.body.dataset.tausta) || 10000;
    const rivi = document.getElementById('yhteys');
    let kello = null, kaynnissa = false, uudelleen = false, virheita = 0;

    function naytaYhteys(ok) {
        if (!rivi) return;
        const teksti = ok ? A.t('Updates automatically') : A.t('No connection, trying again…');
        if (rivi.textContent !== teksti) rivi.textContent = teksti;
        rivi.classList.toggle('poikki', !ok);
    }
    function ajasta(ms) {
        clearTimeout(kello);
        kello = setTimeout(kysy, ms);
    }
    async function kysy() {
        if (kaynnissa) { uudelleen = true; return; }
        kaynnissa = true;
        uudelleen = false;
        let vastaus = null;
        try {
            vastaus = await A.pyynto(api);
            virheita = 0;
        } catch (e) {
            virheita++;
        }
        kaynnissa = false;
        // Yksittäinen pätkäisy ei vielä säikäytä.
        if (vastaus) naytaYhteys(true); else if (virheita > 1) naytaYhteys(false);
        // Pieni satunnaisuus, etteivät kaikki puhelimet kysy samalla hetkellä.
        ajasta(uudelleen ? 50 : (document.hidden ? tausta : vali) * (0.85 + Math.random() * 0.3));
        if (vastaus) kasittele(vastaus);
    }
    function heti() { if (!document.hidden) ajasta(50); }
    document.addEventListener('visibilitychange', heti);
    window.addEventListener('pageshow', heti);
    window.addEventListener('online', heti);
    kysy();
    return heti;
};

/** Pitää näytön hereillä niissä selaimissa, jotka osaavat sen. */
A.pidaHereilla = function () {
    if (!('wakeLock' in navigator)) return;
    let lukko = null;
    function pyyda() {
        if (document.hidden || (lukko && !lukko.released)) return;
        navigator.wakeLock.request('screen').then(function (l) { lukko = l; }, function () { /* virransäästö */ });
    }
    pyyda();
    document.addEventListener('visibilitychange', pyyda);
    document.addEventListener('click', pyyda);
};

/** "12 / 25 äänestänyt" ja palkki. */
A.maara = function (kohde, maara, lasna) {
    if (!kohde) return;
    if (!kohde.firstChild) {
        kohde.appendChild(A.el('p', 'luku'));
        kohde.appendChild(A.el('div', 'palkki', A.el('div')));
    }
    const teksti = A.t('{n} voted', { n: lasna ? maara + ' / ' + lasna : maara });
    const luku = kohde.firstChild;
    if (luku.textContent !== teksti) luku.textContent = teksti;
    kohde.lastChild.hidden = !lasna;
    if (lasna) kohde.lastChild.firstChild.style.width = Math.min(100, Math.round(100 * maara / lasna)) + '%';
    kohde.hidden = false;
};

A.tulokset = function (tila) {
    const ulos = A.el('div', 'tulokset');
    const auki = tila.tila === 'open';
    tila.kohdat.forEach(function (k) {
        const kortti = A.el('section', 'laatikko tulos', A.el('h2', '', k.otsikko));
        if (k.max > 1) kortti.appendChild(A.el('p', 'himmea', A.t('Up to {n} to be chosen', { n: k.max })));
        const eniten = Math.max.apply(null, [1].concat(k.vaihtoehdot.map(function (v) { return v.aanet; })));
        k.vaihtoehdot.forEach(function (v) {
            const nimi = A.el('span', 'nimi', v.nimi);
            if (v.merkinta) {
                nimi.appendChild(document.createTextNode(' '));
                nimi.appendChild(A.el('span', 'merkki ' + v.merkinta,
                    v.merkinta === 'tasan' ? A.t(auki ? 'Tied' : 'Tie') : auki ? A.t('Leading') : (k.max > 1 ? A.t('✓ Elected') : A.t('✓ Most votes'))));
            }
            const taytto = A.el('div');
            taytto.style.width = Math.round(100 * v.aanet / eniten) + '%';
            kortti.appendChild(A.el('div', 'tulosrivi' + (v.tyhja ? ' tyhja' : '') + (v.merkinta === 'valittu' ? ' valittu' : ''), [
                nimi, A.el('strong', '', v.aanet), A.el('div', 'palkki', taytto)
            ]));
        });
        if (k.tasatulos && !auki) kortti.appendChild(A.el('p', 'ilmoitus huomio', A.t('Tie for the last place. The meeting settles it.')));
        ulos.appendChild(kortti);
    });
    return ulos;
};

/** Äänestyssivun osoite ilman index.php:tä. */
A.osoite = function () {
    return location.origin + location.pathname.replace(/index\.php$/, '');
};

A.qr = function (teksti) {
    const q = qrcode(0, 'M');
    q.addData(teksti);
    q.make();
    const n = q.getModuleCount(), reuna = 4;
    let d = '';
    for (let y = 0; y < n; y++) {
        for (let x = 0; x < n; x++) {
            if (q.isDark(y, x)) d += 'M' + (x + reuna) + ' ' + (y + reuna) + 'h1v1h-1z';
        }
    }
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', '0 0 ' + (n + 2 * reuna) + ' ' + (n + 2 * reuna));
    svg.setAttribute('shape-rendering', 'crispEdges');
    svg.setAttribute('role', 'img');
    svg.setAttribute('aria-label', A.t('QR code to the voting page'));
    const tausta = document.createElementNS(ns, 'rect');
    tausta.setAttribute('width', '100%');
    tausta.setAttribute('height', '100%');
    tausta.setAttribute('fill', '#fff');
    const polku = document.createElementNS(ns, 'path');
    polku.setAttribute('d', d);
    svg.appendChild(tausta);
    svg.appendChild(polku);
    return svg;
};
