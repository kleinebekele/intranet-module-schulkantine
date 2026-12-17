<?php

namespace Intranet\Modules\Schulkantine;

use App\Models\User;
use App\Modules\Support\ModuleManifest;
use App\Modules\Support\ModuleServiceProvider;
use App\Modules\Support\Zugriffsstufe;
use Illuminate\Console\Scheduling\Schedule;
use Intranet\Modules\Schulkantine\Models\Allergen;
use Intranet\Modules\Schulkantine\Models\Diet;
use Intranet\Modules\Schulkantine\Models\UserInfo;

/**
 * Anmelde-Klasse des Mensa-Moduls.
 *
 * Routen, Views und Migrationen lädt die Basisklasse automatisch anhand der
 * Ordnerstruktur – hier beschreiben wir nur das Manifest (Schlüssel, Name,
 * Icon und die Unterpunkte des linken Menüs) sowie die Mensa-Beziehungen,
 * die dem Core-Benutzer angehängt werden.
 */
class SchulkantineServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        parent::register();

        // Tasks unter src/Tasks (z. B. Linear/KantineAbrechnung) – ruhen, wenn das Modul aus ist.
        $this->app->singletonIf(\App\Ekkon\Support\TaskRegistry::class);
        $this->app->make(\App\Ekkon\Support\TaskRegistry::class)->addSource(
            $this->moduleBasePath().'/src/Tasks',
            __NAMESPACE__.'\\Tasks',
            'do1emu/module-schulkantine',
            'schulkantine',
        );
    }

    public function boot(): void
    {
        parent::boot();

        // „Als Person handeln": roter Balken unter der Kopfleiste, solange aktiv – nur auf Mensa-Seiten.
        // Nur auf Mensa-Seiten – außerhalb wirkt es nicht und wird auch nicht angezeigt.
        \App\Support\Kopfleiste::registrieren('kantine-als-person', function (User $user) {
            if (! request()->routeIs('module.schulkantine.*')) {
                return null;
            }
            $person = \Intranet\Modules\Schulkantine\Http\Middleware\AlsPerson::person();

            return $person ? view('schulkantine::als-person-banner', [
                'person' => $person,
                'selbst' => $person->is(\Intranet\Modules\Schulkantine\Support\Access::verwalter($user)),
            ]) : null;
        });
        \App\Support\Audit::benennen([
            'kantine.als_person_start' => 'Mensa: als Person handeln – Beginn',
            'kantine.als_person_ende' => 'Mensa: als Person handeln – Ende',
            'kantine.als_person_aenderung' => 'Mensa: Änderung als andere Person',
            'kantine.budget_ueberschreitung_bestaetigt' => 'Mensa: Budget-Überschreitung bestätigt',
            ...\Intranet\Modules\Schulkantine\Support\MensaAudit::BEZEICHNUNGEN,
        ]);

        // Jeder Esser IST ein Benutzer (eigener Account). Die Sonderkost hängt
        // direkt am Benutzer – wir hängen die Relations dem Core-User-Model
        // dynamisch an, ohne dieses Modell selbst zu verändern.
        // (Die Gruppen-Zuordnung wird NICHT gespeichert, sondern aus den Rollen
        //  abgeleitet – siehe CustomerGroup::forUser().)
        User::resolveRelationUsing('kantineAllergens', fn (User $user) => $user
            ->belongsToMany(Allergen::class, 'kantine_user_allergen', 'user_id', 'allergen_id'));

        User::resolveRelationUsing('kantineDiets', fn (User $user) => $user
            ->belongsToMany(Diet::class, 'kantine_user_diet', 'user_id', 'diet_id'));

        // Freie Zusatz-Info (z. B. „Klasse 5") – kommt ausschließlich aus dem
        // CSV-Import und hängt an der Mensa, nicht am Core-Benutzer.
        User::resolveRelationUsing('kantineInfo', fn (User $user) => $user
            ->hasOne(UserInfo::class, 'user_id'));

        if ($this->app->runningInConsole()) {
            $this->commands([
                \Intranet\Modules\Schulkantine\Console\Commands\SeedTestUsers::class,
                \Intranet\Modules\Schulkantine\Console\Commands\SeedOgsTestkinder::class,
                \Intranet\Modules\Schulkantine\Console\Commands\SeedDishes::class,
                \Intranet\Modules\Schulkantine\Console\Commands\ImportInfos::class,
                \Intranet\Modules\Schulkantine\Console\Commands\ImportChips::class,
            ]);

            // Stündlich nach neuen Teilnehmer-Info-CSVs schauen. Modul-lokal
            // angemeldet (Insel-Prinzip, kein Eingriff in den Core-Scheduler).
            // Voraussetzung am Server: ein Cron, der minütlich `artisan schedule:run`
            // ruft – bis dahin greift der Button „Jetzt importieren" in der
            // Teilnehmerliste.
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
                $schedule->command('kantine:import-infos')
                    ->hourly()
                    ->timezone('Europe/Berlin')
                    ->withoutOverlapping();
            });
        }
    }

    public function manifest(): ModuleManifest
    {
        return ModuleManifest::make('schulkantine', 'Mensa', icon: 'restaurant')
            ->rolle('kantine_koch', 'Mensa: Koch')
            ->rolle('kantine_kellner', 'Mensa: Ausgabe (Kellner)')
            ->rolle('kantine_ogs_betreuer', 'Mensa: OGS-Betreuer')
            ->rolle('kantine_ogs', 'Mensa: OGS')
            ->rolle('kantine_student', 'Mensa: Schüler')
            ->item('orders', 'Essen bestellen', 'module.schulkantine.orders.index', icon: 'cart')
            ->item('abrechnung', 'Meine Abrechnung', 'module.schulkantine.abrechnung.index', icon: 'tag')
            ->item('sonderkost', 'Meine Daten', 'module.schulkantine.sonderkost.index', icon: 'diet',
                visibleWhen: fn () => \Intranet\Modules\Schulkantine\Models\Season::datenSelbstForActive())
            ->item('ratings', 'Essen bewerten', 'module.schulkantine.ratings.index', icon: 'like',
                visibleWhen: fn () => \Intranet\Modules\Schulkantine\Models\Season::ratingsEnabledForActive())
            ->item('servings', 'Ausgabe', 'module.schulkantine.servings.index', icon: 'serving')
            ->item('servings-terminal', 'Ausgabe Terminal', 'module.schulkantine.servings.terminal', icon: 'grid')
            ->item('servings-ogs', 'Ausgabe OGS', 'module.schulkantine.ogs-ausgabe.index', icon: 'users')
            ->item('bestellterminal', 'Bestell-Terminal', 'module.schulkantine.bestellterminal.index', icon: 'cart', adminsOnly: true)
            ->item('reports', 'Auswertung', 'module.schulkantine.reports.index', icon: 'chart')
            ->item('seasons', 'Saisons & Kalender', 'module.schulkantine.seasons.index', icon: 'calendar')
            ->item('customer-groups', 'Kundengruppen', 'module.schulkantine.customer-groups.index', icon: 'users')
            ->item('categories', 'Kategorien', 'module.schulkantine.categories.index', icon: 'category')
            ->item('dishes', 'Gerichte', 'module.schulkantine.dishes.index', icon: 'dish')
            ->item('menus', 'Speiseplan', 'module.schulkantine.menus.index', icon: 'menu-card')
            ->item('eaters', 'Teilnehmer', 'module.schulkantine.eaters.index', icon: 'user')
            ->item('guide', 'Anleitung', 'module.schulkantine.guide.index', icon: 'book', adminsOnly: true)
            // Zugriffsstufen, wo die Regel aus Anfrageart/Routenname nicht passt
            // (MODULES.md im Core, „Zugriffsstufen").
            ->lesend('servings.lookup', 'servings.lookup-eater', 'servings.terminal.search', 'servings.ogs.search', 'ogs-ausgabe.search') // suchen nur
            // OGS nachtragen: OGS-Betreuer sehen die Ausgabe nur lesend – das Recht prüft der Controller.
            ->lesend('servings.ogs.add', 'servings.ogs.remove')
            ->stufe(Zugriffsstufe::Verwalten, 'seasons.import', 'eaters.chip.issue', 'chips.register', 'seasons.menueserve.buchungen.uebernehmen', 'seasons.menueserve.ogs.angleichen', 'seasons.menueserve.ogs.abos', 'eaters.als', 'ogs-ausgabe.abo', 'ogs-ausgabe.abo-info') // legen an / Abo ändern (samt Verlauf)
            ->stufe(Zugriffsstufe::Bearbeiten, 'dishes.photo.delete') // Teil von „Gericht bearbeiten"
            // Bereiche, die auf der Seite eines anderen Menüpunkts gepflegt werden –
            // sonst gälte die höchste Stufe im ganzen Modul (bei Eltern „verwalten").
            ->gehoertZu('seasons', 'menu-templates')  // Menü-Vorlagen: Saison-Seite
            ->gehoertZu('sonderkost', 'chips')        // eigene Chips: „Meine Daten"
            ->gehoertZu('eaters', 'als')              // „Als Person handeln" beenden: Teilnehmer-Seite
            ->lesend('als.ende');                     // Beenden ändert keine Daten – wer die Teilnehmer sieht, darf aussteigen
    }
}
