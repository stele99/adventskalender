# 861-Adventskalender

Mobile Web-App (PWA) für genau zwei Personen, die sich vom 1. bis 24. Dezember gegenseitig Türchen
befüllen: Rätsel, Live-Duelle (am selben Tisch oder per Videocall), Aufgaben über den Tag, Gutscheine – und am 24.12. das
Finale mit Lösungswort und Rückblick. Konzept: [doc/konzept.md](doc/konzept.md).

PHP 8.4, SQLite, Vanilla JS (ES-Module, kein Build). Login nur über Google.

## Lokal starten

```sh
composer install
cp .env.example .env          # APP_ENV=dev: Anmeldung nur mit Namen, Daten in .localdata/
php -S 127.0.0.1:8080 -t public public/router.php
```

Mit `APP_ENV=dev` gibt es unter „Mehr“ eine **Zeitreise** (oder `FAKE_NOW=2026-12-01 07:00` in
`.env`): Die Uhr läuft ab dem gewählten Zeitpunkt weiter, so lassen sich Türchen vor dem Advent
ausprobieren. Zwei Nutzer: zweites Browserfenster privat öffnen. Im LAN erreichbar mit
`php -S 0.0.0.0:8080 …` (im Entwicklungsmodus klappt die Anmeldung dann auch über `http`).

Tests: `vendor/bin/phpunit` (In-Memory-SQLite, `Clock::set()` für die Zeit).

## Was die App kann

- **Kalender anlegen** mit Titel, Verteilung (abwechselnd oder jeder für jeden), Tag für „Was ich an
  dir schätze“ (fest oder Überraschung 8.–20.12.), Lösungswort (bis 23 Buchstaben) und Öffnungszeit.
- **Einladen** per Link (32 Byte Zufall, nur der Hash wird gespeichert, einmalig, 7 Tage gültig,
  ein neuer Link macht den alten ungültig). Teilen per Web Share / WhatsApp.
- **Befüllen**: pro Türchen Typ wählen, Formular ausfüllen, „Beispiel übernehmen“. Lösungen
  (`secret`-Felder) liegen getrennt in `solution_json` und gehen nie an den Browser des Empfängers.
  Inhalte des Gegenübers liefert der Server erst ab Öffnungszeit (Serverzeit, Europe/Berlin).
- **Türchen-Typen**: alle 23 aus dem Konzept plus die Spezial-Türchen „Was ich an dir schätze“
  und Finale.
  - *Duell*: Reaktions-Duell, Speed-Quiz, Emoji-Rätsel, Zoom-Bild, Kopfrechnen-Sprint, Memory-Duell,
    Anagramm-Rennen, Schätz-Duell, Plätzchen-Tausch (Match-3, 60 s), Vier in einer Reihe (nur zu zweit)
  - *Kooperativ*: Geteilte Hinweise, Montagsmaler (Live-Zeichnen), Gedanken-Sync,
    Mini-Escape-Room, Gemeinsames Codeschloss
  - *Kennen*: Wer kennt wen besser, Dies oder das, Erinnerungs-Quiz
  - *Tag*: Rätsel des Tages, Foto-Challenge, Gutes tun, Countdown-Aufgabe
  - *Überraschung*: Gutschein, Versteck oder Post, Zeitkapsel (öffnet am 1.12. nächsten Jahres)
- **Bonus-Duelle**: An zufälligen Tagen (keine / 6 / 12, beim Anlegen und unter „Mehr“) legt die
  App zusätzlich ein inhaltsfreies Live-Duell an (Reaktion, Kopfrechnen, Memory, Anagramm, Schätzen). Es
  bleibt bis zum Öffnen geheim, zählt für die Punkte, aber nicht fürs Lösungswort (`src/Bonus.php`).
- **„So geht’s“**: Beim ersten Öffnen eines Türchens erklärt ein Dialog das Spiel passend zur
  Rolle (Spieler, Spielleiter, Zeichner …) samt Punkteregel; über „?“ jederzeit wieder. Im Live-Raum
  zählt erst als anwesend, wer den Dialog geschlossen hat – der Countdown startet also nie dahinter.
  Texte: `public/js/games/howto.js`.
