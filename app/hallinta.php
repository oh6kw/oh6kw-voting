<?php
declare(strict_types=1);

// Hallinta: kirjautuminen, valmistelu, avaus, sulkeminen, laput, arkisto ja pöytäkirja.

function aloitaSessio(): void
{
    ini_set('session.gc_maxlifetime', '43200');
    ini_set('session.use_strict_mode', '1');
    session_name('aanestys');
    session_set_cookie_params([
        'path' => rtrim(dirname(omaPolku()), '/') . '/', 'httponly' => true, 'secure' => onHttps(), 'samesite' => 'Lax',
    ]);
    session_start();
    // Kun salasana vaihdetaan, vanhat kirjautumiset lakkaavat toimimasta.
    if (isset($_SESSION['admin']) && !hash_equals(adminTunniste(), (string)$_SESSION['admin'])) {
        unset($_SESSION['admin']);
    }
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function adminTunniste(): string
{
    return hash('sha256', (string)asetus('admin_password_hash'));
}

function csrf(): string
{
    return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">';
}

function viesti(string $tyyppi, string $teksti): void
{
    $_SESSION['viesti'] = [$tyyppi, $teksti];
}

function hallintaan(string $lisa = ''): never
{
    header('Location: ' . omaPolku() . '?page=admin' . $lisa, true, 303);
    exit;
}

function hallintaApi(): never
{
    aloitaSessio();
    $admin = isset($_SESSION['admin']);
    session_write_close();
    if (!$admin) {
        json(['ok' => false, 'kirjautunut' => false]);
    }
    $e = nykyinen();
    $loki = [];
    if ($e && $e['mode'] === 'nimi') {
        foreach (kysy('SELECT name, ip, voted_at FROM name_votes WHERE election_id = ? ORDER BY voted_at, rowid', [$e['id']]) as $r) {
            $loki[] = ['nimi' => $r['name'], 'ip' => $r['ip'], 'aika' => date('H:i:s', (int)$r['voted_at'])];
        }
    }
    json([
        'ok' => true, 'id' => $e['id'] ?? '', 'tila' => $e['status'] ?? 'none',
        'maara' => (int)($e['ballots'] ?? 0),
        'lasna' => isset($e['expected']) ? (int)$e['expected'] : null,
        'loki' => $loki,
    ]);
}

function hallinta(): void
{
    aloitaSessio();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        hallintaPost();
    }
    if (!isset($_SESSION['admin'])) {
        kirjautumisSivu();
        return;
    }
    match (kentta($_GET, 'section')) {
        'slips'  => laputSivu(),
        'report' => poytakirjaSivu(kentta($_GET, 'id')),
        default  => hallintaSivu(),
    };
}

