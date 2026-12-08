<?php

namespace App\Services\DvdProfiler;

use Illuminate\Support\Str;
use SimpleXMLElement;

/**
 * Liest die Angaben eines <DVD>-Eintrags, die nicht in eigenen Spalten
 * stehen (Bild/Ton, Extras, Discs, Crew, Bewertung, Tags, Ereignisse,
 * Verleih, Links), als Array fuer movies.profiler_details.
 *
 * Fehlt ein Block im Export ganz, fehlt auch sein Schluessel im Ergebnis -
 * der gespeicherte Wert bleibt dann stehen. Ein vorhandener, aber leerer
 * Block liefert null und leert den gespeicherten Wert.
 *
 * Von Personen (Verleih, Ereignisse) wird nur der Name uebernommen, nie
 * E-Mail-Adresse oder Telefonnummer.
 */
class DetailsParser
{
    /** Obergrenzen, damit ein kaputter Export die Zeile nicht sprengt. */
    private const MAX_ITEMS = 300;

    private const MAX_TEXT = 10000;

    public function parse(SimpleXMLElement $dvd): array
    {
        $details = [];

        if (isset($dvd->Format)) {
            $details['video'] = $this->video($dvd->Format);
        }
        if (isset($dvd->Features)) {
            $details['features'] = $this->features($dvd->Features);
        }
        if (isset($dvd->Audio)) {
            $details['audio'] = $this->audio($dvd->Audio);
        }
        if (isset($dvd->Subtitles)) {
            $details['subtitles'] = $this->list($dvd->Subtitles->Subtitle ?? null) ?: null;
        }
        if (isset($dvd->Discs)) {
            $details['discs'] = $this->discs($dvd->Discs);
        }
        if (isset($dvd->Credits)) {
            $details['crew'] = $this->crew($dvd->Credits);
        }
        if (isset($dvd->Rating)) {
            $details['rating'] = $this->text($dvd->Rating, 60);
        }
        if (isset($dvd->Review)) {
            $details['review'] = $this->review($dvd->Review);
        }
        if (isset($dvd->EasterEggs)) {
            $details['easter_eggs'] = $this->longText($dvd->EasterEggs);
        }
        if (isset($dvd->Tags)) {
            $details['tags'] = $this->tags($dvd->Tags);
        }
        if (isset($dvd->Events)) {
            $details['events'] = $this->events($dvd->Events);
        }
        if (isset($dvd->LoanInfo)) {
            $details['loan'] = $this->loan($dvd->LoanInfo);
        }
        if (isset($dvd->MyLinks)) {
            $details['links'] = $this->links($dvd->MyLinks);
        }

        return $details;
    }

    /** Laender aus CountryOfOrigin, CountryOfOrigin2, CountryOfOrigin3. */
    public function countries(SimpleXMLElement $dvd): ?string
    {
        $countries = [];
        foreach (['CountryOfOrigin', 'CountryOfOrigin2', 'CountryOfOrigin3'] as $field) {
            if (($c = $this->text($dvd->{$field} ?? null, 60)) !== null) {
                $countries[] = $c;
            }
        }

        return $countries ? Str::limit(implode(', ', array_unique($countries)), 190, '') : null;
    }

    /** Regie aus den Credits (CreditSubtype "Director"), mehrere mit Komma. */
    public function director(SimpleXMLElement $dvd): ?string
    {
        if (! isset($dvd->Credits->Credit)) {
            return null;
        }

        $names = [];
        foreach ($dvd->Credits->Credit as $credit) {
            if (strcasecmp(trim((string) $credit['CreditSubtype']), 'Director') === 0
                && ($name = $this->personName($credit)) !== null) {
                $names[] = $name;
            }
        }

        return $names ? Str::limit(implode(', ', array_unique($names)), 190, '') : null;
    }

    /** Notizen als reiner Text: DVD Profiler erlaubt darin HTML. */
    public function notes(SimpleXMLElement $dvd): ?string
    {
        return isset($dvd->Notes) ? $this->longText($dvd->Notes) : null;
    }

