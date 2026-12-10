# Befehle

Die Befehle, die MovieShelf zusätzlich zu Laravel mitbringt. Im Alltag brauchst du sie nicht, die meisten Aufgaben laufen automatisch.

Mit Docker führst du sie so aus:

```bash
docker compose exec -u www-data app php artisan movies:smart-trailer
```

Ohne Docker im Ordner von MovieShelf:

```bash
php artisan movies:smart-trailer
```

## Benutzer

### `app:create-user`

Legt einen Benutzer an. Name, E-Mail und Passwort werden abgefragt. Der Benutzer ist kein Administrator.

### `app:update-user`

Setzt ein neues Passwort, zum Beispiel wenn du dich ausgesperrt hast.

| Angabe | Bedeutung |
| --- | --- |
| `email` | Mailadresse des Benutzers, sonst wird danach gefragt |

## Filme und Serien

### `movies:smart-trailer`

Sucht fehlende Trailer über TMDb.

| Option | Bedeutung |
| --- | --- |
| `--force` | Auch Filme, die schon einen Trailer haben |
| `--movie=` | Nur den Film mit dieser ID |

### `movies:backfill-tmdb-images`

Lädt Cover und Hintergrundbilder herunter, die noch auf TMDb verweisen.

| Option | Bedeutung |
| --- | --- |
| `--dry-run` | Nur anzeigen, nichts herunterladen |

### `movies:purge`

Löscht gesperrte Filme endgültig, samt Bildern.

| Option | Bedeutung |
| --- | --- |
| `--older-than=` | Seit wie vielen Tagen ein Film gesperrt sein muss (Standard: 90) |
| `--dry-run` | Nur anzeigen, nichts löschen |

### `series:sync`

Gleicht Serien mit TMDb ab und meldet neue Folgen vorhandener Staffeln per Mail. Neue Staffeln werden nicht angelegt.

| Option | Bedeutung |
| --- | --- |
| `--serie=` | Nur die Serie mit dieser ID |
| `--dry-run` | Nur anzeigen, keine Mails verschicken |

## Doppelte Einträge

Mach vorher ein [Backup](handbuch/sichern.md).

### `app:find-duplicate-movies`

Findet Filme mit gleichem Titel, Jahr und Typ.

| Option | Bedeutung |
| --- | --- |
| `--merge` | Doppelte Filme gleich zusammenführen |

### `app:merge-duplicate-actors`

Führt Darsteller mit gleichem Namen zusammen.

## Entwicklung

### `lang:translate`

Übersetzt fehlende Texte einer Sprachdatei über den eingestellten Übersetzungsdienst.

| Angabe | Bedeutung |
| --- | --- |
| `locale` | Zielsprache, zum Beispiel `de` |
| `--dry-run` | Nur anzeigen, nichts schreiben |
| `--limit=` | Höchstens so viele Texte übersetzen |

## Was automatisch läuft

| Zeit | Aufgabe |
| --- | --- |
| jede Minute | Zeitstempel schreiben, damit der Adminbereich sieht, dass die Automatik läuft |
| täglich 03:00 | `movies:smart-trailer` |
| täglich 04:00 | `series:sync` |
| am 1. des Monats, 01:30 | `movies:purge` |

Im Docker-Container ist das schon eingerichtet. Ohne Docker braucht es einen Cronjob, der jede Minute `php artisan schedule:run` aufruft.
