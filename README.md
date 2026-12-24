# Voting app for club and association meetings

**English** · [Suomi](README.fi.md) · [Svenska](README.sv.md)

People at a meeting vote with their own phones, and the results appear when voting closes. You run the app on your own web server. It needs only PHP: no database server, no accounts for voters and nothing to install on the phones. It was first made for the annual meeting of an amateur radio club.

![Phone: choosing, vote saved, results](docs/images/phone-en.png)

*On the phone: make your choices, see that the vote was saved, and see the results when voting closes. All names in the pictures are invented.*

> **Good for** the internal meetings of clubs, associations and housing companies where the organisers are trusted. **Not for official elections:** whoever runs the server can always change the program and the database.

## Features

- Several questions in one vote, and several choices per question, for example up to 3 board members
- A blank vote option is added to every question
- Everyone sees how many have voted, before and after voting: “12 / 25 voted”
- Results appear when voting closes, and ties are pointed out. If you want, the standings can be shown live during voting.
- A dropped connection neither loses a vote nor counts it twice
- Works on phones, tablets and computers
- A large screen for the meeting room, no login needed, an archive and a printout for the minutes
- English, Finnish and Swedish. Each voter can choose their own language.

## Two ways to vote

**By name (default).** The voter types their name. This is quick, but anyone who knows the address can type any name. Use it for informal votes.

**With voting slips.** Everyone entitled to vote gets a printed slip with a QR code. Each slip gives one vote in each ballot, and the app does not store names. Recommended for formal meetings. Turn it on with `'voting_slips' => true`.

![Printed voting slips with QR codes](docs/images/slips-en.png)

## Installation

You need PHP 8.1 or newer with `pdo_sqlite` and `mbstring`, HTTPS, and write permission for PHP to the `data/` folder.

1. Copy the files to your server.
2. Open the site in a browser and choose the admin password. The setup page gives you a ready-made `config.php`.
3. Upload `config.php` to the same folder as `index.php`.
4. Log in at `?page=admin`.

The database is created automatically in `data/`. On Apache, the included `.htaccess` blocks access to it. **Nginx does not read `.htaccess`**, so add this to the server configuration:

```nginx
location ~ /(data|app|lang)/ { deny all; }
```

If the app is in a subfolder and this rule does not take effect, check the order of your `location` blocks. You can also move the database outside the web root with `data_dir`.

## Running a meeting

1. If you use voting slips, make and print them, cut them apart and shuffle them. Give one to each eligible voter, and do not record who got which.
2. Prepare the vote on the admin page and enter the number of eligible voters present. Choose whether the standings are shown live. This is off by default and best left off when electing people.
3. Open the meeting room screen, `?page=screen`.
4. Start voting. The form appears on the phones automatically.
5. Close voting when everyone has voted. The results appear on the phones and the screen.
6. Print the result for the minutes.
7. After the meeting, remove personal data under “Archive”.

The same slips work for every vote of the meeting. Someone without a phone can vote on another person’s device with their own slip. A lost slip can be replaced on the admin page.

![Admin page with a prepared vote](docs/images/admin-en.png)

The meeting room screen shows the question, the options, how many are chosen and how many have voted. When there are several questions, it changes between them:

![Meeting room screen during voting](docs/images/screen-open-en.png)

When “Show the standings live” is on, the screen shows the votes and the leader during voting. Those who have already voted see the same on their phones. It can be switched on the admin page while voting is open. The screen is public to anyone who knows its address:

![Meeting room screen with live standings](docs/images/screen-live-en.png)

When voting closes, the bars grow and the result is shown:

![Meeting room screen with results](docs/images/screen-results-en.png)

## Settings

All settings are at the top of `config.php`.

| Setting | What it does |
|---|---|
| `admin_password_hash` | Hash of the admin password |
| `language` | Default language: `en`, `fi` or `sv` |
| `default_title` | Title when no vote is open. Empty = “Voting”. |
| `voting_slips` | `true` = voting slips can be used. Default `false`. |
| `turnstile_enabled` | `true` = Cloudflare Turnstile on the admin login |
| `turnstile_site_key` | Turnstile site key |
| `turnstile_secret_key` | Turnstile secret key. Never publish it. |
| `trusted_proxies` | Addresses of your reverse proxy. Leave empty if you do not use one. |
| `ip_header` | Header with the visitor’s IP address. Cloudflare: `CF-Connecting-IP`. |
| `timezone` | Time zone |
| `max_questions` | Maximum number of questions in one vote |
| `data_dir` | Database folder. Empty = `data/`. |
| `poll_ms` | How often phones check for changes, in milliseconds |
| `poll_background_ms` | The same when the page is in the background |

## Ballot secrecy and security

- Votes are stored only as counters. Individual ballots are never stored.
- With voting slips, the app stores only that a slip has been used: no name, IP address or time.
- When voting by name, the app stores the name, IP address and time, but not the choices.
- The slip code is in the `#` part of the address, so it does not end up in the web server’s log.
- Admin login is blocked for 10 minutes after 10 failed attempts from the same IP address. Behind a reverse proxy, set `trusted_proxies`, or one visitor’s wrong passwords can block everyone.
- **Limitation:** anyone who can read the database during voting can watch the counters change one vote at a time. The web server’s own log also shows when and from which IP address a vote was sent, but not the choices.

## Updating

Copy the new version over the old one. `config.php` and the database are not included in the package, so they are kept. To back up, copy `config.php` and the `data/` folder. Changes are listed in [CHANGELOG.md](CHANGELOG.md).

## Adding a language

Copy `lang/fi.php`, translate the values and add the language to the list in `app/kieli.php`. Comments and function names in the code are in Finnish.

## License

MIT, see [LICENSE](LICENSE). Includes [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) by Kazuhiko Arase (MIT).
