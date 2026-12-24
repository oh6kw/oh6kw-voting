<?php
declare(strict_types=1);

// Tietokanta ja äänestyksen säännöt.

/** Virhe, jonka teksti on tarkoitettu käyttäjälle. */
final class Ilmoitus extends RuntimeException
{
    public function __construct(string $viesti, public readonly string $tunnus = 'virhe')
    {
        parent::__construct($viesti);
    }
}

function kannanTiedosto(): string
{
    $kansio = rtrim((string)asetus('data_dir'), '/') ?: dirname(__DIR__) . '/data';
    if (!is_dir($kansio) && !@mkdir($kansio, 0700, true)) {
        throw new Ilmoitus(t('The database folder does not exist and could not be created.'));
    }
    $etsi = static fn(): ?string => (glob($kansio . '/aanestys-*.sqlite3') ?: [])[0] ?? null;
    if ($tiedosto = $etsi()) {
        return $tiedosto;
    }
    if (!is_writable($kansio)) {
        throw new Ilmoitus(t('PHP cannot write to the database folder (data).'));
    }
    // Ensimmäinen käynnistys: arvotaan nimi. Lukko estää kahta pyyntöä tekemästä kahta kantaa.
    $lukko = fopen($kansio . '/.lukko', 'c');
    flock($lukko, LOCK_EX);
    if (!$tiedosto = $etsi()) {
        $tiedosto = $kansio . '/aanestys-' . bin2hex(random_bytes(24)) . '.sqlite3';
        touch($tiedosto);
        chmod($tiedosto, 0600);
    }
    fclose($lukko);
    return $tiedosto;
}

function kanta(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $uusi = new PDO('sqlite:' . kannanTiedosto(), null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 8,
    ]);
    $uusi->exec('PRAGMA foreign_keys = ON');
    $uusi->exec('PRAGMA secure_delete = ON');
    // Taulut luodaan vain kerran. Tavallinen sivunlataus ei tarvitse kirjoituslukkoa.
    $versio = (int)$uusi->query('PRAGMA user_version')->fetchColumn();
    if ($versio < 1) {
        luoTaulut($uusi);
    }
    if ($versio < 2) {
        paivitaTaulut($uusi);
    }
    return $pdo = $uusi;
}

function luoTaulut(PDO $pdo): void
{
    $pdo->exec('PRAGMA journal_mode = WAL');
    transaktio($pdo, static function (PDO $pdo): void {
        if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() >= 1) {
            return;
        }
        $pdo->exec(<<<'SQL'
CREATE TABLE elections (
    id             TEXT PRIMARY KEY,
    name           TEXT NOT NULL,
    mode           TEXT NOT NULL CHECK (mode IN ('nimi', 'koodi')),
    status         TEXT NOT NULL CHECK (status IN ('prepared', 'open', 'closed')),
    expected       INTEGER NULL,
    ballots        INTEGER NOT NULL DEFAULT 0,
    created_at     INTEGER NOT NULL,
    opened_at      INTEGER NULL,
    closed_at      INTEGER NULL,
    log_cleared_at INTEGER NULL
);
CREATE TABLE current (
    id          INTEGER PRIMARY KEY CHECK (id = 1),
    election_id TEXT NULL REFERENCES elections(id) ON DELETE SET NULL
);
INSERT INTO current VALUES (1, NULL);
CREATE TABLE polls (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    election_id TEXT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    title       TEXT NOT NULL,
    max_choices INTEGER NOT NULL DEFAULT 1 CHECK (max_choices >= 1)
);
CREATE INDEX idx_polls ON polls(election_id);
-- Äänet ovat vain laskureita. Yksittäistä äänestyslippua ei tallenneta mihinkään.
CREATE TABLE options (
    id       INTEGER PRIMARY KEY AUTOINCREMENT,
    poll_id  INTEGER NOT NULL REFERENCES polls(id) ON DELETE CASCADE,
    label    TEXT NOT NULL,
    is_blank INTEGER NOT NULL DEFAULT 0,
    votes    INTEGER NOT NULL DEFAULT 0 CHECK (votes >= 0)
);
CREATE INDEX idx_options ON options(poll_id);
CREATE TABLE name_votes (
    election_id TEXT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    name_key    TEXT NOT NULL,
    name        TEXT NOT NULL,
    ip          TEXT NOT NULL,
    voted_at    INTEGER NOT NULL,
    receipt     TEXT NOT NULL,
    PRIMARY KEY (election_id, name_key)
);
CREATE INDEX idx_name_receipt ON name_votes(election_id, receipt);
CREATE TABLE codes (
    id   INTEGER PRIMARY KEY AUTOINCREMENT,
    num  INTEGER NOT NULL UNIQUE,
    code TEXT NOT NULL UNIQUE,
    void INTEGER NOT NULL DEFAULT 0
);
-- Vain tieto käytetystä lapusta: ei aikaa, ei IP:tä, eikä rivien järjestys kerro äänestysjärjestystä.
CREATE TABLE code_votes (
    election_id TEXT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    code_id     INTEGER NOT NULL REFERENCES codes(id) ON DELETE CASCADE,
    receipt     TEXT NOT NULL,
    PRIMARY KEY (election_id, code_id)
) WITHOUT ROWID;
CREATE INDEX idx_code_receipt ON code_votes(election_id, receipt);
CREATE TABLE login_tries (ip TEXT NOT NULL, at INTEGER NOT NULL);
CREATE INDEX idx_login ON login_tries(ip, at);
PRAGMA user_version = 1;
SQL);
    });
}