function hallintaPost(): never
{
    if (!hash_equals($_SESSION['csrf'], kentta($_POST, 'csrf'))) {
        viesti('huono', t('The session had expired. Try again.'));
        hallintaan();
    }
    $toiminto = kentta($_POST, 'toiminto');
    $id = kentta($_POST, 'id');
    try {
        if ($toiminto === 'kirjaudu') {
            $ip = haeIp();
            if (!tarkistaTurnstile(kentta($_POST, 'cf-turnstile-response'), $ip)) {
                throw new Ilmoitus(t('The security check failed. Try again.'));
            }
            kirjaudu(kentta($_POST, 'salasana'), $ip);
            session_regenerate_id(true);
            $_SESSION['admin'] = adminTunniste();
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            hallintaan();
        }
        if (!isset($_SESSION['admin'])) {
            throw new Ilmoitus(t('Log in first.'));
        }
        switch ($toiminto) {
            case 'ulos':
                $_SESSION = [];
                session_regenerate_id(true);
                break;
            case 'valmistele':
                [$tiedot, $virheet] = lueLomake($_POST);
                $_SESSION['luonnos'] = $tiedot; // Kirjoitettu teksti säilyy, vaikka jotain puuttuisi.
                if ($virheet) {
                    throw new Ilmoitus(implode(' ', $virheet));
                }
                valmistele($tiedot);
                unset($_SESSION['luonnos']);
                viesti('hyva', t('The vote is prepared. Check it and start when the meeting is ready.'));
                break;
            case 'avaa':
                avaa($id);
                viesti('hyva', t('Voting is open. The form appears on phones automatically.'));
                break;
            case 'sulje':
                sulje($id);
                viesti('hyva', t('Voting is closed and everyone can see the results.'));
                break;
            case 'live_paalle':
            case 'live_pois':
                vaihdaLive($id, $toiminto === 'live_paalle');
                viesti('hyva', $toiminto === 'live_paalle' ? t('The standings are now shown live.') : t('The standings are now hidden until voting closes.'));
                break;
            case 'piilota':
                piilota($id);
                viesti('hyva', t('The results are now hidden. The vote is kept in the archive.'));
                break;
            case 'poista':
                poistaAanestys($id);
                viesti('hyva', t('The vote was deleted.'));
                break;
            case 'poista_lokit':
                $n = poistaLokit();
                viesti('hyva', t('Names, IP addresses and times were removed from closed votes ({n} rows). The results were kept.', ['n' => $n]));
                break;
            case 'lasna':
                kysy('UPDATE elections SET expected = ? WHERE id = ?', [lueLasna(kentta($_POST, 'lasna')), $id]);
                viesti('hyva', t('The number of people present was updated.'));
                break;
            case 'luo_laput':
                $korvaa = kentta($_POST, 'korvaa') === '1';
                $eka = luoLaput((int)kentta($_POST, 'maara'), $korvaa);
                hallintaan('&section=slips' . ($korvaa ? '' : '&from=' . $eka));
            case 'poista_laput':
                poistaLaput();
                viesti('hyva', t('All voting slips were deleted. The results were kept.'));
                break;
            case 'vaihda_lappu':
                $uusi = vaihdaLappu((int)kentta($_POST, 'num'));
                hallintaan('&section=slips&from=' . $uusi);
        }
    } catch (Ilmoitus $e) {
        viesti('huono', $e->getMessage());
    }
    hallintaan();
}

function naytaViesti(): void
{
    if (isset($_SESSION['viesti'])) {
        [$tyyppi, $teksti] = $_SESSION['viesti'];
        unset($_SESSION['viesti']);
        echo '<p class="ilmoitus ', h($tyyppi), '" role="alert">', h($teksti), '</p>';
    }
}

function kirjautumisSivu(): void
{
    sivunAlku(t('Admin'), 'kirjaudu');
    ?>
<main class="laatikko">
    <h1><?= h(t('Admin')) ?></h1>
    <?php naytaViesti(); ?>
    <form method="post">
        <?= csrf() ?>
        <label><?= h(t('Password')) ?><input type="password" name="salasana" required autocomplete="current-password"></label>
        <?php if (asetus('turnstile_enabled')): ?>
            <div class="cf-turnstile" data-sitekey="<?= h(asetus('turnstile_site_key')) ?>" data-action="admin_login" data-language="<?= h(kieli()) ?>" data-size="flexible"></div>
            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        <?php endif; ?>
        <button class="nappi" name="toiminto" value="kirjaudu"><?= h(t('Log in')) ?></button>
    </form>
    <p class="keski"><a href="<?= h(omaPolku()) ?>"><?= h(t('Back to the voting page')) ?></a></p>
</main>
<footer><?php kielivalinta('admin'); ?></footer>
<?php
    sivunLoppu();
}

