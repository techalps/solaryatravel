<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Giorni di anticipo della chiusura prenotazioni per tour: si prenota fino
 * all'orario limite di N giorni prima della partenza (0 = il giorno stesso).
 *
 * NULL = il tour usa il valore GLOBALE (impostazioni → booking_cutoff_days,
 * default 1, cioè il comportamento precedente "entro il giorno prima").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tours', function (Blueprint $table) {
            $table->unsignedSmallInteger('booking_cutoff_days')->nullable()->after('booking_cutoff_time');
        });
    }

    public function down(): void
    {
        Schema::table('tours', function (Blueprint $table) {
            $table->dropColumn('booking_cutoff_days');
        });
    }
};
