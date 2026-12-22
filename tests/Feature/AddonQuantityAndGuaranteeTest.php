<?php

namespace Tests\Feature;

use App\Livewire\Public\BookingForm;
use App\Models\Addon;
use App\Models\Booking;
use App\Models\Catamaran;
use App\Models\DiscountCode;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\TourPeriod;
use App\Services\PaymentService;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Extra a quantità libera e Garanzia cancellazione (richieste cliente dic 2026):
 *  - il cliente sceglie quante unità di ogni extra (anche meno dei passeggeri);
 *  - la garanzia, se scelta, vale per tutti i passeggeri, non è rimborsabile e
 *    dà il rimborso del resto fino a N ore prima della partenza.
 */
class AddonQuantityAndGuaranteeTest extends TestCase
{
    use DatabaseTransactions;

    private Addon $lunch;      // a persona
    private Addon $photo;      // a prenotazione
    private Addon $wine;       // per unità, max 3
    private Addon $guarantee;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::put('app_settings', [
            'cancellation_guarantee_hours' => 24,
            'cancel_penalty_days_1' => 14, 'cancel_penalty_refund_1' => 70,
            'cancel_penalty_days_2' => 7, 'cancel_penalty_refund_2' => 50,
            'cancel_penalty_refund_under' => 0,
            'deposit_enabled' => false,
            'bank_transfer_enabled' => false,
        ], 3600);

