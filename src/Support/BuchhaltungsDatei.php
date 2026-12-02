<?php

namespace Intranet\Modules\Schulkantine\Support;

use Intranet\Modules\Schulkantine\Models\Season;

/**
 * Abrechnungsdatei für die Buchhaltung: genau die Zeilen, die an Linear gehen
 * (gesendet + bereit, nur Esser mit Vertrag) – Nachname, Name, Betrag, Vertrag.
 * Bereits gesendete Zeilen mit dem übertragenen Betrag. Genutzt vom Download in der
 * Auswertung und vom Task Linear/KantineAbrechnung (Mail nach der Übertragung).
 */
class BuchhaltungsDatei
{
    /**
     * @return array{inhalt: string, name: string, zeilen: int, summe: float}
     */
    public static function bauen(Season $season, int $year, int $month): array
    {
        $zeilen = collect((new LinearExport)->vorschau($season, $year, $month)['zeilen'])
            ->map(function (array $z) {
                [$vorname, $nachname] = self::namensteile((string) $z['user']->name);

                return [$nachname, $vorname,
                    (float) ($z['export'] !== null ? $z['export']->betrag : $z['Betrag']),
                    (string) $z['VertragNr']];
            })
            ->sortBy(fn (array $r) => mb_strtolower($r[0].' '.$r[1]))
            ->values();
        $anzahl = $zeilen->count();
        $summe = round($zeilen->sum(fn (array $r) => $r[2]), 2);

        $blatt = sprintf('%02d-%04d', $month, $year);
        $inhalt = XlsxSchreiber::bauen($blatt, ['Nachname', 'Name', 'Betrag', 'Vertrag (Linear)'],
            $zeilen->push(['Summe', '', $summe, ''])->all());

        return [
            'inhalt' => $inhalt,
            'name' => 'mensa-buchhaltung-'.sprintf('%04d-%02d', $year, $month).'.xlsx',
            'zeilen' => $anzahl,
            'summe' => $summe,
        ];
    }

    /**
     * Name in [Vorname, Nachname] – das Intranet speichert nur den vollen Namen,
     * Nachname ist das letzte Wort.
     *
     * @return array{0: string, 1: string}
     */
    public static function namensteile(string $name): array
    {
        $teile = preg_split('/\s+/u', trim($name)) ?: [];
        $nachname = count($teile) > 1 ? array_pop($teile) : '';

        return [implode(' ', $teile), $nachname];
    }
}
