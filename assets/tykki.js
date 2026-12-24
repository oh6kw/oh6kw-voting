// Kokoustilan näyttö: mitä äänestetään, vaihtoehdot, äänestäneiden määrä ja lopuksi tulos.
'use strict';

(function () {
    const VAIHTO_MS = 12000; // Jos kohtia on monta, näyttö vaihtaa niitä vuorotellen.
    const nakyma = document.getElementById('nakyma');
    const sivut = document.getElementById('sivut');
    const tilanne = document.getElementById('tilanne');
    let tila = null, avain = '', kohta = 0, naytossa = '', kello = null;

    // ------------------------------------------------------------ osat
    function pituus(teksti, raja1, raja2) {
        return teksti.length > raja2 ? 'tosipitka' : teksti.length > raja1 ? 'pitka' : '';
    }
    function osoite() { return A.osoite().replace(/^https?:\/\//, '').replace(/\/$/, ''); }
    function kutsukortti() {
        return A.el('div', 'kutsukortti', [
            A.qr(A.osoite()), A.el('p', '', A.t('Vote with your phone')),
            A.el('p', 'osoite' + (osoite().length > 22 ? ' pitka' : ''), osoite())
        ]);
    }
    function otsikko(k, selite) {
        return A.el('div', '', [A.el('h2', pituus(k.otsikko, 26, 70), k.otsikko), A.el('p', 'montako', selite)]);
    }
    function montako(k) {
        const n = k.vaihtoehdot.filter(function (v) { return !v.tyhja; }).length;
        return A.t(k.max > 1 ? 'Up to {n} to be chosen' : '{n} to be chosen', { n: k.max })
            + ' · ' + (n === 1 ? A.t('1 option') : A.t('{n} options', { n: n }));
    }
    function rivit(luokka, lapset, palstat) {
        const r = A.el('div', 'rivit ' + luokka, lapset);
        r.style.setProperty('--palstat', palstat);
        return r;
    }
    function pylvas(v) {
        const e = A.el('div', '', [
            A.el('div', '', [A.el('span', 'nimi', v.nimi), A.el('span', 'merkki'), A.el('span', 'luku')]),
            A.el('div', 'palkki', A.el('div'))
        ]);
        e.dataset.id = v.id;
        e.lastChild.firstChild.style.width = '0';
        return e;
    }

    // ------------------------------------------------------------ näkymät
    function piirraOdota() {
        return A.el('div', 'nayttama odottaa', [
            A.el('div', '', [
                A.el('h2', '', A.t('Voting starts soon')),
                A.el('p', 'montako', A.t('Open your phone’s camera and point it at the code.'))
            ]),
            kutsukortti()
        ]);
    }
    function piirraAuki(k) {
        const n = k.vaihtoehdot.length;
        const lista = tila.live
            ? rivit('palkit', k.vaihtoehdot.map(pylvas), n > 8 ? 2 : 1)
            : rivit('', k.vaihtoehdot.map(function (v) { return A.el('div', 'ehdokas' + (v.tyhja ? ' tyhja' : ''), v.nimi); }),
                n > 19 ? 3 : n > 6 ? 2 : 1);
        // Koodiäänestyksessä jokainen käyttää omaa lappuaan, joten yhteinen QR vain sekoittaisi.
        const ohje = tila.tapa === 'koodi'
            ? A.el('div', 'lappukortti', [A.el('strong', '', A.t('Vote with your own slip')),
                A.t('Scan the QR code on your voting slip with your phone’s camera.')])
            : kutsukortti();
        return A.el('div', 'nayttama auki' + (tila.live ? ' live' : ''), [
            A.el('div', 'paa', [otsikko(k, montako(k)), A.el('div', 'alue', lista)]),
            A.el('div', 'sivupalsta', [ohje, A.el('div', 'aanestaneet', [
                A.el('span', 'iso'), A.el('span', 'selite', A.t('voted')), A.el('div', 'palkki', A.el('div'))
            ])])
        ]);
    }
    function piirraTulos(k) {
        const n = k.vaihtoehdot.length;
        const voittaja = k.max === 1 && k.vaihtoehdot.filter(function (v) { return v.merkinta === 'valittu'; })[0];
        const alue = A.el('div', 'alue', rivit('palkit', k.vaihtoehdot.map(pylvas), n > (voittaja ? 9 : 7) ? 2 : 1));
        const osat = [otsikko(k, k.max > 1 ? A.t('Up to {n} to be chosen', { n: k.max }) : A.t('Result'))];
        if (voittaja) {
            osat.push(A.el('div', 'voitto', [
                A.el('div', 'voittaja', [
                    A.el('span', '', A.t('✓ Most votes')),
                    A.el('strong', pituus(voittaja.nimi, 22, 50), voittaja.nimi),
                    A.el('span', '', voittaja.aanet === 1 ? A.t('1 vote') : A.t('{n} votes', { n: voittaja.aanet }))
                ]), alue
            ]));
        } else {
            osat.push(alue);
        }
        if (k.tasatulos) osat.push(A.el('p', 'tasailmoitus', A.t('Tie for the last place. The meeting settles it.')));
        return A.el('div', 'nayttama', osat);
    }

    // ------------------------------------------------------------ päivitys
    /** Äänimäärät ja palkit. Rivit liukuvat uusille paikoilleen, kun järjestys vaihtuu. */
    function paivitaPalkit(k) {
        const lista = nakyma.querySelector('.palkit');
        if (!lista) return;
        const auki = tila.tila === 'open';
        const eniten = Math.max.apply(null, [1].concat(k.vaihtoehdot.map(function (v) { return v.aanet; })));
        const vanhat = {};
        Array.from(lista.children).forEach(function (e) { vanhat[e.dataset.id] = { e: e, r: e.getBoundingClientRect() }; });
        k.vaihtoehdot.forEach(function (v, i) {
            const e = vanhat[v.id].e;
            e.className = 'pylvas' + (v.tyhja ? ' tyhja' : '') + (v.merkinta ? ' ' + v.merkinta : '');
            e.querySelector('.luku').textContent = v.aanet;
            e.querySelector('.merkki').textContent = !v.merkinta ? '' : v.merkinta === 'tasan' ? A.t('Tied')
                : auki ? A.t('Leading') : k.max > 1 ? A.t('✓ Elected') : '';
            e.querySelector('.palkki div').style.width = 100 * v.aanet / eniten + '%';
            if (lista.children[i] !== e) lista.insertBefore(e, lista.children[i]);
        });
        mahduta();
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        k.vaihtoehdot.forEach(function (v) {
            const o = vanhat[v.id], r = o.e.getBoundingClientRect();
            const dx = o.r.left - r.left, dy = o.r.top - r.top;
            if ((dx || dy) && o.e.animate) {
                o.e.animate([{ transform: 'translate(' + dx + 'px,' + dy + 'px)' }, { transform: 'none' }], { duration: 700, easing: 'ease-in-out' });
            }
        });
    }
    function paivitaMaara() {
        const m = nakyma.querySelector('.aanestaneet');
        if (!m) return;
        m.querySelector('.iso').textContent = tila.lasna ? tila.maara + ' / ' + tila.lasna : tila.maara;
        m.querySelector('.palkki').hidden = !tila.lasna;
        if (tila.lasna) m.querySelector('.palkki div').style.width = Math.min(100, 100 * tila.maara / tila.lasna) + '%';
    }
    /** Pienentää rivejä, kunnes kaikki mahtuvat ruudulle. Pystyruudulla sivua saa vierittää. */
    function mahduta() {
        const alue = nakyma.querySelector('.alue');
        if (!alue) return;
        const lista = alue.firstChild;
        let k = 1;
        nakyma.style.setProperty('--k', k);
        if (getComputedStyle(document.body).overflowY !== 'hidden') return;
        while (k > 0.25 && lista.offsetHeight > alue.clientHeight) {
            k -= 0.03;
            nakyma.style.setProperty('--k', k);
        }
    }
    function piirra() {
        if (!tila) return;
        const k = tila.tila === 'none' ? null : tila.kohdat[kohta];
        const uusi = avain + ':' + kohta + ':' + !!tila.live;
        if (naytossa !== uusi) {
            naytossa = uusi;
            nakyma.replaceChildren(!k ? piirraOdota() : tila.tila === 'open' ? piirraAuki(k) : piirraTulos(k));
            mahduta();
            // Selain piirtää palkit ensin tyhjinä, jotta ne kasvavat näkyvästi.
            void nakyma.offsetHeight;
            piirraYlapalkki();
        }
        if (k && 'aanet' in k.vaihtoehdot[0]) paivitaPalkit(k);
        paivitaMaara();
    }
    function piirraYlapalkki() {
        const n = tila.tila === 'none' ? 0 : tila.kohdat.length;
        sivut.hidden = n < 2;
        if (n < 2) return;
        const osat = n > 8 ? [] : tila.kohdat.map(function (k, i) { return A.el('i', i === kohta ? 'nyt' : ''); });
        osat.push(A.el('span', '', A.t('Question {n} / {max}', { n: kohta + 1, max: n })));
        sivut.replaceChildren.apply(sivut, osat);
    }
    function paivitaTilanne() {
        let teksti = A.t('Waiting for a vote');
        if (tila.tila === 'open') teksti = A.t('Voting is open') + (tila.live ? ' · ' + A.t('live standings') : '');
        if (tila.tila === 'closed') {
            teksti = A.t('Voting has ended') + ' · ' + A.t('{n} voted', { n: tila.lasna ? tila.maara + ' / ' + tila.lasna : tila.maara });
        }
        tilanne.className = 'tilanne ' + tila.tila;
        if (tilanne.textContent !== teksti) tilanne.textContent = teksti;
    }

    A.pidaHereilla();
    window.addEventListener('resize', mahduta);
    A.live('naytto', function (t) {
        if (!t.ok) return;
        tila = t;
        document.getElementById('nimi').textContent = t.nimi;
        const uusi = t.tila + ':' + (t.id || '');
        if (avain !== uusi) {
            avain = uusi;
            kohta = 0;
            clearInterval(kello);
            if (t.tila !== 'none' && t.kohdat.length > 1) {
                kello = setInterval(function () { kohta = (kohta + 1) % tila.kohdat.length; piirra(); }, VAIHTO_MS);
            }
        }
        paivitaTilanne();
        piirra();
    });
})();
