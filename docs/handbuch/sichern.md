# Sichern und aktualisieren

Es gibt zwei Wege:

| | Enthält | Gut für |
| --- | --- | --- |
| **Backup in MovieShelf** | Sammlung, Listen, Bewertungen, Einstellungen und Bilder | schnell zwischendurch |
| **Sicherung mit Docker** | alles, auch die Benutzerkonten | vor Updates, Umzug auf einen anderen Server |

## Backup in MovieShelf

Unter **Backup** erstellt der Hauptadministrator (das erste Konto) eine `.ms`-Datei. Sie liegt danach in der Liste **Gespeicherte Backups**. Lade sie herunter und bewahr sie woanders auf: Geht der Server kaputt, ist sonst auch das Backup weg.

> Das Backup enthält auch die Einstellungen, zum Beispiel das Mail-Passwort. Gib die Datei nicht weiter.

Zum Wiederherstellen wählst du ein gespeichertes Backup aus oder lädst eine `.ms`-Datei hoch.

- **Die aktuelle Sammlung wird dabei ersetzt.**
- **Benutzerkonten legst du vorher an**, mit denselben Mailadressen wie früher. Dann bekommt jeder seine Listen und Bewertungen zurück.
- **Ist die Datei größer als 64 MB**, klappt das Hochladen nicht. Kopier sie dann auf den Server, danach steht sie in der Liste:

  ```bash
  docker cp backup.ms movieshelf:/var/www/html/storage/app/private/backups/ms/
  ```

## Sichern mit Docker

Alles Wichtige liegt in zwei Ordnern: `storage` (Cover und Uploads) und `database` (die SQLite-Datenbank). Sichere immer beide. Mit den Namen aus der [README](../../README.md):

```bash
mkdir movieshelf-backup
docker compose stop
docker cp movieshelf:/var/www/html/storage movieshelf-backup/storage
docker cp movieshelf:/var/www/html/database movieshelf-backup/database
docker compose start
```

MovieShelf steht dabei kurz still, damit die Datenbank vollständig gesichert wird. Nutzt du MariaDB, sichere statt `database` die MariaDB-Datenbank.

## Wiederherstellen mit Docker

Dabei wird der aktuelle Stand überschrieben.

```bash
docker compose stop
docker cp movieshelf-backup/storage/. movieshelf:/var/www/html/storage
docker cp movieshelf-backup/database/. movieshelf:/var/www/html/database
docker compose start
```

## Aktualisieren

Mach vorher eine Sicherung.

```bash
docker compose pull
docker compose up -d
```

Die Datenbank wird beim Start automatisch angepasst. Was sich geändert hat, steht bei den [Versionen](https://github.com/lunasans/MovieShelf/tags).
