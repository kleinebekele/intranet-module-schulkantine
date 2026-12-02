<?php

namespace Intranet\Modules\Schulkantine\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Intranet\Modules\Schulkantine\Models\Order;
use Intranet\Modules\Schulkantine\Models\Season;
use Intranet\Modules\Schulkantine\Models\Settlement;
use Intranet\Modules\Schulkantine\Support\Access;
use Intranet\Modules\Schulkantine\Support\BillingService;
use Intranet\Modules\Schulkantine\Support\BuchhaltungsDatei;
use Intranet\Modules\Schulkantine\Support\LinearExport;
use Intranet\Modules\Schulkantine\Support\XlsxSchreiber;

/**
 * Auswertung & Abrechnung (Phase 5). Alle Haushalte für Admins und die Stufe
 * „verwalten" am Menüpunkt (Access::darfAuswertung), sonst nur der eigene Haushalt.
 *
 * Das Modul rechnet nicht selbst ab – es liefert je Monat eine saubere
 * Aufstellung je Person (Menü, OGS, Spontankauf) für die externe
 * Abrechnung: als Bildschirm-Liste, als CSV (Import) und als PDF (Ausdruck).
 * „Als bezahlt markieren" hält den Bezahlt-Status je Person & Monat fest.
 */
class ReportController
{
    // --------------------------------------------------------------- Ansicht

    public function index(Request $request)
    {
        $viewer = $request->user();

        $season = Season::where('is_active', true)->first();
        if (! $season) {
            return view('schulkantine::reports.index', ['season' => null, 'isAdmin' => Access::darfAuswertung($viewer)]);
        }

        [$year, $month] = $this->resolveMonth($request, $season);

        // Admins sehen alle Teilnehmer; jeder andere nur sich selbst + seine Kinder.
        $isAdmin = Access::darfAuswertung($viewer);
        $allowedIds = $isAdmin ? null : $this->ownHouseholdIds($viewer);

        return view('schulkantine::reports.index', $this->buildReport($season, $year, $month, $allowedIds) + [
            'season' => $season,
            'isAdmin' => $isAdmin,
            'year' => $year,
            'month' => $month,
            'monthLabel' => $this->monthLabel($year, $month),
            'monthValue' => sprintf('%04d-%02d', $year, $month),
            'months' => $this->seasonMonths($season),
            'linear' => $isAdmin ? $this->linearStand($season, $year, $month) : null,
            'darfExport' => Access::darfAuswertungExport($viewer),
        ]);
    }

    /**
     * Linear-Stand des Monats für die Auswertung: je Esser die Zeile (bereit/gesendet
     * samt Zahlungsstand aus Linear) oder der Grund, warum sie nicht übertragbar ist.
     */
    private function linearStand(Season $season, int $year, int $month): array
    {
        $export = new LinearExport;
        $vorschau = $export->mitZahlungsstand($export->vorschau($season, $year, $month), $season, $year, $month);

        $je = [];
        foreach ($vorschau['zeilen'] as $z) {
            $je[$z['user']->id] = $z;
        }
        foreach ($vorschau['ausgeschlossen'] as $a) {
            if ($a['user']) {
                $je[$a['user']->id] = $a;
            }
        }
        $offen = array_filter($vorschau['zeilen'], fn ($z) => $z['export'] === null);
        $gesendet = array_filter($vorschau['zeilen'], fn ($z) => $z['export'] !== null);
        $zeitpunkt = $export->sendezeitpunkt($season, $year, $month);

        // Änderungen an diesem (schon übertragenen) Monat, die mit dem nächsten Monat nachgebucht werden.
        $schluessel = sprintf('%04d-%02d', $year, $month);
        $naechster = Carbon::create($year, $month, 1)->addMonthNoOverflow();
        // Nur, was wirklich in eine Linear-Zeile geht (mit Vertrag) – nicht Testkonten o. Ä.
        $spaeter = $gesendet === [] ? [] : array_filter(array_map(
            fn (array $z) => $z['nachbuchung_quellen'][$schluessel] ?? null,
            $export->vorschau($season, (int) $naechster->year, (int) $naechster->month)['zeilen'],
        ), fn ($d) => $d !== null);

        return [
            'nachbuchungBereit' => round(array_sum(array_column($offen, 'nachbuchung')), 2),
            'nachbuchungGesendet' => round(array_sum(array_column($gesendet, 'nachbuchung')), 2),
            'spaeterAnzahl' => count($spaeter),
            'spaeterSumme' => round(array_sum($spaeter), 2),
            'abgeschlossen' => (! $zeitpunkt || Carbon::now()->gte($zeitpunkt)) && $offen === [],
            'uebertragenAm' => collect($gesendet)->map(fn ($z) => $z['export']->sent_at)->max(),
            'je' => $je,
            'bereit' => count($offen),
            'bereitSumme' => round(array_sum(array_column($offen, 'Betrag')), 2),
            'gesendet' => count($gesendet),
            'gesendetSumme' => round(array_sum(array_map(fn ($z) => (float) $z['export']->betrag, $gesendet)), 2),
            'ausgeschlossen' => count($vorschau['ausgeschlossen']),
            'sendezeitpunkt' => $zeitpunkt,
            'lesbar' => $vorschau['linearLesbar'] ?? true,
            'vertraegeStand' => $vorschau['vertraegeStand'],
            'altsystem' => $vorschau['altsystem'] ?? false,
        ];
    }

