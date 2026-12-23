# Voting app for club and association meetings

A small self-hosted PHP app that lets people at a meeting vote with their own phones. Originally made for the annual meeting of an amateur radio club.

*Suomeksi: [README.fi.md](README.fi.md)*

> **Good for:** the internal meetings of clubs, associations and housing companies where the organisers are trusted.
> **Not for:** official elections. The server administrator can always change the program and the database.

## Features

- Vote by name, or with code slips (QR code, one vote per slip) when `voting_slips` is on
- Several questions in one vote, and several choices per question
- Everyone sees how many have voted, before and after voting, for example "12 / 25 voted"
- Results appear only when voting closes. Ties are pointed out.
- A dropped connection neither loses a vote nor counts it twice
- Meeting room screen, archive and a printout for the minutes
- English (default), Finnish and Swedish

## Requirements

- PHP 8.1 or newer with `pdo_sqlite` and `mbstring`
- HTTPS
- PHP must be able to write to the `data/` folder

## Installation

1. Copy the files to your server.
2. Open the site in a browser and choose the admin password. You get a ready-made `config.php`.
3. Upload `config.php` to the same folder as `index.php`.
4. Log in at `?page=admin`.

All settings are explained in [config.example.php](config.example.php).

The database is created automatically in `data/`. Its file name is random, and `.htaccess` blocks downloads on Apache.
**Nginx does not read `.htaccess`.** Add this to the server configuration:

```nginx
location ~ /(data|app|lang)/ { deny all; }
```

Or move the database outside the web root with the `data_dir` setting.

### Behind a reverse proxy

If the site is behind Nginx Proxy Manager, Cloudflare or similar, set `trusted_proxies`. Otherwise everyone appears to have the same IP address, and one visitor's wrong passwords block the admin login for everyone for 10 minutes.

## Running a meeting

These steps use voting slips, which are recommended for formal meetings. Turn them on with `'voting_slips' => true`. For informal votes by name, skip steps 1 and 2.

1. **Before the meeting:** make and print the voting slips, cut them apart and shuffle them.
2. **At the door:** give one slip to each eligible voter. Do not record who got which.
3. Open the meeting room screen (`?page=screen`).
4. Prepare a vote, enter the number of people present and start.
5. Close voting when everyone has voted. The results appear on the phones and the screen.
6. Print the result for the minutes.
7. **After the meeting:** remove personal data under "Archive" on the admin page.

The same slips work for every vote of the meeting. Someone without a phone can vote on another person's device with their own slip.

## Ballot secrecy

- Votes are stored only as counters. Individual ballots are never stored.
- When voting with codes, the app stores only that a slip has been used. It stores no name, IP address or time.
- When voting by name, the app stores the name, IP address and time, but not the choices. Anyone can type someone else's name.
- The code is in the `#` part of the address, so it does not end up in the web server's log.
- Limitation: anyone who can read the database during voting can watch the counters change one vote at a time. The web server's own log also shows when and from which IP address a vote was sent, but not the choices.

## Updating

Unpack the new version over the old one. `config.php` and the database are not in the package, so they are kept. To back up, copy `config.php` and the `data/` folder.

## Adding a language

Copy `lang/fi.php`, translate the values and add the language to the list in `app/kieli.php`. The comments and function names in the code are in Finnish.

## License

MIT, see [LICENSE](LICENSE). Includes [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) by Kazuhiko Arase (MIT).
