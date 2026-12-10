<?php

namespace Database\Seeders;

use App\Models\EmailTemplate;
use Illuminate\Database\Seeder;

class EmailTemplateSeeder extends Seeder
{
    public function run(): void
    {
        EmailTemplate::updateOrCreate(['slug' => 'password_reset'], [
            'name' => 'Passwort zurücksetzen',
            'subject' => 'Passwort zurücksetzen – {{ config(\'app.name\') }}',
            'content' => '<x-mail::message>
# Passwort zurücksetzen

Hallo {{ $user->name }},

du hast eine Anfrage zum Zurücksetzen deines Passworts gestellt.

<x-mail::button :url="$resetUrl">
Passwort zurücksetzen
</x-mail::button>

Dieser Link ist **10 Minuten** gültig.

Falls du keine Passwortzurücksetzung angefordert hast, kannst du diese E-Mail ignorieren.

Danke,<br>
{{ config(\'app.name\') }}
</x-mail::message>',
            'variables_hint' => '$user->name, $resetUrl'
        ]);

        // firstOrCreate: eine angepasste Fassung wird bei erneutem Seeden nicht überschrieben
        EmailTemplate::firstOrCreate(['slug' => 'series_new_episodes'], [
            'name' => 'Serien: Neue Episoden',
            'subject' => 'Neue Episoden: {{ $seriesTitle }}',
            'content' => '<x-mail::message>
# Neue Episoden verfügbar

Hallo {{ $user->name }},

zu der Serie **{{ $seriesTitle }}** aus deiner Sammlung sind {{ $episodeCount }} neue Episode(n) erschienen:

{{ $episodeList }}

<x-mail::button :url="$seriesUrl">
Zur Serie
</x-mail::button>

Viel Spaß beim Weiterschauen!

{{ config(\'app.name\') }}

---

Du möchtest keine E-Mails mehr zu neuen Episoden erhalten? [Hier abmelden]({{ $unsubscribeUrl }})
</x-mail::message>',
            'variables_hint' => '$user->name, $seriesTitle, $episodeCount, $episodeList, $seriesUrl, $unsubscribeUrl'
        ]);
    }
}
