<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Il contatore dei codici sconto era doppio: le prenotazioni incrementavano
 * times_used, mentre il limite (e l'admin) leggevano usage_count, rimasto a 0.
 * Da ora si usa solo usage_count: lo ricalcoliamo dalle prenotazioni attive.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('discount_codes')->update([
            'usage_count' => DB::raw("(SELECT COUNT(*) FROM bookings WHERE bookings.discount_code_id = discount_codes.id AND bookings.status NOT IN ('cancelled','refunded') AND bookings.deleted_at IS NULL)"),
        ]);
    }

    public function down(): void
    {
        // Nessun ripristino: il conteggio ricalcolato è quello corretto.
    }
};