/** Versiosta 2.3 alkaen: äänestyksen tilanteen voi näyttää näytöllä jo äänestyksen aikana. */
function paivitaTaulut(PDO $pdo): void
{
    transaktio($pdo, static function (PDO $pdo): void {
        if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < 2) {
            $pdo->exec('ALTER TABLE elections ADD COLUMN live INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('PRAGMA user_version = 2');
        }
    });
}

function transaktio(PDO $pdo, callable $tyo): mixed
{
    // IMMEDIATE ottaa kirjoituslukon heti, joten samanaikaiset äänet jonottavat siististi.
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $tulos = $tyo($pdo);
        $pdo->exec('COMMIT');
        return $tulos;
    } catch (Throwable $e) {
        try { $pdo->exec('ROLLBACK'); } catch (Throwable) {}
        throw $e;
    }
}

function kysy(string $sql, array $arvot = []): PDOStatement
{
    $s = kanta()->prepare($sql);
    $s->execute($arvot);
    return $s;
}

// ---------------------------------------------------------------- luku

function nykyinen(): ?array
{
    return kysy('SELECT e.* FROM current c JOIN elections e ON e.id = c.election_id')->fetch() ?: null;
}

function aanestys(string $id): ?array
{
    return kysy('SELECT * FROM elections WHERE id = ?', [$id])->fetch() ?: null;
}

function kohdat(string $id): array
{
    $kohdat = [];
    foreach (kysy('SELECT id, title, max_choices FROM polls WHERE election_id = ? ORDER BY id', [$id]) as $r) {
        $kohdat[(int)$r['id']] = [
            'id' => (int)$r['id'], 'otsikko' => $r['title'], 'max' => (int)$r['max_choices'], 'vaihtoehdot' => [],
        ];
    }
    $sql = 'SELECT o.* FROM options o JOIN polls p ON p.id = o.poll_id WHERE p.election_id = ? ORDER BY o.id';
    foreach (kysy($sql, [$id]) as $r) {
        $kohdat[(int)$r['poll_id']]['vaihtoehdot'][] = [
            'id' => (int)$r['id'], 'nimi' => $r['is_blank'] ? tyhjaTeksti() : $r['label'], 'tyhja' => (bool)$r['is_blank'], 'aanet' => (int)$r['votes'],
        ];
    }
    return array_values($kohdat);
}

