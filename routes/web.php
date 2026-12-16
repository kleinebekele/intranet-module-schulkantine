<?php

use Illuminate\Support\Facades\Route;
use Intranet\Modules\Schulkantine\Http\Controllers\BestellTerminalController;
use Intranet\Modules\Schulkantine\Http\Controllers\CategoryController;
use Intranet\Modules\Schulkantine\Http\Controllers\ChipController;
use Intranet\Modules\Schulkantine\Http\Controllers\CustomerGroupController;
use Intranet\Modules\Schulkantine\Http\Controllers\DashboardController;
use Intranet\Modules\Schulkantine\Http\Controllers\DishController;
use Intranet\Modules\Schulkantine\Http\Controllers\EaterController;
use Intranet\Modules\Schulkantine\Http\Controllers\GuideController;
use Intranet\Modules\Schulkantine\Http\Controllers\MenueServeImportController;
use Intranet\Modules\Schulkantine\Http\Controllers\MenuController;
use Intranet\Modules\Schulkantine\Http\Controllers\MenuTemplateController;
use Intranet\Modules\Schulkantine\Http\Controllers\MyBillingController;
use Intranet\Modules\Schulkantine\Http\Controllers\OrderController;
use Intranet\Modules\Schulkantine\Http\Controllers\RatingController;
use Intranet\Modules\Schulkantine\Http\Controllers\ReportController;
use Intranet\Modules\Schulkantine\Http\Controllers\SeasonController;
use Intranet\Modules\Schulkantine\Http\Controllers\ServingController;
use Intranet\Modules\Schulkantine\Http\Controllers\SonderkostController;
use Intranet\Modules\Schulkantine\Http\Controllers\SpeiseplanController;
use Intranet\Modules\Schulkantine\Http\Middleware\HomepageSchluessel;
use Intranet\Modules\Schulkantine\Http\Controllers\AlsPersonController;
use Intranet\Modules\Schulkantine\Http\Middleware\AlsPerson;
use Intranet\Modules\Schulkantine\Http\Middleware\NurSchulnetz;

