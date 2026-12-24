<?php
/**
 * ÄÄNESTYSJÄRJESTELMÄ yhdistyksen kokouksiin
 * Tekijä: OH6KW
 * Lisenssi: MIT
 *
 * index.php                    äänestäjän sivu
 * index.php?page=screen         kokoustilan näyttö
 * index.php?page=admin      hallinta
 */
declare(strict_types=1);

const VERSIO = '2.3.1';

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('PHP 8.1 or newer is required.');
}

require __DIR__ . '/app/apu.php';
require __DIR__ . '/app/kieli.php';
require __DIR__ . '/app/kanta.php';
require __DIR__ . '/app/sivut.php';
require __DIR__ . '/app/hallinta.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://challenges.cloudflare.com; "
    . "frame-src https://challenges.cloudflare.com; style-src 'self' 'unsafe-inline'; img-src 'self' data:; "
    . "base-uri 'none'; form-action 'self'; frame-ancestors 'self'");

date_default_timezone_set((string)asetus('timezone'));

$api = kentta($_GET, 'api');
// sivu=... on version 2.0.0 osoite
$sivu = kentta($_GET, 'page') ?: kentta($_GET, 'sivu');
if ($api === '') {
    muistaKieli();
}

try {
    foreach (['pdo_sqlite', 'mbstring'] as $laajennus) {
        if (!extension_loaded($laajennus)) {
            throw new Ilmoitus(t('The PHP extension {x} is missing. Enable it on the server.', ['x' => $laajennus]));
        }
    }
    if (asetus('admin_password_hash') === '') {
        if ($api !== '') {
            json(['ok' => false, 'virhe' => t('Setup is not finished.')], 503);
        }
        asennusSivu();
        exit;
    }

    if ($api !== '') {
        kasitteleApi($api);
    }
    match ($sivu) {
        ''         => aanestajanSivu(),
        'screen', 'tykki'   => tykkiSivu(),
        'admin', 'hallinta' => hallinta(),
        default    => (static function (): void {
            header('Location: ' . omaPolku());
        })(),
    };
} catch (Throwable $e) {
    // Käyttäjälle näytetään vain hänelle tarkoitetut tekstit, tekniset tiedot menevät lokiin.
    $oma = $e instanceof Ilmoitus;
    if (!$oma) {
        error_log('Äänestys: ' . $e);
    }
    $viesti = $oma ? $e->getMessage() : t('A server error occurred. Try again in a moment.');
    if ($api !== '') {
        // 503 = puhelin yrittää itse uudelleen
        json(['ok' => false, 'virhe' => $viesti], 503);
    }
    http_response_code(500);
    sivunAlku(t('Error'), 'virhe');
    echo '<main class="laatikko"><h1>', h(t('Voting could not start')), '</h1><p class="ilmoitus huono">', h($viesti), '</p></main>';
    sivunLoppu();
}

function omaPolku(): string
{
    return (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php');
}

function kasitteleApi(string $api): never
{
    if ($api === 'tila') {
        json(julkinenTila());
    }
    if ($api === 'naytto') {
        json(julkinenTila(true));
    }
    if ($api === 'hallinta') {
        hallintaApi();
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_AANESTYS'] ?? '') !== '1') {
        // Oma otsake estää muita sivustoja lähettämästä ääniä kävijän selaimella.
        json(['ok' => false, 'tunnus' => 'lomake', 'virhe' => t('Invalid request.')]);
    }
    $in = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true);
    $in = is_array($in) ? $in : [];
    if ($api === 'koodi') {
        json(koodinTila(kentta($in, 'koodi')));
    }
    if ($api === 'aanesta') {
        try {
            tallennaAani($in, haeIp());
        } catch (Ilmoitus $e) {
            json(['ok' => false, 'tunnus' => $e->tunnus, 'virhe' => $e->getMessage()]);
        }
        json(['ok' => true]);
    }
    json(['ok' => false, 'tunnus' => 'lomake', 'virhe' => t('Unknown request.')]);
}