/**
 * Tulokset äänimäärän mukaan. Merkintä on 'valittu', 'tasan' (paikka jää arvottavaksi) tai ''.
 */
function tulokset(string $id): array
{
    $kohdat = kohdat($id);
    foreach ($kohdat as &$k) {
        usort($k['vaihtoehdot'], static fn($a, $b) =>
            [$a['tyhja'], $b['aanet'], $a['id']] <=> [$b['tyhja'], $a['aanet'], $b['id']]);
        $aanet = [];
        foreach ($k['vaihtoehdot'] as $v) {
            if (!$v['tyhja']) {
                $aanet[] = $v['aanet'];
            }
        }
        $raja = $aanet[$k['max'] - 1] ?? 0;
        $seuraava = $aanet[$k['max']] ?? 0;
        $tasan = $raja > 0 && $raja === $seuraava;
        foreach ($k['vaihtoehdot'] as &$v) {
            $v['merkinta'] = match (true) {
                $v['tyhja'] || $v['aanet'] === 0 => '',
                $tasan && $v['aanet'] === $raja => 'tasan',
                $v['aanet'] >= $raja => 'valittu',
                default => '',
            };
        }
        unset($v);
        $k['tasatulos'] = $tasan;
    }
    unset($k);
    return $kohdat;
}

/**
 * Julkinen tila puhelimille ja näytölle. Valmisteilla olevasta ei kerrota mitään.
 * Välitulokset annetaan vain erikseen pyydettäessä, ja vain kun ne on valittu näytettäviksi.
 */
function julkinenTila(bool $naytto = false): array
{
    $e = nykyinen();
    if (!$e || $e['status'] === 'prepared') {
        return ['ok' => true, 'tila' => 'none', 'nimi' => oletusNimi()];
    }
    $auki = $e['status'] === 'open';
    $live = $naytto && $auki && $e['live'];
    $kohdat = $auki && !$live ? kohdat($e['id']) : tulokset($e['id']);
    if ($auki && !$live) {
        // Välituloksia ei lähetetä edes piilossa.
        foreach ($kohdat as &$k) {
            foreach ($k['vaihtoehdot'] as &$v) {
                unset($v['aanet']);
            }
            unset($v);
        }
        unset($k);
    }
    return [
        'ok' => true, 'tila' => $e['status'], 'id' => $e['id'], 'nimi' => $e['name'], 'tapa' => $e['mode'],
        'maara' => (int)$e['ballots'],
        'lasna' => $e['expected'] === null ? null : (int)$e['expected'],
        'live' => $auki && $e['live'],
        'kohdat' => $kohdat,
    ];
}

// ---------------------------------------------------------------- äänestäminen

const KOODI_MERKIT = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // ei 0/O eikä 1/I/L

function siistiKoodi(string $k): string
{
    return substr(preg_replace('/[^A-Z0-9]/', '', strtoupper($k)) ?? '', 0, 20);
}

function haeKoodi(string $koodi): ?array
{
    return kysy('SELECT * FROM codes WHERE code = ? AND void = 0', [siistiKoodi($koodi)])->fetch() ?: null;
}

function koodinTila(string $koodi): array
{
    $e = nykyinen();
    $k = haeKoodi($koodi);
    if (!$k) {
        return ['ok' => true, 'koodi' => 'ei_kelpaa'];
    }
    $kaytetty = $e && kysy('SELECT 1 FROM code_votes WHERE election_id = ? AND code_id = ?', [$e['id'], $k['id']])->fetchColumn();
    return ['ok' => true, 'koodi' => $kaytetty ? 'kaytetty' : 'kelpaa', 'id' => $e['id'] ?? null];
}

/**
 * Tallentaa äänen. Sama kuitti voidaan lähettää monta kertaa (katkennut yhteys),
 * mutta ääni lasketaan vain kerran.
 */
