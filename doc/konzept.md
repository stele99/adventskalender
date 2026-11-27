# 861-Adventskalender – Konzept

Stand: 27.11.2026 · Steffen

## Idee und Ziel

Der 861-Adventskalender ist eine mobile Web-App für genau zwei Personen, die sich vom 1. bis 24. Dezember gegenseitig Türchen befüllen: Rätsel, Mini-Games, Aufgaben und kleine Gesten. Die meisten Türchen werden morgens gemeinsam im Videocall beim Frühstück geöffnet. Live-Duelle und kooperative Rätsel sind deshalb der Kern, asynchrone Aufgaben über den Tag die Ergänzung.

- **Name:** 861-Adventskalender, erreichbar z. B. unter `advent.861app.de`
- **Zielgruppe:** Paare, Freunde, Familie – immer genau zwei Personen pro Kalender
- **Ziel:** jeden Morgen 2–5 Minuten gemeinsamer Spaß, am 24.12. ein gemeinsames Finale
- **Nicht-Ziel:** keine Gruppen, kein Social-Feed, keine öffentlichen Ranglisten

## Rollen und Ablauf

Wer den Kalender anlegt, ist der **Ersteller**. Er gibt ihm einen Titel und bekommt einen Einladungslink für den **Partner**. Beide melden sich mit Google an und sind danach gleichberechtigt. Einzige Ausnahme: Kalender löschen und Einstellungen ändern darf nur der Ersteller.

1. **Anlegen:** Der Ersteller meldet sich mit Google an, gibt einen Titel ein (z. B. „Steffen & … – Advent 2026“) und wählt die Verteilung der Türchen (siehe unten).
2. **Einladen:** Die App erzeugt einen Link mit zufälligem Token, z. B. `advent.861app.de/join/k7Qp…`. Er lässt sich per WhatsApp teilen, ist nur einmal einlösbar und läuft nach 7 Tagen ab. Ein neuer Link macht den alten ungültig.
3. **Beitreten:** Der Partner öffnet den Link, meldet sich mit Google an und ist damit fest an den Kalender gebunden. Danach ist der Kalender voll.
4. **Befüllen:** Jeder befüllt seine Türchen für den anderen. Inhalte des Gegenübers sind bis zum Öffnungstag verborgen, man sieht nur „Türchen 7: befüllt“ oder „noch leer“.
5. **Öffnen:** Ab dem jeweiligen Tag um 6:00 Uhr (Europe/Berlin) kann das Türchen geöffnet werden. Live-Türchen starten erst, wenn beide im Raum sind.
6. **Finale:** Am 24.12. kommen Gesamtwertung, Meta-Lösungswort und Rückblick.

**Verteilung der Türchen** (beim Anlegen wählbar):

- *Abwechselnd:* ungerade Tage befüllt der Ersteller, gerade Tage der Partner. Das ist der Standard, denn so hat jeder nur 12 Türchen vorzubereiten.
- *Jeder für jeden:* 24 + 24 Türchen, beide öffnen täglich eins vom anderen. Das sind doppelt so viele Inhalte.
- *Live-Spiele ohne Befüllen:* Typen ohne Inhalt (Reaktion, Kopfrechnen, Memory) kann die App selbst einsetzen, wenn ein Türchen am Vorabend um 22:00 Uhr noch leer ist.

## Türchen-Typen

Die App bringt 25 Türchen-Typen mit, die beliebig oft und mit anderem Inhalt verwendet werden können. Für den Start am 1.12. reichen die 11 Typen mit „MVP: ja“. Der Rest kommt während des Advents nach, die ersten Tage nutzen nur MVP-Typen.