        Addon::query()->update(['is_active' => false]);
        $this->lunch = Addon::create(['name' => 'Pranzo', 'slug' => 'pranzo-'.uniqid(), 'price' => 40, 'price_type' => 'per_person', 'is_active' => true]);
        $this->photo = Addon::create(['name' => 'Foto', 'slug' => 'foto-'.uniqid(), 'price' => 150, 'price_type' => 'per_booking', 'is_active' => true]);
        $this->wine = Addon::create(['name' => 'Vino', 'slug' => 'vino-'.uniqid(), 'price' => 25, 'price_type' => 'per_unit', 'max_quantity' => 3, 'is_active' => true]);
        $this->guarantee = Addon::where('kind', Addon::KIND_CANCELLATION_GUARANTEE)->firstOrFail();
        $this->guarantee->update(['is_active' => true, 'price' => 19.90]);
    }

    protected function tearDown(): void
    {
        Cache::forget('app_settings');
        parent::tearDown();
    }

    /** @return array{0: Tour, 1: TourDeparture} */
    private function makeTour(int $daysAhead): array
    {
        $cat = Catamaran::create(['name' => 'Cat'.uniqid(), 'slug' => 'cat-'.uniqid(), 'capacity' => 20, 'is_active' => true]);
        $tour = Tour::create(['name' => 'Giro', 'slug' => 'giro-'.uniqid(), 'is_active' => true, 'booking_on_request' => false]);
        $tour->catamarans()->attach($cat->id);
        TourPeriod::create([
            'tour_id' => $tour->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(60)->toDateString(),
            'weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'times' => ['10:00'],
            'base_price' => 100,
        ]);
        $dep = TourDeparture::create([
            'tour_id' => $tour->id,
            'departure_date' => now()->addDays($daysAhead)->toDateString(),
            'start_time' => '10:00:00', 'end_time' => '13:00:00',
            'status' => 'scheduled', 'price_modifier' => 1.0,
        ]);

        return [$tour, $dep];
    }

    private function form(Tour $tour, TourDeparture $dep, int $adults = 1)
    {
        $c = Livewire::test(BookingForm::class, ['tour' => $tour, 'departure' => $dep]);
        for ($i = 1; $i < $adults; $i++) {
            $c->call('incrementAdults');
        }

        return $c;
    }

    private function fillAndSubmit($component, int $adults): Booking
    {
        $component->set('customer_first_name', 'Mario')
            ->set('customer_last_name', 'Rossi')
            ->set('customer_email', 'mario'.uniqid().'@example.com')
            ->set('terms', true);
        for ($i = 0; $i < $adults; $i++) {
            $component->set("adults.$i.first_name", 'Ospite'.$i)
                ->set("adults.$i.last_name", 'Prova')
                ->set("adults.$i.doc_type", 'carta_identita')
                ->set("adults.$i.doc_number", 'CA1234'.$i.'AB')
                ->set("adults.$i.doc_country", 'IT')
                ->set("adults.$i.doc_province", 'TO')
                ->set("adults.$i.doc_place", 'Torino');
        }
        $component->call('submit');

        return Booking::latest('id')->firstOrFail();
    }

    public function test_vecchia_lista_di_id_resta_compatibile(): void
    {
        $sel = app(PricingService::class)->normalizeAddonSelection([$this->lunch->id, $this->photo->id], 4);

        $this->assertSame([$this->lunch->id => 4, $this->photo->id => 1], $sel);
    }

    public function test_quantita_limitate_ai_passeggeri_e_al_massimo(): void
    {
        $sel = app(PricingService::class)->normalizeAddonSelection([
            $this->lunch->id => 9,   // a persona: max i 4 passeggeri
            $this->wine->id => 7,    // per unità: max 3
            $this->photo->id => 2,   // a prenotazione senza massimo: 1
        ], 4);

        $this->assertSame([$this->lunch->id => 4, $this->wine->id => 3, $this->photo->id => 1], $sel);
    }

    public function test_extra_disattivati_vengono_scartati(): void
    {
        $this->photo->update(['is_active' => false]);
        $sel = app(PricingService::class)->normalizeAddonSelection([$this->photo->id => 1, $this->lunch->id => 1], 2);

        $this->assertSame([$this->lunch->id => 1], $sel);
    }

    public function test_garanzia_vale_sempre_per_tutti_i_passeggeri(): void
    {
        $lines = app(PricingService::class)->addonLines([$this->guarantee->id => 1], 3, 3);

        $this->assertCount(1, $lines);
        $this->assertTrue($lines[0]['is_guarantee']);
        $this->assertSame(3, $lines[0]['quantity']);
        $this->assertSame(59.70, $lines[0]['total_price']);
    }

    public function test_il_form_permette_meno_extra_dei_passeggeri_e_salva_le_quantita(): void
    {
        [$tour, $dep] = $this->makeTour(20);
        $c = $this->form($tour, $dep, 3)
            ->call('incrementAddon', $this->lunch->id)
            ->call('incrementAddon', $this->lunch->id)   // 2 pranzi su 3 passeggeri
            ->call('toggleAddon', $this->photo->id)
            ->call('toggleGuarantee');

        $pricing = $c->instance()->pricing;
        // 3×100 + 2×40 + 150 + 3×19,90
        $this->assertEqualsWithDelta(300 + 80 + 150 + 59.70, $pricing['total_amount'], 0.001);

        $booking = $this->fillAndSubmit($c, 3);
        $lines = $booking->addons()->get()->keyBy('addon_id');

        $this->assertSame(2, (int) $lines[$this->lunch->id]->quantity);
        $this->assertEqualsWithDelta(80, (float) $lines[$this->lunch->id]->total_price, 0.001);
        $this->assertSame(1, (int) $lines[$this->photo->id]->quantity);
        $this->assertSame(3, (int) $lines[$this->guarantee->id]->quantity);
        $this->assertEqualsWithDelta(59.70, (float) $lines[$this->guarantee->id]->total_price, 0.001);
        $this->assertEqualsWithDelta(289.70, (float) $booking->addons_total, 0.001);
        $this->assertTrue($booking->hasCancellationGuarantee());
    }

    public function test_il_contatore_non_supera_i_passeggeri(): void
    {
        [$tour, $dep] = $this->makeTour(20);
        $c = $this->form($tour, $dep, 2);
        for ($i = 0; $i < 5; $i++) {
            $c->call('incrementAddon', $this->lunch->id);
        }

        $this->assertSame(2, $c->instance()->addonQuantities[$this->lunch->id]);
    }

    public function test_il_codice_sconto_non_riduce_la_garanzia(): void
    {
        [$tour, $dep] = $this->makeTour(20);
        DiscountCode::create(['code' => 'META50', 'discount_type' => 'percentage', 'discount_value' => 50, 'is_active' => true]);

        $pricing = app(PricingService::class)->calculateForParticipants(
            $tour, $dep, 2, [], [$this->guarantee->id => 1], 'META50'
        );

        // Sconto 50% solo sui 200 € di biglietti, non sui 39,80 di garanzia.
        $this->assertEqualsWithDelta(100, $pricing['discount_amount'], 0.001);
        $this->assertEqualsWithDelta(139.80, $pricing['total_amount'], 0.001);
    }

    public function test_con_garanzia_oltre_24_ore_si_rimborsa_tutto_tranne_la_garanzia(): void
    {
        [$tour, $dep] = $this->makeTour(3); // entro 7 giorni: senza garanzia 0%
        $c = $this->form($tour, $dep, 2)->call('toggleGuarantee');
        $booking = $this->fillAndSubmit($c, 2);
        $booking->update(['amount_paid' => $booking->total_amount]); // 239,80

        $calc = app(PaymentService::class)->calculateRefundAmount($booking->fresh());

        $this->assertTrue($calc['guarantee_applied']);
        $this->assertSame(100, $calc['percentage']);
        $this->assertEqualsWithDelta(39.80, $calc['guarantee'], 0.001);
        $this->assertEqualsWithDelta(200.00, $calc['amount'], 0.001);
        $this->assertEqualsWithDelta(0.0, $calc['penalty'], 0.001);
    }

    public function test_con_garanzia_sotto_24_ore_valgono_le_penali_normali(): void
    {
        [$tour, $dep] = $this->makeTour(3);
        $c = $this->form($tour, $dep, 2)->call('toggleGuarantee');
        $booking = $this->fillAndSubmit($c, 2);
        $booking->update(['amount_paid' => $booking->total_amount]);

        // 10 ore prima della partenza delle 10:00.
        $this->travelTo($dep->departure_date->copy()->setTime(0, 0));
        $calc = app(PaymentService::class)->calculateRefundAmount($booking->fresh());

        $this->assertFalse($calc['guarantee_applied']);
        $this->assertSame(0, $calc['percentage']);
        $this->assertEqualsWithDelta(0.0, $calc['amount'], 0.001);
        $this->assertEqualsWithDelta(39.80, $calc['guarantee'], 0.001);
        $this->assertEqualsWithDelta(200.00, $calc['penalty'], 0.001);
    }

    public function test_senza_garanzia_il_rimborso_non_cambia(): void
    {
        [$tour, $dep] = $this->makeTour(20); // oltre 14 giorni: 70%
        $booking = $this->fillAndSubmit($this->form($tour, $dep, 2), 2);
        $booking->update(['amount_paid' => $booking->total_amount]); // 200

        $calc = app(PaymentService::class)->calculateRefundAmount($booking->fresh());

        $this->assertFalse($calc['guarantee_applied']);
        $this->assertSame(70, $calc['percentage']);
        $this->assertEqualsWithDelta(140.00, $calc['amount'], 0.001);
        $this->assertEqualsWithDelta(0.0, $calc['guarantee'], 0.001);
    }

    public function test_garanzia_spenta_non_compare_nel_form(): void
    {
        $this->guarantee->update(['is_active' => false]);
        [$tour, $dep] = $this->makeTour(20);

        $this->form($tour, $dep)->assertDontSee('addon-guarantee', false);
    }
}