- **Live-Raum**: Polling alle 750 ms, nur solange ein Live-Türchen offen ist. Sind beide da, setzt
  der Server einen gemeinsamen Start 3,5 s in der Zukunft; jedes Handy misst lokal mit
  `performance.now()` und schickt nur das Ergebnis. „Allein spielen“, wenn der andere nicht da ist
  (er spielt später gegen das Ergebnis), „Neu starten“ bei Problemen.
- **Punkte**: Duell 3/1 (Gleichstand 2/2), kooperativ je 2, über den Tag 2 innerhalb der Frist.
  Aufholbonus +1 bei Duellen ab 10 Punkten Rückstand. Live-Türchen bringen nur an ihrem Tag Punkte.
  Jedes erledigte Türchen deckt einen Buchstaben des Lösungsworts auf.
- **Vorbefüllen**: Beim Anlegen füllt die App per Zufall die Hälfte (oder alle / keine) der Türchen
  jedes Teilnehmers mit fertigen Inhalten (Duelle, Beispiel-Quiz, Rätsel, gute Taten,
  Foto-Aufgaben …); Türchen 1 ist immer ein Reaktions-Duell. Unter „Befüllen“ gibt es „Rest von der
  App befüllen lassen“ (`src/Prefill.php`).
- **Einrichtung**: Beim Anlegen sind nur Titel, Verteilung und Vorbefüllen zu entscheiden, der Rest
  steckt in „Weitere Einstellungen“. Im Kalender führt eine Checkliste durch Einladen, 3 Dinge,
  Türchen, Installieren und Benachrichtigungen.
- **Auto-Befüllen**: leere Türchen bekommen am Vorabend um 22:00 ein inhaltsfreies Duell.
- **Übungsraum** (Tab „Mehr“): Live-Typen jederzeit ohne Punkte ausprobieren – für den Test mit
  zwei Handys vor dem 1.12.
- **Push** (Web Push, VAPID): „Türchen 7 ist offen“ zur eigenen Uhrzeit, Erinnerung ans Befüllen
  (2 Tage vorher und am Vorabend um 18 Uhr), Erinnerung an die 3 Dinge, Nachweis eingereicht /
  bestätigt, „Steffen wartet bei Türchen 7“ und „Steffen ist gerade online“ (`src/Online.php`: nur
  1.–24.12., wer nach 15 Minuten Pause die App öffnet, höchstens alle 3 Stunden, nicht 22:30–6 Uhr,
  nicht wenn der andere selbst gerade da ist, abschaltbar unter „Mehr“). Auf dem iPhone nur mit App
  auf dem Home-Bildschirm.
- **Installieren**: Wer die App im Handy-Browser öffnet, bekommt den Hinweis „Als App auf den
  Home-Bildschirm“ (Android mit Installieren-Knopf, iPhone mit Anleitung; „Später“ = 3 Tage Ruhe).
  Im Kalender fragt eine Karte nach Benachrichtigungen (`public/js/install.js`). App-Name
  „Adventskalender“, Icons aus `public/app-icon.svg` per `tools/make-icons.cjs`.
- **Fotos**: im Browser auf 1600 px verkleinert, auf dem Server mit GD neu kodiert (EXIF/GPS fällt
  weg), Ablage unter `<DATA_DIR>/uploads/`, Auslieferung nur nach Berechtigungsprüfung.

### Entscheidungen, die das Konzept offen ließ

- **Quiz-Typen mit Inhalt** (Speed-Quiz, Emoji-Rätsel): Wer befüllt, kennt die Antworten. Er ist
  deshalb Spielleiter (sieht Fragen, Lösungen und jede Antwort live), der Empfänger spielt. Punkte
  für den Empfänger: ab 80 % richtig 3, ab 50 % 2, sonst 1.
- **Geteilte Hinweise**: Der Empfänger löst mit Hinweis A, der Ersteller hält Hinweis B und gibt ihn
  weiter.
- **Gutschein**: Auspacken gibt den Buchstaben, aber keine Punkte.
- **Memory-Duell und Anagramm-Rennen** laufen ohne Eingabe (Symbole bzw. eingebaute Wortliste);
  eigene Fotos bzw. eigene Wörter gibt es noch nicht.