| # | Typ | Gruppe | Modus | Was der Ersteller eingibt | MVP |
| --- | --- | --- | --- | --- | --- |
| 1 | Reaktions-Duell | Duell | live | nichts | ja |
| 2 | Speed-Quiz | Duell | live | 5–10 Fragen mit Antworten | ja |
| 3 | Anagramm-Rennen | Duell | live | 5 Wörter | später |
| 4 | Emoji-Rätsel | Duell | live | 5 Emoji-Folgen mit Lösung | ja |
| 5 | Zoom-Bild | Duell | live | 1 Foto | später |
| 6 | Memory-Duell | Duell | live | nichts oder 8 Fotos | später |
| 7 | Kopfrechnen-Sprint | Duell | live | nichts | ja |
| 8 | Schätz-Duell | Duell | live | 3 Fragen mit Zahl | später |
| 9 | Geteilte Hinweise | Kooperativ | live | Rätsel, Hinweise A und B, Lösung | ja |
| 10 | Montagsmaler | Kooperativ | live | 3 Begriffe | später |
| 11 | Gedanken-Sync | Kooperativ | live | 5 Stichwörter | später |
| 12 | Mini-Escape-Room | Kooperativ | live | 3–4 Stufen mit Code | später |
| 13 | Gemeinsames Codeschloss | Kooperativ | live | 2 Teilrätsel, Code | später |
| 14 | Wer kennt wen besser | Kennen | live | 5 Fragen | ja |
| 15 | Dies oder das | Kennen | live | 10–15 Paare | später |
| 16 | Erinnerungs-Quiz | Kennen | live | 3–5 Fotos mit Frage | später |
| 17 | Rätsel des Tages | Tag | async | Rätsel, Lösung, 2 Tipps | ja |
| 18 | Foto-Challenge | Tag | async | Aufgabe, Frist | ja |
| 19 | Gutes tun | Tag | async | Aufgabe | ja |
| 20 | Countdown-Aufgabe | Tag | async | Aufgabe, Uhrzeit | später |
| 21 | Gutschein | Überraschung | async | Text, optional Bild | ja |
| 22 | Versteck oder Post | Überraschung | async | Hinweistext | später |
| 23 | Zeitkapsel | Überraschung | async | Nachricht, öffnet am 1.12.2027 | später |
| 24 | Was ich an dir schätze | Spezial | live | je 3 Dinge (siehe nächster Abschnitt) | ja |
| 25 | Finale | Spezial | live | nichts, wird erzeugt | ja |

**Live** heißt: Beide öffnen das Türchen gleichzeitig im Call, die App wartet im „Raum“, bis beide da sind. **Async** heißt: Öffnen, wann man will, erledigen bis zur Frist.

Das Finale ist fest auf den 24.12. gelegt. Jedes vorherige Türchen gibt nach dem Lösen einen Buchstaben frei, der Ersteller legt das Lösungswort (bis zu 23 Buchstaben) beim Anlegen fest.

## Spezial-Türchen „Was ich an dir schätze“

Beide tragen verdeckt je 3 Dinge ein, die sie am anderen schätzen. An einem festgelegten Tag werden alle 6 gemischt nacheinander aufgedeckt, gemeinsam im Call. Dieses Türchen gibt es genau einmal pro Kalender, und es zählt nicht zur Punktwertung.

**Tag festlegen**

- Der Ersteller wählt beim Anlegen einen Tag zwischen 2. und 23.12. oder „Überraschung“. Dann lost die App einen Tag zwischen 8. und 20.12. aus, verrät ihn aber keinem von beiden.
- Der gewählte Tag wird für andere Türchen gesperrt.
- Empfehlung: ein Wochenende (6.12., 13.12. oder 20.12.), weil dann mehr Zeit fürs Frühstück ist.

**Eintragen**

- Gleich nach dem Beitritt sehen beide eine Karte „3 Dinge, die ich an dir schätze“ mit 3 Feldern, je bis zu 280 Zeichen. Optional kann zu jedem Ding ein Foto hochgeladen werden.
- Die Einträge bleiben bis zum Tag für den anderen unsichtbar. Man sieht nur „Dein Gegenüber hat 3 von 3 eingetragen“.
- Bis zum Vorabend um 22:00 Uhr kann man die Einträge ändern, danach sind sie fest.
- Fehlen an dem Tag noch Einträge, öffnet sich das Türchen nicht. Es verschiebt sich auf den nächsten Tag, an dem beide fertig sind, spätestens auf den 23.12. Wer noch nicht fertig ist, bekommt 3 Tage vorher und am Vorabend eine Erinnerung.

**Aufdecken**

- Die App mischt die 6 Einträge einmalig mit einem festen Seed pro Kalender. So sehen beide dieselbe Reihenfolge, und ein Neuladen ändert sie nicht.
- Regel fürs Mischen: zufällige Reihenfolge, aber nie mehr als 2 Karten in Folge von derselben Person. So geht es hin und her, ohne ein starres Muster.
- Die Karten liegen verdeckt als Stapel. Abwechselnd tippt einer zum Umdrehen, beide sehen die Animation gleichzeitig. Auf jeder Karte steht, von wem sie ist und für wen („Steffen über dich“).
- Nach der 6. Karte erscheint eine Zusammenfassung mit allen 6 Karten, die man als Bild speichern kann. Sie wird außerdem im Finale am 24.12. noch einmal gezeigt.

