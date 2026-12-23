<?php
declare(strict_types=1);

// Yleiset aputoiminnot: asetukset, IP-osoite, tekstit, Turnstile.

function h(string|int|null $t): string
{
    return htmlspecialchars((string)$t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

const VANHAT_ASETUKSET = [
    'hallinta_salasana_hash' => 'admin_password_hash', 'oletus_nimi' => 'default_title',
    'aikavyohyke' => 'timezone', 'max_kohtia' => 'max_questions', 'data_kansio' => 'data_dir',
    'paivitys_ms' => 'poll_ms', 'paivitys_tausta_ms' => 'poll_background_ms',
    'luotetut_proxyt' => 'trusted_proxies', 'ip_otsake' => 'ip_header',
    'turnstile_kaytossa' => 'turnstile_enabled', 'turnstile_sitekey' => 'turnstile_site_key',
    'turnstile_secretkey' => 'turnstile_secret_key',
];

function asetus(string $avain): mixed
{
    static $asetukset = null;
    if ($asetukset === null) {
        $oletukset = require __DIR__ . '/../config.example.php';
        $omat = is_file(__DIR__ . '/../config.php') ? require __DIR__ . '/../config.php' : [];
        $omat = is_array($omat) ? $omat : [];
        // Version 2.0.0 suomenkieliset asetusnimet kelpaavat edelleen.
        foreach (VANHAT_ASETUKSET as $vanha => $uusi) {
            if (isset($omat[$vanha])) {
                $omat[$uusi] ??= $omat[$vanha];
            }
        }
        $asetukset = array_replace($oletukset, $omat);
    }
    return $asetukset[$avain] ?? null;
}

/** Lomakekenttä tekstinä. Taulukko tai muu roska palauttaa tyhjän. */
function kentta(array $lahde, string $avain): string
{
    $arvo = $lahde[$avain] ?? '';
    return is_string($arvo) ? $arvo : '';
}

function siisti(string $t, int $max): string
{
    $t = mb_scrub($t, 'UTF-8');
    $t = trim(preg_replace('/[\s\p{C}]+/u', ' ', $t) ?? '');
    return mb_substr($t, 0, $max, 'UTF-8');
}

/** Vertailuavain: kirjainkoko, välimerkit ja nimien järjestys eivät merkitse. */
function nimiAvain(string $nimi): string
{
    // Osa puhelimista lähettää ääkköset kahtena merkkinä (a + pisteet).
    $nimi = strtr($nimi, [
        "a\u{308}" => 'ä', "A\u{308}" => 'ä', "o\u{308}" => 'ö', "O\u{308}" => 'ö',
        "a\u{30A}" => 'å', "A\u{30A}" => 'å',
    ]);
    $osat = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($nimi, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    sort($osat, SORT_STRING);
    return implode(' ', $osat);
}

function ipVerkossa(string $ip, string $verkko): bool
{
    [$osoite, $bitit] = array_pad(explode('/', $verkko, 2), 2, null);
    $a = @inet_pton($ip);
    $b = @inet_pton((string)$osoite);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) {
        return false;
    }
    $bitit = $bitit === null ? strlen($a) * 8 : max(0, min(strlen($a) * 8, (int)$bitit));
    $tavut = intdiv($bitit, 8);
    if (substr($a, 0, $tavut) !== substr($b, 0, $tavut)) {
        return false;
    }
    $loput = $bitit % 8;
    if ($loput === 0) {
        return true;
    }
    $maski = (0xFF << (8 - $loput)) & 0xFF;
    return (ord($a[$tavut]) & $maski) === (ord($b[$tavut]) & $maski);
}

function onLuotettuProxy(string $ip): bool
{
    foreach ((array)asetus('trusted_proxies') as $verkko) {
        if (ipVerkossa($ip, (string)$verkko)) {
            return true;
        }
    }
    return false;
}

function haeIp(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (onLuotettuProxy($ip)) {
        $avain = 'HTTP_' . strtoupper(str_replace('-', '_', (string)asetus('ip_header')));
        // Luetaan lopusta alkuun: alkupään osoitteet kävijä voi väärentää.
        foreach (array_reverse(explode(',', (string)($_SERVER[$avain] ?? ''))) as $ehdokas) {
            $ehdokas = trim($ehdokas);
            if (!filter_var($ehdokas, FILTER_VALIDATE_IP)) {
                break;
            }
            $ip = $ehdokas;
            if (!onLuotettuProxy($ehdokas)) {
                break;
            }
        }
    }
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'tuntematon';
}

/** IPv6-liittymällä on kokonainen /64-verkko, joten rajoitus lasketaan verkolle. */
function rajoitusAvain(string $ip): string
{
    $b = @inet_pton($ip);
    return $b !== false && strlen($b) === 16 ? bin2hex(substr($b, 0, 8)) : $ip;
}

function onHttps(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    return onLuotettuProxy((string)($_SERVER['REMOTE_ADDR'] ?? ''))
        && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function tarkistaTurnstile(string $token, string $ip): bool
{
    if (!asetus('turnstile_enabled')) {
        return true;
    }
    if ($token === '' || strlen($token) > 2048) {
        return false;
    }
    $url = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    $runko = http_build_query([
        'secret' => (string)asetus('turnstile_secret_key'), 'response' => $token, 'remoteip' => $ip,
    ]);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $runko,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8,
        ]);
        $raw = curl_exec($ch);
    } else {
        $raw = @file_get_contents($url, false, stream_context_create(['http' => [
            'method' => 'POST', 'content' => $runko, 'timeout' => 8,
            'header' => 'Content-Type: application/x-www-form-urlencoded',
        ]]));
    }
    $v = is_string($raw) ? json_decode($raw, true) : null;
    $ok = is_array($v) && !empty($v['success']) && ($v['action'] ?? '') === 'admin_login';
    if (!$ok) {
        error_log('Äänestys: Turnstile hylkäsi tai ei vastannut: '
            . (is_array($v) ? json_encode($v['error-codes'] ?? []) : 'ei vastausta'));
    }
    return $ok;
}

function json(array $data, int $koodi = 200): never
{
    http_response_code($koodi);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function aika(int|string|null $t): string
{
    $muoto = ['fi' => 'j.n.Y \k\l\o H.i', 'sv' => 'Y-m-d \k\l. H:i'][kieli()] ?? 'j M Y, H:i';
    return $t ? date($muoto, (int)$t) : '–';
}