/** Pieni lomake yhdelle painikkeelle. */
function nappi(string $toiminto, string $teksti, string $id = '', string $vahvista = '', string $luokka = ''): string
{
    return '<form method="post">' . csrf() . '<input type="hidden" name="id" value="' . h($id) . '">'
        . '<button class="nappi ' . h($luokka) . '" name="toiminto" value="' . h($toiminto) . '"'
        . ($vahvista !== '' ? ' data-vahvista="' . h($vahvista) . '"' : '') . '>' . h($teksti) . '</button></form>';
}

/** Vanhan version tiedostot, joissa on nimiä, ääniä tai salasana. */
function vanhatTiedostot(): array
{
    $kansio = dirname(__DIR__);
    $loytyi = array_merge(
        glob($kansio . '/.aanestys_*') ?: [], glob($kansio . '/*.vanha') ?: [], glob($kansio . '/aanestykset.json') ?: []
    );
    return array_map('basename', $loytyi);
}

function hallintaSivu(): void
{
    $e = nykyinen();
    $tila = $e['status'] ?? 'none';
    $luonnos = $_SESSION['luonnos'] ?? null;
    $lappuja = lappujenMaara();
    // Jos laput poistetaan käytöstä kesken koodiäänestyksen, se voidaan silti viedä loppuun.
    $laput = asetus('voting_slips') || ($e && $e['mode'] === 'koodi' && $tila !== 'closed');

    if (!$luonnos) {
        $viime = $e ?: (kysy('SELECT * FROM elections ORDER BY created_at DESC, rowid DESC LIMIT 1')->fetch() ?: null);
        $luonnos = $viime ? [
            'nimi' => $viime['name'], 'tapa' => $viime['mode'], 'lasna' => $viime['expected'],
            // Uudessa äänestyksessä live on aina pois, kunnes se valitaan.
            'live' => $tila === 'prepared' && $viime['live'],
            'kohdat' => array_map(static fn($k) => [
                'otsikko' => $k['otsikko'], 'max' => $k['max'],
                'vaihtoehdot' => array_column(array_filter($k['vaihtoehdot'], static fn($v) => !$v['tyhja']), 'nimi'),
            ], kohdat($viime['id'])),
        ] : ['nimi' => oletusNimi(), 'tapa' => 'koodi', 'lasna' => null, 'live' => false, 'kohdat' => []];
    }
    $arkisto = kysy("SELECT * FROM elections WHERE status = 'closed' ORDER BY closed_at DESC")->fetchAll();

    sivunAlku(t('Admin'), 'hallinta', ['id' => $e['id'] ?? '', 'tila' => $tila] + paivitysvalit());
    ?>
<header class="ylapalkki rivi">
    <h1><?= h(t('Admin')) ?></h1>
    <?= nappi('ulos', t('Log out'), luokka: 'pieni harmaa') ?>
</header>
<main>
<?php naytaViesti(); ?>
<p id="muuttui" class="ilmoitus huomio" hidden></p>
<?php if ($vanhat = vanhatTiedostot()): ?>
    <p class="ilmoitus huono"><strong><?= h(t('Delete the files of the old version from the server.')) ?></strong> <?= h(t('They may contain names, votes or a password:')) ?>
        <?= h(implode(', ', $vanhat)) ?></p>
<?php endif; ?>

<section class="laatikko">
<?php if ($tila === 'open'): ?>
    <p class="tila auki"><?= h(t('Voting is open')) ?></p>
    <h2><?= h($e['name']) ?></h2>
    <div id="maara" class="maara"></div>
    <?= nappi('sulje', t('Close voting'), $e['id'], t('Close voting? No more votes are accepted after that, and everyone can see the results.'), 'punainen') ?>
<?php elseif ($tila === 'prepared'): ?>
    <p class="tila valmis"><?= h(t('Prepared, not open yet')) ?></p>
    <h2><?= h($e['name']) ?></h2>
    <p><?= h($e['mode'] === 'koodi' ? t('Voting with code slips. Valid slips: {n}.', ['n' => $lappuja]) : t('Voting by name.')) ?>
        <?= $e['expected'] ? h(t('Present: {n}.', ['n' => (int)$e['expected']])) : '' ?></p>
    <?php if ($e['mode'] === 'koodi' && $e['expected'] && $lappuja < (int)$e['expected']): ?>
        <p class="ilmoitus huomio"><?= h(t('There are fewer slips than people present.')) ?></p>
    <?php endif; ?>
    <ul>
    <?php foreach (kohdat($e['id']) as $k): ?>
        <li><strong><?= h($k['otsikko']) ?></strong><?= $k['max'] > 1 ? ' ' . h(t('(choose up to {n})', ['n' => $k['max']])) : '' ?><br>
            <?= h(implode(' · ', array_column($k['vaihtoehdot'], 'nimi'))) ?></li>
    <?php endforeach; ?>
    </ul>
    <?= nappi('avaa', t('Start voting'), $e['id'], t('Start voting now?')) ?>
    <?= nappi('poista', t('Discard this vote'), $e['id'], t('Delete this prepared vote?'), 'harmaa') ?>
<?php elseif ($tila === 'closed'): ?>
    <p class="tila kiinni"><?= h(t('Voting is closed, results are visible')) ?></p>
    <h2><?= h($e['name']) ?></h2>
    <?php tulosLista(tulokset($e['id']), (int)$e['ballots']); ?>
    <p><a class="nappi" href="?page=admin&amp;section=report&amp;id=<?= h($e['id']) ?>"><?= h(t('Printout for the minutes')) ?></a></p>
    <?= nappi('piilota', t('Hide the results'), $e['id'], '', 'harmaa') ?>
<?php else: ?>
    <p class="tila kiinni"><?= h(t('No vote in progress')) ?></p>
    <p><?= h(t('Prepare a vote below. Voters do not see it until you start it.')) ?></p>
<?php endif; ?>
<?php if ($tila === 'open' || $tila === 'prepared'): ?>
    <p><strong><?= h($e['live'] ? t('Live standings: on') : t('Live standings: off')) ?></strong></p>
    <?= $e['live']
        ? nappi('live_pois', t('Hide the standings'), $e['id'], '', 'harmaa')
        : nappi('live_paalle', t('Show the standings live'), $e['id'], $tila === 'open' ? t('Show the votes and the leader now, before voting closes?') : '', 'harmaa') ?>
    <form method="post" class="rivi lasna">
        <?= csrf() ?><input type="hidden" name="id" value="<?= h($e['id']) ?>">
        <label><?= h(t('Eligible voters present')) ?><input type="number" name="lasna" min="1" max="9999" inputmode="numeric" value="<?= h($e['expected']) ?>"></label>
        <button class="nappi harmaa" name="toiminto" value="lasna"><?= h(t('Update')) ?></button>
    </form>
<?php endif; ?>
    <p><a href="?page=screen" target="_blank" rel="noopener"><?= h(t('Open the meeting room screen')) ?></a></p>
</section>

<?php if ($e && $e['mode'] === 'nimi' && $tila !== 'prepared'): ?>
<details class="laatikko">
    <summary><?= h(t('Voters')) ?></summary>
    <ul id="loki" class="loki"></ul>
    <p class="himmea"><?= h(t('A highlighted IP is shared by several voters. This is normal on the same Wi-Fi.')) ?></p>
</details>
<?php endif; ?>

<?php if ($tila !== 'open'): ?>
<details class="laatikko"<?= $tila === 'none' || isset($_SESSION['luonnos']) ? ' open' : '' ?>>
    <summary><?= h($tila === 'prepared' ? t('Edit the prepared vote') : t('Prepare a new vote')) ?></summary>
    <?php lomake($luonnos); ?>
</details>
<?php endif; ?>

<?php if ($laput): ?>
<details class="laatikko">
    <summary><?= h(t('Voting slips ({n} valid)', ['n' => $lappuja])) ?></summary>
    <p><?= h(t('The same slips work for every vote of the meeting, once in each. Shuffle the slips before handing them out and do not record who got which.')) ?></p>
    <?php if ($lappuja): ?><p><a class="nappi" href="?page=admin&amp;section=slips"><?= h(t('Print the slips')) ?></a></p><?php endif; ?>
    <form method="post">
        <?= csrf() ?>
        <label><?= h(t('How many slips')) ?><input type="number" name="maara" min="1" max="500" inputmode="numeric" value="30" required></label>
        <?php if ($lappuja): ?>
            <label class="valinta"><input type="radio" name="korvaa" value="1" checked> <span><?= h(t('New meeting: old slips stop working')) ?></span></label>
            <label class="valinta"><input type="radio" name="korvaa" value="0"> <span><?= h(t('More slips: old slips stay valid')) ?></span></label>
        <?php else: ?><input type="hidden" name="korvaa" value="1"><?php endif; ?>
        <button class="nappi" name="toiminto" value="luo_laput"><?= h(t('Make slips')) ?></button>
    </form>
    <?php if ($lappuja): ?>
    <form method="post">
        <?= csrf() ?>
        <h3><?= h(t('Lost slip')) ?></h3>
        <p><?= h(t('The old slip stops working. If it was already used in the open vote, the new one is valid from the next vote on.')) ?></p>
        <label><?= h(t('Number of the lost slip')) ?><input type="number" name="num" min="1" inputmode="numeric" required></label>
        <button class="nappi harmaa" name="toiminto" value="vaihda_lappu" data-vahvista="<?= h(t('Cancel the slip and make a new one?')) ?>"><?= h(t('Make a replacement slip')) ?></button>
    </form>
    <?php endif; ?>
    <?php if ($lappuja): ?>
        <h3><?= h(t('Delete slips')) ?></h3>
        <?= nappi('poista_laput', t('Delete all slips'), '', t('Delete all voting slips? Printed slips stop working. The results are kept.'), 'harmaa') ?>
    <?php endif; ?>
</details>
<?php elseif ($lappuja): ?>
<details class="laatikko">
    <summary><?= h(t('Voting slips ({n} valid)', ['n' => $lappuja])) ?></summary>
    <p><?= h(t('Voting slips are turned off in the settings.')) ?></p>
    <?= nappi('poista_laput', t('Delete all slips'), '', t('Delete all voting slips? Printed slips stop working. The results are kept.'), 'harmaa') ?>
</details>
<?php endif; ?>

<details class="laatikko">
    <summary><?= h(t('Archive ({n})', ['n' => count($arkisto)])) ?></summary>
    <?php if (!$arkisto): ?><p><?= h(t('There are no closed votes yet.')) ?></p><?php endif; ?>
    <?php foreach ($arkisto as $a): ?>
        <div class="arkisto">
            <p><a href="?page=admin&amp;section=report&amp;id=<?= h($a['id']) ?>"><?= h($a['name']) ?></a><br>
                <span class="himmea"><?= h(aika($a['closed_at'])) ?> · <?= h(t('{n} voted', ['n' => (int)$a['ballots']])) ?></span></p>
            <?= nappi('poista', t('Delete'), $a['id'], t('Permanently delete the vote and its results?'), 'pieni harmaa') ?>
        </div>
    <?php endforeach; ?>
    <?php if ($arkisto): ?>
        <h3><?= h(t('Personal data')) ?></h3>
        <p><?= h(t('After the meeting you can remove names, IP addresses, times and slip usage from closed votes. The results are kept.')) ?></p>
        <?= nappi('poista_lokit', t('Remove personal data'), '', t('Remove names, IP addresses and times from all closed votes? This cannot be undone.'), 'harmaa') ?>
    <?php endif; ?>
</details>
</main>
<footer>v<?= VERSIO ?> · <a href="<?= h(omaPolku()) ?>"><?= h(t('Voting page')) ?></a><?php kielivalinta('admin'); ?></footer>
<?php
    sivunLoppu(['yhteinen.js', 'hallinta.js']);
}