/*
 | Routen des Mensa-Moduls.
 |
 | Konvention (wie bei allen Modulen):
 |  - URL-Präfix:  modules/schulkantine
 |  - Namen:       module.schulkantine.*
 |  - Middleware:  'web' + 'auth'   (Session, CSRF, nur eingeloggt)
 |
 | Die Landing-Page des Moduls ist die Route "module.schulkantine.index".
*/
Route::middleware(['web', 'auth', AlsPerson::class])
    ->prefix('modules/schulkantine')
    ->name('module.schulkantine.')
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('index');

        // Admin-Anleitung: online lesen + als PDF laden (Zugriff nur Admin, im Controller geprüft).
        Route::get('anleitung', [GuideController::class, 'index'])->name('guide.index');
        Route::get('anleitung/pdf', [GuideController::class, 'pdf'])->name('guide.pdf');

        // Saison-Verwaltung (Schuljahr + Öffnungskalender). Zugriff nur für Admins (im Controller geprüft).
        Route::get('saisons', [SeasonController::class, 'index'])->name('seasons.index');
        Route::get('saisons/neu', [SeasonController::class, 'create'])->name('seasons.create');
        Route::post('saisons', [SeasonController::class, 'store'])->name('seasons.store');
        Route::get('saisons/{season}', [SeasonController::class, 'show'])->name('seasons.show');
        // Import aus Menü&Serve – als Tab der (einen) Umstiegs-Saison (liest dort nur).
        Route::get('saisons/{season}/menueserve', [MenueServeImportController::class, 'index'])->name('seasons.menueserve');
        Route::post('saisons/{season}/menueserve', [MenueServeImportController::class, 'save'])->name('seasons.menueserve.save');
        Route::post('saisons/{season}/menueserve/symbole', [MenueServeImportController::class, 'symbole'])->name('seasons.menueserve.symbole');
        Route::get('saisons/{season}/menueserve/buchungen', [MenueServeImportController::class, 'buchungen'])->name('seasons.menueserve.buchungen');
        Route::post('saisons/{season}/menueserve/buchungen', [MenueServeImportController::class, 'buchungenUebernehmen'])->name('seasons.menueserve.buchungen.uebernehmen');
        Route::get('saisons/{season}/menueserve/ogs', [MenueServeImportController::class, 'ogs'])->name('seasons.menueserve.ogs');
        Route::post('saisons/{season}/menueserve/ogs/angleichen', [MenueServeImportController::class, 'ogsAngleichen'])->name('seasons.menueserve.ogs.angleichen');
        Route::post('saisons/{season}/menueserve/ogs/abos', [MenueServeImportController::class, 'ogsMusterSetzen'])->name('seasons.menueserve.ogs.abos');
        Route::get('saisons/{season}/bearbeiten', [SeasonController::class, 'edit'])->name('seasons.edit');
        Route::put('saisons/{season}', [SeasonController::class, 'update'])->name('seasons.update');
        Route::delete('saisons/{season}', [SeasonController::class, 'destroy'])->name('seasons.destroy');

        // Schließtage einer Saison
        Route::post('saisons/{season}/schliesstage', [SeasonController::class, 'storeClosedDay'])->name('seasons.closed-days.store');
        Route::delete('saisons/{season}/schliesstage/{closedDay}', [SeasonController::class, 'destroyClosedDay'])->name('seasons.closed-days.destroy');

        // Ferien & Feiertage per API ziehen
        Route::post('saisons/{season}/ferien-import', [SeasonController::class, 'importHolidays'])->name('seasons.import');

        // Menü-Vorlagen einer Saison (Ersatz für Sparmenüs) – Tab „Menüs".
        Route::post('saisons/{season}/menues', [MenuTemplateController::class, 'store'])->name('menu-templates.store');
        // Push: Menüs auf alle offenen Wochen ausrollen.
        Route::post('saisons/{season}/menues/push', [MenuTemplateController::class, 'push'])->name('menu-templates.push');
        Route::get('menues/{menuTemplate}/bearbeiten', [MenuTemplateController::class, 'edit'])->name('menu-templates.edit');
        Route::put('menues/{menuTemplate}', [MenuTemplateController::class, 'update'])->name('menu-templates.update');
        Route::delete('menues/{menuTemplate}', [MenuTemplateController::class, 'destroy'])->name('menu-templates.destroy');

        // Kundengruppen (3 feste Gruppen – nur Betriebsparameter editierbar)
        Route::get('kundengruppen', [CustomerGroupController::class, 'index'])->name('customer-groups.index');
        Route::get('kundengruppen/{customerGroup}/bearbeiten', [CustomerGroupController::class, 'edit'])->name('customer-groups.edit');
        Route::put('kundengruppen/{customerGroup}', [CustomerGroupController::class, 'update'])->name('customer-groups.update');

        // Kategorien
        Route::get('kategorien', [CategoryController::class, 'index'])->name('categories.index');
        Route::get('kategorien/neu', [CategoryController::class, 'create'])->name('categories.create');
        Route::post('kategorien', [CategoryController::class, 'store'])->name('categories.store');
        Route::post('kategorien/reihenfolge', [CategoryController::class, 'reorder'])->name('categories.reorder');
        Route::get('kategorien/{category}/bearbeiten', [CategoryController::class, 'edit'])->name('categories.edit');
        Route::put('kategorien/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('kategorien/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

        // Gerichte
        Route::get('gerichte', [DishController::class, 'index'])->name('dishes.index');
        Route::get('gerichte/neu', [DishController::class, 'create'])->name('dishes.create');
        Route::post('gerichte', [DishController::class, 'store'])->name('dishes.store');
        Route::get('gerichte/{dish}/bearbeiten', [DishController::class, 'edit'])->name('dishes.edit');
        Route::put('gerichte/{dish}', [DishController::class, 'update'])->name('dishes.update');
        Route::delete('gerichte/{dish}', [DishController::class, 'destroy'])->name('dishes.destroy');
        // Foto sofort bei Auswahl speichern (Ajax, JSON-Antwort).
        Route::post('gerichte/{dish}/foto', [DishController::class, 'uploadPhoto'])->name('dishes.photo.upload');
        Route::delete('gerichte/{dish}/foto', [DishController::class, 'deletePhoto'])->name('dishes.photo.delete');

        // Speiseplan (Menü je Öffnungstag & Bestellmodus)
        Route::get('speiseplan', [MenuController::class, 'index'])->name('menus.index');
        Route::post('speiseplan', [MenuController::class, 'store'])->name('menus.store');
        Route::post('speiseplan/freigabe', [MenuController::class, 'releaseWeek'])->name('menus.release');
        // Menüs dieser Woche neu ausrollen (auch bei freigegebener Woche).
        Route::post('speiseplan/menues-pushen', [MenuController::class, 'pushWeek'])->name('menus.push-week');
        // Admin: einzelne Bestellung aus dem Speiseplan löschen.
        Route::delete('speiseplan/bestellung/{order}', [MenuController::class, 'destroyOrder'])->name('menus.order-destroy');
        // Ausgerolltes Menü eines Tages mit Gerichten füllen.
        Route::post('speiseplan/menue-tag/{menuDay}/fuellen', [MenuController::class, 'fillMenuDay'])->name('menus.fill-day');
        Route::delete('speiseplan/{menu}', [MenuController::class, 'destroy'])->name('menus.destroy');

        // Vorbestellung (für jeden eingeloggten Nutzer – sich selbst & seine Kinder)
        Route::get('bestellen', [OrderController::class, 'index'])->name('orders.index');
        Route::post('bestellen', [OrderController::class, 'store'])->name('orders.store');
        Route::post('bestellen/abo', [OrderController::class, 'subscription'])->name('orders.subscription');

        // Bestell-Terminal einrichten (freigegebene Netze, Link zum Terminal).
        // Das Terminal selbst steht unten, außerhalb der Anmeldung.
        Route::get('bestell-terminal', [BestellTerminalController::class, 'einstellungen'])->name('bestellterminal.index');
        Route::put('bestell-terminal', [BestellTerminalController::class, 'einstellungenSpeichern'])->name('bestellterminal.update');

        // Meine Abrechnung (Selbstbedienung: ich + meine Kinder) – jeder Nutzer.
        // Eigenes Präfix (abrechnung.*), damit die Sichtbarkeit unabhängig von der
        // Admin-„Auswertung" (reports.*) ist.
        Route::get('abrechnung', [MyBillingController::class, 'index'])->name('abrechnung.index');
        Route::get('abrechnung/pdf', [MyBillingController::class, 'pdf'])->name('abrechnung.pdf');
        Route::get('abrechnung/{user}', [MyBillingController::class, 'show'])->name('abrechnung.show');

        // Ausgabe & Betrieb (Phase 4) – Küchen-/Ausgabepersonal (Zugriff im Controller geprüft).
        Route::get('ausgabe', [ServingController::class, 'index'])->name('servings.index');
        // Tagesprotokoll: wer hat wann was gebucht/ausgegeben, mit Zurücknehmen.
        Route::get('ausgabe/protokoll', [ServingController::class, 'protokoll'])->name('servings.protokoll');
        // Touch-optimiertes Vollbild-Terminal (eigenes Layout ohne Chrome).
        Route::get('ausgabe-terminal', [ServingController::class, 'terminal'])->name('servings.terminal');
        Route::post('ausgabe-terminal/buchen', [ServingController::class, 'terminalCommit'])->name('servings.terminal.commit');
        Route::post('ausgabe-terminal/suchen', [ServingController::class, 'terminalSearch'])->name('servings.terminal.search');
        Route::post('ausgabe-terminal/ogs-abhaken', [ServingController::class, 'terminalOgsToggle'])->name('servings.terminal.ogs-toggle');
        Route::get('ausgabe-terminal/uebersicht', [ServingController::class, 'terminalOverview'])->name('servings.terminal.overview');
        Route::get('ausgabe-terminal/scans', [ServingController::class, 'terminalScans'])->name('servings.terminal.scans');

        // Ausgabe OGS: normale Unterseite (mit Menü) für die OGS-Ausgabe ohne Terminal –
        // gleiche Liste wie die OGS-Ansicht des Terminals, bedient mit Maus und Tastatur.
        Route::get('ausgabe-ogs', [ServingController::class, 'ogsAusgabe'])->name('ogs-ausgabe.index');
        Route::post('ausgabe-ogs/abhaken', [ServingController::class, 'terminalOgsToggle'])->name('ogs-ausgabe.toggle');
        Route::post('ausgabe-ogs/suchen', [ServingController::class, 'terminalSearch'])->name('ogs-ausgabe.search');
        Route::post('ausgabe-ogs/abo', [ServingController::class, 'ogsAbo'])->name('ogs-ausgabe.abo');
        Route::get('ausgabe-ogs/abo-verlauf', [ServingController::class, 'ogsAboInfo'])->name('ogs-ausgabe.abo-info');
        Route::get('ausgabe/mengen', [ServingController::class, 'quantities'])->name('servings.quantities');
        Route::get('ausgabe/mengen/pdf', [ServingController::class, 'mengenPdf'])->name('servings.mengen.pdf');
        Route::get('ausgabe/besteller/pdf', [ServingController::class, 'bestellerPdf'])->name('servings.besteller.pdf');
        Route::get('ausgabe/no-shows', [ServingController::class, 'noShows'])->name('servings.noshows');
        Route::post('ausgabe/abhaken', [ServingController::class, 'toggle'])->name('servings.toggle');
        Route::post('ausgabe/lookup', [ServingController::class, 'lookup'])->name('servings.lookup');
        Route::post('ausgabe/lookup-esser', [ServingController::class, 'lookupEater'])->name('servings.lookup-eater');
        Route::post('ausgabe/ausgeben', [ServingController::class, 'serveConfirm'])->name('servings.confirm');
        Route::post('ausgabe/spontan', [ServingController::class, 'spontaneous'])->name('servings.spontaneous');
        Route::delete('ausgabe/{serving}', [ServingController::class, 'destroy'])->name('servings.destroy');

        // OGS-Sammelliste als PDF – OGS-Betreuer/Betrieb (Zugriff im Controller geprüft).
        // Die Bildschirm-Liste steckt im Details-Tab der Ausgabe-Übersicht.
        Route::get('ogs-sammelliste/pdf', [ServingController::class, 'ogsPdf'])->name('servings.ogs.pdf');
        // OGS-Kinder nachtragen, die ohne Anmeldung zum Essen kamen (OGS-Betreuer).
        Route::post('ogs-sammelliste/suchen', [ServingController::class, 'ogsSuchen'])->name('servings.ogs.search');
        Route::post('ogs-sammelliste/nachtragen', [ServingController::class, 'ogsNachtragen'])->name('servings.ogs.add');
        Route::post('ogs-sammelliste/entfernen', [ServingController::class, 'ogsNachtragEntfernen'])->name('servings.ogs.remove');

        // Auswertung & Abrechnung (Phase 5) – nur Admin (im Controller geprüft).
        Route::get('auswertung', [ReportController::class, 'index'])->name('reports.index');
        Route::get('auswertung/csv', [ReportController::class, 'csv'])->name('reports.csv');
        Route::get('auswertung/xlsx', [ReportController::class, 'xlsx'])->name('reports.xlsx');
        Route::get('auswertung/buchhaltung', [ReportController::class, 'buchhaltung'])->name('reports.buchhaltung');
        // Linear steht direkt in der Auswertung; die alte Unterseite leitet dorthin.
        Route::get('auswertung/linear', fn (\Illuminate\Http\Request $r) => redirect()->route('module.schulkantine.reports.index', $r->only('monat')))->name('reports.linear');
        Route::post('auswertung/linear/senden', [ReportController::class, 'linearSenden'])->name('reports.linear.send');
        Route::get('auswertung/person/{user}', [ReportController::class, 'show'])->name('reports.show');
        Route::get('auswertung/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
        // Kein manuelles „bezahlt": der Bezahlt-Status kommt ausschließlich aus dem
        // externen Zahlungs-Import (folgt). Darum keine markPaid/unmarkPaid-Routen mehr.

        // Bewertung / Feedback (Phase 6).
        // „Essen bewerten": jeder Nutzer bewertet sich + seine Kinder (Daumen, jederzeit änderbar).
        Route::get('bewertung', [RatingController::class, 'index'])->name('ratings.index');
        Route::post('bewertung/{serving}', [RatingController::class, 'rate'])->name('ratings.rate');
        Route::delete('bewertung/{serving}', [RatingController::class, 'destroy'])->name('ratings.destroy');
        // „Bewertungen" (aggregiert, anonym) – nur Küchen-/Ausgabepersonal (im Controller geprüft).
        Route::get('bewertungen', [RatingController::class, 'report'])->name('ratings.report');

        // „Meine Daten" (Selbstbedienung: ich + meine Kinder) – jeder Nutzer.
        Route::get('meine-sonderkost', [SonderkostController::class, 'index'])->name('sonderkost.index');
        Route::put('meine-sonderkost/{user}', [SonderkostController::class, 'update'])->name('sonderkost.update');
        // Budget (Spontankäufe) + Kategorie-Freigaben eines Kindes – nur Eltern.
        Route::post('meine-sonderkost/{user}/limits', [SonderkostController::class, 'saveLimits'])->name('sonderkost.limits');
        Route::post('meine-sonderkost/{user}/budget', [SonderkostController::class, 'saveWeekBudget'])->name('sonderkost.budget');
        Route::post('meine-sonderkost/{user}/budget/ueberschreitung/{ueberschreitung}', [SonderkostController::class, 'ueberschreitungBestaetigen'])->name('sonderkost.ueberschreitung');

        // Eigene NFC-Chips (Selbstbedienung: ich + meine Kinder) – jeder Nutzer.
        // Die Anzeige ist in „Meine Daten" (sonderkost) integriert; hier nur die Aktionen.
        // Registrieren erlaubt beliebig viele EIGENE Chips; Schul-Chips sind readonly.
        Route::post('meine-chips/{user}', [ChipController::class, 'register'])->name('chips.register');
        Route::delete('meine-chips/chip/{chip}', [ChipController::class, 'remove'])->name('chips.remove');

        // Teilnehmer (= Benutzer). Angelegt werden Benutzer über den Benutzer-Import;
        // hier pflegt man nur die Mensa-Zusatzdaten (Gruppe je Saison, Sonderkost).
        Route::get('teilnehmer', [EaterController::class, 'index'])->name('eaters.index');
        // „Als Person handeln" (Mensa-Verwaltung) – beginnen und beenden.
        Route::post('teilnehmer/{user}/als', [AlsPersonController::class, 'start'])->name('eaters.als');
        Route::post('als-person/ende', [AlsPersonController::class, 'ende'])->name('als.ende');
        Route::get('teilnehmer/{user}/bearbeiten', [EaterController::class, 'edit'])->name('eaters.edit');
        Route::put('teilnehmer/{user}', [EaterController::class, 'update'])->name('eaters.update');

        // Teilnehmer-Infos (z. B. „Klasse 5") aus storage/app/kantinen-import einlesen.
        // Läuft auch stündlich per Scheduler – der Button ist für „jetzt sofort".
        Route::post('teilnehmer/info-import', [EaterController::class, 'importInfos'])->name('eaters.info-import');

        // Schul-Chips (nur Verwaltung): ausgeben, zurücknehmen, entfernen.
        Route::post('teilnehmer/{user}/chip', [EaterController::class, 'issueChip'])->name('eaters.chip.issue');
        Route::post('teilnehmer/chip/{chip}/zurueck', [EaterController::class, 'returnChip'])->name('eaters.chip.return');
        Route::delete('teilnehmer/chip/{chip}', [EaterController::class, 'removeChip'])->name('eaters.chip.remove');
    });

