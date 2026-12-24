# Äänestysohjelma yhdistyksen kokouksiin

[English](README.md) · **Suomi** · [Svenska](README.sv.md)

Kokousväki äänestää omalla puhelimella, ja tulokset ilmestyvät, kun äänestys suljetaan. Ohjelma toimii omalla palvelimellasi ja tarvitsee vain PHP:n. Erillistä tietokantapalvelinta, tunnuksia äänestäjille tai asennuksia puhelimiin ei tarvita. Ohjelma tehtiin alun perin radiokerhon vuosikokoukseen.

![Puhelin: valinnat, ääni tallennettu, tulokset](docs/images/phone-fi.png)

*Puhelimella: tee valinnat, näe että ääni on tallennettu, ja katso tulokset, kun äänestys suljetaan. Kuvien nimet ovat keksittyjä.*

> **Sopii** yhdistysten, kerhojen ja taloyhtiöiden omiin kokouksiin, joissa järjestäjiin luotetaan. **Ei sovi virallisiin vaaleihin:** palvelimen ylläpitäjä voi aina muuttaa ohjelmaa ja tietokantaa.

## Ominaisuudet

- Useita kohtia samassa äänestyksessä, ja kohdassa voi valita usean, esim. enintään 3 hallituksen jäsentä
- Jokaisessa kohdassa on valmiina tyhjä ääni
- Kaikki näkevät ennen äänestämistä ja sen jälkeen, moniko on äänestänyt: ”12 / 25 äänestänyt”
- Tulokset näkyvät, kun äänestys suljetaan, ja tasatulos ilmoitetaan. Halutessasi tilanteen voi näyttää livenä jo äänestyksen aikana.
- Katkennut yhteys ei hukkaa ääntä eikä laske sitä kahdesti
- Toimii puhelimella, tabletilla ja tietokoneella
- Iso näyttö kokoustilaan ilman kirjautumista, arkisto ja tuloste pöytäkirjaan
- Englanti, suomi ja ruotsi. Jokainen äänestäjä voi valita oman kielensä.

## Kaksi tapaa äänestää

**Nimellä (oletus).** Äänestäjä kirjoittaa nimensä. Tämä on nopeaa, mutta kuka tahansa osoitteen tietävä voi kirjoittaa minkä nimen vain. Sopii kevyisiin äänestyksiin.

**Äänestyslapuilla.** Jokainen äänioikeutettu saa tulostetun lapun, jossa on QR-koodi. Yhdellä lapulla saa yhden äänen jokaisessa äänestyksessä, eikä ohjelma tallenna nimiä. Suositellaan virallisiin kokouksiin. Laput otetaan käyttöön asetuksella `'voting_slips' => true`.

![Tulostetut äänestyslaput ja QR-koodit](docs/images/slips-fi.png)

## Asennus

Tarvitset PHP 8.1:n tai uudemman, laajennukset `pdo_sqlite` ja `mbstring`, HTTPS:n sekä PHP:lle kirjoitusoikeuden `data/`-kansioon.

1. Kopioi tiedostot palvelimelle.
2. Avaa sivu selaimella ja valitse hallinnan salasana. Asennussivu antaa valmiin `config.php`-tiedoston.
3. Siirrä `config.php` samaan kansioon `index.php`:n kanssa.
4. Kirjaudu osoitteessa `?page=admin`.

Tietokanta syntyy itsestään `data/`-kansioon. Apachessa mukana tuleva `.htaccess` estää pääsyn siihen. **Nginx ei lue `.htaccess`-tiedostoa**, joten lisää palvelimen asetuksiin:

```nginx
location ~ /(data|app|lang)/ { deny all; }
```

Jos ohjelma on alikansiossa eikä sääntö tehoa, tarkista `location`-lohkojen järjestys. Voit myös siirtää tietokannan verkkokansion ulkopuolelle asetuksella `data_dir`.

## Kokouksen kulku

1. Jos käytät äänestyslappuja, tee ja tulosta ne, leikkaa ne irti ja sekoita. Anna jokaiselle äänioikeutetulle yksi, äläkä kirjaa, kuka sai minkäkin.
2. Valmistele äänestys hallinnassa ja syötä läsnä olevien äänioikeutettujen määrä. Valitse, näytetäänkö tilanne livenä. Se on oletuksena pois, ja henkilövaaleissa se kannattaa pitää pois.
3. Avaa kokoustilan näyttö, `?page=screen`.
4. Aloita äänestys. Lomake ilmestyy puhelimiin itsestään.
5. Sulje äänestys, kun kaikki ovat äänestäneet. Tulokset ilmestyvät puhelimiin ja näytölle.
6. Tulosta tulos pöytäkirjaan.
7. Poista henkilötiedot kokouksen jälkeen kohdasta ”Arkisto”.