function tallennaAani(array $in, string $ip): void
{
    $id = kentta($in, 'id');
    $kuitti = kentta($in, 'kuitti');
    if (!preg_match('/^[0-9a-f]{32}$/', $id) || !preg_match('/^[0-9a-f]{32}$/', $kuitti)) {
        throw new Ilmoitus(t('The form was invalid. Reload the page.'), 'lomake');
    }
    $kuitti = hash('sha256', $kuitti);

    transaktio(kanta(), static function () use ($in, $id, $kuitti, $ip): void {
        $e = aanestys($id);
        if (!$e) {
            throw new Ilmoitus(t('This vote no longer exists.'), 'suljettu');
        }
        $taulu = $e['mode'] === 'koodi' ? 'code_votes' : 'name_votes';
        if (kysy("SELECT 1 FROM $taulu WHERE election_id = ? AND receipt = ?", [$id, $kuitti])->fetchColumn()) {
            return; // Ääni tuli perille jo aiemmalla yrityksellä.
        }
        if ($e['log_cleared_at']) {
            throw new Ilmoitus(t('Voting has closed, and it can no longer be checked whether your vote arrived.'), 'suljettu');
        }
        $nyk = nykyinen();
        if ($e['status'] !== 'open' || !$nyk || $nyk['id'] !== $id) {
            throw new Ilmoitus(t('Voting closed before your vote arrived. Your vote was not counted.'), 'suljettu');
        }

        // Valinnat tarkistetaan aina palvelimella.
        $valinnat = is_array($in['valinnat'] ?? null) ? $in['valinnat'] : [];
        $laskettavat = [];
        foreach (kohdat($id) as $k) {
            $omat = $valinnat[$k['id']] ?? [];
            $omat = is_array($omat) ? array_values(array_unique(array_filter($omat, 'is_int'))) : [];
            $sallitut = array_column($k['vaihtoehdot'], 'tyhja', 'id');
            $tyhjia = 0;
            foreach ($omat as $o) {
                if (!isset($sallitut[$o])) {
                    throw new Ilmoitus(t('The form contained an unknown option. Reload the page.'), 'lomake');
                }
                $tyhjia += $sallitut[$o] ? 1 : 0;
                $laskettavat[] = $o;
            }
            if (!$omat) {
                throw new Ilmoitus(t('No choice made for: {x}', ['x' => $k['otsikko']]), 'lomake');
            }
            if (count($omat) > $k['max'] || ($tyhjia && count($omat) > 1)) {
                throw new Ilmoitus(t('Too many choices for: {x}', ['x' => $k['otsikko']]), 'lomake');
            }
        }
        if (!$laskettavat) {
            throw new Ilmoitus(t('This vote has no questions.'), 'lomake');
        }

        if ($e['mode'] === 'koodi') {
            $koodi = haeKoodi(kentta($in, 'koodi'));
            if (!$koodi) {
                throw new Ilmoitus(t('The voting code is not valid.'), 'koodi');
            }
            if (!kysy('INSERT OR IGNORE INTO code_votes VALUES (?, ?, ?)', [$id, $koodi['id'], $kuitti])->rowCount()) {
                throw new Ilmoitus(t('This slip has already been used to vote.'), 'kaytetty');
            }
        } else {
            $nimi = siisti(kentta($in, 'nimi'), 120);
            $avain = nimiAvain($nimi);
            if ($avain === '') {
                throw new Ilmoitus(t('Enter your name.'), 'nimi');
            }
            if (!kysy('INSERT OR IGNORE INTO name_votes VALUES (?, ?, ?, ?, ?, ?)', [$id, $avain, $nimi, $ip, time(), $kuitti])->rowCount()) {
                throw new Ilmoitus(t('{x} has already voted. If you have not voted yet, tell the chairperson.', ['x' => $nimi]), 'nimi');
            }
        }

        foreach ($laskettavat as $o) {
            kysy('UPDATE options SET votes = votes + 1 WHERE id = ?', [$o]);
        }
        kysy('UPDATE elections SET ballots = ballots + 1 WHERE id = ?', [$id]);
    });
}