    /** Detailseite einer Person: alle Einzelposten im gewählten Monat. */
    public function show(Request $request, User $user)
    {
        $viewer = $request->user();
        abort_unless($this->canView($viewer, $user), 403, 'Kein Zugriff auf diese Auswertung.');

        $season = Season::where('is_active', true)->firstOrFail();
        [$year, $month] = $this->resolveMonth($request, $season);

        $details = (new BillingService)->detailsForUser($season, $user->id, $year, $month);
        $settlement = Settlement::where('user_id', $user->id)
            ->where('year', $year)->where('month', $month)->first();

        $group = \Intranet\Modules\Schulkantine\Models\CustomerGroup::forUser($user);
        $parent = $user->parents()->orderBy('id')->first();

        return view('schulkantine::reports.show', $details + [
            'season' => $season,
            'isAdmin' => Access::darfAuswertung($viewer),
            'user' => $user,
            'group' => $group,
            'parent' => $parent,
            'year' => $year,
            'month' => $month,
            'monthLabel' => $this->monthLabel($year, $month),
            'monthValue' => sprintf('%04d-%02d', $year, $month),
            'paid' => $settlement !== null,
            'settlement' => $settlement,
        ]);
    }

    // ------------------------------------------------------ Bezahlt-Status
    //
    // Bewusst KEIN manuelles „als bezahlt markieren" mehr: Der Bezahlt-Status
    // (Tabelle kantine_settlements) kommt ausschließlich aus dem externen
    // Zahlungs-Import (folgt). Die Auswertung zeigt den Status nur noch an.

    // ---------------------------------------------------------------- Linear

    /**
     * Monat abschließen = den ganzen Monat an Linear übertragen. Macht sonst der Task
     * Linear/KantineAbrechnung; der Knopf erst ab dessen Sendezeitpunkt.
     */
    public function linearSenden(Request $request)
    {
        $this->authorizeExport($request);
        $season = Season::where('is_active', true)->firstOrFail();
        [$year, $month] = $this->resolveMonth($request, $season);
        $export = new LinearExport;

        $zeitpunkt = $export->sendezeitpunkt($season, $year, $month);
        if (! $zeitpunkt || Carbon::now()->lt($zeitpunkt)) {
            return back()->withErrors(['linear' => 'Der Monat ist noch nicht abgeschlossen – gesendet wird frühestens '
                .($zeitpunkt ? 'am '.$zeitpunkt->format('d.m.Y \u\m H:i') : 'nach dem letzten Mensatag').'.']);
        }

        try {
            $e = $export->sendenAlle($season, $year, $month, $request->user()->id);
        } catch (\Throwable $ex) {
            report($ex);

            return back()->withErrors(['linear' => $ex instanceof \RuntimeException ? $ex->getMessage() : 'Senden an Linear fehlgeschlagen: '.$ex->getMessage()]);
        }

        $meldung = sprintf('Monat abgeschlossen: %d Zeilen mit %s € an Linear übertragen.', $e['gesendet'], number_format($e['summe'], 2, ',', '.'));
        \Intranet\Modules\Schulkantine\Support\MensaAudit::schreiben('kantine.linear_gesendet', sprintf('%02d/%d: %s', $month, $year, $meldung), null,
            $e['fehler'] !== [] ? ['Fehler' => implode(' · ', $e['fehler'])] : []);
        if ($e['vermerkt'] > 0) {
            $meldung .= " {$e['vermerkt']} standen bereits in Linear und wurden nur vermerkt.";
        }
        if ($e['fehler'] !== []) {
            return back()->with('status', $meldung)->withErrors(['linear' => 'Nicht gesendet: '.implode(' · ', $e['fehler'])]);
        }

        return back()->with('status', $meldung);
    }

