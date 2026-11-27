// „So geht’s“: kurze Erklärung je Türchen-Typ und Rolle, erscheint beim Öffnen eines Türchens.

/**
 * @param view  Antwort von GET /api/doors/{id}
 * @param name  fn(uid) → Vorname
 * @returns {{steps: string[], points: string|null}|null}
 */
export function howto(view, name) {
  const d = view.door;
  const g = view.game || {};
  const lead = d.isAuthor;                   // hat befüllt: Spielleiter / Helfer / Zeichner
  const other = (lead ? d.recipient : d.author) || name(view.room?.members?.find((m) => m.id !== view.me)?.id) || 'dein Gegenüber';
  const deadline = d.deadline ? new Intl.DateTimeFormat('de-DE', { timeZone: 'Europe/Berlin', hour: '2-digit', minute: '2-digit' }).format(new Date(d.deadline * 1000)) + ' Uhr' : '22:00 Uhr';
  const duel = 'Sieg 3 Punkte, zweiter Platz 1, Gleichstand je 2.';
  const quiz = 'Ab 80 % richtig 3 Punkte, ab 50 % 2, sonst 1 – für den, der antwortet.';
  const coop = 'Gelöst: je 2 Punkte für euch beide.';
  const async2 = `Erledigt bis ${deadline}: 2 Punkte.`;
  const gift = 'Keine Punkte, aber der Buchstabe fürs Lösungswort.';
  const leaderQuiz = (sec, what) => lead
    ? [`Du hast die ${what} vorbereitet und leitest an: Du siehst alles samt Lösungen und live jede Antwort von ${other}.`,
      'Lies gern vor oder kommentiere im Call – nur nicht vorsagen 😉',
      'Ist eine Antwort knapp richtig, tippe „Zählt doch!“.']
    : [`${other} hat ${what} vorbereitet und leitet an.`, `Für jede hast du ${sec} Sekunden: Antwort eintippen und abschicken.`,
      `Tippfehler und Groß-/Kleinschreibung sind egal; ${other} kann knappe Antworten gelten lassen.`];

  const T = {
    reaction: { steps: ['5 Runden: Der Bildschirm ist erst rot – warten!', 'Wird er grün und zeigt „Jetzt!“, tippst du so schnell du kannst irgendwohin.', 'Zu früh getippt kostet 1 Sekunde. Die kleinste Gesamtzeit gewinnt.'], points: duel },
    math: { steps: ['10 Rechenaufgaben, Eingabe über die Zifferntasten unten.', 'Mit ✓ bestätigen – jede falsche Antwort kostet 5 Sekunden.', 'Die schnellste Gesamtzeit gewinnt.'], points: duel },
    memory: { steps: ['16 Karten, 8 Paare – ihr habt beide dasselbe Feld.', 'Deck immer zwei Karten auf; passen sie, bleiben sie offen.', 'Jeder Fehlversuch kostet 1 Sekunde. Die schnellste Zeit gewinnt.'], points: duel },
    match3: { steps: ['Tausche zwei benachbarte Plätzchen – antippen oder wischen.', 'Liegen drei oder mehr gleiche in einer Reihe, verschwinden sie und es gibt Punkte. Kettenreaktionen zählen doppelt.', '60 Sekunden, ihr habt beide dasselbe Startfeld. Mehr Punkte gewinnen.'], points: duel },
    connect4: { steps: ['Ihr werft abwechselnd eine Kugel in eine der 7 Spalten – sie fällt nach unten.', 'Wer zuerst vier in einer Reihe hat (waagrecht, senkrecht oder schräg), gewinnt.', 'Geht nur gemeinsam – allein spielen ist hier nicht möglich.'], points: duel },
    anagram: { steps: ['5 verwürfelte Weihnachtswörter, vom kurzen zum langen.', 'Tippe die Buchstaben in der richtigen Reihenfolge an, „Zurück“ nimmt den letzten weg.', 'Überspringen kostet 15 Sekunden. Die schnellste Zeit gewinnt.'], points: duel },
    estimate: g.own
      ? (lead ? { steps: [`Du hast 3 Schätzfragen gestellt und siehst die Lösungen.`, `${other} schätzt – liegt die Zahl höchstens 25 % daneben, zählt die Runde.`], points: '3 Runden 3 Punkte, 2 Runden 2, eine 1.' }
        : { steps: [`3 Schätzfragen von ${other}.`, 'Gib deine Zahl ein – danach siehst du die Lösung.', 'Höchstens 25 % daneben: Die Runde zählt.'], points: '3 Runden 3 Punkte, 2 Runden 2, eine 1.' })
      : { steps: ['3 Fragen, auf die man nur schätzen kann – ihr schätzt beide.', 'Gib deine Zahl ein, danach siehst du die Lösung und die Schätzung des anderen.', 'Wer näher dran ist, gewinnt die Runde. Mehr Runden gewinnen das Duell.'], points: duel },
    quiz: { steps: leaderQuiz(20, 'Fragen'), points: quiz },
    emoji: { steps: leaderQuiz(30, 'Emoji-Rätsel'), points: quiz },
    memories: { steps: leaderQuiz(40, 'Fotos mit Fragen'), points: quiz },
    zoom: lead
      ? { steps: [`Dein Foto startet ganz nah und zoomt in 45 Sekunden heraus, ${other} rät.`, 'Du siehst die Lösung und jeden Rateversuch.', 'Passt eine Antwort fast, tippe „gelten lassen“.'], points: 'Bis 15 s 3 Punkte, bis 30 s 2, danach 1.' }
      : { steps: ['Ein Foto startet ganz nah und zoomt in 45 Sekunden heraus.', 'Rate, was zu sehen ist – so oft du willst.', 'Je früher, desto mehr Punkte.'], points: 'Bis 15 s 3 Punkte, bis 30 s 2, danach 1.' },
    hints: lead
      ? { steps: [`Ihr löst dein Rätsel gemeinsam: ${other} sieht Hinweis A.`, 'Du siehst Hinweis B und die Lösung.', 'Gib Hinweis B im Call weiter, wenn es klemmt – die Lösung aber nicht 😉'], points: coop }
      : { steps: ['Ihr löst ein Rätsel gemeinsam.', `Du siehst Hinweis A, ${other} hat Hinweis B – fragt euch im Call aus.`, 'Lösung eintippen, beliebig viele Versuche.'], points: coop },
    draw: lead
      ? { steps: [`Du siehst den Begriff und zeichnest ihn – ${other} sieht live mit und rät.`, 'Unten: Farbe, Stiftdicke, „Löschen“ für ein leeres Blatt.', 'Je Begriff 90 Sekunden; „Nächster“, wenn es nicht klappt.'], points: 'Ab 2 von 3 erratenen Begriffen je 2 Punkte.' }
      : { steps: [`${other} zeichnet, du siehst live mit.`, 'Tipp deine Vermutung ein, so oft du willst. Die Kästchen zeigen, wie viele Buchstaben es sind.', 'Je Begriff 90 Sekunden.'], points: 'Ab 2 von 3 erratenen Begriffen je 2 Punkte.' },
    sync: { steps: ['Zu jedem Stichwort schreibt ihr beide das erste Wort, das euch einfällt – ohne Absprache!', 'Aufgedeckt wird, sobald beide geschrieben haben.', 'Gleiche Wörter zählen. Knapp daneben dürft ihr mit „Zählt!“ werten, am Ende „Fertig – auswerten“.'], points: 'Ab 2 Treffern je 2 Punkte.' },
    escape: lead
      ? { steps: [`${other} knackt Stufe für Stufe deine Codes.`, 'Du siehst alle Rätsel, Codes und Tipps.', 'Hilf im Call auf die Sprünge – ohne den Code zu verraten.'], points: 'Alle Stufen geschafft: je 2 Punkte.' }
      : { steps: ['Mehrere Stufen, jede öffnet sich mit einem Code.', 'Code eintippen; pro Stufe lässt sich ein Tipp aufdecken.', `${other} sieht alles und hilft dir im Call.`], points: 'Alle Stufen geschafft: je 2 Punkte.' },
    lock: lead
      ? { steps: [`Ein Zahlenschloss: ${other} sieht Rätsel A.`, 'Du siehst Rätsel B und den Code – lies Rätsel B im Call vor.'], points: coop }
      : { steps: ['Ein Zahlenschloss mit zwei Teilrätseln.', `Rätsel A siehst du, Rätsel B liest ${other} dir vor.`, 'Stell die Räder ein und tippe „Öffnen“ – so oft du willst.'], points: coop },
    know: { steps: [`5 Fragen: Schreib deine eigene Antwort und tippe, was ${other} antwortet.`, `Danach bewertest du die Tipps von ${other} über dich – ehrlich, aber großzügig.`, 'Wer mehr Treffer hat, gewinnt.'], points: duel },
    thisorthat: { steps: [`Zu jedem Paar wählst du für dich – und tippst, was ${other} wählt.`, 'Dann „Abschicken“, die App wertet selbst aus.', 'Wer öfter richtig tippt, gewinnt.'], points: duel },
    riddle: lead
      ? { steps: [`${other} löst dein Rätsel über den Tag.`, 'Hier siehst du, wie oft geraten wurde und wie viele Tipps genutzt sind.'], points: async2 }
      : { steps: ['Ein Rätsel für den Tag – lös es, wann du willst.', 'Bis zu 2 Tipps lassen sich aufdecken.', 'Lösung eintippen, beliebig viele Versuche.'], points: async2 },
    photo: lead
      ? { steps: [`${other} macht ein Foto zu deiner Aufgabe und reicht es ein.`, 'Du bestätigst hier – oder bittest um einen neuen Versuch.'], points: async2 }
      : { steps: ['Mach ein Foto zur Aufgabe und reiche es hier ein.', `${other} bestätigt den Nachweis.`], points: async2 },
    good: lead
      ? { steps: [`${other} erledigt deine gute Tat und meldet sich hier.`, 'Du bestätigst – oder bittest um einen neuen Versuch.'], points: async2 }
      : { steps: ['Eine kleine gute Tat für heute.', 'Danach „Erledigt“ tippen – gern mit ein paar Worten oder Foto.', `${other} bestätigt.`], points: async2 },
    countdown: lead
      ? { steps: [`${other} muss deine Aufgabe bis ${deadline} erledigen.`, 'Du bestätigst den Nachweis hier.'], points: async2 }
      : { steps: [`Erledige die Aufgabe bis ${deadline} – der Countdown läuft.`, 'Nachweis einreichen: „Erledigt“, Text oder Foto.', `${other} bestätigt.`], points: async2 },
    voucher: lead
      ? { steps: [`${other} packt deinen Gutschein aus.`, 'Danach liegt er unter „Gutscheine“ und wird dort eingelöst.'], points: gift }
      : { steps: [`Ein Geschenk von ${other} – tipp es an zum Auspacken.`, 'Der Gutschein landet unter „Gutscheine“ und wird dort eingelöst, auch nach dem Advent.'], points: gift },
    hideout: lead
      ? { steps: [`${other} sucht dein Versteck bzw. wartet auf deine Post.`, '„Gefunden!“ meldet sich hier – gern mit Foto.'], points: gift }
      : { steps: [`${other} hat etwas für dich versteckt oder per Post geschickt.`, 'Lies den Hinweis und such los! Gefunden? „Gefunden!“ tippen, gern mit Foto.', 'Kommst du nicht weiter, verrät dir die App das Versteck.'], points: gift },
    capsule: lead
      ? { steps: [`Deine Nachricht bleibt für ${other} versiegelt bis zum 1. Dezember nächsten Jahres.`], points: gift }
      : { steps: [`Eine Nachricht von ${other} an dich in einem Jahr.`, 'Nimm die Kapsel entgegen – sie öffnet sich am 1. Dezember nächsten Jahres von selbst.'], points: gift },
    appreciation: { steps: ['Eure 6 Karten liegen gemischt auf einem Stapel.', 'Ihr tippt abwechselnd auf den Stapel, beide sehen jede Karte gleichzeitig.', 'Am Ende könnt ihr alle Karten als Bild speichern.'], points: 'Zählt nicht zur Wertung.' },
    finale: { steps: ['Zusammen ratet ihr das Lösungswort aus den gesammelten Buchstaben.', 'Danach: Gesamtwertung, eure Karten „Was ich an dir schätze“ und der Rückblick auf alle Türchen.'], points: null },
  };
  const t = T[d.type];
  if (!t) return null;
  const steps = [...t.steps];
  if (d.mode === 'live') {
    steps.unshift(d.type === 'finale' || d.type === 'appreciation'
      ? 'Sobald ihr beide hier auf „Los geht’s“ getippt habt, startet ein 3-Sekunden-Countdown.'
      : 'Live-Türchen: Sobald ihr beide hier auf „Los geht’s“ getippt habt, startet ein gemeinsamer 3-Sekunden-Countdown.' + (d.type === 'connect4' ? '' : ' Ist dein Gegenüber nicht da, kannst du allein spielen.'));
  }
  let points = t.points;
  if (d.kind === 'practice') points = 'Übung – keine Punkte.';
  else if (d.late) points = 'Nachgeholt – heute keine Punkte mehr, aber der Buchstabe zählt.';
  else if (d.bonus) points = (points || '') + ' Bonus-Duell: zählt für die Punkte, nicht fürs Lösungswort.';
  return { steps, points };
}
