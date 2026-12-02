<?php

namespace Intranet\Modules\Schulkantine\Tasks\Linear;

use App\Ekkon\Tasks\EkkonTask;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Intranet\Modules\Schulkantine\Models\Season;
use Intranet\Modules\Schulkantine\Support\BuchhaltungsDatei;
use Intranet\Modules\Schulkantine\Support\LinearExport;

/**
 * Sendet die Mensa-Abrechnung eines Monats gesammelt an Linear (`MgEsGeld`) und
 * prüft danach laufend gegen, ob Linear die Zeilen abgerechnet hat.
 *
 * Senden: am letzten Mensatag des Monats, sobald Abbestellschluss und Sendezeit
 * vorbei sind ({@see LinearExport::sendezeitpunkt()}). Betrachtet werden der laufende
 * und der Vormonat – fällt der Server am Monatsende aus, holt der nächste Lauf nach.
 * Je Esser und Monat höchstens eine Zeile; Nachzügler (Zeilen, die nach dem Versand
 * erst übertragbar wurden) gehen beim nächsten Lauf mit.
 *
 * Gegenprüfen: für die letzten Monate je gesendeter Zeile Forderung in `MgSolln`
 * (abgerechnet, offen/bezahlt – setzt das Bezahlt-Häkchen) oder wenigstens die Zeile
 * in `MgEsGeld`. Fehlt beides oder hat sich die Monatssumme nach dem Versand geändert,
 * gibt es eine Meldung.
 */
class KantineAbrechnung extends EkkonTask
{
    public string $category = 'Linear';

    /** Schreibt in die Linear-Datenbank: bei Ausfall nicht starten, sondern nachholen. */
    public bool $brauchtWawi = true;

    public string $description = 'Mensa-Abrechnung am letzten Mensatag des Monats gesammelt an Linear senden '
        .'und prüfen, ob Linear sie abgerechnet hat.';

    public array $meldungsarten = [
        'kantine-linear-gesendet' => 'Mensa: Abrechnung an Linear gesendet',
        'kantine-linear-abweichung' => 'Mensa: Abweichung zu Linear',
    ];

    public array $einstellungen = [
        'probelauf' => [
            'typ' => 'ja_nein',
            'label' => 'Probelauf (nichts an Linear senden)',
            'standard' => true,
            'hilfe' => 'Berichtet, was gesendet würde, schreibt aber nichts nach Linear. Die Gegenprüfung läuft trotzdem.',
        ],
        'sendezeit' => [
            'typ' => 'text',
            'label' => 'Frühestens um (HH:MM) am letzten Mensatag',
            'standard' => LinearExport::SENDEZEIT,
            'hilfe' => 'Gesendet wird nach dem Abbestellschluss, aber nicht vor dieser Uhrzeit – damit spontane '
                .'Abholungen des letzten Tages noch in der Abrechnung sind.',
        ],
        'ab_monat' => [
            'typ' => 'text',
            'label' => 'Erst ab Monat (JJJJ-MM)',
            'standard' => '',
            'hilfe' => 'Frühere Monate sendet der Task nie (z. B. solange noch Menü&Serve abrechnet). Leer = keine Grenze.',
        ],
        'buchhaltung_mail' => [
            'typ' => 'text',
            'label' => 'Abrechnungsdatei an (E-Mail, mehrere mit Komma)',
            'standard' => '',
            'hilfe' => 'Nach jeder Übertragung an Linear geht die Excel-Datei für die Buchhaltung (Nachname, Name, '
                .'Betrag, Vertrag) des Monats an diese Adressen. Leer = keine Mail. Nicht im Probelauf.',
        ],
        'pruefen_monate' => [
            'typ' => 'zahl',
            'label' => 'Gegenprüfung: wie viele Monate zurück',
            'standard' => 3,
        ],
    ];

    public function schedule(): string
    {
        return '*/15 * * * *';
    }