## Tagesablauf und Regeln

Ein Türchen öffnet um 6:00 Uhr und bleibt danach offen. Wer einen Tag verpasst, kann es nachholen, Punkte gibt es dann aber nur für asynchrone Typen.

**Live-Türchen im Call**

1. Beide öffnen die App, das Türchen zeigt „Warte auf …“ mit einem Avatar für jeden, der da ist.
2. Sind beide da, startet der Server einen gemeinsamen Countdown von 3 Sekunden. Die Startzeit ist ein Zeitstempel vom Server, nicht von den Handys.
3. Bei Zeitduellen misst jedes Handy lokal die eigene Zeit und schickt nur das Ergebnis. Netzwerk-Latenz verfälscht so das Ergebnis nicht.
4. Ergebnis-Screen für beide gleichzeitig, mit Punkten und dem freigegebenen Buchstaben.
5. Ist der andere heute nicht da (Dienstreise), kann man ein Live-Duell „allein spielen“. Der andere spielt es später gegen die gespeicherte Zeit.

**Asynchrone Türchen**

- Frist standardmäßig 22:00 Uhr am selben Tag, je Türchen änderbar.
- Der Empfänger reicht den Nachweis ein (Foto, Text oder „erledigt“). Der Absender bestätigt mit einem Tipp. Erst dann gibt es Punkte und Buchstaben.
- Gutscheine landen in einer Liste „Meine Gutscheine“ und werden mit „Einlösen“ abgehakt, auch nach dem Advent.

**Punkte**

- Duell: 3 Punkte für den Sieg, 1 Punkt für den zweiten Platz, bei Gleichstand 2 für beide.
- Kooperativ: beide bekommen 2 Punkte, wenn es gelöst wird.
- Async: 2 Punkte, wenn innerhalb der Frist erledigt.
- Ausgleich: Wer mehr als 10 Punkte hinten liegt, bekommt bei Duellen einen Bonus von 1 Punkt. So bleibt es bis zum 24.12. spannend.
- Punkte sind nur für beide sichtbar, nie öffentlich.

**Benachrichtigungen**

- Push um 6:30 Uhr: „Türchen 7 ist offen“. Die Uhrzeit ist pro Person einstellbar.
- Erinnerung bei fehlendem Inhalt: „Du musst Türchen 9 noch befüllen“, 2 Tage vorher und am Vorabend.
- Push, wenn der andere einen Nachweis eingereicht hat.

## Design

Der Stil ist warm-weihnachtlich wie ein illustrierter Papierkalender: Tannengrün, Weinrot, Gold auf Creme, mit gezeichneten Türchen statt Standard-Kacheln. Gebaut wird mobile-first für eine Hand im Hochformat neben dem Videocall. Die Bedienelemente sitzen unten im Daumenbereich.

**Grundlagen**

| Element | Vorschlag |
| --- | --- |
| Farben | Tannengrün #1F4D3A, Weinrot #9E2A2B, Gold #C9A227, Creme #FAF5EC, Nachtblau #14213D für den dunklen Modus |
| Schrift | Überschriften Fraunces, Text Inter, beide auf dem eigenen Server statt über Google Fonts (DSGVO) |
| Icons für die Oberfläche | Lucide oder Phosphor (Open Source), einheitliche Linienstärke |
| Türchen-Bilder | 24 illustrierte Türchen im gleichen Stil (Holz, Schnee, Laterne, Tanne), über die eigene OpenAI-Image-API generiert und als WebP abgelegt |
| Typ-Symbole | ein kleines Symbol je Türchen-Typ (Blitz für Duell, Puzzle für Rätsel, Herz für Gutes tun, Stern für Schätzen) |
| Bewegung | leichter Schneefall im Hintergrund, Türchen klappen beim Öffnen auf, Konfetti beim Sieg. Das alles entfällt bei „Bewegung reduzieren“. |
| Dunkler Modus | automatisch nach Systemeinstellung, wichtig für 6:30 Uhr im Bett |

**Screens**