    // ------------------------------------------------------------- Exporte

    //
    // Erst wenn der Monat abgeschlossen (an Linear übertragen) ist – vorher ändern
    // sich die Zahlen noch und ein Export wäre eine Momentaufnahme.

    public function csv(Request $request)
    {
        $this->authorizeExport($request);
        $season = Season::where('is_active', true)->firstOrFail();
        [$year, $month] = $this->resolveMonth($request, $season);
        if ($sperre = $this->exportGesperrt($season, $year, $month)) {
            return $sperre;
        }
        [$kopf, $zeilen] = $this->exportTabelle($this->buildReport($season, $year, $month), $this->vertragsNummern($season, $year, $month));

        $filename = 'kantine-abrechnung-'.sprintf('%04d-%02d', $year, $month).'.csv';

        return response()->streamDownload(function () use ($kopf, $zeilen) {
            $out = fopen('php://output', 'w');
            // UTF-8-BOM, damit Excel Umlaute korrekt anzeigt.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(self::csvText(...), $kopf), ';', '"', '');
            foreach ($zeilen as $z) {
                // Beträge/Anzahlen bleiben Zahlen (auch negative); nur Texte werden entschärft.
                fputcsv($out, array_map(fn ($v) => match (true) {
                    is_float($v) => $this->num($v),
                    is_int($v) => $v,
                    default => self::csvText((string) $v),
                }, $z), ';', '"', '');
            }
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function xlsx(Request $request)
    {
        $this->authorizeExport($request);
        $season = Season::where('is_active', true)->firstOrFail();
        [$year, $month] = $this->resolveMonth($request, $season);
        if ($sperre = $this->exportGesperrt($season, $year, $month)) {
            return $sperre;
        }
        [$kopf, $zeilen] = $this->exportTabelle($this->buildReport($season, $year, $month), $this->vertragsNummern($season, $year, $month));

        return response(XlsxSchreiber::bauen($this->monthLabel($year, $month), $kopf, $zeilen), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="kantine-abrechnung-'.sprintf('%04d-%02d', $year, $month).'.xlsx"',
        ]);
    }

    /**
     * Abrechnungsdatei für die Buchhaltung: genau die Zeilen, die an Linear gehen
     * (gesendet + bereit, nur Esser mit Vertrag) – Nachname, Name, Betrag. Bereits
     * gesendete Zeilen mit dem übertragenen Betrag. Als Kontrolle jederzeit abrufbar.
     */
    public function buchhaltung(Request $request)
    {
        $this->authorizeExport($request);
        $season = Season::where('is_active', true)->firstOrFail();
        [$year, $month] = $this->resolveMonth($request, $season);

        // Wie die übrigen Exporte erst, wenn der Monat abgeschlossen (übertragen) ist.
        if ($sperre = $this->exportGesperrt($season, $year, $month)) {
            return $sperre;
        }
        $datei = BuchhaltungsDatei::bauen($season, $year, $month);

        return response($datei['inhalt'], 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$datei['name'].'"',
        ]);
    }

    public function pdf(Request $request)
    {
        $this->authorizeExport($request);
        $season = Season::where('is_active', true)->firstOrFail();
        [$year, $month] = $this->resolveMonth($request, $season);
        if ($sperre = $this->exportGesperrt($season, $year, $month)) {
            return $sperre;
        }
        $report = $this->buildReport($season, $year, $month);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('schulkantine::reports.pdf', $report + [
            'season' => $season,
            'monthLabel' => $this->monthLabel($year, $month),
            'generatedAt' => Carbon::now(),
        ])->setPaper('a4', 'portrait');

        return $pdf->download('kantine-abrechnung-'.sprintf('%04d-%02d', $year, $month).'.pdf');
    }

    // ----------------------------------------------------------- Interna

    /** Noch nicht abgeschlossen → zurück zur Auswertung statt Export. */
    private function exportGesperrt(Season $season, int $year, int $month)
    {
        if ((new LinearExport)->abgeschlossen($season, $year, $month)) {
            return null;
        }

        return redirect()->route('module.schulkantine.reports.index', ['monat' => sprintf('%04d-%02d', $year, $month)])
            ->withErrors(['linear' => 'Exporte gibt es erst, wenn der Monat abgeschlossen (an Linear übertragen) ist.']);
    }

    /**
     * Kopf + Zeilen für CSV und Excel – Beträge als float, Anzahlen als int.
     *
     * @return array{0: list<string>, 1: list<list<string|int|float>>}
     */
    /**
     * Name in [Vorname, Nachname] – das Intranet speichert nur den vollen Namen,
     * Nachname ist das letzte Wort.
     *
     * @return array{0: string, 1: string}
     */
    private static function namensteile(string $name): array
    {
        return BuchhaltungsDatei::namensteile($name);
    }

    /**
     * Linear-Vertragsnummer je Esser, über die abgerechnet wird (gleiche Wahl wie bei
     * der Übertragung) – zum Filtern, wenn ein Haushalt mehrere Verträge hat.
     *
     * @return array<int, string>
     */
    private function vertragsNummern(Season $season, int $year, int $month): array
    {
        $je = [];
        foreach ((new LinearExport)->vorschau($season, $year, $month)['zeilen'] as $z) {
            $je[$z['user']->id] = (string) $z['VertragNr'];
        }

        return $je;
    }

    /** @param  array<int, string>  $vertraege  User-ID => Linear-Vertragsnummer */
    private function exportTabelle(array $report, array $vertraege = []): array
    {
        $kopf = ['Nachname', 'Vorname', 'Haushalt Nachname', 'Haushalt Vorname', 'Vertrag (Linear)', 'Gruppe',
            'Menü (€)', 'Menü Anzahl', 'OGS (€)', 'OGS Tage',
            'Spontan (€)', 'Spontan Anzahl', 'No-Shows',
            'Summe (€)', 'Bezahlt'];
        $zeilen = [];
        foreach ($report['households'] as $hh) {
            foreach ($hh['members'] as $m) {
                $l = $m['line'];
                [$vorname, $nachname] = self::namensteile((string) $m['user']->name);
                [$hhVorname, $hhNachname] = self::namensteile((string) $hh['name']);
                $zeilen[] = [
                    $nachname, $vorname, $hhNachname, $hhVorname, $vertraege[$m['user']->id] ?? '', $m['group'],
                    (float) $l['menu_total'], (int) $l['menu_count'],
                    (float) $l['ogs_total'], (int) $l['ogs_days'],
                    (float) $l['spontan_total'], (int) $l['spontan_count'],
                    (int) $l['no_show_count'],
                    (float) $l['total'],
                    $m['paid'] ? 'ja' : 'offen',
                ];
            }
        }

        return [$kopf, $zeilen];
    }

    /**
     * Baut die nach Haushalt gruppierte Monatsauswertung (für Ansicht & Export).
     */
    private function buildReport(Season $season, int $year, int $month, ?array $allowedIds = null): array
    {
        $lines = (new BillingService)->forMonth($season, $year, $month);

        // Nicht-Admins sehen nur ihren eigenen Haushalt (sich + Kinder).
        if ($allowedIds !== null) {
            $lines = $lines->only($allowedIds);
        }

        // Beteiligte Benutzer laden (inkl. Eltern & Rollen für Haushalt/Gruppe).
        $users = User::with(['parents', 'roles'])
            ->whereIn('id', $lines->keys())
            ->get()->keyBy('id');

        // Bezahlt-Status dieses Monats.
        $settlements = Settlement::where('year', $year)->where('month', $month)
            ->whereIn('user_id', $lines->keys())
            ->get()->keyBy('user_id');

        $groups = \Intranet\Modules\Schulkantine\Models\CustomerGroup::all()->keyBy('role_id');

        // Nach Haushalt gruppieren: Haushalts-Kopf = erstes Elternteil, sonst
        // die Person selbst (z. B. Personal ohne Eltern-Verknüpfung).
        $households = [];
        foreach ($lines as $userId => $line) {
            $user = $users->get($userId);
            if (! $user) {
                continue; // Benutzer gelöscht – überspringen.
            }

            $parent = $user->parents->sortBy('id')->first();
            $key = $parent?->id ?? $user->id;
            $name = $parent?->name ?? $user->name;

            $group = \Intranet\Modules\Schulkantine\Models\CustomerGroup::forUser($user, $groups);
            $settlement = $settlements->get($userId);

            $households[$key] ??= ['key' => $key, 'name' => $name, 'members' => [], 'subtotal' => 0.0, 'open' => 0.0];
            $households[$key]['members'][] = [
                'user' => $user,
                'line' => $line,
                'group' => $group?->name ?? '–',
                'paid' => $settlement !== null,
                'settlement' => $settlement,
            ];
            $households[$key]['subtotal'] += $line['total'];
            if ($settlement === null) {
                $households[$key]['open'] += $line['total'];
            }
        }

        // Haushalte nach Nachname (dann Vorname) aufsteigend, Mitglieder je Haushalt ebenso –
        // umlaut-tolerant, damit „Ö" bei „O" steht. Gilt für Ansicht und alle Exporte.
        $schluessel = function (string $name): string {
            [$vorname, $nachname] = self::namensteile($name);

            return strtr(mb_strtolower($nachname.' '.$vorname), ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss']);
        };
        $households = collect($households)
            ->map(function ($hh) use ($schluessel) {
                usort($hh['members'], fn ($a, $b) => $schluessel($a['user']->name) <=> $schluessel($b['user']->name));

                return $hh;
            })
            ->sortBy(fn ($hh) => $schluessel((string) $hh['name']))
            ->values()
            ->all();

        $grandTotal = $lines->sum('total');
        $paidTotal = $settlements->keys()
            ->reduce(fn ($c, $uid) => $c + ($lines->get($uid)['total'] ?? 0), 0.0);

        return [
            'households' => $households,
            'grandTotal' => round($grandTotal, 2),
            'paidTotal' => round($paidTotal, 2),
            'openTotal' => round($grandTotal - $paidTotal, 2),
            'personCount' => $lines->count(),
        ];
    }

    /** Monat aus monat=YYYY-MM (Query ODER Body) oder Standard (letzter Monat mit Daten). */
    private function resolveMonth(Request $request, Season $season): array
    {
        $raw = (string) $request->input('monat', '');
        if (preg_match('/^(\d{4})-(\d{1,2})$/', $raw, $m)) {
            $year = (int) $m[1];
            $month = (int) $m[2];
            if ($month >= 1 && $month <= 12) {
                return [$year, $month];
            }
        }

        // Standard: Monat der jüngsten Bestellung in dieser Saison, sonst „heute".
        $latest = Order::where('season_id', $season->id)->max('date');
        $c = $latest ? Carbon::parse($latest) : Carbon::now();

        return [(int) $c->year, (int) $c->month];
    }

    /** Alle Monate der Saison als Auswahl (Wert YYYY-MM + deutsches Label). */
    private function seasonMonths(Season $season): array
    {
        $months = [];
        $cursor = $season->start_date->copy()->startOfMonth();
        $end = $season->end_date->copy()->startOfMonth();
        while ($cursor->lte($end)) {
            $months[] = [
                'value' => $cursor->format('Y-m'),
                'label' => $this->monthLabel((int) $cursor->year, (int) $cursor->month),
            ];
            $cursor->addMonth();
        }

        return $months;
    }

    private function monthLabel(int $year, int $month): string
    {
        static $names = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni',
            'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

        return ($names[$month] ?? (string) $month).' '.$year;
    }

    /**
     * Text-Zelle für CSV entschärfen (Formel-Injection): Beginnt sie mit = + - @,
     * Tab oder CR, würde Excel sie als Formel ausführen – ein vorangestelltes '
     * macht daraus reinen Text. Namen/E-Mails stammen aus Benutzereingaben.
     */
    public static function csvText(string $v): string
    {
        return $v !== '' && str_contains("=+-@\t\r", $v[0]) ? "'".$v : $v;
    }

    private function num(float $v): string
    {
        return number_format($v, 2, ',', '.');
    }

    /** Downloads und Senden an Linear: ab Stufe „bearbeiten" am Menüpunkt Auswertung. */
    private function authorizeExport(Request $request): void
    {
        abort_unless(Access::darfAuswertungExport($request->user()), 403, 'Downloads der Auswertung brauchen mindestens die Stufe „bearbeiten“ am Menüpunkt Auswertung.');
    }

    /** IDs, die ein normaler Nutzer sehen darf: er selbst + seine Kinder. */
    private function ownHouseholdIds(User $user): array
    {
        return $user->children->pluck('id')->push($user->id)->unique()->values()->all();
    }

    /** Darf der Betrachter die Auswertung dieser Person sehen? Admin, oder sie selbst / sein Kind. */
    private function canView(?User $viewer, User $target): bool
    {
        if (! $viewer) {
            return false;
        }

        return Access::darfAuswertung($viewer) || in_array($target->id, $this->ownHouseholdIds($viewer), true);
    }
}
