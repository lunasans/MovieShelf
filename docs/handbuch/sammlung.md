# Sammlung durchsuchen

## Suche

Die Suche findet Titel, Personen, Genre, Studio, Edition, Verpackung, Kaufort, Lagerort und Strichcode. Bei mehreren Wörtern müssen alle vorkommen, aber nicht im selben Feld.

| Eingabe | Findet |
| --- | --- |
| `horizon paramount` | Filme, bei denen beide Wörter vorkommen, zum Beispiel im Titel und beim Studio |
| `#382` | genau die Sammlungsnummer 382 |
| `4-012345-678901` | den Strichcode (EAN/UPC), auch ohne Striche und führende Nullen |

Treffer im Titel stehen immer vorn, erst danach gilt die gewählte Sortierung. Kurze Zahlen wie `24` finden keine Sammlungsnummern und Strichcodes.

Wer einen Film geschenkt hat, wird nur durchsucht, wenn du angemeldet bist.

![Suche nach der Sammlungsnummer](https://raw.githubusercontent.com/lunasans/MovieShelf/screenshots/issue-146/suche.png)

## Strichcode scannen

Auf Handy und Tablet steht im Suchfeld ein Scan-Symbol. Damit prüfst du zum Beispiel im Laden, ob du einen Film schon hast.

- **Mit HTTPS** öffnet sich die Kamera. Halte sie auf den Strichcode, die Suche startet von selbst.
- **Ohne HTTPS**, etwa unter `http://192.168…`, geben Browser die Kamera nicht frei. Stattdessen öffnet sich die Kamera-App, und du fotografierst den Strichcode.

Das Bild bleibt auf deinem Gerät. Gefunden werden nur Filme, bei denen ein Strichcode hinterlegt ist.

## Filtern und sortieren

Filtern kannst du nach Genre, Studio, Jahr, Bewertung und Laufzeit.

Sortieren kannst du nach Titel, Sammlungsnummer, Jahr, Kaufdatum, Hinzugefügt, Preis, Bewertung und Laufzeit. Deine Wahl wird im Konto gespeichert. Bei „Zuletzt hinzugefügt“ zählt für Titel aus DVD Profiler das Kaufdatum, weil der Export kein Hinzufügedatum enthält. Artikel am Anfang zählen beim Titel nicht: „Der Pate“ steht unter P.

![Auswahl der Sortierung](https://raw.githubusercontent.com/lunasans/MovieShelf/screenshots/issue-146/sortierung.png)

## Box-Sets

Ein Box-Set steht als ein Eintrag in der Liste. Ein Klick auf das Symbol mit der Anzahl zeigt die enthaltenen Teile. In der Kachelansicht hängt es von den [Einstellungen](verwaltung.md#box-sets-in-der-kachelansicht) ab, wo sie erscheinen. In der Listenansicht klappen sie immer unter dem Eintrag auf.

Bei Suche und Filter steht ebenfalls die Box in der Liste, mit einem Hinweis wie „3 Treffer in diesem Box-Set“. Ein Klick darauf zeigt die Teile.

![Ausgeklapptes Box-Set](https://raw.githubusercontent.com/lunasans/MovieShelf/screenshots/issue-146/box-set.png)

In der Statistik zählen die Filme einer Box einzeln. Ist die Box als „Serie“ eingetragen, zählt sie als eine Serie.

## Gesehen, Bewertung und Listen

Angemeldet kannst du Filme und Episoden als gesehen markieren, Filme bewerten und auf die Wunschliste setzen.

Unter **Meine Listen** sammelst du Filme, ohne sie in die Sammlung aufzunehmen. Eine Liste lässt sich über einen Link teilen. Wer den Link hat, kann sie ohne Anmeldung ansehen, bis du das Teilen beendest.
