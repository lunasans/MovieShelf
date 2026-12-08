#!/bin/sh
#
# Container-Start: Umgebung herrichten, dann an supervisord uebergeben.
# Alles hier ist idempotent - der Container darf beliebig oft neu starten.
#
set -e

APP_DIR=/var/www/html
cd "$APP_DIR"

log() { echo "[entrypoint] $*"; }

as_www() { su -s /bin/sh -c "$*" www-data; }

# Wie as_www, aber still - ausser es schlaegt fehl. Laravel schreibt Fehler nach
# stdout; einfach nach /dev/null umzuleiten hiesse, dass der Container bei
# z.B. "no such table: cache" ohne jede Meldung in die Neustart-Schleife geht.
as_www_quiet() {
    if ! out="$(as_www "$*" 2>&1)"; then
        echo "$out"
        log "Fehlgeschlagen: $*"
        exit 1
    fi
}

# --------------------------------------------------------------- APP_KEY ---
# Der Container arbeitet ohne .env-Datei - alle Einstellungen kommen als
# Umgebungsvariablen aus dem compose-File. Nur der APP_KEY muss erhalten
# bleiben: ohne ihn waeren nach jedem Neustart alle Sessions und alle
# verschluesselten Werte (u.a. die 2FA-Secrets) unbrauchbar. Er landet daher
# im persistenten storage-Volume.
KEY_FILE="$APP_DIR/storage/app/app_key"

if [ -z "${APP_KEY:-}" ]; then
    if [ ! -s "$KEY_FILE" ]; then
        log "Kein APP_KEY gesetzt - generiere einen und lege ihn in $KEY_FILE ab"
        mkdir -p "$(dirname "$KEY_FILE")"
        php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$KEY_FILE"
        chown www-data:www-data "$KEY_FILE"
        chmod 0600 "$KEY_FILE"
    fi
    APP_KEY="$(cat "$KEY_FILE")"
    export APP_KEY
    log "APP_KEY aus $KEY_FILE geladen"
fi

# --------------------------------------------------------------- APP_URL ---
# Haeufigster Stolperstein hinter einem TLS-Proxy: APP_URL bleibt auf dem
# Beispielwert, die Seite erzeugt http-Links fuer CSS/JS, und der Browser
# blockiert sie auf der https-Seite - man sieht nur ungestylten Text.
case "${APP_URL:-}" in
    ''|*://localhost|*://localhost:*|*://localhost/*|*://127.0.0.1*)
        log "WARNUNG: APP_URL ist '${APP_URL:-nicht gesetzt}'. Auf die oeffentliche Adresse setzen" \
            "(z.B. https://movies.example.com) - sonst zeigen Links und Mails auf localhost," \
            "und hinter einem HTTPS-Proxy laden CSS und JavaScript nicht."
        ;;
esac

# ------------------------------------------------------ database/-Code ---
# database/ ist ein Volume fuer die SQLite-Datei, enthaelt aber auch Code:
# Migrationen, Seeder, Factories. Das Volume verdeckt die Version aus dem
# Image - ein Bind-Mount von Anfang an, ein named volume ab dem ersten Update.
# Ohne diesen Schritt meldet migrate "Nothing to migrate" bzw. laeuft neue
# Migrationen nie. Daher bei jedem Start den Stand aus dem Image einspielen.
CODE_SRC=/opt/movieshelf/database
if [ -d "$CODE_SRC" ]; then
    log "Spiele Migrationen, Seeder und Factories aus dem Image nach database/"
    mkdir -p "$APP_DIR/database"
    for dir in migrations seeders factories; do
        [ -d "$CODE_SRC/$dir" ] || continue
        rm -rf "$APP_DIR/database/$dir"
        cp -a "$CODE_SRC/$dir" "$APP_DIR/database/$dir"
    done
fi

# --------------------------------------------------------------- SQLite ---
# Beim Default DB_CONNECTION=sqlite muss die Datei existieren, bevor migriert
# werden kann. Sie liegt in database/ und damit im Volume.
DB_CONN="${DB_CONNECTION:-sqlite}"
if [ "$DB_CONN" = "sqlite" ]; then
    DB_FILE="${DB_DATABASE:-$APP_DIR/database/database.sqlite}"
    if [ ! -f "$DB_FILE" ]; then
        log "Lege SQLite-Datenbank an: $DB_FILE"
        install -o www-data -g www-data -m 0664 /dev/null "$DB_FILE"
    fi
fi

# ------------------------------------------------------- Verzeichnisse ---
# Gemountete Volumes kommen je nach Host mit fremdem Owner an.
log "Setze Rechte auf storage/, bootstrap/cache und database/"
mkdir -p \
    storage/app/public \
    storage/app/backups \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache database

# --------------------------------------------------------- storage:link ---
# Muss zur Laufzeit passieren: im Build wuerde das Volume den Symlink verdecken.
if [ ! -e "$APP_DIR/public/storage" ]; then
    log "Erzeuge public/storage -> storage/app/public"
    as_www "php artisan storage:link --no-interaction"
fi

# ------------------------------------------------------------ Warten ---
# Bei der MariaDB-Variante ist der DB-Container evtl. noch nicht bereit.
if [ "$DB_CONN" = "mysql" ] || [ "$DB_CONN" = "mariadb" ]; then
    log "Warte auf Datenbank ${DB_HOST:-db}:${DB_PORT:-3306}"
    i=0
    until as_www "php artisan db:show" >/dev/null 2>&1; do
        i=$((i + 1))
        if [ "$i" -ge 60 ]; then
            log "Datenbank nach 60 Versuchen nicht erreichbar - breche ab"
            exit 1
        fi
        sleep 2
    done
    log "Datenbank erreichbar"
fi

# --------------------------------------------------------- Migrationen ---
# Das ersetzt fuer Docker-Installationen das update.sh: neues Image ziehen,
# Container neu starten, Schema ist aktuell.
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    log "Fuehre Migrationen aus"
    as_www "php artisan migrate --force --no-interaction"
else
    log "RUN_MIGRATIONS=false - ueberspringe Migrationen"
fi

# ------------------------------------------------------ Paket-Erkennung ---
# Im Build uebersprungen (dort fehlt pdo_mysql fuer config/database.php),
# deshalb hier nachholen - sonst fehlen die Service-Provider der Pakete.
log "Ermittle Paket-Provider"
as_www_quiet "php artisan package:discover --no-interaction"

# --------------------------------------------------------------- Caches ---
# Erst hier cachen, nicht im Build: die Config haengt an den Laufzeit-Env-Werten.
log "Baue Config-, Route- und View-Cache"
as_www_quiet "php artisan optimize:clear"
as_www "php artisan config:cache"
as_www "php artisan route:cache"
as_www "php artisan view:cache"

log "Bereit - starte Dienste"
exec "$@"
