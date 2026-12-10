# Erste Schritte

## 1. Administrator anlegen

Öffne MovieShelf im Browser, geh auf **Anmelden** und registriere dich. Das erste Konto wird Administrator. Danach ist die Registrierung geschlossen, weitere Konten legst du unter **Benutzer** selbst an.

> Die Filmliste ist auch ohne Anmeldung sichtbar. Wenn das nicht jeder sehen soll, mach MovieShelf nur im Heimnetz oder über einen geschützten Reverse Proxy erreichbar.

## 2. TMDb einrichten

Cover, Beschreibungen und Darsteller kommen von [The Movie Database](https://www.themoviedb.org/). Dafür brauchst du einen kostenlosen API-Schlüssel:

1. Leg auf themoviedb.org ein Konto an.
2. Erstelle dort in den Kontoeinstellungen unter **API** einen Schlüssel.
3. Trag ihn in MovieShelf unter **Einstellungen** bei **API Key (v3)** ein.

## 3. Filme hinzufügen

- **Einzeln:** über **TMDb Import** den Titel suchen und auf **Importieren** klicken.
- **Alle auf einmal:** eine Sammlung aus DVD Profiler über **XML Import** einlesen.
- **Von Hand:** unter **Filme** auf **Neuer Film**.

Mehr dazu unter [Import](import.md).

## 4. Aussehen wählen

Es gibt zwei Layouts: **Klassisch** (Liste mit Detailansicht) und **Streaming** (große Bilder). Deins wählst du im Profil. Was Gäste sehen, legt der Administrator in den Einstellungen fest.

## 5. Konto absichern

Im Profil kannst du die **Zwei-Faktor-Anmeldung** einschalten. Bewahr die Backup-Codes gut auf, mit ihnen kommst du auch ohne dein Handy ins Konto.
