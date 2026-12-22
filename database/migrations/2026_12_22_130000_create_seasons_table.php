<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stagioni per i report (richiesta cliente dic 2026): di default dal 1/11 al
 * 31/10 dell'anno dopo, con inizio e fine modificabili per ogni stagione.
 * Le stagioni mancanti si creano da sole quando servono (Season::forDate).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seasons', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->date('start_date')->unique();
            $table->date('end_date');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seasons');
    }
};
