<?php
declare(strict_types=1);

// Julkiset sivut ja yhteinen sivupohja.

function sivunAlku(string $otsikko, string $sivu, array $data = []): void
{
    $data += ['sivu' => $sivu];
    ?>
<!DOCTYPE html>
<html lang="<?= h(kieli()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="format-detection" content="telephone=no">
<meta name="robots" content="noindex">
<title><?= h($otsikko) ?></title>
<link rel="icon" href="data:,">
<link rel="stylesheet" href="assets/tyyli.css?v=<?= VERSIO ?>">
</head>
<body class="sivu-<?= h($sivu) ?>"<?php foreach ($data as $k => $v): ?> data-<?= h($k) ?>="<?= h((string)$v) ?>"<?php endforeach; ?>>
<?php
}

function sivunLoppu(array $skriptit = []): void
{
    if ($skriptit) {
        // Tekstit skripteille. JSON-lohkoa selain ei suorita.
        echo '<script type="application/json" id="sanat">',
            json_encode((object)sanat(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP), "</script>\n";
    }
    foreach ($skriptit as $s) {
        echo '<script src="assets/', h($s), '?v=', VERSIO, '"></script>', "\n";
    }
    echo "</body>\n</html>\n";
}

function paivitysvalit(): array
{
    return ['vali' => max(1000, (int)asetus('poll_ms')), 'tausta' => max(2000, (int)asetus('poll_background_ms'))];
}

function aanestajanSivu(): void
{
    sivunAlku(oletusNimi(), 'aanesta', paivitysvalit());
    ?>
<header class="ylapalkki">
    <div class="ylarivi">
        <div>
            <h1 id="nimi"><?= h(oletusNimi()) ?></h1>
            <p id="yhteys" class="yhteys" role="status"><?= h(t('Connecting…')) ?></p>
        </div>
        <div id="maara" class="maara" hidden></div>
    </div>
</header>
<main>
    <div id="viesti" role="alert"></div>
    <div id="nakyma"><p class="laatikko himmea keski"><?= h(t('Loading…')) ?></p></div>
    <noscript><p class="ilmoitus huono"><?= h(t('Voting requires JavaScript to be enabled in the browser.')) ?></p></noscript>
</main>
<footer><a href="?page=admin"><?= h(t('Admin')) ?></a><?php kielivalinta(); ?></footer>
<?php
    sivunLoppu(['yhteinen.js', 'aanesta.js']);
}

function tykkiSivu(): void
{
    sivunAlku(oletusNimi(), 'tykki', paivitysvalit());
    ?>
<header class="ylapalkki">
    <h1 id="nimi"><?= h(oletusNimi()) ?></h1>
    <p id="sivut" class="sivut" hidden></p>
    <p id="yhteys" class="yhteys" role="status"></p>
    <p id="tilanne" class="tilanne"></p>
</header>
<main id="nakyma"></main>
<?php
    sivunLoppu(['yhteinen.js', 'qrcode.js', 'tykki.js']);
}

/**
 * Asennus: tekee config.php:n sisällön. Palvelimelle ei kirjoiteta mitään,
 * joten sivun ensin löytänyt ulkopuolinen ei voi ottaa hallintaa itselleen.
 */
function asennusSivu(): void
{
    $virhe = $config = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $a = kentta($_POST, 'salasana');
        if (mb_strlen($a) < 8) {
            $virhe = t('The password must have at least 8 characters.');
        } elseif (strlen($a) > 72) {
            $virhe = t('The password is too long.');
        } elseif ($a !== kentta($_POST, 'uudelleen')) {
            $virhe = t('The passwords do not match.');
        } else {
            $config = (string)file_get_contents(__DIR__ . '/../config.example.php');
            foreach (['admin_password_hash' => password_hash($a, PASSWORD_DEFAULT), 'language' => kieli()] as $k => $arvo) {
                $config = preg_replace_callback("/^(\\s*'$k'\\s*=> )'[^']*'/m",
                    static fn(array $m): string => $m[1] . var_export($arvo, true), $config);
            }
        }
    }
    sivunAlku(t('Setup'), 'asennus');
    ?>
<main class="laatikko">
<h1><?= h(t('Voting app setup')) ?></h1>
<?php if ($config === ''): ?>
    <p><?= h(t('Choose the admin password. You get a ready-made config.php to put in the same folder as index.php.')) ?></p>
    <?php if ($virhe): ?><p class="ilmoitus huono"><?= h($virhe) ?></p><?php endif; ?>
    <form method="post">
        <label><?= h(t('Password, at least 8 characters')) ?><input type="password" name="salasana" required minlength="8" autocomplete="new-password"></label>
        <label><?= h(t('Password again')) ?><input type="password" name="uudelleen" required autocomplete="new-password"></label>
        <button class="nappi"><?= h(t('Create config.php')) ?></button>
    </form>
<?php else: ?>
    <ol>
        <li><?= h(t('Download the file below.')) ?></li>
        <li><?= h(t('Upload it to the server as config.php, in the same folder as index.php.')) ?></li>
        <li><a href="?page=admin"><?= h(t('Open the admin page and log in.')) ?></a></li>
    </ol>
    <button class="nappi" id="lataaConfig" type="button"><?= h(t('Download config.php')) ?></button>
    <label><?= h(t('Or copy the contents yourself')) ?><textarea id="config" rows="12" readonly><?= h($config) ?></textarea></label>
<?php endif; ?>
</main>
<footer><?php kielivalinta(); ?></footer>
<?php
    sivunLoppu(['yhteinen.js', 'hallinta.js']);
}
