<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nachbuchungen: Was sich an einem schon an Linear übertragenen Monat noch ändert
 * (Nachzügler, Korrekturen), geht nicht als eigene Zeile, sondern steckt in der
 * Monatszeile des nächsten übertragenen Monats. Je Esser, Herkunftsmonat (fuer_*)
 * und Zielmonat (in_*) eine Zeile mit der Differenz – damit nichts doppelt verrechnet wird.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kantine_linear_nachbuchungen')) {
            return;
        }
        Schema::create('kantine_linear_nachbuchungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete(); // der Esser
            $table->unsignedSmallInteger('fuer_year');
            $table->unsignedTinyInteger('fuer_month');
            $table->unsignedSmallInteger('in_year');
            $table->unsignedTinyInteger('in_month');
            $table->decimal('betrag', 10, 2);
            $table->timestamps();

            $table->index(['user_id', 'in_year', 'in_month'], 'kantine_nachb_in_idx');
            $table->index(['user_id', 'fuer_year', 'fuer_month'], 'kantine_nachb_fuer_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kantine_linear_nachbuchungen');
    }
};