- **Schätz-Duell** nimmt ohne eigene Fragen welche aus einem eingebauten Katalog (dann schätzen
  beide). Mit eigenen Fragen kennt der Ersteller die Zahlen, dann schätzt nur der Empfänger und eine
  Runde zählt bei höchstens 25 % Abweichung.
- **Spielleiter-Prinzip** auch bei Zoom-Bild, Erinnerungs-Quiz, Escape-Room und Codeschloss: Wer
  befüllt, kennt die Lösung und hilft bzw. leitet an. Beim Montagsmaler zeichnet der Ersteller.
  Beim Quiz und Zoom-Bild kann der Spielleiter knappe Antworten gelten lassen.
- **Gedanken-Sync** ist ab 2 von 5 gleichen Wörtern gelöst; knapp daneben dürfen beide per
  „Zählt!“ werten. **Montagsmaler** ist ab 2 von 3 erratenen Begriffen gelöst.
- **Versteck oder Post** und **Zeitkapsel** geben wie der Gutschein den Buchstaben, keine Punkte.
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
| `ADMIN_EMAILS` | Admins, mehrere mit Komma: Überblick über alle Kalender, Mitspieler und Fortschritt (nur Zahlen, keine Inhalte) unter „Mehr“ → Admin-Überblick |
| `APP_SECRET`, `VAPID_*` | optional, sonst erzeugt die App sie selbst (Datei bzw. Datenbank) |

Vorlage: [docker/env.example](docker/env.example).

- **Nach jedem Deploy:** `php tools/console.php migrate` (sonst zieht die App das Schema beim ersten
  Zugriff nach).
- **Webcron (empfohlen):** jede Minute `https://<domain>/cron?token=<CRON_TOKEN>` aufrufen
  (`CRON_TOKEN` in der ENV, mindestens 16 Zeichen; alternativ Header `X-Cron-Token`). Ohne oder mit
  falschem Token antwortet `/cron` mit 403. Der Cron erledigt: Push „Türchen X ist offen“ zur eigenen
  Uhrzeit (Standard 6:30), Befüll-Erinnerungen (täglich 18 Uhr, wenn in den nächsten 2 Tagen eigene
  Türchen leer sind, sonst alle 3 Tage ein Wochenüberblick), Erinnerung an die 3 Dinge, Auffüllen
  leerer Türchen um 22 Uhr, Bonus-Duelle, Push-Versand, Aufräumen und die nächtliche Sicherung per
  `VACUUM INTO` nach `<DATA_DIR>/backups/` (14 Stück). Ohne Webcron läuft das nur nach normalen
  Anfragen mit – dann kommt die Morgen-Nachricht erst, wenn jemand die App öffnet.
  Im Container geht auch `php /app/tools/console.php cron`.
- **Lebenstest:** `GET /health` → 200 / 503.
- **Caching:** Cloudflare speichert statische Dateien stundenlang. Deshalb lädt die App JS/CSS unter
  `/v/<version>/…` (Version aus den Dateien berechnet, `src/Assets.php`); jeder Deploy ist sofort
  bei allen. Der Service Worker (`assets/sw.js`) kommt über PHP mit `no-store`.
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
public/            index.php (Front-Controller, /health, /cron, /v/…, /sw.js), app.html, manifest,
                   css/app.css, js/ (app, api, ui, push, views/, games/), fonts/, icons.svg
src/               Config, Db (Schema), Auth (Google OIDC), Calendars, Doors (Sichtbarkeit,
                   Live-Raum), Appreciations, Files, Push, Cron, Schedule, Text (Antwortvergleich)
src/Types/         ein PHP-Typ je Türchen-Typ (Formular-Schema, Ansicht, Aktionen, Auswertung)
tools/console.php  migrate, cron, backup, login-link, users
tests/             PHPUnit
```

Ein neuer Türchen-Typ besteht aus drei Teilen: Klasse in `src/Types/` (Felder, `view`, `act`),
Eintrag in `Registry::TYPES` und eine Spielansicht `public/js/games/<typ>.js` (in `door.js` unter
`GAMES` eintragen). Bestehende Türchen bleiben unberührt.
