# Röstningsprogram för föreningsmöten

[English](README.md) · [Suomi](README.fi.md) · **Svenska**

Mötesdeltagarna röstar med sina egna telefoner och resultatet visas när omröstningen stängs. Programmet körs på din egen webbserver och kräver bara PHP. Det behövs ingen databasserver, inga konton för väljarna och ingenting att installera i telefonerna. Programmet gjordes ursprungligen för en radioklubbs årsmöte.

![Telefon: val, rösten sparad, resultat](docs/images/phone-sv.png)

*I telefonen: gör dina val, se att rösten har sparats och se resultatet när omröstningen stängs. Namnen i bilderna är påhittade.*

> **Passar för** interna möten i föreningar, klubbar och bostadsaktiebolag där man litar på arrangörerna. **Passar inte för officiella val:** den som sköter servern kan alltid ändra programmet och databasen.

## Funktioner

- Flera frågor i samma omröstning och flera val per fråga, till exempel högst 3 styrelsemedlemmar
- Alternativet blank röst läggs till i varje fråga
- Alla ser hur många som har röstat, både före och efter att de själva röstat: ”12 / 25 har röstat”
- Resultatet visas när omröstningen stängs, och lika röstetal påpekas. Om du vill kan ställningen visas live under omröstningen.
- Ett avbrott i anslutningen gör varken att rösten försvinner eller att den räknas två gånger
- Fungerar på telefon, surfplatta och dator
- Stor skärm för möteslokalen utan inloggning, arkiv och utskrift till protokollet
- Engelska, finska och svenska. Varje väljare kan välja sitt eget språk.

## Två sätt att rösta

**Med namn (standard).** Väljaren skriver sitt namn. Det går snabbt, men vem som helst som känner till adressen kan skriva vilket namn som helst. Använd det för informella omröstningar.

**Med röstsedlar.** Varje röstberättigad får en utskriven sedel med en QR-kod. Varje sedel ger en röst i varje omröstning och programmet sparar inga namn. Rekommenderas för formella möten. Aktivera med `'voting_slips' => true`.

![Utskrivna röstsedlar med QR-koder](docs/images/slips-sv.png)

## Installation

Du behöver PHP 8.1 eller nyare med `pdo_sqlite` och `mbstring`, HTTPS samt skrivrättighet för PHP till mappen `data/`.

1. Kopiera filerna till servern.
2. Öppna sidan i webbläsaren och välj administratörslösenord. Installationssidan ger dig en färdig `config.php`.
3. Ladda upp `config.php` till samma mapp som `index.php`.
4. Logga in på `?page=admin`.

Databasen skapas automatiskt i `data/`. I Apache blockerar den medföljande `.htaccess` åtkomsten till den. **Nginx läser inte `.htaccess`**, så lägg till detta i serverns konfiguration:

```nginx
location ~ /(data|app|lang)/ { deny all; }
```

Om programmet ligger i en undermapp och regeln inte fungerar, kontrollera ordningen på dina `location`-block. Du kan också flytta databasen utanför webbmappen med `data_dir`.

## Så genomförs ett möte

1. Om du använder röstsedlar, gör och skriv ut dem, klipp isär dem och blanda dem. Ge en till varje röstberättigad och anteckna inte vem som fick vilken.
2. Förbered omröstningen i administrationen och ange antalet närvarande röstberättigade. Välj om ställningen ska visas live. Det är avstängt som standard och bör vara av vid personval.
3. Öppna skärmen för möteslokalen, `?page=screen`.
4. Starta omröstningen. Formuläret visas i telefonerna automatiskt.
5. Stäng omröstningen när alla har röstat. Resultatet visas i telefonerna och på skärmen.
6. Skriv ut resultatet till protokollet.
7. Ta bort personuppgifterna efter mötet under ”Arkiv”.

Samma sedlar gäller i mötets alla omröstningar. Den som saknar telefon kan rösta på någon annans enhet med sin egen sedel. En borttappad sedel kan ersättas i administrationen.

![Administrationen med en förberedd omröstning](docs/images/admin-sv.png)

Skärmen i möteslokalen visar frågan, alternativen, hur många som väljs och hur många som har röstat. Om det finns flera frågor växlar skärmen mellan dem:

![Skärmen i möteslokalen under omröstningen](docs/images/screen-open-sv.png)

När ”Visa ställningen live” är på visar skärmen rösterna och ledaren redan under omröstningen. De som redan har röstat ser samma sak i telefonen. Valet kan ändras i administrationen medan omröstningen pågår. Alla som känner till skärmens adress kan se den:

![Skärmen i möteslokalen med ställningen live](docs/images/screen-live-sv.png)

När omröstningen stängs växer staplarna och resultatet visas:

![Skärmen i möteslokalen med resultatet](docs/images/screen-results-sv.png)

## Inställningar

Alla inställningar finns i början av `config.php`.

| Inställning | Vad den gör |
|---|---|
| `admin_password_hash` | Hash av administratörslösenordet |
| `language` | Standardspråk: `en`, `fi` eller `sv` |
| `default_title` | Rubrik när ingen omröstning pågår. Tomt = ”Omröstning”. |
| `voting_slips` | `true` = röstsedlar kan användas. Standard `false`. |
| `turnstile_enabled` | `true` = Cloudflare Turnstile vid inloggning till administrationen |
| `turnstile_site_key` | Turnstiles publika nyckel |
| `turnstile_secret_key` | Turnstiles hemliga nyckel. Publicera den aldrig. |
| `trusted_proxies` | Adresser till din omvända proxy. Lämna tomt om du inte har någon. |
| `ip_header` | Rubrikfält med besökarens IP-adress. Cloudflare: `CF-Connecting-IP`. |
| `timezone` | Tidszon |
| `max_questions` | Högsta antal frågor i en omröstning |
| `data_dir` | Databasens mapp. Tomt = `data/`. |
| `poll_ms` | Hur ofta telefonerna kontrollerar läget, i millisekunder |
| `poll_background_ms` | Samma sak när sidan ligger i bakgrunden |

## Valhemlighet och säkerhet

- Röster sparas bara som räknare. Enskilda röster sparas aldrig.
- Med röstsedlar sparas bara att en sedel har använts: inget namn, ingen IP-adress och ingen tid.
- Vid röstning med namn sparas namn, IP-adress och tid, men inte valen.
- Sedelns kod finns i adressens `#`-del och hamnar därför inte i webbserverns logg.
- Inloggningen till administrationen spärras i 10 minuter efter 10 misslyckade försök från samma IP-adress. Ange `trusted_proxies` bakom en omvänd proxy, annars kan en besökares felaktiga lösenord spärra inloggningen för alla.
- **Begränsning:** den som kan läsa databasen under omröstningen kan följa hur räknarna ändras en röst i taget. Webbserverns egen logg visar också när och från vilken IP-adress en röst skickades, men inte valen.

## Uppdatering

Kopiera den nya versionen över den gamla. `config.php` och databasen ingår inte i paketet, så de finns kvar. Säkerhetskopiera `config.php` och mappen `data/`. Ändringarna finns på engelska i [CHANGELOG.md](CHANGELOG.md).

## Lägga till ett språk

Kopiera `lang/fi.php`, översätt värdena och lägg till språket i listan i `app/kieli.php`. Kommentarer och funktionsnamn i koden är på finska.

## Licens

MIT, se [LICENSE](LICENSE). Innehåller [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) av Kazuhiko Arase (MIT).
