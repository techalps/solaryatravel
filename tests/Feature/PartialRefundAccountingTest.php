<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Catamaran;
use App\Models\Payment;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Contabilità dei rimborsi PARZIALI (rimozione di partecipanti/extra,
 * conguaglio di un cambio data).
 *
 * Nasce dal caso reale SLY-2026-00329: 20 posti a 150 € incassati per 3.000 €,
 * poi rimosso 1 posto con rimborso di 150 €. Due difetti:
 *
 *  - `amount_paid` restava a 3.000 (l'incasso PRIMA del rimborso), quindi il
 *    report segnalava la prenotazione come "incassata senza pagamento
 *    registrato" e il cliente risultava in credito di 150 €;
 *  - `penalty_amount` finiva a 2.850 €, cioè l'intera prenotazione, perché la
 *    penale era calcolata come "incassato meno rimborsato" — logica giusta per
 *    un annullamento totale, sbagliata quando la prenotazione resta viva.
 */
class PartialRefundAccountingTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    /**
     * Prenotazione con N posti pagati in contanti (gateway manual), come quella
     * del caso reale.
     *
     * @return array{0: Booking, 1: \Illuminate\Support\Collection}
     */
    private function scenario(int $posti = 4, float $prezzoPosto = 150): array
    {
        $cat = Catamaran::create([
            'name' => 'Cat'.uniqid(), 'slug' => 'cat-'.uniqid(),
            'capacity' => 30, 'is_active' => true,
        ]);
        $tour = Tour::create([
            'name' => 'Giro', 'slug' => 'giro-'.uniqid(),
            'is_active' => true, 'booking_on_request' => false,
        ]);
        $tour->catamarans()->attach($cat->id);

        $dep = TourDeparture::create([
            'tour_id' => $tour->id,
            'departure_date' => now()->addDays(10)->toDateString(),
            'start_time' => '10:00:00', 'end_time' => '13:00:00',
            'status' => 'scheduled', 'price_modifier' => 1.0,
        ]);

        $totale = $posti * $prezzoPosto;

        $booking = Booking::create([
            'tour_id' => $tour->id,
            'tour_departure_id' => $dep->id,
            'booking_date' => $dep->departure_date,
            'customer_first_name' => 'Antonhy',
            'customer_last_name' => 'Loehr',
            'customer_email' => 'a'.uniqid().'@example.com',
            'seats' => $posti,
            'base_price' => $totale,
            'total_amount' => $totale,
            'amount_paid' => $totale,
            'status' => BookingStatus::CONFIRMED,
            'payment_type' => 'full',
        ]);

        for ($i = 1; $i <= $posti; $i++) {
            $booking->seatRecords()->create([
                'seat_number' => $i,
                'catamaran_id' => $cat->id,
                'guest_first_name' => 'Ospite',
                'guest_last_name' => (string) $i,
                'price_paid' => $prezzoPosto,
                'is_primary' => $i === 1,
            ]);
        }

        Payment::create([
            'uuid' => (string) Str::uuid(),
            'booking_id' => $booking->id,
            'amount' => $totale,
            'currency' => 'EUR',
            'gateway' => 'manual',
            'status' => PaymentStatus::SUCCEEDED,
            'paid_at' => now(),
        ]);

        return [$booking->fresh(), $booking->seatRecords()->orderBy('seat_number')->get()];
    }

    public function test_rimuovere_un_posto_abbassa_l_incasso_del_rimborsato(): void
    {
        [$booking, $posti] = $this->scenario(4, 150);   // 600 € incassati

        $this->actingAs($this->admin())
            ->post(route('admin.bookings.remove-items', $booking), [
                'seat_ids' => [$posti->last()->id],
                'refund_mode' => 'full',
            ])
            ->assertRedirect();

        $booking->refresh();

        $this->assertSame(450.0, (float) $booking->total_amount, 'Il totale scende di un posto.');
        $this->assertSame(450.0, (float) $booking->amount_paid,
            'amount_paid deve scendere di quanto rimborsato: era questo il bug.');
    }

    public function test_rimuovere_un_posto_non_registra_una_penale(): void
    {
        // La prenotazione resta viva: nulla è stato "trattenuto".
        [$booking, $posti] = $this->scenario(20, 150);   // 3.000 €, come il caso reale

        $this->actingAs($this->admin())
            ->post(route('admin.bookings.remove-items', $booking), [
                'seat_ids' => [$posti->last()->id],
                'refund_mode' => 'full',
            ])
            ->assertRedirect();

        $booking->refresh();

        $this->assertSame(2850.0, (float) $booking->total_amount);
        $this->assertSame(2850.0, (float) $booking->amount_paid);
        $this->assertNotEquals(2850.0, (float) ($booking->penalty_amount ?? 0),
            'La penale non può valere l\'intera prenotazione per un posto rimosso.');
    }

    public function test_senza_rimborso_l_incasso_resta_intero(): void
    {
        // Rimozione senza restituire nulla: il denaro è ancora in cassa, quindi
        // amount_paid non si tocca (il cliente risulta in credito, ed è giusto).
        [$booking, $posti] = $this->scenario(4, 150);

        $this->actingAs($this->admin())
            ->post(route('admin.bookings.remove-items', $booking), [
                'seat_ids' => [$posti->last()->id],
                'refund_mode' => 'none',
            ])
            ->assertRedirect();

        $booking->refresh();

        $this->assertSame(450.0, (float) $booking->total_amount);
        $this->assertSame(600.0, (float) $booking->amount_paid);
    }

    public function test_l_annullamento_totale_registra_ancora_la_penale(): void
    {
        // Il comportamento sugli annullamenti NON deve cambiare: lì la penale
        // è esattamente "incassato meno rimborsato".
        [$booking] = $this->scenario(4, 150);   // 600 € incassati

        $this->actingAs($this->admin())
            ->post(route('admin.bookings.cancel', $booking), [
                'reason' => 'Test',
                'refund_mode' => 'custom',
                'refund_amount' => 200,
            ])
            ->assertRedirect();

        $booking->refresh();

        $this->assertSame(400.0, (float) $booking->penalty_amount,
            '600 incassati - 200 rimborsati = 400 trattenuti.');
    }

    public function test_dopo_la_rimozione_il_report_non_segnala_l_anomalia(): void
    {
        // Verifica dall'altro capo: la query che genera l'avviso non deve più
        // pescare la prenotazione.
        [$booking, $posti] = $this->scenario(4, 150);

        $this->actingAs($this->admin())
            ->post(route('admin.bookings.remove-items', $booking), [
                'seat_ids' => [$posti->last()->id],
                'refund_mode' => 'full',
            ]);

        $anomalie = \App\Support\ReportCriteria::unregisteredCollections(
            now()->addDays(5)->toDateString(),
            now()->addDays(15)->toDateString(),
        );

        $this->assertSame(0, $anomalie['count'],
            'Con amount_paid allineato la prenotazione non è più un\'anomalia.');
    }
}
