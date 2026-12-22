<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Minimo partecipanti per partenza (richiesta cliente dic 2026):
 *  - tours.min_participants_required: interruttore per tour (spento = nessun
 *    avviso "partenza non garantita");
 *  - tours.departure_min_participants: minimo proprio del tour (NULL = globale).
 *    Diverso da tours.min_capacity, che è il minimo per singola prenotazione;
 *  - tour_departures.confirmed_at/by: conferma manuale dell'admin, anche sotto
 *    il minimo. Una partenza è "confermata" se confermata a mano oppure se i
 *    partecipanti paganti raggiungono il minimo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tours', function (Blueprint $table) {
            $table->boolean('min_participants_required')->default(true)->after('booking_cutoff_days');
            $table->unsignedSmallInteger('departure_min_participants')->nullable()->after('min_participants_required');
        });

        Schema::table('tour_departures', function (Blueprint $table) {
            $table->timestamp('confirmed_at')->nullable()->after('status');
            $table->foreignId('confirmed_by')->nullable()->after('confirmed_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tour_departures', function (Blueprint $table) {
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropColumn('confirmed_at');
        });

        Schema::table('tours', function (Blueprint $table) {
            $table->dropColumn(['min_participants_required', 'departure_min_participants']);
        });
    }
};