Samat laput käyvät kokouksen kaikkiin äänestyksiin. Jos jollakulla ei ole puhelinta, hän voi äänestää toisen laitteella omalla lapullaan. Kadonneen lapun tilalle saa uuden hallinnasta.

![Hallinta, jossa on valmisteltu äänestys](docs/images/admin-fi.png)

Kokoustilan näyttö kertoo, mitä äänestetään, mitkä ovat vaihtoehdot, montako valitaan ja moniko on äänestänyt. Jos kohtia on useita, näyttö vaihtaa niitä vuorotellen:

![Kokoustilan näyttö äänestyksen aikana](docs/images/screen-open-fi.png)

Kun ”Näytä tilanne livenä” on päällä, näyttö kertoo äänimäärät ja johtajan jo äänestyksen aikana. Jo äänestäneet näkevät saman puhelimestaan. Valinnan voi vaihtaa hallinnassa myös kesken äänestyksen. Näytön näkee kuka tahansa, joka tietää sen osoitteen:

![Kokoustilan näyttö ja tilanne livenä](docs/images/screen-live-fi.png)

Kun äänestys suljetaan, palkit kasvavat ja tulos tulee näkyviin:

![Kokoustilan näyttö ja tulokset](docs/images/screen-results-fi.png)

## Asetukset

Kaikki asetukset ovat `config.php`:n alussa.

| Asetus | Mitä tekee |
|---|---|
| `admin_password_hash` | Hallinnan salasanan tiiviste |
| `language` | Oletuskieli: `en`, `fi` tai `sv` |
| `default_title` | Otsikko, kun äänestystä ei ole. Tyhjä = ”Äänestysjärjestelmä”. |
| `voting_slips` | `true` = äänestyslaput ovat käytettävissä. Oletus `false`. |
| `turnstile_enabled` | `true` = Cloudflare Turnstile hallinnan kirjautumiseen |
| `turnstile_site_key` | Turnstilen julkinen avain |
| `turnstile_secret_key` | Turnstilen salainen avain. Älä julkaise sitä. |
| `trusted_proxies` | Välityspalvelimen osoitteet. Jätä tyhjäksi, jos sellaista ei ole. |
| `ip_header` | Otsake, jossa on kävijän IP-osoite. Cloudflare: `CF-Connecting-IP`. |
| `timezone` | Aikavyöhyke |
| `max_questions` | Kohtia enintään yhdessä äänestyksessä |
| `data_dir` | Tietokannan kansio. Tyhjä = `data/`. |
| `poll_ms` | Kuinka usein puhelin tarkistaa tilanteen, millisekunteina |
| `poll_background_ms` | Sama, kun sivu on taustalla |

## Vaalisalaisuus ja tietoturva

- Äänet tallennetaan vain laskureihin. Yksittäistä äänestyslippua ei tallenneta.
- Äänestyslapuista tallennetaan vain tieto, että lappu on käytetty: ei nimeä, IP-osoitetta eikä aikaa.
- Nimiäänestyksessä tallennetaan nimi, IP-osoite ja aika, mutta ei valintoja.
- Lapun koodi on osoitteen `#`-osassa, joten se ei päädy palvelimen lokiin.
- Hallinnan kirjautuminen lukittuu 10 minuutiksi, kun samasta IP-osoitteesta tulee 10 väärää yritystä. Aseta välityspalvelimen takana `trusted_proxies`, tai yhden kävijän väärät salasanat voivat lukita kirjautumisen kaikilta.
- **Rajoitus:** joka pääsee lukemaan tietokantaa kesken äänestyksen, voi seurata laskureiden muuttumista ääni kerrallaan. Palvelimen oma loki kertoo lisäksi, milloin ja mistä IP-osoitteesta ääni lähetettiin, mutta ei valintoja.

## Päivitys

Kopioi uusi versio vanhan päälle. `config.php` ja tietokanta eivät ole paketissa, joten ne säilyvät. Varmuuskopioksi riittävät `config.php` ja `data/`-kansio. Muutokset on listattu englanniksi tiedostossa [CHANGELOG.md](CHANGELOG.md).

## Uuden kielen lisääminen

Kopioi `lang/fi.php`, käännä arvot ja lisää kieli luetteloon tiedostossa `app/kieli.php`. Koodin kommentit ja funktioiden nimet ovat suomeksi.

## Lisenssi

MIT, katso [LICENSE](LICENSE). Mukana on Kazuhiko Arasen [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) (MIT).
