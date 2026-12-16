<?php

namespace Intranet\Modules\Schulkantine\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Intranet\Modules\Schulkantine\Models\Dish;
use Intranet\Modules\Schulkantine\Models\Season;
use Intranet\Modules\Schulkantine\Support\SpeiseplanWoche;

/**
 * Öffentlicher Speiseplan für die Schul-Homepage: Liste (JSON), PDF je KW und das
 * Einbinde-Script. Ohne Anmeldung – enthält nur freigegebene Wochen und Gerichte.
 */
class SpeiseplanController
{
    public function liste(Request $request)
    {
        $season = Season::where('is_active', true)->first();
        $anzahl = max(1, min(60, (int) $request->query('anzahl', 10)));
        $wochen = [];

        if ($season) {
            $plan = new SpeiseplanWoche($season);
            foreach ($plan->wochen($anzahl) as $montag) {
                $wochen[] = [
                    'kw' => $montag->isoWeek(),
                    'jahr' => $montag->isoWeekYear(),
                    'titel' => SpeiseplanWoche::dateiname($montag),
                    'zeitraum' => $montag->format('d.m.').' – '.$montag->copy()->addDays(4)->format('d.m.Y'),
                    'aktuell' => $montag->isSameDay(Carbon::now()->startOfWeek(Carbon::MONDAY)),
                    'tage' => array_map(fn (array $t) => [
                        'tag' => $t['datum']->locale('de')->isoFormat('dddd, DD.MM.'),
                        'hinweis' => $t['hinweis'],
                        'angebote' => array_map(fn (array $a) => [
                            'titel' => $a['titel'],
                            'gerichte' => array_map(fn (Dish $d) => $d->name, $a['gerichte']),
                        ], $t['angebote']),
                    ], $plan->tage($montag)),
                ];
            }
        }

        return response()->json(['wochen' => $wochen])
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Cache-Control', 'public, max-age=300');
    }

    public function pdf(Request $request, int $jahr, int $kw)
    {
        $season = Season::where('is_active', true)->firstOrFail();
        $montag = Carbon::now()->setISODate($jahr, $kw)->startOfDay();
        // KW 53 gibt es nicht in jedem Jahr – sonst landete man in der Folgewoche.
        abort_unless($montag->isoWeek() === $kw && $montag->isoWeekYear() === $jahr, 404);

        $plan = new SpeiseplanWoche($season);
        $tage = $plan->tage($montag);
        abort_unless($plan->oeffentlich($montag) && collect($tage)->contains(fn ($t) => $t['angebote'] !== []), 404);

        $gerichte = collect($tage)->flatMap(fn ($t) => $t['angebote'])->flatMap(fn ($a) => $a['gerichte']);
        $legende = fn (string $feld) => $gerichte->flatMap(fn (Dish $d) => $d->{$feld})
            ->unique('id')->sortBy('code', SORT_NATURAL)->map(fn ($x) => $x->code.' = '.$x->name)->implode(', ');

        $pdf = Pdf::loadView('schulkantine::speiseplan.pdf', [
            'montag' => $montag,
            'tage' => $tage,
            'allergene' => $legende('allergens'),
            'zusatzstoffe' => $legende('additives'),
        ])->setPaper('a4', 'portrait');
        $name = SpeiseplanWoche::dateiname($montag);

        return $request->boolean('download') ? $pdf->download($name) : $pdf->stream($name);
    }

    public function script()
    {
        return response(file_get_contents(__DIR__.'/../../../resources/js/speiseplan-homepage.js'), 200, [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