/*
 | Bestell-Terminal (Kiosk auf den Schul-Terminals): OHNE Intranet-Anmeldung,
 | dafür nur aus den freigegebenen Netzen der Schule (NurSchulnetz). Bestellen
 | erst nach Chip-Anmeldung. Bewusst nicht unter module.* benannt – die
 | Rollen-Prüfung der Modulverwaltung gilt hier nicht, es gibt kein Konto.
*/
Route::middleware(['web', NurSchulnetz::class])
    ->prefix('kantine-terminal')
    ->name('kantine.bestellterminal.')
    ->group(function () {
        Route::get('/', [BestellTerminalController::class, 'index'])->name('index');
        Route::post('anmelden', [BestellTerminalController::class, 'anmelden'])->middleware('throttle:30,1')->name('anmelden');
        Route::post('abmelden', [BestellTerminalController::class, 'abmelden'])->name('abmelden');
        Route::post('bestellen', [BestellTerminalController::class, 'bestellen'])->name('bestellen');
        Route::post('abo', [BestellTerminalController::class, 'abo'])->name('abo');
    });

/*
 | Speiseplan für die Schul-Homepage (Liste, PDF je KW). Ohne Session; nur mit dem
 | Schlüssel aus Verwaltung → Homepage. Alle Aufrufe kommen vom Joomla-Server, daher
 | die weite Drossel.
*/
Route::middleware(['throttle:600,1', HomepageSchluessel::class])
    ->prefix('mensa-speiseplan')
    ->name('kantine.speiseplan.')
    ->group(function () {
        Route::get('liste', [SpeiseplanController::class, 'liste'])->name('liste');
        Route::get('{jahr}/{kw}', [SpeiseplanController::class, 'pdf'])->whereNumber('jahr')->whereNumber('kw')->name('pdf');
    });