function lomake(array $l): void
{
    $kohdat = $l['kohdat'] ?: [['otsikko' => '', 'max' => 1, 'vaihtoehdot' => []]];
    ?>
<form method="post" id="valmistelu">
    <?= csrf() ?>
    <label><?= h(t('Name of the vote')) ?><input type="text" name="nimi" maxlength="150" value="<?= h($l['nimi']) ?>"></label>
    <?php if (asetus('voting_slips')): ?>
    <fieldset>
        <legend><?= h(t('How people vote')) ?></legend>
        <label class="valinta"><input type="radio" name="tapa" value="koodi"<?= $l['tapa'] === 'koodi' ? ' checked' : '' ?>>
            <span><strong><?= h(t('With code slips')) ?></strong><br><?= h(t('For formal meetings. One vote per slip, no names are stored.')) ?></span></label>
        <label class="valinta"><input type="radio" name="tapa" value="nimi"<?= $l['tapa'] === 'nimi' ? ' checked' : '' ?>>
            <span><strong><?= h(t('By name')) ?></strong><br><?= h(t('For informal votes. Anyone can type any name.')) ?></span></label>
    </fieldset>
    <?php endif; ?>
    <label><?= h(t('Eligible voters present (optional)')) ?><input type="number" name="lasna" min="1" max="9999" inputmode="numeric" value="<?= h($l['lasna']) ?>"></label>
    <label class="valinta"><input type="checkbox" name="live" value="1"<?= !empty($l['live']) ? ' checked' : '' ?>>
        <span><strong><?= h(t('Show the standings live')) ?></strong><br><?= h(t('The meeting room screen, and the phones of those who have voted, show the votes and the leader while voting is open. Anyone who knows the address of the screen can see it. Leave this off when electing people.')) ?></span></label>
    <div id="kohdat" data-max="<?= (int)asetus('max_questions') ?>">
    <?php foreach ($kohdat as $i => $k): ?>
        <fieldset class="kohta">
            <legend><?= h(t('Question')) ?></legend>
            <label><?= h(t('Title')) ?><input type="text" name="kohta[<?= (int)$i ?>][otsikko]" maxlength="180" placeholder="<?= h(t('E.g. Election of the chairperson')) ?>" value="<?= h($k['otsikko']) ?>"></label>
            <label><?= h(t('Options, one per line')) ?><textarea name="kohta[<?= (int)$i ?>][vaihtoehdot]" rows="4"><?= h(implode("\n", $k['vaihtoehdot'])) ?></textarea></label>
            <label><?= h(t('Maximum number of choices')) ?><input type="number" name="kohta[<?= (int)$i ?>][max]" min="1" max="99" inputmode="numeric" value="<?= (int)$k['max'] ?>"></label>
            <button type="button" class="nappi pieni harmaa poistaKohta"><?= h(t('Remove question')) ?></button>
        </fieldset>
    <?php endforeach; ?>
    </div>
    <button type="button" class="nappi harmaa" id="lisaaKohta"><?= h(t('Add question')) ?></button>
    <p class="himmea"><?= h(t('“{x}” is added to every question automatically.', ['x' => tyhjaTeksti()])) ?></p>
    <button class="nappi" name="toiminto" value="valmistele"><?= h(t('Save the vote')) ?></button>
</form>
<?php
}

