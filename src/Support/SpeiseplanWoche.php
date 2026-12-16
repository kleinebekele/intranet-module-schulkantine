<?php

namespace Intranet\Modules\Schulkantine\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Intranet\Modules\Schulkantine\Models\Dish;
use Intranet\Modules\Schulkantine\Models\Menu;
use Intranet\Modules\Schulkantine\Models\MenuDay;
use Intranet\Modules\Schulkantine\Models\Season;
use Intranet\Modules\Schulkantine\Models\WeekRelease;

/**
 * Öffentlicher Speiseplan je Kalenderwoche (Homepage): nur Gerichte, keine Personen,
 * Bestellungen oder Preise. Gezeigt werden Wochen mit eingetragenen Gerichten, die
 * freigegeben sind – vergangene bleiben sichtbar, solange sie nicht zurückgehalten wurden.
 */
class SpeiseplanWoche
{
    private ReleaseService $freigabe;

    public function __construct(private Season $season)
    {
        $this->freigabe = new ReleaseService;
    }

    /**
     * Montage der öffentlichen Wochen, neueste zuerst.
     *
     * @return Collection<int, Carbon>
     */
    public function wochen(int $anzahl): Collection
    {
        $menueTage = MenuDay::where('season_id', $this->season->id)
            ->whereHas('slots', fn ($s) => $s->whereNotNull('dish_id'))->distinct()->pluck('date');
        $einzelTage = Menu::where('season_id', $this->season->id)->whereHas('dish')->distinct()->pluck('date');

        return $menueTage->concat($einzelTage)
            ->map(fn ($d) => Carbon::parse($d)->startOfWeek(Carbon::MONDAY)->toDateString())
            ->unique()->sortDesc()->values()
            ->map(fn (string $d) => Carbon::parse($d))
            ->filter(fn (Carbon $montag) => $this->oeffentlich($montag))
            ->take($anzahl)->values();
    }

    public function oeffentlich(Carbon $montag): bool
    {
        if ($montag->lt(Carbon::now()->startOfWeek(Carbon::MONDAY))) {
            return $this->freigabe->override($this->season, $montag) !== WeekRelease::STATE_HELD;
        }

        return $this->freigabe->isWeekReleased($this->season, $montag);
    }

    /**
     * Tage der Woche mit ihren Gerichten. Menüs ohne eingetragenes Gericht fehlen.
     *
     * @return list<array{datum: Carbon, hinweis: ?string, angebote: list<array{titel: string, gerichte: list<Dish>}>}>
     */
    public function tage(Carbon $montag): array
    {
        $von = $montag->toDateString();
        $bis = $montag->copy()->addDays(6)->toDateString();
        $beziehungen = ['allergens', 'additives'];

        $menues = MenuDay::where('season_id', $this->season->id)
            ->whereDate('date', '>=', $von)->whereDate('date', '<=', $bis)
            ->with(array_map(fn ($b) => 'slots.dish.'.$b, $beziehungen))
            ->orderBy('id')->get()->groupBy(fn (MenuDay $m) => $m->date->toDateString());
        $einzeln = Menu::where('season_id', $this->season->id)
            ->whereDate('date', '>=', $von)->whereDate('date', '<=', $bis)
            ->with(array_merge(['dish.category'], array_map(fn ($b) => 'dish.'.$b, $beziehungen)))
            ->orderBy('sort_order')->orderBy('id')->get()->groupBy(fn (Menu $m) => $m->date->toDateString());
        $geschlossen = $this->season->closedDays()
            ->whereDate('date', '>=', $von)->whereDate('date', '<=', $bis)
            ->get()->keyBy(fn ($c) => $c->date->toDateString());

        $tage = [];
        for ($i = 0; $i < 7; $i++) {
            $tag = $montag->copy()->addDays($i);
            $schluessel = $tag->toDateString();
            if (! in_array($tag->dayOfWeekIso, $this->season->opening_weekdays ?: [1, 2, 3, 4, 5])) {
                continue;
            }

            $angebote = [];
            $offen = $this->season->isOpenOn($tag);
            if ($offen) {
                foreach ($menues->get($schluessel, collect()) as $menue) {
                    $gerichte = $menue->slots->map(fn ($s) => $s->dish)->filter()->values()->all();
                    if ($gerichte !== []) {
                        $angebote[] = ['titel' => (string) $menue->name, 'gerichte' => $gerichte];
                    }
                }
                foreach ($einzeln->get($schluessel, collect())->filter(fn (Menu $m) => $m->dish)
                    ->groupBy(fn (Menu $m) => $m->dish->category?->name ?? 'Weitere Gerichte') as $kategorie => $zeilen) {
                    $angebote[] = ['titel' => (string) $kategorie,
                        'gerichte' => $zeilen->map(fn (Menu $m) => $m->dish)->unique('id')->values()->all()];
                }
            }

            $tage[] = [
                'datum' => $tag,
                'hinweis' => $offen ? null : ($geschlossen->get($schluessel)?->reason ?: 'geschlossen'),
                'angebote' => $angebote,
            ];
        }

        return $tage;
    }

    public static function dateiname(Carbon $montag): string
    {
        return sprintf('Speiseplan_KW%02d_%d.pdf', $montag->isoWeek(), $montag->isoWeekYear());
    }
}