1. **Start und Login:** Titelbild mit verschneitem Türchen, „Mit Google anmelden“.
2. **Kalender anlegen:** Titel, Verteilung, Tag für „Was ich an dir schätze“, Lösungswort. Danach Einladungslink mit „Teilen“-Knopf.
3. **Kalender:** 24 Türchen im Raster mit 4 Spalten. Durcheinander angeordnet wie bei einem echten Kalender, mit unterschiedlich großen Türchen für 6., 12., 24. Zustände: zu, heute offen (glühend), erledigt (mit Stempel). Oben Punktestand und Buchstaben des Lösungsworts.
4. **Befüllen:** Liste „Meine Türchen“ mit Fortschritt (z. B. 5/12), pro Türchen Typ wählen und Formular ausfüllen.
5. **Live-Raum:** Avatare beider, Countdown, dann das Spiel im Vollbild.
6. **Ergebnis:** Sieger, Punkte, aufgedeckter Buchstabe.
7. **Schätzen-Stapel:** Kartenstapel mit Umdreh-Animation.
8. **Finale:** Lichterkette, Lösungswort, Gesamtpunkte, Rückblick aller 24 Türchen.

Die App wird als PWA installierbar sein („Zum Home-Bildschirm“). Das braucht man für Push auf iOS, und sie fühlt sich dann an wie eine echte App.

## Technik und Datenmodell

Wie die anderen 861app-Apps: PHP 8.4 und SQLite in Docker auf dem netcup-VPS, erreichbar über den Cloudflare Tunnel, Deploy per GitHub. Für den Live-Abgleich reicht kurzes Polling, WebSockets braucht es nicht.

**Bausteine**

| Thema | Lösung |
| --- | --- |
| Login | Google OpenID Connect (Authorization Code mit PKCE), nur die Scopes `openid email profile`. Das `id_token` wird serverseitig geprüft, danach läuft eine eigene Session (Cookie `HttpOnly`, `Secure`, `SameSite=Lax`). |
| Einladung | 32 Byte Zufallstoken, gespeichert wird nur der Hash. Einmalig einlösbar, 7 Tage gültig. |
| Datenbank | SQLite im WAL-Modus, eine Datei für alle Kalender. Bei 2 Nutzern pro Kalender mehr als ausreichend. |
| Live-Sync | Polling alle 750 ms, aber nur solange ein Live-Raum offen ist. Sonst keine Abfragen. Montagsmaler: Striche alle 200 ms gebündelt senden. |
| Faire Duelle | Startzeit vom Server, Zeitmessung lokal mit `performance.now()`, nur das Ergebnis wird übertragen. |
| Antworten prüfen | Nur auf dem Server. Lösungen werden nie an den Browser geschickt, sonst stehen sie im Quelltext. |
| Verbergen | Inhalte des anderen liefert der Server erst ab Öffnungszeit aus. Geprüft wird serverseitig in Europe/Berlin, nicht über die Uhr des Handys. |
| Fotos | Serverseitig auf max. 1600 px verkleinern, EXIF entfernen (Standortdaten!). Ablage außerhalb des Web-Verzeichnisses, Auslieferung nur nach Berechtigungsprüfung. |
| Push | Web Push mit VAPID (z. B. `minishlink/web-push`). Auf iOS ab 16.4 nur, wenn die App auf dem Home-Bildschirm installiert ist. |
| Zeitgesteuertes | Cron im Container jede Minute: Türchen öffnen, Erinnerungen, Auto-Befüllen leerer Türchen um 22:00 Uhr. |
| Backup | Die SQLite-Datei und der Upload-Ordner laufen über das bestehende VPS-Backup. |

**Datenmodell (Kern)**

| Tabelle | Wichtige Felder |
| --- | --- |
| `users` | id, google_sub, email, name, avatar_url, created_at |
| `calendars` | id, title, owner_id, year, distribution (alternating / both), appreciation_day, appreciation_surprise, final_word, seed |
| `members` | calendar_id, user_id, role (owner / partner), joined_at |
| `invites` | calendar_id, token_hash, expires_at, used_at |
| `doors` | id, calendar_id, day, author_id, recipient_id, type, content_json, solution_json, deadline, status |
| `plays` | door_id, user_id, started_at, result_json, score, finished_at |
| `rooms` | door_id, state (waiting / countdown / running / done), start_at, updated_at |
| `appreciations` | calendar_id, author_id, position (1–3), text, photo_path, locked_at |
| `proofs` | door_id, user_id, kind (photo / text / done), payload, confirmed_at |
| `vouchers` | door_id, recipient_id, text, redeemed_at |
| `push_subscriptions` | user_id, endpoint, keys_json, notify_time |

