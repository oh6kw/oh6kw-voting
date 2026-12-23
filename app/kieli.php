<?php
declare(strict_types=1);

// Languages. English texts are written in the code; other languages are in lang/.
// To add a language: copy lang/fi.php, translate the values and add the language here.
const KIELET = ['en' => 'English', 'fi' => 'Suomi', 'sv' => 'Svenska'];

/** Käytössä oleva kieli: osoitteen valinta, aiempi valinta, asetus. */
function kieli(): string
{
    static $kieli = null;
    if ($kieli === null) {
        $kieli = 'en';
        foreach ([kentta($_GET, 'lang'), kentta($_COOKIE, 'aanestys_lang'), (string)asetus('language')] as $k) {
            if (isset(KIELET[$k])) {
                $kieli = $k;
                break;
            }
        }
    }
    return $kieli;
}

function muistaKieli(): void
{
    if (isset(KIELET[kentta($_GET, 'lang')])) {
        setcookie('aanestys_lang', kieli(), [
            'expires' => time() + 31536000, 'path' => rtrim(dirname(omaPolku()), '/') . '/',
            'secure' => onHttps(), 'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
}

function sanat(): array
{
    static $sanat = null;
    return $sanat ??= kieli() === 'en' ? [] : require __DIR__ . '/../lang/' . kieli() . '.php';
}

/** Käännös. Avain on englanninkielinen teksti, {x} korvataan arvolla. */
function t(string $teksti, array $arvot = []): string
{
    $korvaa = [];
    foreach ($arvot as $k => $v) {
        $korvaa['{' . $k . '}'] = (string)$v;
    }
    return strtr(sanat()[$teksti] ?? $teksti, $korvaa);
}

function oletusNimi(): string
{
    return (string)asetus('default_title') ?: t('Voting');
}

function tyhjaTeksti(): string
{
    return t('Blank vote');
}

function kielivalinta(string $sivu = ''): void
{
    echo '<nav class="kielet" aria-label="Language">';
    foreach (KIELET as $koodi => $nimi) {
        $osoite = '?' . ($sivu !== '' ? 'page=' . $sivu . '&amp;' : '') . 'lang=' . $koodi;
        echo $koodi === kieli()
            ? '<strong lang="' . $koodi . '">' . $nimi . '</strong>'
            : '<a lang="' . $koodi . '" href="' . $osoite . '">' . $nimi . '</a>';
    }
    echo '</nav>';
}