    private function video(SimpleXMLElement $f): ?array
    {
        $flag = fn ($node) => strtolower(trim((string) $node)) === 'true';

        $colors = [];
        foreach (['ClrColor' => 'color', 'ClrBlackAndWhite' => 'bw', 'ClrColorized' => 'colorized', 'ClrMixed' => 'mixed'] as $el => $key) {
            if ($flag($f->ColorFormat->{$el} ?? null)) {
                $colors[] = $key;
            }
        }
        $dims = [];
        foreach (['Dim2D' => '2d', 'Dim3DAnaglyph' => '3d_anaglyph', 'Dim3DBluRay' => '3d_bluray'] as $el => $key) {
            if ($flag($f->Dimensions->{$el} ?? null)) {
                $dims[] = $key;
            }
        }

        $ratio = $this->text($f->FormatAspectRatio ?? null, 10);
        $video = array_filter([
            'aspect_ratio' => $ratio !== null && is_numeric($ratio) ? $ratio : null,
            'standard' => $this->text($f->FormatVideoStandard ?? null, 20),
            'anamorphic' => $flag($f->Format16X9 ?? null) ?: null,
            'letterbox' => $flag($f->FormatLetterBox ?? null) ?: null,
            'pan_scan' => $flag($f->FormatPanAndScan ?? null) ?: null,
            'full_frame' => $flag($f->FormatFullFrame ?? null) ?: null,
            'dual_sided' => $flag($f->FormatDualSided ?? null) ?: null,
            'dual_layered' => $flag($f->FormatDualLayered ?? null) ?: null,
            'colors' => $colors ?: null,
            'dimensions' => $dims ?: null,
        ], fn ($v) => $v !== null);

        return $video ?: null;
    }

    /** Gesetzte Feature*-Schalter als Schluessel ("Commentary", "MakingOf", ...) plus Freitext. */
    private function features(SimpleXMLElement $f): ?array
    {
        $keys = [];
        foreach ($f->children() as $name => $value) {
            if (str_starts_with($name, 'Feature') && strtolower(trim((string) $value)) === 'true') {
                $keys[] = substr($name, 7);
            }
        }

        $result = array_filter([
            'list' => $keys ?: null,
            'other' => $this->longText($f->OtherFeatures ?? null, 2000),
        ], fn ($v) => $v !== null);

        return $result ?: null;
    }

    private function audio(SimpleXMLElement $audio): ?array
    {
        $tracks = [];
        foreach ($audio->AudioTrack ?? [] as $track) {
            $row = array_filter([
                'content' => $this->text($track->AudioContent ?? null, 60),
                'format' => $this->text($track->AudioFormat ?? null, 60),
                'channels' => $this->text($track->AudioChannels ?? null, 60),
            ], fn ($v) => $v !== null);
            if ($row) {
                $tracks[] = $row;
            }
            if (count($tracks) >= self::MAX_ITEMS) {
                break;
            }
        }

        return $tracks ?: null;
    }

    private function discs(SimpleXMLElement $discs): ?array
    {
        $rows = [];
        foreach ($discs->Disc ?? [] as $disc) {
            $rows[] = array_filter([
                'description' => $this->text($disc->DescriptionSideA ?? null, 120),
                'description_b' => $this->text($disc->DescriptionSideB ?? null, 120),
                'label' => $this->text($disc->LabelSideA ?? null, 120),
                'dual_layered' => strtolower(trim((string) ($disc->DualLayeredSideA ?? ''))) === 'true' ?: null,
                'dual_sided' => strtolower(trim((string) ($disc->DualSided ?? ''))) === 'true' ?: null,
            ], fn ($v) => $v !== null);
            if (count($rows) >= self::MAX_ITEMS) {
                break;
            }
        }

        return $rows ?: null;
    }

    /**
     * Crew in Reihenfolge des Exports. <Divider Type="Group"> setzt eine
     * Untergruppe (z.B. eine Effektfirma), "EndDiv" beendet sie.
     */
    private function crew(SimpleXMLElement $credits): ?array
    {
        $rows = [];
        $group = null;
        foreach ($credits->children() as $name => $node) {
            if ($name === 'Divider') {
                $type = trim((string) $node['Type']);
                $group = $type === 'Group' ? $this->text($node['Caption'], 120) : null;

                continue;
            }
            if ($name !== 'Credit' || ($person = $this->personName($node)) === null) {
                continue;
            }

            $rows[] = array_filter([
                'name' => $person,
                'type' => $this->text($node['CreditType'], 60),
                'job' => $this->text($node['CreditSubtype'], 60),
                'credited_as' => $this->text($node['CreditedAs'], 120),
                'group' => $group,
            ], fn ($v) => $v !== null);

            if (count($rows) >= self::MAX_ITEMS) {
                break;
            }
        }

        return $rows ?: null;
    }