Ein neuer Türchen-Typ besteht aus drei Teilen: einem Formular zum Befüllen, einer Spielansicht in JavaScript und einer Auswertung in PHP. Dadurch lassen sich Typen auch während des Advents nachrüsten, ohne bestehende Türchen anzufassen.

## Risiken, offene Punkte und Zeitplan

Das größte Risiko ist nicht die Technik, sondern die Zeit: Bis Dienstag, 1.12., bleiben 3,5 Tage für App und erste Inhalte. Machbar ist das nur mit dem MVP-Umfang und Inhalten, die während des Advents nachgefüllt werden.

**Risiken**

| Risiko | Folge | Gegenmaßnahme |
| --- | --- | --- |
| Videocall und App auf demselben Handy | Das Spiel im Vollbild verdeckt den Call, oder der Call pausiert das Video | Call als Bild-in-Bild (FaceTime, WhatsApp können das) oder Call auf Tablet/Laptop, App auf dem Handy. Vor dem 1.12. mit beiden Handys testen. |
| Inhalte kosten Zeit | Leere Türchen, Frust beim Befüllen | Abwechselnde Verteilung (12 je Person), Auto-Befüllen mit inhaltsfreien Typen, Ideenliste je Typ in der App |
| Zu viel Wettbewerb | Wer oft verliert, hat keine Lust mehr | Kooperative Typen beimischen, Ausgleichsbonus, Schätzen-Türchen ohne Punkte |
| Push auf iOS | Ohne Installation auf dem Home-Bildschirm gibt es keine Benachrichtigung | Beim ersten Login Anleitung „Zum Home-Bildschirm“, Erinnerung zusätzlich per E-Mail |
| Google-Login im Testmodus | Ein OAuth-Client im Status „Testing“ lässt nur eingetragene Testnutzer zu | Partnerin als Testnutzer eintragen oder App veröffentlichen. Für `openid email profile` ist keine Google-Prüfung nötig. |
| Admin-Einblick | Als Betreiber kannst du in der Datenbank ihre Türchen sehen | Ehrensache. Alternativ Inhalte bis zum Öffnungstag verschlüsseln, das lohnt sich nur, wenn die App später andere Paare nutzen sollen. |
| Fehler am Live-Tag | Duell hängt, Stimmung ist weg | Knopf „Neu starten“ im Raum, Ausweichen auf Async-Modus |
| Bildschirm statt Gespräch | Frühstück wird zur Spielerunde | Live-Türchen unter der Woche auf 3 Minuten begrenzen, längere Typen am Wochenende |

**Offene Punkte**

- [ ] Verteilung: abwechselnd (12 je Person) oder jeder 24?
- [ ] Tag für „Was ich an dir schätze“: fest (welcher?) oder Überraschung?
- [ ] Lösungswort fürs Finale festlegen (bis zu 23 Buchstaben).
- [ ] Startzeit der Türchen: 6:00 Uhr passend zu eurem Frühstück?
- [ ] Soll die App später auch anderen Paaren offenstehen? Das entscheidet über Verschlüsselung und Datenschutzerklärung.

**Zeitplan bis zum Start**

1. **Fr 27.11. abends:** Google-OAuth-Client anlegen, Projektgerüst, Login, Kalender anlegen, Einladungslink.
2. **Sa 28.11.:** Kalender-Ansicht mit Türchen-Bildern, Befüllen, Async-Typen 17, 18, 19, 21.
3. **So 29.11.:** Live-Raum mit Countdown, Typen 1, 2, 4, 7, 14. Abends Einladung an die Partnerin, sie trägt ihre ersten Türchen und die 3 Dinge ein.
4. **Mo 30.11.:** Test mit zwei Handys im echten Videocall, Push, Fehler beheben. Türchen 1 und 2 sind befüllt.
5. **Di 1.12.:** Start mit einem inhaltsfreien Live-Duell (Reaktion), wenig Risiko für den ersten Morgen.
6. **Bis 5.12.:** Typen 9 (geteilte Hinweise) und 24 (Schätzen) fertig. Danach jede Woche 2–3 weitere Typen, Finale (25) bis spätestens 20.12.

