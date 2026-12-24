// Äänestäjän sivu.
'use strict';

(function () {
    const nakyma = document.getElementById('nakyma');
    const viesti = document.getElementById('viesti');
    let tila = null;          // viimeisin tila palvelimelta
    let naytossa = '';        // mikä näkymä on piirretty, ettei lomaketta piirretä turhaan uudelleen
    let koodinTila = {};      // {avain, tulos}
    let tarkistus = false;    // ollaanko "Tarkista valintasi" -vaiheessa
    let lahetysKaynnissa = false;
    let heti = function () {};

    // ------------------------------------------------------------ koodi QR-lapusta
    // Koodi tulee osoitteen #-osassa. Selain ei lähetä sitä palvelimen lokeihin.
    function lueKoodiOsoitteesta() {
        const m = /^#k=([A-Za-z0-9-]{4,24})$/.exec(location.hash);
        if (!m) return;
        const tallessa = A.muisti.aseta('koodi', siisti(m[1]));
        if (tallessa) history.replaceState(null, '', location.pathname);
        tarkistus = false;
        naytossa = '';
    }
    function siisti(k) { return k.toUpperCase().replace(/[^A-Z0-9]/g, ''); }

    // ------------------------------------------------------------ tilan valinta
    function onAanestetty() {
        const a = A.muisti.hae('aanestetty');
        return !!a && a.id === tila.id && (tila.tapa !== 'koodi' || a.koodi === A.muisti.hae('koodi'));
    }
    function luonnos() {
        const l = A.muisti.hae('luonnos');
        return l && l.id === tila.id ? l : { id: tila.id, nimi: A.muisti.hae('nimi') || '', valinnat: {} };
    }

    function paivita() {
        if (!tila) return;
        document.getElementById('nimi').textContent = tila.nimi;
        const maara = document.getElementById('maara');
        if (tila.tila === 'none') maara.hidden = true; else A.maara(maara, tila.maara, tila.lasna);

        // Kesken jäänyt lähetys menee kaiken edelle, myös sivun uudelleenlatauksen jälkeen.
        if (A.muisti.hae('lahetys')) { nayta('lahetys', piirraLahetys); laheta(); return; }
        if (tila.tila === 'none') return nayta('odota', piirraOdota);
        if (tila.tila === 'closed') return nayta('tulos:' + tila.id, function () { return [A.tulokset(tila)]; });
        if (onAanestetty()) { nayta('kiitos:' + tila.id + !!tila.live, piirraKiitos); haeTilanne(); return; }
        if (tila.tapa === 'koodi') {
            const koodi = A.muisti.hae('koodi');
            if (!koodi) return nayta('koodi', piirraKoodi);
            const avain = tila.id + '|' + koodi;
            if (koodinTila.avain !== avain) { nayta('tarkistetaan', piirraTarkistetaan); tarkistaKoodi(avain, koodi); return; }
            if (koodinTila.tulos === 'kaytetty') { nayta('kaytetty:' + avain + !!tila.live, piirraKaytetty); haeTilanne(); return; }
        }
        nayta((tarkistus ? 'tarkista:' : 'lomake:') + tila.id, tarkistus ? piirraTarkista : piirraLomake);
    }
    function nayta(avain, piirra) {
        if (naytossa === avain) return;
        const eka = naytossa === '';
        naytossa = avain;
        nakyma.replaceChildren.apply(nakyma, piirra());
        if (!eka) window.scrollTo(0, 0);
    }
    function ilmoita(teksti, tyyppi) {
        viesti.replaceChildren();
        if (teksti) {
            viesti.appendChild(A.el('p', 'ilmoitus ' + (tyyppi || 'huono'), teksti));
            window.scrollTo(0, 0);
        }
    }
    function nappi(teksti, luokka, toiminto) {
        const n = A.el('button', 'nappi ' + (luokka || ''), teksti);
        n.type = 'button';
        n.addEventListener('click', toiminto);
        return n;
    }

    // ------------------------------------------------------------ näkymät
    function piirraOdota() {
        return [A.el('div', 'laatikko keski', [
            A.el('h2', '', A.t('Waiting for a vote')),
            A.el('p', '', A.t('The form appears here automatically when voting starts. Keep this page open.'))
        ])];
    }
    function piirraKiitos() {
        const osat = [
            A.el('div', 'iso-ok', '✓'),
            A.el('h2', '', A.t('Your vote has been saved')),
            A.el('p', '', A.t('The results appear here when voting closes.'))
        ];
        if (tila.tapa === 'koodi') osat.push(nappi(A.t('Vote with another slip'), 'harmaa', vaihdaLappu));
        return [A.el('div', 'laatikko keski', osat), A.el('div', 'livetilanne')];
    }
    function piirraKaytetty() {
        return [A.el('div', 'laatikko keski', [
            A.el('h2', '', A.t('This slip has already been used')),
            A.el('p', '', A.t('Each slip works once in every vote. The results appear here when voting closes.')),
            nappi(A.t('Vote with another slip'), 'harmaa', vaihdaLappu)
        ]), A.el('div', 'livetilanne')];
    }
    // Tilanne näytetään vasta oman äänen jälkeen, ja vain jos se on valittu hallinnassa.
    let tilannePyynto = false;
    async function haeTilanne() {
        if (!tila.live || tilannePyynto) return;
        tilannePyynto = true;
        try {
            const t = await A.pyynto('naytto');
            const kohde = nakyma.querySelector('.livetilanne');
            const sisalto = JSON.stringify([t.id, t.kohdat]);
            if (kohde && t.live && t.id === tila.id && kohde.dataset.sisalto !== sisalto) {
                kohde.dataset.sisalto = sisalto;
                kohde.replaceChildren(A.el('h2', 'keski', A.t('The standings now')), A.tulokset(t));
            }
        } catch (e) { /* seuraava live-päivitys yrittää uudelleen */ }
        tilannePyynto = false;
    }
    function piirraTarkistetaan() {
        return [A.el('p', 'laatikko keski himmea', A.t('Checking the voting slip…'))];
    }
    function vaihdaLappu() {
        A.muisti.poista('koodi');
        A.muisti.poista('luonnos');
        tarkistus = false;
        ilmoita('');
        paivita();
    }

    function piirraKoodi() {
        const kentta = A.el('input', 'koodikentta');
        kentta.type = 'text';
        kentta.id = 'koodikentta';
        kentta.placeholder = 'ABCD-2345';
        kentta.maxLength = 12;
        ['autocomplete', 'autocorrect'].forEach(function (a) { kentta.setAttribute(a, 'off'); });
        kentta.setAttribute('autocapitalize', 'characters');
        kentta.spellcheck = false;
        const otsikko = A.el('label', '', A.t('Or type the code on the slip'));
        otsikko.htmlFor = kentta.id;
        const lomake = A.el('form', 'laatikko', [
            A.el('h2', '', A.t('Voting is open')),
            A.el('p', '', A.t('Scan the QR code on your voting slip with your phone’s camera.')),
            otsikko, kentta, A.el('button', 'nappi', A.t('Continue'))
        ]);
        lomake.addEventListener('submit', function (ev) {
            ev.preventDefault();
            const k = siisti(kentta.value);
            if (k.length !== 8) { ilmoita(A.t('The code has 8 characters. Check it on the slip.')); return; }
            ilmoita('');
            koodinTila = {};
            A.muisti.aseta('koodi', k);
            paivita();
        });
        return [lomake];
    }

    let koodiPyynto = false;
    async function tarkistaKoodi(avain, koodi) {
        if (koodiPyynto) return;
        koodiPyynto = true;
        try {
            const v = await A.pyynto('koodi', { koodi: koodi });
            if (v.koodi === 'ei_kelpaa') {
                if (A.muisti.hae('koodi') === koodi) A.muisti.poista('koodi');
                ilmoita(A.t('The code is not valid. Check it on the slip or ask for a new slip.'));
            } else if (v.koodi && tila && v.id === tila.id) {
                koodinTila = { avain: avain, tulos: v.koodi };
            }
        } catch (e) { /* seuraava live-päivitys yrittää uudelleen */
            koodiPyynto = false;
            return;
        }
        koodiPyynto = false;
        paivita();
    }

    function piirraLomake() {
        const l = luonnos();
        const lomake = A.el('form');
        lomake.noValidate = true;
        function tallenna() { A.muisti.aseta('luonnos', l); }

        if (tila.tapa === 'nimi') {
            const kentta = A.el('input');
            kentta.type = 'text';
            kentta.id = 'aanestajanNimi';
            kentta.maxLength = 120;
            kentta.autocomplete = 'name';
            kentta.value = l.nimi;
            kentta.addEventListener('input', function () { l.nimi = kentta.value; tallenna(); });
            const otsikko = A.el('label', '', A.t('Your first and last name'));
            otsikko.htmlFor = kentta.id;
            lomake.appendChild(A.el('div', 'laatikko', [otsikko, kentta]));
        }

        const kohdat = A.el('div', 'kohdat' + (tila.kohdat.length === 1 ? ' yksi' : ''));
        const valmiina = A.el('p', 'valmiina');
        valmiina.setAttribute('aria-live', 'polite');
        function paivitaValmiina() {
            valmiina.textContent = A.t('{n} / {max} questions answered', {
                n: tila.kohdat.filter(function (k) { return (l.valinnat[k.id] || []).length; }).length, max: tila.kohdat.length
            });
        }
        tila.kohdat.forEach(function (k) {
            const kortti = A.el('fieldset', 'laatikko kysymys', A.el('legend', '', k.otsikko));
            kortti.id = 'kohta' + k.id;
            const laskuri = A.el('p', 'laskuri');
            laskuri.setAttribute('aria-live', 'polite');
            kortti.appendChild(k.max > 1 ? laskuri : A.el('p', 'laskuri', A.t('Choose one')));
            const lista = A.el('div', 'vaihtoehdot');
            kortti.appendChild(lista);
            const kentat = k.vaihtoehdot.map(function (v) {
                const kentta = A.el('input');
                kentta.type = k.max > 1 ? 'checkbox' : 'radio';
                kentta.name = 'k' + k.id;
                kentta.checked = (l.valinnat[k.id] || []).indexOf(v.id) >= 0;
                lista.appendChild(A.el('label', 'valinta' + (v.tyhja ? ' tyhja' : ''), [kentta, A.el('span', '', v.nimi)]));
                return { kentta: kentta, v: v };
            });
            function paivitaKohta(muutettu) {
                if (muutettu && muutettu.kentta.checked) {
                    // Tyhjä ääni ja ehdokkaat sulkevat toisensa pois.
                    kentat.forEach(function (x) {
                        if (x !== muutettu && (muutettu.v.tyhja || x.v.tyhja)) x.kentta.checked = false;
                    });
                }
                const valitut = kentat.filter(function (x) { return x.kentta.checked; });
                const ehdokkaita = valitut.filter(function (x) { return !x.v.tyhja; }).length;
                if (k.max > 1) {
                    const taynna = ehdokkaita >= k.max;
                    kentat.forEach(function (x) { x.kentta.disabled = taynna && !x.kentta.checked && !x.v.tyhja; });
                    laskuri.textContent = A.t('Choose up to {max} · {n} / {max} selected', { max: k.max, n: ehdokkaita });
                }
                kentat.forEach(function (x) {
                    x.kentta.parentNode.classList.toggle('valittu-nyt', x.kentta.checked);
                    x.kentta.parentNode.classList.toggle('estetty', x.kentta.disabled);
                });
                if (muutettu) {
                    l.valinnat[k.id] = valitut.map(function (x) { return x.v.id; });
                    kortti.classList.remove('puuttuu');
                    tallenna();
                    paivitaValmiina();
                }
            }
            kentat.forEach(function (x) { x.kentta.addEventListener('change', function () { paivitaKohta(x); }); });
            paivitaKohta(null);
            kohdat.appendChild(kortti);
        });
        lomake.appendChild(kohdat);

        paivitaValmiina();
        lomake.appendChild(A.el('div', 'alapalkki', A.el('div', 'alarivi', [
            valmiina, A.el('button', 'nappi iso', A.t('Review choices'))
        ])));
        lomake.addEventListener('submit', function (ev) {
            ev.preventDefault();
            if (tila.tapa === 'nimi' && !/[A-Za-zÀ-ž0-9]/.test(l.nimi)) {
                ilmoita(A.t('Enter your name.'));
                return;
            }
            const puuttuvat = tila.kohdat.filter(function (k) { return !(l.valinnat[k.id] || []).length; });
            if (puuttuvat.length) {
                puuttuvat.forEach(function (k) { document.getElementById('kohta' + k.id).classList.add('puuttuu'); });
                ilmoita(A.t('Answer every question. You can also cast a blank vote.'));
                document.getElementById('kohta' + puuttuvat[0].id).scrollIntoView({ block: 'center' });
                return;
            }
            ilmoita('');
            tarkistus = true;
            paivita();
        });
        return [lomake];
    }

    function piirraTarkista() {
        const l = luonnos();
        const kortti = A.el('div', 'laatikko', A.el('h2', '', A.t('Review your choices')));
        if (tila.tapa === 'nimi') kortti.appendChild(A.el('p', '', [A.t('Name') + ': ', A.el('strong', '', l.nimi)]));
        const lista = A.el('dl');
        tila.kohdat.forEach(function (k) {
            lista.appendChild(A.el('dt', '', k.otsikko));
            k.vaihtoehdot.forEach(function (v) {
                if ((l.valinnat[k.id] || []).indexOf(v.id) >= 0) lista.appendChild(A.el('dd', '', v.nimi));
            });
        });
        kortti.appendChild(lista);
        kortti.appendChild(A.el('p', 'himmea', A.t('A submitted vote cannot be changed.')));
        kortti.appendChild(nappi(A.t('Submit vote'), 'iso', function () {
            const tavut = new Uint8Array(16);
            crypto.getRandomValues(tavut);
            // Ääni talletetaan ensin puhelimeen. Kuitin ansiosta sen voi lähettää
            // uudelleen ilman, että se lasketaan kahdesti.
            A.muisti.aseta('lahetys', {
                id: tila.id,
                kuitti: Array.from(tavut, function (t) { return ('0' + t.toString(16)).slice(-2); }).join(''),
                nimi: tila.tapa === 'nimi' ? l.nimi : '',
                koodi: tila.tapa === 'koodi' ? A.muisti.hae('koodi') : '',
                valinnat: l.valinnat
            });
            paivita();
        }));
        kortti.appendChild(nappi(A.t('Change choices'), 'harmaa', function () { tarkistus = false; paivita(); }));
        return [kortti];
    }

    function piirraLahetys() {
        const p = A.el('p', '', A.t('One moment.'));
        p.id = 'lahetysTeksti';
        return [A.el('div', 'laatikko keski', [A.el('div', 'pyorija'), A.el('h2', '', A.t('Sending your vote…')), p])];
    }

    async function laheta() {
        if (lahetysKaynnissa) return;
        lahetysKaynnissa = true;
        let yritys = 0;
        for (;;) {
            const paketti = A.muisti.hae('lahetys');
            if (!paketti) break; // toinen välilehti ehti hoitaa sen
            try {
                const v = await A.pyynto('aanesta', paketti);
                A.muisti.poista('lahetys');
                tarkistus = false;
                koodinTila = {};
                if (v.ok) {
                    ilmoita('');
                    A.muisti.poista('luonnos');
                    // Seuraavassa äänestyksessä nimi on valmiina.
                    if (paketti.nimi) A.muisti.aseta('nimi', paketti.nimi);
                    A.muisti.aseta('aanestetty', { id: paketti.id, koodi: paketti.koodi });
                } else {
                    // Palvelin hylkäsi äänen varmasti, joten lomakkeelle voi palata.
                    ilmoita(v.virhe || A.t('The vote was not saved.'));
                    if (v.tunnus === 'koodi') A.muisti.poista('koodi');
                }
                break;
            } catch (e) {
                yritys++;
                const p = document.getElementById('lahetysTeksti');
                if (p) p.textContent = A.t('The connection is unstable. We keep trying automatically until your vote arrives. Keep this page open.');
                await new Promise(function (jatka) { setTimeout(jatka, Math.min(5000, 1000 * yritys)); });
            }
        }
        lahetysKaynnissa = false;
        paivita();
        heti();
    }

    // ------------------------------------------------------------ käynnistys
    lueKoodiOsoitteesta();
    window.addEventListener('hashchange', function () { lueKoodiOsoitteesta(); ilmoita(''); paivita(); });
    A.pidaHereilla();
    let edellinen = '';
    heti = A.live('tila', function (uusi) {
        if (!uusi.ok) return;
        const avain = uusi.tila + ':' + (uusi.id || '');
        if (edellinen && edellinen !== avain) {
            tarkistus = false;
            if (uusi.tila === 'open') ilmoita('');
        }
        edellinen = avain;
        tila = uusi;
        paivita();
    });
})();