// ---------------------------------------------------------------- hallinta

/** Tarkistaa valmistelulomakkeen. Palauttaa [tiedot, virheet]. */
function lueLomake(array $post): array
{
    $virheet = [];
    $tiedot = [
        'nimi'   => siisti(kentta($post, 'nimi'), 150) ?: oletusNimi(),
        'tapa'   => asetus('voting_slips') && kentta($post, 'tapa') === 'koodi' ? 'koodi' : 'nimi',
        'lasna'  => lueLasna(kentta($post, 'lasna')),
        'live'   => kentta($post, 'live') === '1',
        'kohdat' => [],
    ];
    $rivit = is_array($post['kohta'] ?? null) ? array_slice($post['kohta'], 0, (int)asetus('max_questions')) : [];
    $nro = 0;
    foreach ($rivit as $r) {
        if (!is_array($r)) {
            continue;
        }
        $otsikko = siisti(kentta($r, 'otsikko'), 180);
        $vaihtoehdot = [];
        foreach (preg_split('/\R/u', mb_scrub(kentta($r, 'vaihtoehdot'))) ?: [] as $v) {
            $v = siisti($v, 120);
            if ($v !== '') {
                $vaihtoehdot[mb_strtolower($v)] ??= $v;
            }
        }
        $vaihtoehdot = array_values($vaihtoehdot);
        if ($otsikko === '' && !$vaihtoehdot) {
            continue; // Kokonaan tyhjä kohta ohitetaan.
        }
        $nro++;
        $max = (int)kentta($r, 'max') ?: 1;
        $tiedot['kohdat'][] = ['otsikko' => $otsikko, 'max' => $max, 'vaihtoehdot' => $vaihtoehdot];
        if ($otsikko === '') {
            $virheet[] = t('Question {n} has no title.', ['n' => $nro]);
        }
        if (!$vaihtoehdot) {
            $virheet[] = t('Question {n} has no options.', ['n' => $nro]);
        } elseif ($max < 1 || $max > count($vaihtoehdot)) {
            $virheet[] = t('In question {n}, the number of choices must be 1–{max}.', ['n' => $nro, 'max' => count($vaihtoehdot)]);
        }
        if (in_array(mb_strtolower(tyhjaTeksti()), array_map('mb_strtolower', $vaihtoehdot), true)) {
            $virheet[] = t('Remove “{x}” from question {n}. It is added automatically.', ['x' => tyhjaTeksti(), 'n' => $nro]);
        }
    }
    if (!$tiedot['kohdat']) {
        $virheet[] = t('Add at least one question.');
    }
    return [$tiedot, $virheet];
}

function lueLasna(string $t): ?int
{
    $n = (int)trim($t);
    return $n > 0 ? min($n, 9999) : null;
}

function valmistele(array $t): void
{
    transaktio(kanta(), static function () use ($t): void {
        $nyk = nykyinen();
        if ($nyk && $nyk['status'] === 'open') {
            throw new Ilmoitus(t('An open vote cannot be changed. Close it first.'));
        }
        if ($nyk && $nyk['status'] === 'prepared') {
            kysy('DELETE FROM elections WHERE id = ?', [$nyk['id']]);
        }
        $id = bin2hex(random_bytes(16));
        kysy("INSERT INTO elections (id, name, mode, status, expected, live, created_at) VALUES (?, ?, ?, 'prepared', ?, ?, ?)",
            [$id, $t['nimi'], $t['tapa'], $t['lasna'], (int)$t['live'], time()]);
        foreach ($t['kohdat'] as $k) {
            kysy('INSERT INTO polls (election_id, title, max_choices) VALUES (?, ?, ?)', [$id, $k['otsikko'], $k['max']]);
            $kohta = (int)kanta()->lastInsertId();
            foreach ($k['vaihtoehdot'] as $v) {
                kysy('INSERT INTO options (poll_id, label) VALUES (?, ?)', [$kohta, $v]);
            }
            kysy('INSERT INTO options (poll_id, label, is_blank) VALUES (?, ?, 1)', [$kohta, tyhjaTeksti()]);
        }
        kysy('UPDATE current SET election_id = ?', [$id]);
    });
}