    public function run(): array
    {
        $season = Season::where('is_active', true)->first();
        if (! $season) {
            $this->msg('Keine aktive Saison – nichts zu tun.');

            return ['gesendet' => 0];
        }

        $export = new LinearExport;
        $probelauf = (bool) $this->einstellung('probelauf');
        $sendezeit = preg_match('/^\d{1,2}:\d{2}$/', (string) $this->einstellung('sendezeit'))
            ? (string) $this->einstellung('sendezeit') : LinearExport::SENDEZEIT;
        $abMonat = trim((string) $this->einstellung('ab_monat'));

        $ergebnis = ['probelauf' => $probelauf, 'gesendet' => 0, 'summe' => 0.0, 'fehler' => 0, 'abweichungen' => 0];

        // ── Senden: Vormonat und laufender Monat ─────────────────────────────
        foreach ([now()->subMonthNoOverflow(), now()] as $m) {
            [$year, $month] = [(int) $m->year, (int) $m->month];
            $label = sprintf('%02d/%d', $month, $year);
            if ($abMonat !== '' && sprintf('%04d-%02d', $year, $month) < $abMonat) {
                continue;
            }
            $zeitpunkt = $export->sendezeitpunkt($season, $year, $month, $sendezeit);
            if (! $zeitpunkt) {
                continue;
            }
            if (now()->lt($zeitpunkt)) {
                $this->debug['geplant'][$label] = $zeitpunkt->format('d.m.Y H:i');

                continue;
            }

            $offen = array_values(array_filter($export->vorschau($season, $year, $month)['zeilen'], fn ($z) => $z['export'] === null));
            if ($offen === []) {
                continue;
            }
            $summe = round(array_sum(array_column($offen, 'Betrag')), 2);

            if ($probelauf) {
                $this->msg(sprintf('Probelauf %s: würde %d Zeilen mit %s € senden.', $label, count($offen), $this->euro($summe)));
                $this->debug['wuerde_senden'][$label] = array_map(fn ($z) => $z['user']->name.' '.$z['Betrag'], $offen);

                continue;
            }

            $e = $export->sendenAlle($season, $year, $month);
            $ergebnis['gesendet'] += $e['gesendet'];
            $ergebnis['summe'] = round($ergebnis['summe'] + $e['summe'], 2);
            $ergebnis['fehler'] += count($e['fehler']);

            $text = sprintf('%s: %d Zeilen mit %s € an Linear gesendet.', $label, $e['gesendet'], $this->euro($e['summe']))
                .($e['vermerkt'] > 0 ? " {$e['vermerkt']} standen schon in Linear." : '')
                .($e['fehler'] !== [] ? ' Fehler: '.implode(' · ', $e['fehler']) : '');
            $this->msg($text);
            if ($e['gesendet'] > 0 || $e['fehler'] !== []) {
                $this->benachrichtige('kantine-linear-gesendet', "Mensa {$label} an Linear gesendet", $text, $e);
            }
            if ($e['gesendet'] > 0) {
                $this->buchhaltungMailen($season, $year, $month, $label);
            }
        }

        // ── Gegenprüfen: ist das Gesendete in Linear angekommen/abgerechnet? ──
        $monate = max(1, (int) $this->einstellung('pruefen_monate'));
        for ($i = 0; $i < $monate; $i++) {
            $m = now()->startOfMonth()->subMonthsNoOverflow($i);
            [$year, $month] = [(int) $m->year, (int) $m->month];
            $label = sprintf('%02d/%d', $month, $year);

            $stand = $export->mitZahlungsstand($export->vorschau($season, $year, $month), $season, $year, $month);
            if (! ($stand['linearLesbar'] ?? true)) {
                $this->msg("Gegenprüfung {$label}: Linear nicht lesbar.");

                continue;
            }

            $zaehler = [];
            foreach ($stand['zeilen'] as $z) {
                if (! $z['export']) {
                    continue;
                }
                $zustand = $z['linear']['zustand'] ?? 'unbekannt';
                $zaehler[$zustand] = ($zaehler[$zustand] ?? 0) + 1;

                $abweichung = null;
                if ($zustand === 'fehlt') {
                    $abweichung = 'ist in Linear nicht (mehr) zu finden';
                } elseif (round((float) $z['export']->betrag, 2) !== round((float) $z['Betrag'], 2)) {
                    $abweichung = sprintf('gesendet %s €, Monatssumme jetzt %s €', $this->euro((float) $z['export']->betrag), $this->euro($z['Betrag']));
                }
                if ($abweichung) {
                    $ergebnis['abweichungen']++;
                    $neu = $this->benachrichtige(
                        'kantine-linear-abweichung',
                        "Mensa {$label}: Abweichung zu Linear",
                        "{$z['user']->name} (AdrNr {$z['AbwAdrNr']}): {$abweichung}.",
                        ['user_id' => $z['user']->id, 'monat' => $label],
                        "kantine-linear-abweichung-{$z['user']->id}-{$year}-{$month}-".md5($abweichung),
                    );
                    // Bereits gemeldete Abweichungen (gleicher Schlüssel) zählen nicht als neu.
                    if (($neu['angelegt'] ?? 0) > 0 || ($neu['ohne_ziel'] ?? false)) {
                        $ergebnis['neu_gemeldet'] = ($ergebnis['neu_gemeldet'] ?? 0) + 1;
                    }
                }
            }
            if ($zaehler !== []) {
                $this->debug['gegenpruefung'][$label] = $zaehler;
            }
        }

        // Nur neue Meldungen in die Lauf-Historie – bekannte Abweichungen stehen sonst
        // alle 15 Minuten dort. Der Stand bleibt im Ergebnis (abweichungen = offen).
        if (($ergebnis['neu_gemeldet'] ?? 0) > 0) {
            $this->msg(($ergebnis['neu_gemeldet'] === 1 ? '1 neue Abweichung' : $ergebnis['neu_gemeldet'].' neue Abweichungen')
                .' zu Linear gemeldet.');
        }

        // Einmal im Monat genügt: nächster Lauf zum Sendezeitpunkt (letzter Mensatag,
        // nach Abbestellschluss). Ist noch etwas Fälliges offen (Fehler, Linear
        // nicht erreichbar), in 15 Minuten erneut versuchen.
        $naechster = $ergebnis['fehler'] > 0 || $this->nochFaellig($export, $season, $sendezeit)
            ? now()->addMinutes(15)
            : $this->naechsterSendezeitpunkt($export, $season, $sendezeit);
        $this->setInterval($naechster);
        $ergebnis['naechster_lauf'] = $naechster->format('d.m.Y H:i');

        return $ergebnis;
    }