function tulosLista(array $kohdat, int $aanestaneita): void
{
    foreach ($kohdat as $k): ?>
<div class="tulos">
    <h3><?= h($k['otsikko']) ?></h3>
    <?php if ($k['max'] > 1): ?><p class="himmea"><?= h(t('Up to {n} to be chosen', ['n' => $k['max']])) ?></p><?php endif; ?>
    <table>
        <thead><tr><th><?= h(t('Option')) ?></th><th><?= h(t('Votes')) ?></th><th><?= h(t('Result')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($k['vaihtoehdot'] as $v): ?>
            <tr<?= $v['merkinta'] === 'valittu' ? ' class="valittu"' : '' ?>>
                <td><?= h($v['nimi']) ?></td>
                <td><?= $v['aanet'] ?></td>
                <td><?= h(match ($v['merkinta']) {
                    'valittu' => $k['max'] > 1 ? t('Elected') : t('Most votes'),
                    'tasan' => t('Tie'),
                    default => '',
                }) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($k['tasatulos']): ?><p class="ilmoitus huomio"><?= h(t('Tie for the last place. Settle it according to your rules.')) ?></p><?php endif; ?>
</div>
<?php endforeach;
}

function poytakirjaSivu(string $id): void
{
    $e = aanestys($id);
    if (!$e || $e['status'] !== 'closed') {
        viesti('huono', t('The vote was not found or is not closed yet.'));
        hallintaan();
    }
    sivunAlku(t('Result') . ': ' . $e['name'], 'poytakirja');
    ?>
<nav class="eiTulostu rivi"><a href="?page=admin">← <?= h(t('Admin')) ?></a><button class="nappi pieni" id="tulosta" type="button"><?= h(t('Print or save as PDF')) ?></button></nav>
<main class="laatikko">
    <h1><?= h(t('Voting result')) ?></h1>
    <h2><?= h($e['name']) ?></h2>
    <p><?= h(t('Voting opened {a} and closed {b}.', ['a' => aika($e['opened_at']), 'b' => aika($e['closed_at'])])) ?><br>
       <?= h($e['mode'] === 'koodi' ? t('Method: voting codes, one vote per code.') : t('Method: voter’s name.')) ?><br>
       <?= h(t('Voted: {n}.', ['n' => (int)$e['ballots']])) ?><?= $e['expected'] ? ' ' . h(t('Eligible voters present: {n}.', ['n' => (int)$e['expected']])) : '' ?></p>
    <?php tulosLista(tulokset($id), (int)$e['ballots']); ?>
    <div class="allekirjoitukset"><p><?= h(t('Place and date')) ?></p><p><?= h(t('Chairperson')) ?></p><p><?= h(t('Vote counter')) ?></p><p><?= h(t('Vote counter')) ?></p></div>
</main>
<?php
    sivunLoppu(['yhteinen.js', 'hallinta.js']);
}

function laputSivu(): void
{
    $alkaen = (int)kentta($_GET, 'from');
    $laput = laput($alkaen);
    sivunAlku(t('Voting slips'), 'laput');
    ?>
<nav class="eiTulostu rivi"><a href="?page=admin">← <?= h(t('Admin')) ?></a><button class="nappi pieni" id="tulosta" type="button"><?= h(t('Print slips ({n})', ['n' => count($laput)])) ?></button></nav>
<main>
    <p class="eiTulostu ilmoitus huomio"><?= h(t('Cut the slips apart and shuffle them before handing them out.')) ?></p>
    <div class="laput">
    <?php foreach ($laput as $l): $koodi = substr($l['code'], 0, 4) . '-' . substr($l['code'], 4); ?>
        <article class="lappu">
            <div class="qr" data-koodi="<?= h($l['code']) ?>"></div>
            <div>
                <h2><?= h(t('Voting slip {n}', ['n' => (int)$l['num']])) ?></h2>
                <p><?= h(t('Open your phone’s camera and point it at the code.')) ?></p>
                <p class="koodi"><?= h($koodi) ?></p>
                <p class="osoite"></p>
                <p><?= h(t('Keep this slip for the whole meeting.')) ?></p>
            </div>
        </article>
    <?php endforeach; ?>
    </div>
</main>
<?php
    sivunLoppu(['yhteinen.js', 'qrcode.js', 'hallinta.js']);
}
