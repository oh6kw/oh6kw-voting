// Kokoustilan näyttö: osoite, äänestäneiden määrä ja tulokset.
'use strict';

(function () {
    const nakyma = document.getElementById('nakyma');
    let naytossa = '';
    A.pidaHereilla();
    A.live('tila', function (t) {
        if (!t.ok) return;
        document.getElementById('nimi').textContent = t.nimi;
        const avain = t.tila + ':' + (t.id || '');
        if (naytossa !== avain) {
            naytossa = avain;
            nakyma.replaceChildren();
            nakyma.className = 'tykki-' + t.tila;
            if (t.tila === 'closed') {
                const m = A.el('div', 'maara');
                nakyma.appendChild(m);
                nakyma.appendChild(A.tulokset(t));
            } else {
                const teksti = A.el('div', 'ohje', [
                    A.el('p', 'suuri', t.tila === 'open' ? A.t('Voting is open') : A.t('Waiting for a vote')),
                    A.el('p', '', t.tila === 'open' && t.tapa === 'koodi'
                        ? A.t('Scan the QR code on your own voting slip.') : A.t('Open your phone’s camera and point it at the code.')),
                    A.el('p', 'osoite', A.osoite().replace(/^https?:\/\//, '')),
                    A.el('div', 'maara')
                ]);
                const osat = [teksti];
                // Koodiäänestyksessä jokainen käyttää omaa lappuaan, joten yhteinen QR vain sekoittaisi.
                if (!(t.tila === 'open' && t.tapa === 'koodi')) osat.unshift(A.el('div', 'qr', A.qr(A.osoite())));
                nakyma.appendChild(A.el('div', 'kutsu', osat));
            }
        }
        if (t.tila !== 'none') A.maara(nakyma.querySelector('.maara'), t.maara, t.lasna);
    });
})();
