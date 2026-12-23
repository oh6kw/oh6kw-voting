# Äänestysjärjestelmä yhdistyksen kokouksiin

Kevyt PHP-ohjelma, jolla kokousväki äänestää omalla puhelimella. Alun perin tehty radiokerhon vuosikokoukseen.

*In English: [README.md](README.md)*

> **Mihin tämä sopii:** yhdistysten, kerhojen ja taloyhtiöiden omiin kokouksiin, joissa järjestäjiin luotetaan.
> **Mihin ei:** virallisiin vaaleihin. Palvelimen ylläpitäjä pystyy aina halutessaan muuttamaan ohjelmaa ja tietokantaa.

## Ominaisuudet

- Äänestys nimellä tai koodilapuilla (QR-koodi, yksi ääni per lappu), kun `voting_slips` on päällä
- Useita kohtia samassa äänestyksessä, ja kohdassa voi valita usean henkilön
- Äänestäneiden määrä näkyy kaikille ennen äänestämistä ja sen jälkeen, esim. "12 / 25 äänestänyt"
- Tulokset näkyvät vasta, kun äänestys suljetaan. Tasatulos ilmoitetaan.
- Katkennut yhteys ei hukkaa ääntä eikä laske sitä kahdesti
- Kielet: englanti (oletus), suomi ja ruotsi
- Näyttö kokoustilaan, arkisto ja tuloste pöytäkirjan liitteeksi

## Vaatimukset

- PHP 8.1 tai uudempi, laajennukset `pdo_sqlite` ja `mbstring`
- HTTPS
- PHP:llä kirjoitusoikeus `data/`-kansioon

## Asennus

1. Kopioi tiedostot palvelimelle.
2. Avaa sivu selaimella ja valitse hallinnan salasana. Saat valmiin `config.php`-tiedoston.
3. Siirrä `config.php` samaan kansioon `index.php`:n kanssa.
4. Oletuskielen voi vaihtaa asetuksella `'language' => 'fi'`.
5. Kirjaudu osoitteessa `?page=admin`.

Tietokanta syntyy itsestään `data/`-kansioon. Tiedoston nimi on satunnainen, ja `.htaccess` estää lataamisen Apachessa.
**Nginx ei lue `.htaccess`-tiedostoa.** Lisää palvelimen asetuksiin:

```nginx
location ~ /(data|app|lang)/ { deny all; }
```

Vaihtoehtoisesti siirrä tietokanta verkkokansion ulkopuolelle asetuksella `data_dir`.

### Välityspalvelimen takana

Jos sivusto on Nginx Proxy Managerin, Cloudflaren tai vastaavan takana, aseta `trusted_proxies`. Muuten kaikilla näkyy sama IP, ja yhden kävijän väärät salasanat lukitsevat kirjautumisen kaikilta 10 minuutiksi.

## Kokouksen kulku

Ohje on koodilapuille, joita suositellaan virallisiin kokouksiin. Ota ne käyttöön asetuksella `'voting_slips' => true`. Kevyessä nimiäänestyksessä ohita kohdat 1 ja 2.

1. **Ennen kokousta:** tee ja tulosta äänestyslaput, leikkaa ne irti ja sekoita.
2. **Ovella:** jokainen äänioikeutettu saa yhden lapun. Älä kirjaa, kuka sai minkäkin.
3. Avaa kokoustilan näyttö (`?page=screen`).
4. Valmistele äänestys, syötä läsnä olevien määrä ja aloita.
5. Sulje äänestys, kun kaikki ovat äänestäneet. Tulokset ilmestyvät puhelimiin ja näytölle.
6. Tulosta tulos pöytäkirjan liitteeksi.
7. **Kokouksen jälkeen:** poista henkilötiedot arkiston kohdasta "Henkilötiedot".

Samat laput käyvät kokouksen kaikkiin äänestyksiin. Jos jollakulla ei ole puhelinta, hän voi äänestää toisen laitteella omalla lapullaan.

## Vaalisalaisuus

- Äänet tallennetaan vain laskureihin. Yksittäistä äänestyslippua ei tallenneta.
- Koodiäänestyksessä tallennetaan tieto, että lappu on käytetty. Nimeä, IP-osoitetta ja kellonaikaa ei tallenneta.
- Nimiäänestyksessä tallennetaan nimi, IP-osoite ja kellonaika, mutta ei valintoja. Kuka tahansa voi kirjoittaa toisen nimen.
- Koodi on osoitteen `#`-osassa, joten se ei päädy web-palvelimen lokiin.
- Rajoitus: joka pääsee lukemaan tietokantaa kesken äänestyksen, voi seurata laskureiden muuttumista ääni kerrallaan. Web-palvelimen oma loki kertoo lisäksi, mistä IP-osoitteesta ja milloin ääni lähetettiin, mutta ei valintoja.

## Päivitys

Pura uusi versio vanhan päälle. `config.php` ja tietokanta eivät ole paketissa, joten ne säilyvät. Varmuuskopioksi riittää `config.php` ja `data/`-kansio.

## Lisenssi

MIT, ks. [LICENSE](LICENSE). Mukana on Kazuhiko Arasen [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) (MIT).