    /** <Review Film="8" Video="7" Audio="9" Extras="6"/>, je 0-10; 0 heisst unbewertet. */
    private function review(SimpleXMLElement $review): ?array
    {
        $scores = [];
        foreach (['Film' => 'film', 'Video' => 'video', 'Audio' => 'audio', 'Extras' => 'extras'] as $attr => $key) {
            $v = trim((string) $review[$attr]);
            if (ctype_digit($v) && (int) $v >= 1 && (int) $v <= 10) {
                $scores[$key] = (int) $v;
            }
        }

        return $scores ?: null;
    }

    /** <Tag Name="Fav" FullName="Sammlung/Fav"/>; Text als Rueckfall. */
    private function tags(SimpleXMLElement $tags): ?array
    {
        $names = [];
        foreach ($tags->Tag ?? [] as $tag) {
            $name = $this->text($tag['FullName'], 120) ?? $this->text($tag['Name'], 120) ?? $this->text($tag, 120);
            if ($name !== null) {
                $names[] = $name;
            }
        }

        return $names ? array_slice(array_values(array_unique($names)), 0, self::MAX_ITEMS) : null;
    }

    /** <Event><EventType>Watched</EventType><Timestamp>..</Timestamp><Note/><User FirstName=".." .../></Event> */
    private function events(SimpleXMLElement $events): ?array
    {
        $rows = [];
        foreach ($events->Event ?? [] as $event) {
            $row = array_filter([
                'type' => $this->text($event->EventType ?? null, 30),
                'date' => $this->date($event->Timestamp ?? null),
                'note' => $this->text($event->Note ?? null, 500),
                'with' => isset($event->User) ? $this->personName($event->User) : null,
            ], fn ($v) => $v !== null);
            if (isset($row['type'])) {
                $rows[] = $row;
            }
            if (count($rows) >= self::MAX_ITEMS) {
                break;
            }
        }

        return $rows ?: null;
    }

    /** Verliehen? An wen (nur Name) und bis wann. Nicht verliehen -> null. */
    private function loan(SimpleXMLElement $loan): ?array
    {
        if (strtolower(trim((string) ($loan->Loaned ?? ''))) !== 'true') {
            return null;
        }

        return array_filter([
            'loaned' => true,
            'to' => isset($loan->User) ? $this->personName($loan->User) : null,
            'due' => $this->date($loan->Due ?? null),
        ], fn ($v) => $v !== null);
    }

    /** Eigene Links, egal wie tief verschachtelt: jedes Element mit URL-Attribut. Nur http(s). */
    private function links(SimpleXMLElement $myLinks): ?array
    {
        $rows = [];
        foreach ($myLinks->xpath('.//*[@URL]') ?: [] as $link) {
            $url = trim((string) $link['URL']);
            if (strlen($url) > 255 || ! preg_match('#^https?://[^\s]+$#i', $url)) {
                continue;
            }
            $rows[] = array_filter([
                'url' => $url,
                'description' => $this->text($link['Description'], 120),
                'category' => $this->text($link['Category'], 60),
            ], fn ($v) => $v !== null);
            if (count($rows) >= self::MAX_ITEMS) {
                break;
            }
        }

        return $rows ?: null;
    }

    /** Vor- (+ Mittel-) und Nachname aus Attributen; E-Mail/Telefon werden nie gelesen. */
    private function personName($node): ?string
    {
        $parts = array_filter([
            trim((string) $node['FirstName']),
            trim((string) $node['MiddleName']),
            trim((string) $node['LastName']),
        ], fn ($p) => $p !== '');

        return $parts ? Str::limit(implode(' ', $parts), 120, '') : null;
    }

    private function list($nodes): array
    {
        $items = [];
        foreach ($nodes ?? [] as $node) {
            if (($t = $this->text($node, 60)) !== null) {
                $items[] = $t;
            }
        }

        return array_slice(array_values(array_unique($items)), 0, self::MAX_ITEMS);
    }

    private function date($node): ?string
    {
        $s = trim((string) $node);

        return preg_match('/^\d{4}-\d{2}-\d{2}/', $s) ? substr($s, 0, 10) : null;
    }

    private function text($node, int $max): ?string
    {
        if ($node === null) {
            return null;
        }
        $s = trim(preg_replace('/\s+/u', ' ', (string) $node));

        return $s === '' ? null : Str::limit($s, $max, '');
    }

    /** Mehrzeiliger Text ohne HTML (Notizen, Easter Eggs). */
    private function longText($node, int $max = self::MAX_TEXT): ?string
    {
        if ($node === null) {
            return null;
        }
        $s = html_entity_decode(strip_tags(preg_replace('#<br\s*/?>|</p>#i', "\n", (string) $node)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', str_replace("\r", '', $s))));

        return $s === '' ? null : Str::limit($s, $max, '');
    }
}
