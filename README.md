# 861-Adventskalender

Mobile Web-App (PWA) für genau zwei Personen, die sich vom 1. bis 24. Dezember gegenseitig Türchen
befüllen: Rätsel, Live-Duelle im Videocall, Aufgaben über den Tag, Gutscheine – und am 24.12. das
Finale mit Lösungswort und Rückblick. Konzept: [doc/konzept.md](doc/konzept.md).

PHP 8.4, SQLite, Vanilla JS (ES-Module, kein Build). Login nur über Google.

## Lokal starten

```sh
composer install
cp .env.example .env          # APP_ENV=dev: Anmeldung nur mit Namen, Daten in .localdata/
php -S 127.0.0.1:8080 -t public public/router.php
```

Mit `FAKE_NOW=2026-12-01 07:00` in `.env` läuft die Uhr ab diesem Zeitpunkt (nur mit `APP_ENV=dev`),
so lassen sich Türchen vor dem Advent ausprobieren. Zwei Nutzer: zweites Browserfenster privat öffnen.

Tests: `vendor/bin/phpunit` (In-Memory-SQLite, `Clock::set()` für die Zeit).

## Was die App kann

- **Kalender anlegen** mit Titel, Verteilung (abwechselnd oder jeder für jeden), Tag für „Was ich an
  dir schätze“ (fest oder Überraschung 8.–20.12.), Lösungswort (bis 23 Buchstaben) und Öffnungszeit.
- **Einladen** per Link (32 Byte Zufall, nur der Hash wird gespeichert, einmalig, 7 Tage gültig,
  ein neuer Link macht den alten ungültig). Teilen per Web Share / WhatsApp.
- **Befüllen**: pro Türchen Typ wählen, Formular ausfüllen, „Beispiel übernehmen“. Lösungen
  (`secret`-Felder) liegen getrennt in `solution_json` und gehen nie an den Browser des Empfängers.
  Inhalte des Gegenübers liefert der Server erst ab Öffnungszeit (Serverzeit, Europe/Berlin).
- **Türchen-Typen (MVP)**: Reaktions-Duell, Speed-Quiz, Emoji-Rätsel, Kopfrechnen-Sprint,
  Geteilte Hinweise, Wer kennt wen besser, Rätsel des Tages, Foto-Challenge, Gutes tun, Gutschein,
  dazu die Spezial-Türchen „Was ich an dir schätze“ und Finale. Die übrigen 13 Typen aus dem Konzept
  stehen als „kommt bald“ in der Auswahl (`Registry::PLANNED`).
- **Live-Raum**: Polling alle 750 ms, nur solange ein Live-Türchen offen ist. Sind beide da, setzt
  der Server einen gemeinsamen Start 3,5 s in der Zukunft; jedes Handy misst lokal mit
  `performance.now()` und schickt nur das Ergebnis. „Allein spielen“, wenn der andere nicht da ist
  (er spielt später gegen das Ergebnis), „Neu starten“ bei Problemen.
- **Punkte**: Duell 3/1 (Gleichstand 2/2), kooperativ je 2, über den Tag 2 innerhalb der Frist.
  Aufholbonus +1 bei Duellen ab 10 Punkten Rückstand. Live-Türchen bringen nur an ihrem Tag Punkte.
  Jedes erledigte Türchen deckt einen Buchstaben des Lösungsworts auf.
- **Auto-Befüllen**: leere Türchen bekommen am Vorabend um 22:00 ein Reaktions- oder Kopfrechen-Duell.
- **Übungsraum** (Tab „Mehr“): Live-Typen jederzeit ohne Punkte ausprobieren – für den Test mit
  zwei Handys im echten Videocall vor dem 1.12.
- **Push** (Web Push, VAPID): „Türchen 7 ist offen“ zur eigenen Uhrzeit, Erinnerung ans Befüllen
  (2 Tage vorher und am Vorabend um 18 Uhr), Erinnerung an die 3 Dinge, Nachweis eingereicht /
  bestätigt, „Steffen wartet bei Türchen 7“. Auf dem iPhone nur mit App auf dem Home-Bildschirm.
- **Fotos**: im Browser auf 1600 px verkleinert, auf dem Server mit GD neu kodiert (EXIF/GPS fällt
  weg), Ablage unter `<DATA_DIR>/uploads/`, Auslieferung nur nach Berechtigungsprüfung.

### Entscheidungen, die das Konzept offen ließ

- **Quiz-Typen mit Inhalt** (Speed-Quiz, Emoji-Rätsel): Wer befüllt, kennt die Antworten. Er ist
  deshalb Spielleiter (sieht Fragen, Lösungen und jede Antwort live), der Empfänger spielt. Punkte
  für den Empfänger: ab 80 % richtig 3, ab 50 % 2, sonst 1.
- **Geteilte Hinweise**: Der Empfänger löst mit Hinweis A, der Ersteller hält Hinweis B und gibt ihn
  im Call weiter.