function vaadiTila(string $tila, string $id): array
{
    $e = nykyinen();
    // Tunniste estää vanhaksi jäänyttä välilehteä avaamasta tai sulkemasta väärää äänestystä.
    if (!$e || $e['status'] !== $tila || $e['id'] !== $id) {
        throw new Ilmoitus(t('The state of the vote had already changed. Check the situation below.'));
    }
    return $e;
}

function avaa(string $id): void
{
    transaktio(kanta(), static function () use ($id): void {
        $e = vaadiTila('prepared', $id);
        if ($e['mode'] === 'koodi' && !lappujenMaara()) {
            throw new Ilmoitus(t('Make the voting slips first. Without them nobody can vote with a code.'));
        }
        kysy("UPDATE elections SET status = 'open', opened_at = ? WHERE id = ?", [time(), $id]);
    });
}

function sulje(string $id): void
{
    transaktio(kanta(), static function () use ($id): void {
        vaadiTila('open', $id);
        kysy("UPDATE elections SET status = 'closed', closed_at = ? WHERE id = ?", [time(), $id]);
    });
}

/** Tilanteen näyttämisen voi vaihtaa myös kesken äänestyksen. */
function vaihdaLive(string $id, bool $live): void
{
    $n = kysy("UPDATE elections SET live = ? WHERE id = ? AND status <> 'closed'", [(int)$live, $id])->rowCount();
    if (!$n) {
        throw new Ilmoitus(t('The state of the vote had already changed. Check the situation below.'));
    }
}

function piilota(string $id): void
{
    transaktio(kanta(), static function () use ($id): void {
        vaadiTila('closed', $id);
        kysy('UPDATE current SET election_id = NULL');
    });
}

function poistaAanestys(string $id): void
{
    transaktio(kanta(), static function () use ($id): void {
        if (!kysy("DELETE FROM elections WHERE id = ? AND status <> 'open'", [$id])->rowCount()) {
            throw new Ilmoitus(t('An open vote cannot be deleted.'));
        }
    });
    tyhjennaWal();
}

function poistaLokit(): int
{
    $n = transaktio(kanta(), static function (): int {
        $n = kysy("DELETE FROM name_votes WHERE election_id IN (SELECT id FROM elections WHERE status = 'closed')")->rowCount();
        kysy("DELETE FROM code_votes WHERE election_id IN (SELECT id FROM elections WHERE status = 'closed')");
        kysy("UPDATE elections SET log_cleared_at = ? WHERE status = 'closed' AND log_cleared_at IS NULL", [time()]);
        return $n;
    });
    tyhjennaWal();
    return $n;
}

/** Poistetut tiedot eivät saa jäädä SQLiten aputiedostoon. */
function tyhjennaWal(): void
{
    kanta()->query('PRAGMA wal_checkpoint(TRUNCATE)')->fetchAll();
}

// ---------------------------------------------------------------- laput

function lappujenMaara(): int
{
    return (int)kysy('SELECT COUNT(*) FROM codes WHERE void = 0')->fetchColumn();
}

function laput(?int $alkaen = null): array
{
    return kysy('SELECT num, code FROM codes WHERE void = 0 AND num >= ? ORDER BY num', [$alkaen ?? 0])->fetchAll();
}

function uusiLappu(): int
{
    $num = 1 + (int)kysy('SELECT COALESCE(MAX(num), 0) FROM codes')->fetchColumn();
    do {
        $koodi = '';
        for ($i = 0; $i < 8; $i++) {
            $koodi .= KOODI_MERKIT[random_int(0, strlen(KOODI_MERKIT) - 1)];
        }
    } while (!kysy('INSERT OR IGNORE INTO codes (num, code) VALUES (?, ?)', [$num, $koodi])->rowCount());
    return $num;
}

