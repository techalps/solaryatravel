<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Livewire\Public\BookingForm;
use App\Mail\BookingCancelled;
use App\Models\Booking;
use App\Models\Catamaran;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\TourPeriod;
use App\Models\User;
use App\Services\DepartureConfirmationService;
use App\Services\DepartureGeneratorService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Minimo partecipanti (richiesta cliente dic 2026): avviso "partenza non
 * garantita" prima del pagamento, conferma manuale, badge nel calendario,
 * "annulla partenza e rimborsa tutti".
 */
class DepartureMinimumTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::put('app_settings', [
            'min_participants' => 6,
            'min_participants_deadline_hours' => 24,
            'deposit_enabled' => false,
            'bank_transfer_enabled' => false,
        ], 3600);
    }

    protected function tearDown(): void
    {
        Cache::forget('app_settings');
        parent::tearDown();
    }

    /** @return array{0: Tour, 1: TourDeparture} */
    private function makeTour(array $tourAttrs = [], int $daysAhead = 10): array
    {
        $cat = Catamaran::create(['name' => 'Cat'.uniqid(), 'slug' => 'cat-'.uniqid(), 'capacity' => 30, 'is_active' => true]);
        $tour = Tour::create(array_merge([
            'name' => 'Sunset', 'slug' => 'sunset-'.uniqid(), 'is_active' => true, 'booking_on_request' => false,
        ], $tourAttrs));
        $tour->catamarans()->attach($cat->id);
        TourPeriod::create([
            'tour_id' => $tour->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(60)->toDateString(),
            'weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'times' => ['18:00'],
            'base_price' => 100,
        ]);
        $dep = TourDeparture::create([
            'tour_id' => $tour->id,
            'departure_date' => now()->addDays($daysAhead)->toDateString(),
            'start_time' => '18:00:00', 'end_time' => '21:00:00',
            'status' => 'scheduled', 'price_modifier' => 1.0,
        ]);

        return [$tour, $dep];
    }

    private function paidBooking(TourDeparture $dep, int $seats, BookingStatus $status = BookingStatus::CONFIRMED, float $paid = 0): Booking
    {
        return Booking::create([
            'tour_id' => $dep->tour_id,
            'tour_departure_id' => $dep->id,
            'booking_date' => $dep->departure_date,
            'seats' => $seats,
            'base_price' => 100 * $seats,
            'total_amount' => 100 * $seats,
            'amount_paid' => $paid,
            'currency' => 'EUR',
            'status' => $status,
            'customer_first_name' => 'Cliente',
            'customer_last_name' => 'Prova',
            'customer_email' => 'cliente'.uniqid().'@example.com',
            'source' => 'website',
        ]);
    }

    private function service(): DepartureConfirmationService
    {
        return app(DepartureConfirmationService::class);
    }

    public function test_tour_su_richiesta_o_interruttore_spento_non_hanno_minimo(): void
    {
        [, $depOnRequest] = $this->makeTour(['booking_on_request' => true]);
        [, $depOff] = $this->makeTour(['min_participants_required' => false]);

        $this->assertFalse($this->service()->status($depOnRequest)['required']);
        $this->assertFalse($this->service()->status($depOff)['required']);
        $this->assertTrue($this->service()->status($depOff)['confirmed']);
    }

    public function test_contano_solo_le_prenotazioni_pagate(): void
    {
        [, $dep] = $this->makeTour();
        $this->paidBooking($dep, 3, BookingStatus::CONFIRMED);
        $this->paidBooking($dep, 1, BookingStatus::DEPOSIT_PAID);
        $this->paidBooking($dep, 4, BookingStatus::PENDING);
        $this->paidBooking($dep, 4, BookingStatus::AWAITING_TRANSFER);

        $st = $this->service()->status($dep);
        $this->assertSame(4, $st['participants']);
        $this->assertFalse($st['confirmed']);
        $this->assertSame(2, $st['missing']);
    }

    public function test_minimo_proprio_del_tour_ha_priorita(): void
    {
        [, $dep] = $this->makeTour(['departure_min_participants' => 2]);
        $this->paidBooking($dep, 2);

        $st = $this->service()->status($dep);
        $this->assertSame(2, $st['minimum']);
        $this->assertTrue($st['confirmed']);
    }

    public function test_il_form_avvisa_se_la_partenza_non_e_garantita(): void
    {
        [$tour, $dep] = $this->makeTour();
        $this->paidBooking($dep, 2);

        Livewire::test(BookingForm::class, ['tour' => $tour, 'departure' => $dep])
            ->assertSee('Partenza non ancora garantita')
            ->assertSee('ne mancano ancora 3')
            ->assertSee('wa.me', false);
    }

    public function test_con_i_posti_prenotati_ora_il_minimo_e_raggiunto(): void
    {
        [$tour, $dep] = $this->makeTour();
        $this->paidBooking($dep, 3);

        $c = Livewire::test(BookingForm::class, ['tour' => $tour, 'departure' => $dep])
            ->call('incrementAdults')
            ->call('incrementAdults'); // 3 + 3 = 6

        $c->assertSee('Partenza confermata')->assertDontSee('Partenza non ancora garantita');
    }

    public function test_conferma_manuale_toglie_l_avviso_e_compare_nel_calendario(): void
    {
        [$tour, $dep] = $this->makeTour();
        $admin = User::factory()->create(['role' => 'system_admin']);

        $this->actingAs($admin)->post(route('admin.departures.confirm', $dep))->assertRedirect();
        $dep->refresh();
        $this->assertNotNull($dep->confirmed_at);
        $this->assertSame($admin->id, $dep->confirmed_by);

        auth()->logout();
        Livewire::test(BookingForm::class, ['tour' => $tour, 'departure' => $dep])
            ->assertSee('Partenza confermata')
            ->assertDontSee('Partenza non ancora garantita');

        $slots = $this->service()->confirmedSlots($tour, now(), now()->addDays(30));
        $this->assertSame(['18:00'], $slots[$dep->departure_date->toDateString()] ?? null);
    }

    public function test_annulla_partenza_e_rimborsa_tutti(): void
    {
        Mail::fake();
        [$tour, $dep] = $this->makeTour();
        $paid = $this->paidBooking($dep, 2, BookingStatus::CONFIRMED, 200);
        $pending = $this->paidBooking($dep, 1, BookingStatus::PENDING);
        $other = $this->makeTour()[1];
        $untouched = $this->paidBooking($other, 2, BookingStatus::CONFIRMED, 200);

        $admin = User::factory()->create(['role' => 'system_admin']);
        $this->actingAs($admin)->post(route('admin.departures.cancel-all', $dep), [
            'reason' => 'Minimo non raggiunto',
            'confirm_text' => 'ANNULLA',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('cancelled', $dep->fresh()->status);
        $this->assertSame(BookingStatus::CANCELLED, $paid->fresh()->status); // bonifico/manuale: resta annullata
        $this->assertEqualsWithDelta(0, (float) $paid->fresh()->amount_paid, 0.001);
        $this->assertEqualsWithDelta(0, (float) $paid->fresh()->penalty_amount, 0.001);
        $this->assertSame(BookingStatus::CANCELLED, $pending->fresh()->status);
        $this->assertSame(BookingStatus::CONFIRMED, $untouched->fresh()->status);
        Mail::assertSent(BookingCancelled::class, 2);

        // La partenza annullata sparisce dalle date prenotabili.
        $slots = app(DepartureGeneratorService::class)->generate($tour, now(), now()->addDays(30));
        $this->assertFalse($slots->contains(fn ($s) => $s['date'] === $dep->departure_date->toDateString()));
    }

    public function test_annullamento_richiede_la_parola_di_conferma(): void
    {
        [, $dep] = $this->makeTour();
        $admin = User::factory()->create(['role' => 'system_admin']);

        $this->actingAs($admin)->post(route('admin.departures.cancel-all', $dep), [
            'reason' => 'Prova', 'confirm_text' => 'si',
        ])->assertSessionHasErrors('confirm_text');
        $this->assertSame('scheduled', $dep->fresh()->status);
    }

    public function test_avviso_tradotto_con_minimo_e_ore_dalle_impostazioni(): void
    {
        Cache::put('app_settings', ['min_participants' => 8, 'min_participants_deadline_hours' => 36], 3600);

        app()->setLocale('en');
        $this->assertStringContainsString('minimum of 8 participants', Settings::minParticipantsNotice());
        $this->assertStringContainsString('36 hours', Settings::minParticipantsNotice());
        app()->setLocale('it');
    }

    public function test_ore_ricavate_dalla_vecchia_etichetta(): void
    {
        Cache::put('app_settings', ['min_participants_deadline_label' => '24 ore prima della partenza'], 3600);
        $this->assertSame(24, Settings::minParticipantsDeadlineHours());

        Cache::put('app_settings', ['min_participants_deadline_label' => '2 giorni prima'], 3600);
        $this->assertSame(48, Settings::minParticipantsDeadlineHours());
    }

    public function test_le_ore_della_garanzia_non_usano_il_vecchio_campo_a_zero(): void
    {
        // In produzione cancellation_hours valeva 0: la garanzia deve restare a 24.
        Cache::put('app_settings', ['cancellation_hours' => 0], 3600);
        $this->assertSame(24, Settings::guaranteeHours());
    }

    public function test_le_pagine_admin_mostrano_stato_e_comandi(): void
    {
        [$tour, $dep] = $this->makeTour();
        $this->paidBooking($dep, 2);
        $admin = User::factory()->create(['role' => 'system_admin']);

        $this->actingAs($admin)->get(route('admin.assignments.show', $dep))
            ->assertOk()
            ->assertSee('Sotto il minimo · 2/6')
            ->assertSee('Conferma partenza')
            ->assertSee('Annulla partenza e rimborsa tutti');
        $this->actingAs($admin)->get(route('admin.assignments.index', ['date' => $dep->departure_date->toDateString()]))
            ->assertOk()->assertSee('2/6');
        $this->actingAs($admin)->get(route('admin.schedule'))->assertOk();
        $this->actingAs($admin)->get(route('admin.tours.edit', $tour))->assertOk()->assertSee('min_participants_required', false);
    }
}
