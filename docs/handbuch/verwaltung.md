# Sammlung verwalten

Diese Seite richtet sich an Administratoren.

## Mehrere Filme auf einmal ändern

1. Such unter **Filme** die passenden Titel oder grenz sie mit den Filtern ein: Typ, Genre, Medium, Studio, Box-Sets und Jahr.
2. Das Kästchen im Tabellenkopf wählt alle Treffer aus, auch über mehrere Seiten.
3. Klick auf **Ändern**, wähl das Feld und den neuen Wert und klick auf **Setzen**.

Ändern lassen sich Typ, Medium, Lagerort, Zustand, Edition, Hülle, Label, Gekauft bei, Regionalcode und Genre. Wird ein Box-Set auf „Serie“ gestellt, gilt das auch für seine Teile.

![Massenänderung in der Filmverwaltung](https://raw.githubusercontent.com/lunasans/MovieShelf/screenshots/issue-146/massenaenderung.png)

## Gesperrte Filme

**Deaktivieren** sperrt einen Film: Er verschwindet aus der Sammlung, ist aber noch nicht gelöscht. Unter **Filme → Gesperrte anzeigen** holst du ihn mit **Aktivieren** zurück.

Nach 90 Tagen werden gesperrte Filme endgültig gelöscht. Das läuft einmal im Monat.

## Benutzer

Neue Konten legst du unter **Benutzer** an. Jeder Benutzer hat eigene Bewertungen, Listen und Gesehen-Markierungen. Die Filmsammlung ist für alle dieselbe.

## Wichtige Einstellungen

| Einstellung | Wirkung |
| --- | --- |
| Standard Gast-Layout | Was Besucher ohne Anmeldung sehen |
| Standard-Sortierung | Gilt, solange jemand keine eigene Sortierung gewählt hat |
| Box-Set in der Kachelansicht | Wo die Teile eines Box-Sets erscheinen, siehe [unten](#box-sets-in-der-kachelansicht) |
| Metadaten-Sprache | Sprache der Texte, die von TMDb kommen |
| Vertrautes Gerät (Tage) | Wie lange ein Gerät nicht erneut nach dem Zwei-Faktor-Code gefragt wird |
| Mail-Konfiguration | Nötig für „Passwort vergessen“ und Mails zu neuen Folgen |

### Box-Sets in der Kachelansicht

Unter **Einstellungen → Allgemein** legst du fest, was ein Klick auf das Symbol eines Box-Sets öffnet:

| Auswahl | Wirkung |
| --- | --- |
| Box-Inhalt direkt in der Liste anzeigen | Die Teile klappen unter der Kachel auf. Das ist die Vorgabe. |
| Floating Island (Modern) | Die Teile erscheinen in einer Leiste am unteren Rand. |
| Modal (Klassisch v1.5) | Die Teile erscheinen in einem Fenster in der Mitte. |

Eine gespeicherte Auswahl bleibt bei Updates erhalten. Klappen die Teile nicht in der Liste auf, stell hier auf „Box-Inhalt direkt in der Liste anzeigen“ um.

## Angaben zu Darstellern ergänzen

Der **Actor-Bot** holt fehlende Biografien und Geburtsdaten von TMDb. Lass die Seite geöffnet, solange er läuft.