/** Luo laput. Palauttaa ensimmäisen uuden lapun numeron. */
function luoLaput(int $maara, bool $korvaaVanhat): int
{
    if ($maara < 1 || $maara > 500) {
        throw new Ilmoitus(t('You can make 1–500 slips at a time.'));
    }
    return transaktio(kanta(), static function () use ($maara, $korvaaVanhat): int {
        if ($korvaaVanhat) {
            $e = nykyinen();
            if ($e && $e['status'] === 'open' && $e['mode'] === 'koodi') {
                throw new Ilmoitus(t('Old slips cannot be replaced while a vote is open.'));
            }
            kysy("UPDATE elections SET log_cleared_at = ? WHERE mode = 'koodi' AND status = 'closed' AND log_cleared_at IS NULL", [time()]);
            kysy('DELETE FROM codes');
        }
        $eka = uusiLappu();
        for ($i = 1; $i < $maara; $i++) {
            uusiLappu();
        }
        return $eka;
    });
}

function poistaLaput(): void
{
    transaktio(kanta(), static function (): void {
        $e = nykyinen();
        if ($e && $e['status'] === 'open' && $e['mode'] === 'koodi') {
            throw new Ilmoitus(t('Slips cannot be deleted while a vote that uses them is open.'));
        }
        // Käyttötiedot poistuvat lappujen mukana, joten perillemenoa ei voi enää tarkistaa.
        kysy("UPDATE elections SET log_cleared_at = ? WHERE mode = 'koodi' AND status = 'closed' AND log_cleared_at IS NULL", [time()]);
        kysy('DELETE FROM codes');
    });
    tyhjennaWal();
}

/** Mitätöi kadonneen lapun ja tekee uuden tilalle. */
function vaihdaLappu(int $num): int
{
    return transaktio(kanta(), static function () use ($num): int {
        $vanha = kysy('SELECT id FROM codes WHERE num = ? AND void = 0', [$num])->fetchColumn();
        if (!$vanha) {
            throw new Ilmoitus(t('No valid slip with number {n} was found.', ['n' => $num]));
        }
        kysy('UPDATE codes SET void = 1 WHERE id = ?', [$vanha]);
        $uusi = uusiLappu();
        // Jos vanhalla lapulla on jo äänestetty avoimessa äänestyksessä, uusi käy vasta seuraavaan.
        $e = nykyinen();
        if ($e && $e['status'] === 'open') {
            kysy('INSERT INTO code_votes SELECT v.election_id, c.id, ? FROM code_votes v, codes c
                  WHERE v.election_id = ? AND v.code_id = ? AND c.num = ?',
                [bin2hex(random_bytes(32)), $e['id'], $vanha, $uusi]);
        }
        return $uusi;
    });
}

// ---------------------------------------------------------------- kirjautuminen

function kirjaudu(string $salasana, string $ip): void
{
    $avain = rajoitusAvain($ip);
    // Yritys kirjataan ennen salasanan tarkistusta, joten rinnakkaiset arvaukset eivät ohita rajaa.
    $yrityksia = transaktio(kanta(), static function () use ($avain): int {
        kysy('DELETE FROM login_tries WHERE at < ?', [time() - 600]);
        $n = (int)kysy('SELECT COUNT(*) FROM login_tries WHERE ip = ?', [$avain])->fetchColumn();
        if ($n < 10) {
            kysy('INSERT INTO login_tries VALUES (?, ?)', [$avain, time()]);
        }
        return $n;
    });
    if ($yrityksia >= 10) {
        throw new Ilmoitus(t('Too many failed attempts. Wait 10 minutes.'));
    }
    if (!password_verify($salasana, (string)asetus('admin_password_hash'))) {
        throw new Ilmoitus(t('Wrong password.'));
    }
    kysy('DELETE FROM login_tries WHERE ip = ?', [$avain]);
}
