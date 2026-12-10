# Release veröffentlichen

1. **Version anheben** in `.env.example`, `config/app.php`, `package.json` und `package-lock.json` und nach `main` mergen.
2. **Tag setzen** auf den Stand von `main`:

   ```bash
   git tag -a shelf-v2.46.0 -m "MovieShelf 2.46.0"
   git push origin shelf-v2.46.0
   ```

Der Tag startet den [Docker-Workflow](../.github/workflows/docker.yml). Er baut das Image und veröffentlicht es auf Docker Hub und GHCR als `2.46.0`, `2.46` und `latest`.

Der Tag muss mit `shelf-v` anfangen, sonst wird nichts veröffentlicht. Den Fortschritt siehst du auf GitHub unter **Actions**.
