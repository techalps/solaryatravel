<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Tipo di extra: 'standard' (quantità scelta dal cliente) oppure
 * 'cancellation_guarantee' (Garanzia cancellazione: si applica sempre a tutti
 * i passeggeri, non è rimborsabile e permette il rimborso del resto fino a
 * N ore prima della partenza).
 *
 * Crea la Garanzia cancellazione SPENTA: si attiva da Admin → Extra quando
 * testi e condizioni sono stati verificati.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addons', function (Blueprint $table) {
            $table->string('kind', 30)->default('standard')->after('price_type');
        });

        // Il form admin offre "Per unità" ma la colonna non lo ammetteva:
        // salvare un extra per unità andava in errore.
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE addons MODIFY price_type ENUM('per_booking','per_person','per_day','per_unit') NOT NULL DEFAULT 'per_booking'");
        }

        $exists = DB::table('addons')->where('kind', 'cancellation_guarantee')->exists();
        if (! $exists) {
            DB::table('addons')->insert([
                'uuid' => (string) Str::uuid(),
                'name' => 'Garanzia cancellazione',
                'slug' => 'garanzia-cancellazione',
                'description' => 'Annulla fino a 24 ore prima della partenza e ricevi il rimborso di quanto pagato, esclusa la garanzia.',
                'price' => 19.90,
                'price_type' => 'per_person',
                'kind' => 'cancellation_guarantee',
                'max_quantity' => null,
                'is_active' => false,
                'requires_advance_booking' => false,
                'advance_hours' => 0,
                'sort_order' => 0,
                'translations' => json_encode([
                    'en' => [
                        'name' => 'Cancellation guarantee',
                        'description' => 'Cancel up to 24 hours before departure and get back what you paid, excluding the guarantee.',
                    ],
                    'es' => [
                        'name' => 'Garantía de cancelación',
                        'description' => 'Cancela hasta 24 horas antes de la salida y recupera lo que has pagado, excepto la garantía.',
                    ],
                    'fr' => [
                        'name' => 'Garantie annulation',
                        'description' => 'Annulez jusqu\'à 24 heures avant le départ et récupérez ce que vous avez payé, hors garantie.',
                    ],
                    'de' => [
                        'name' => 'Stornogarantie',
                        'description' => 'Stornieren Sie bis 24 Stunden vor der Abfahrt und erhalten Sie den gezahlten Betrag zurück, ausgenommen die Garantie.',
                    ],
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('addons')->where('kind', 'cancellation_guarantee')->delete();

        Schema::table('addons', function (Blueprint $table) {
            $table->dropColumn('kind');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::table('addons')->where('price_type', 'per_unit')->update(['price_type' => 'per_booking']);
            DB::statement("ALTER TABLE addons MODIFY price_type ENUM('per_booking','per_person','per_day') NOT NULL DEFAULT 'per_booking'");
        }
    }
};