- **Gutschein**: Auspacken gibt den Buchstaben, aber keine Punkte.
- **Schätzen-Tag „Überraschung“**: Das Spezial-Türchen kommt zusätzlich zum normalen Türchen, damit
  „Meine Türchen“ den Tag nicht verrät. Erinnerungen kommen dann am 1., 4. und 7.12.
- **E-Mail-Erinnerungen** aus dem Konzept fehlen noch (kein SMTP konfiguriert); Push ist eingebaut.
- **Türchen-Bilder** sind gezeichnete SVG-Türchen (`doorSvg()` in `public/js/ui.js`), noch keine
  generierten WebP-Bilder.

## Betrieb (Container, wie die anderen 861app-Apps)

FrankenPHP (Caddy, PHP 8.4) im Docker-Container, Code schreibgeschützt unter `/app`, Document-Root
`public/`. Vorhandene Dateien liefert Caddy aus, alles andere geht an `public/index.php` (keine
`.htaccess`). HTTPS endet bei Cloudflare; `X-Forwarded-Proto` und `CF-Connecting-IP` werden nur von
vertrauten Proxys übernommen (`src/Http/Proxy.php`). Geschrieben wird nur ins Datenverzeichnis.

| Variable | Bedeutung |
| --- | --- |
| `DATA_DIR` (oder `APP_DATA_DIR`) | `advent.sqlite`, `uploads/`, `backups/`, `app.key` |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_KEY` | Google-Login (`GOOGLE_CLIENT_SECRET` geht auch) |
| `APP_URL` | optional, sonst Host der Anfrage. Redirect-URI im Google-Client: `<APP_URL>/auth/callback` |
| `PHP_INI_SCAN_DIR` | `:/app/docker/php` lädt `docker/php/advent.ini` |
| `CRON_TOKEN` | Webcron `/cron` (Header `X-Cron-Token` oder `?token=`) |
| `APP_SECRET`, `VAPID_*` | optional, sonst erzeugt die App sie selbst (Datei bzw. Datenbank) |

Vorlage: [docker/env.example](docker/env.example).

- **Nach jedem Deploy:** `php tools/console.php migrate` (sonst zieht die App das Schema beim ersten
  Zugriff nach).
- **Zeitgesteuertes** (Auto-Befüllen, Push, Aufräumen, nächtliche Sicherung per `VACUUM INTO` nach
  `<DATA_DIR>/backups/`, 14 Stück): läuft nach normalen Anfragen höchstens einmal pro Minute mit.
  Damit die Push-Nachricht um 6:30 pünktlich kommt, auch wenn niemand die App offen hat, braucht es
  einen Webcron jede Minute auf `https://<domain>/cron` mit `CRON_TOKEN`
  (oder `php /app/tools/console.php cron` im Container).
- **Lebenstest:** `GET /health` → 200 / 503.
- **Notfallzugang**, falls Google streikt: `php tools/console.php login-link <email>`.
- **Google-Client im Testmodus:** nur eingetragene Testnutzer können sich anmelden – die Adresse des
  Partners dort eintragen oder die App veröffentlichen (für `openid email profile` ohne Prüfung).

### Deployment

`.github/workflows/deploy.yml` (der gemeinsame Plattform-Workflow): Jeder Push auf `main` prüft
PHP-Syntax und Composer, führt PHPUnit aus und löst dann per SSH den Deploy auf dem Server aus; der
Server holt den Commit, installiert `vendor/` und startet den Container neu. Ein Push auf `main` ist
damit eine Veröffentlichung; Pull Requests werden nur geprüft.

Secrets im Repo: `DEPLOY_HOST`, `DEPLOY_KNOWN_HOSTS`, `DEPLOY_SSH_KEY` (gibt die Plattform mit
`app new` / `app ci-key` aus), optional die Variable `DEPLOY_PORT`.

## Aufbau

```
public/            index.php (Front-Controller, /health, /cron), app.html, sw.js, manifest,
                   css/app.css, js/ (app, api, ui, push, views/, games/), fonts/, icons.svg
src/               Config, Db (Schema), Auth (Google OIDC), Calendars, Doors (Sichtbarkeit,
                   Live-Raum), Appreciations, Files, Push, Cron, Schedule, Text (Antwortvergleich)
src/Types/         ein PHP-Typ je Türchen-Typ (Formular-Schema, Ansicht, Aktionen, Auswertung)
tools/console.php  migrate, cron, backup, login-link, users
tests/             PHPUnit
```

Ein neuer Türchen-Typ besteht aus drei Teilen: Klasse in `src/Types/` (Felder, `view`, `act`),
Eintrag in `Registry::TYPES` und eine Spielansicht `public/js/games/<typ>.js` (in `door.js` unter
`GAMES` eintragen, in `sw.js` unter `SHELL`). Bestehende Türchen bleiben unberührt.
