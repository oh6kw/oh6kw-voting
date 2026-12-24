# Changelog

## 2.3.1 – 2026-12-24

- New meeting room screen. During voting it shows the question, the options, how many are chosen and how many have voted. Afterwards the bars grow and the winner is shown large. It still needs no login.
- New choice for each vote: "Show the standings live". The screen then shows votes and the leader while voting is open, and so do the phones of those who have already voted. Off by default. It can also be switched on the admin page during voting.
- The voter's name is remembered in their own browser for the next vote.
- With several questions, the screen changes between them, so the text stays large.
- The voting page uses the whole width on computers. The button to review choices stays visible at the bottom.
- The database is updated automatically. Earlier votes, slips and results are kept.

## 2.2.0 – 2026-12-23

- Voting slips are now a setting, `voting_slips`, and off by default. When off, people vote by name.
- All voting slips can be deleted on the admin page.
- All settings are at the top of `config.php` and the explanations below them.

## 2.1.0 – 2026-12-23

- English is now the default language. Finnish and Swedish can be chosen in the settings or at the bottom of the page.
- Settings in `config.php` have English names. The Finnish names of version 2.0.0 still work.
- Addresses are now `?page=admin` and `?page=screen`. The old addresses still work.
- The setup page accepts passwords of 8 characters or more (previously 10).
- "Blank vote" is shown in each voter's own language. The setting for its text was removed.

## 2.0.0 – 2026-12-23

### Fixed
- Voting can be limited to eligible voters with single-use codes.
- "First Last" and "Last First" count as the same voter.
- Admin login attempts are limited by IP address, 10 in 10 minutes. The old limit could be bypassed with a new session.
- The admin password is stored as a hash. Passwords and keys moved from the code to `config.php`.
- Text in the vote form is kept when something is missing.
- Options are entered one per line, so they can contain commas.
- Status polling no longer needs a database write lock.
- The real IP address and HTTPS are recognised behind a trusted proxy.
- PHP requirement corrected to 8.1, and the deprecated `curl_close()` removed.
- Technical errors and file paths are not shown to visitors.
- A failed database setup no longer goes unnoticed.

### Added
- Printable QR voting slips, extra slips and replacement of lost slips
- Number of people present and a progress bar
- Several choices per question, and notice of ties
- Large choice buttons and a review step before sending
- Automatic resending when the connection drops, counted only once
- Meeting room screen, archive, printout for the minutes and removal of personal data
- Warning when files of the old version are left on the server

### Changed
- Turnstile protects only the admin login, so a Turnstile outage cannot stop voting.
- New database. Votes from the old version are not migrated.
