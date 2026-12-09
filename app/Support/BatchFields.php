<?php

namespace App\Support;

/**
 * Felder, die sich in der Verwaltung fuer viele Filme auf einmal setzen lassen.
 */
class BatchFields
{
    public const CONDITIONS = ['new' => 'Neu', 'like_new' => 'Wie neu', 'good' => 'Gut', 'acceptable' => 'Akzeptabel', 'damaged' => 'Beschädigt'];

    public const MEDIA = ['DVD' => 'DVD', 'BluRay' => 'Blu-ray', '4K' => '4K UHD', 'HD-DVD' => 'HD DVD', 'Streaming' => 'Streaming', 'Digital' => 'Digital', 'VHS' => 'VHS', 'Leihe' => 'Leihe'];

    /**
     * Spalte => Beschriftung, dazu entweder feste Werte (options) oder die
     * Laenge eines freien Textes (max). Nur "required" laesst sich nicht leeren.
     */
    public static function all(): array
    {
        return [
            'collection_type' => ['label' => 'Typ', 'options' => ['Film' => 'Film', 'Serie' => 'Serie'], 'required' => true],
            'tag' => ['label' => 'Medium', 'options' => self::MEDIA],
            'disc_location' => ['label' => 'Lagerort', 'max' => 120],
            'condition' => ['label' => 'Zustand', 'options' => self::CONDITIONS],
            'edition' => ['label' => 'Edition', 'max' => 120],
            'case_type' => ['label' => 'Hülle', 'max' => 60],
            'media_company' => ['label' => 'Label', 'max' => 190],
            'purchase_place' => ['label' => 'Gekauft bei', 'max' => 120],
            'region_code' => ['label' => 'Regionalcode', 'max' => 20],
            'genre' => ['label' => 'Genre', 'max' => 255],
        ];
    }
}