    /** Liegt für Vormonat/laufenden Monat schon ein fälliger, aber noch nicht gesendeter Stand vor? */
    private function nochFaellig(LinearExport $export, Season $season, string $sendezeit): bool
    {
        if ((bool) $this->einstellung('probelauf')) {
            return false;
        }
        foreach ([now()->subMonthNoOverflow(), now()] as $m) {
            $zp = $export->sendezeitpunkt($season, (int) $m->year, (int) $m->month, $sendezeit);
            if ($zp && now()->gte($zp)
                && array_filter($export->vorschau($season, (int) $m->year, (int) $m->month)['zeilen'], fn ($z) => $z['export'] === null) !== []) {
                return true;
            }
        }

        return false;
    }

    /** Nächster Sendezeitpunkt in der Zukunft (bis zu 12 Monate voraus), sonst morgen. */
    private function naechsterSendezeitpunkt(LinearExport $export, Season $season, string $sendezeit): Carbon
    {
        for ($i = 0; $i < 12; $i++) {
            $m = now()->startOfMonth()->addMonthsNoOverflow($i);
            $zp = $export->sendezeitpunkt($season, (int) $m->year, (int) $m->month, $sendezeit);
            if ($zp && $zp->isFuture()) {
                return $zp->copy();
            }
        }

        return now()->addDay();
    }

    /**
     * Abrechnungsdatei des Monats an die Buchhaltung mailen (läuft über den
     * Ausgangskorb). Nachzügler-Läufe schicken die Datei erneut – dann mit allen
     * bis dahin übertragenen Zeilen.
     */
    private function buchhaltungMailen(Season $season, int $year, int $month, string $label): void
    {
        $an = array_values(array_filter(array_map('trim', explode(',', (string) $this->einstellung('buchhaltung_mail'))),
            fn (string $a) => filter_var($a, FILTER_VALIDATE_EMAIL) !== false));
        if ($an === []) {
            return;
        }

        try {
            $datei = BuchhaltungsDatei::bauen($season, $year, $month);
            $text = "Guten Tag,\n\nanbei die Mensa-Abrechnung {$label} für die Buchhaltung: "
                ."{$datei['zeilen']} Vertragszeilen, zusammen {$this->euro($datei['summe'])} €. "
                ."Das ist genau das, was an Linear übertragen wurde.\n\nIhr Intranet";
            Mail::raw($text, function ($m) use ($an, $datei, $label): void {
                $m->to($an)->subject("Mensa-Abrechnung {$label}");
                $m->attachData($datei['inhalt'], $datei['name'],
                    ['mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
                $kopf = $m->getSymfonyMessage()->getHeaders();
                $kopf->addTextHeader('X-Intranet-Quelle', 'Linear/KantineAbrechnung');
                $kopf->addTextHeader('X-Intranet-Modul', 'schulkantine');
            });
            $this->msg(sprintf('Abrechnungsdatei %s an %d Empfänger gemailt.', $label, count($an)));
        } catch (\Throwable $ex) {
            $this->msg("Abrechnungsdatei {$label} nicht gemailt: {$ex->getMessage()}");
        }
    }

    private function euro(float $v): string
    {
        return number_format($v, 2, ',', '.');
    }
}
