<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Admin\ReportController;
use App\Livewire\Public\BookingForm;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Catamaran;
use App\Models\DiscountCode;
use App\Models\Payment;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\TourPeriod;
use App\Models\User;
use App\Services\PricingService;
use App\Support\UserFacingError;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Correzioni di sicurezza della fase 5 (verifica dell'11/12/2026).
 */
class SecurityPhase5Test extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::put('app_settings', ['deposit_enabled' => false, 'bank_transfer_enabled' => false], 3600);
    }

    protected function tearDown(): void
    {
        Cache::forget('app_settings');
        parent::tearDown();
    }

    /** @return array{0: Tour, 1: TourDeparture} */
    private function makeTour(): array
    {
        $cat = Catamaran::create(['name' => 'Cat'.uniqid(), 'slug' => 'cat-'.uniqid(), 'capacity' => 30, 'is_active' => true]);
        $tour = Tour::create(['name' => 'Giro', 'slug' => 'giro-'.uniqid(), 'is_active' => true, 'booking_on_request' => false]);
        $tour->catamarans()->attach($cat->id);
        TourPeriod::create([
            'tour_id' => $tour->id, 'start_date' => now()->toDateString(), 'end_date' => now()->addDays(60)->toDateString(),
            'weekdays' => [1, 2, 3, 4, 5, 6, 7], 'times' => ['10:00'], 'base_price' => 100,
        ]);
        $dep = TourDeparture::create([
            'tour_id' => $tour->id, 'departure_date' => now()->addDays(20)->toDateString(),
            'start_time' => '10:00:00', 'end_time' => '13:00:00', 'status' => 'scheduled', 'price_modifier' => 1.0,
        ]);

        return [$tour, $dep];
    }

    private function booking(TourDeparture $dep, array $attrs = []): Booking
    {
        return Booking::create(array_merge([
            'tour_id' => $dep->tour_id, 'tour_departure_id' => $dep->id, 'booking_date' => $dep->departure_date,
            'seats' => 1, 'base_price' => 100, 'total_amount' => 100, 'currency' => 'EUR',
            'status' => BookingStatus::PENDING, 'customer_first_name' => 'A', 'customer_last_name' => 'B',
            'customer_email' => 'c'.uniqid().'@example.com', 'source' => 'website',
        ], $attrs));
    }

    private function submitForm(Tour $tour, TourDeparture $dep, string $email, array $extra = [])
    {
        $c = Livewire::test(BookingForm::class, ['tour' => $tour, 'departure' => $dep])
            ->set('customer_first_name', 'Mario')->set('customer_last_name', 'Rossi')
            ->set('customer_email', $email)->set('terms', true)
            ->set('adults.0.doc_type', 'carta_identita')->set('adults.0.doc_number', 'CA12345AB')
            ->set('adults.0.doc_country', 'IT')->set('adults.0.doc_province', 'TO')->set('adults.0.doc_place', 'Torino');
        foreach ($extra as $k => $v) {
            $c->set($k, $v);
        }
        if (isset($extra['discountCode'])) {
            $c->call('applyDiscount');
        }

        return $c->call('submit');
    }

    // --- Posti bloccati senza pagare -------------------------------------

    public function test_prenotazione_dal_sito_mai_pagata_scade_dopo_un_ora(): void
    {
        [, $dep] = $this->makeTour();
        $old = $this->booking($dep);
        $old->forceFill(['created_at' => now()->subMinutes(61)])->save();
        $fresh = $this->booking($dep);
        $admin = $this->booking($dep, ['source' => 'admin']);
        $admin->forceFill(['created_at' => now()->subDays(2)])->save();

        $this->artisan('bookings:expire-unpaid')->assertSuccessful();

        $this->assertSame(BookingStatus::CANCELLED, $old->fresh()->status);
        $this->assertSame(BookingStatus::PENDING, $fresh->fresh()->status);
        $this->assertSame(BookingStatus::PENDING, $admin->fresh()->status, 'Le prenotazioni admin aspettano il cliente.');
    }

    public function test_limite_di_prenotazioni_per_ip(): void
    {
        [$tour, $dep] = $this->makeTour();
        RateLimiter::clear('booking-submit:127.0.0.1');
        for ($i = 0; $i < BookingForm::MAX_BOOKINGS_PER_HOUR; $i++) {
            RateLimiter::hit('booking-submit:127.0.0.1', 3600);
        }

        $this->submitForm($tour, $dep, 'raffica@example.com')
            ->assertSet('errorMessage', __('booking.errors.too_many_attempts'));
        $this->assertSame(0, Booking::where('customer_email', 'raffica@example.com')->count());
        RateLimiter::clear('booking-submit:127.0.0.1');
    }

    public function test_le_proprieta_sensibili_del_modulo_sono_bloccate(): void
    {
        [$tour, $dep] = $this->makeTour();

        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        Livewire::test(BookingForm::class, ['tour' => $tour, 'departure' => $dep])->set('b2bMode', true);
    }

    // --- Login agenzie -----------------------------------------------------

    public function test_login_agenzie_bloccato_dopo_cinque_tentativi_e_messaggio_unico(): void
    {
        $agency = User::factory()->create(['role' => 'b2b', 'email' => 'agenzia'.uniqid().'@example.com']);
        $url = 'http://'.config('b2b.domain').'/login';
        RateLimiter::clear('b2b-login:'.Str::lower($agency->email).'|127.0.0.1');

        $wrong = $this->post($url, ['email' => $agency->email, 'password' => 'sbagliata'])->assertSessionHasErrors('email');
        $unknown = $this->post($url, ['email' => 'nessuno'.uniqid().'@example.com', 'password' => 'x'])->assertSessionHasErrors('email');
        $this->assertSame(session('errors')->first('email'), 'Credenziali non valide per l\'area agenzie.');

        for ($i = 0; $i < 4; $i++) {
            $this->post($url, ['email' => $agency->email, 'password' => 'sbagliata']);
        }
        $blocked = $this->post($url, ['email' => $agency->email, 'password' => 'password']);
        $this->assertGuest();
        $blocked->assertSessionHasErrors(['email' => 'Troppi tentativi di accesso. Riprova fra 15 minuti.']);
    }

    // --- Ruoli ---------------------------------------------------------------

    public function test_un_admin_non_crea_ne_tocca_i_super_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $super = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'super_admin',
        ])->assertSessionHasErrors('role');
        $this->assertSame('admin', $admin->fresh()->role);

        $this->actingAs($admin)->get(route('admin.users.edit', $super))->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.users.destroy', $super))->assertForbidden();
    }

    // --- Codici sconto -------------------------------------------------------

    public function test_importo_minimo_del_codice_sconto(): void
    {
        [$tour, $dep] = $this->makeTour();
        DiscountCode::create(['code' => 'MIN500', 'discount_type' => 'percentage', 'discount_value' => 10, 'min_amount' => 500, 'is_active' => true]);

        $p = app(PricingService::class)->calculateForParticipants($tour, $dep, 2, [], [], 'MIN500');
        $this->assertEquals(0, $p['discount_amount'], '200 € sono sotto il minimo di 500 €');

        $p = app(PricingService::class)->calculateForParticipants($tour, $dep, 6, [], [], 'MIN500');
        $this->assertEquals(60, $p['discount_amount']);
    }

    public function test_limite_totale_e_per_cliente_del_codice_sconto(): void
    {
        [$tour, $dep] = $this->makeTour();
        $code = DiscountCode::create(['code' => 'UNA'.Str::upper(Str::random(4)), 'discount_type' => 'percentage', 'discount_value' => 10, 'is_active' => true, 'user_limit' => 1, 'usage_limit' => 5]);

        $this->submitForm($tour, $dep, 'cliente@example.com', ['discountCode' => $code->code]);
        $this->assertSame(1, $code->fresh()->usage_count, 'La prenotazione deve contare nel limite totale.');

        $this->submitForm($tour, $dep, 'CLIENTE@example.com', ['discountCode' => $code->code])
            ->assertSet('errorMessage', __('booking.discount.user_limit'));
        $this->assertSame(1, Booking::where('discount_code_id', $code->id)->count());
    }

    // --- Imbarco con bonifico non verificato --------------------------------

    public function test_bonifico_non_verificato_non_si_imbarca_col_solo_qr(): void
    {
        [, $dep] = $this->makeTour();
        $booking = $this->booking($dep, ['status' => BookingStatus::AWAITING_TRANSFER]);
        $seat = BookingSeat::create([
            'booking_id' => $booking->id, 'seat_number' => 1, 'is_primary' => true,
            'qr_code' => BookingSeat::generateUniqueQrCode(), 'guest_first_name' => 'A', 'guest_last_name' => 'B',
        ]);
        $staff = User::factory()->create(['role' => 'system_admin']);

        $this->actingAs($staff)->postJson(route('admin.boarding.scan', $dep), ['qr_code' => $seat->qr_code])
            ->assertStatus(409)->assertJson(['code' => 'awaiting_transfer']);
        $this->assertNull($seat->fresh()->boarded_at);

        $this->actingAs($staff)->postJson(route('admin.boarding.toggle', [$dep, $seat]), ['confirm_unpaid' => 1])
            ->assertOk()->assertJson(['action' => 'boarded']);
        $this->assertNotNull($seat->fresh()->boarded_at);
    }

    // --- Header e redirect ---------------------------------------------------

    public function test_header_di_sicurezza(): void
    {
        $res = $this->get('/');
        $res->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertFalse($res->headers->has('X-Powered-By'));
    }

    public function test_redirect_verso_siti_esterni_bloccati(): void
    {
        $this->get('/it//altro-sito.example')->assertRedirect('/altro-sito.example');

        $user = User::factory()->create(['role' => 'customer']);
        $this->post(route('login'), [
            'email' => $user->email, 'password' => 'password',
            'redirect' => rtrim(url('/'), '/').'.altro-sito.example/truffa',
        ]);
        $this->assertAuthenticatedAs($user);
        $this->assertFalse(str_contains((string) $this->app['session']->get('url.intended'), 'altro-sito'));
    }

    public function test_url_interni_riconosciuti(): void
    {
        $req = \Illuminate\Http\Request::create('https://www.solaryatravel.com/accedi');
        $check = fn ($u) => \App\Http\Controllers\Auth\AuthenticatedSessionController::isInternalUrl($u, $req);

        $this->assertTrue($check('/pagamento/abc'));
        $this->assertTrue($check('https://www.solaryatravel.com/pagamento/abc'));
        $this->assertFalse($check('//altro-sito.example'));
        $this->assertFalse($check('https://www.solaryatravel.com.altro-sito.example/'));
        $this->assertFalse($check('javascript:alert(1)'));
    }

    // --- Export, errori, recupero password -----------------------------------

    public function test_le_formule_negli_export_csv_vengono_neutralizzate(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", ReportController::csvSafe('=HYPERLINK("x")'));
        $this->assertSame("'@SUM(A1)", ReportController::csvSafe('@SUM(A1)'));
        $this->assertSame('-12,50', ReportController::csvSafe('-12,50'));
        $this->assertSame('-', ReportController::csvSafe('-'));
        $this->assertSame('Mario', ReportController::csvSafe('Mario'));
    }

    public function test_gli_errori_interni_non_arrivano_al_cliente(): void
    {
        $this->assertSame('Posti insufficienti.', UserFacingError::message(new \Exception('Posti insufficienti.')));
        $this->assertSame(__('booking.errors.generic'), UserFacingError::message(new \RuntimeException('SQLSTATE[42S02] tabella xyz')));
    }

    public function test_recupero_password_non_rivela_se_l_email_esiste(): void
    {
        $user = User::factory()->create(['role' => 'customer']);

        $a = $this->post(route('password.email'), ['email' => $user->email]);
        $b = $this->post(route('password.email'), ['email' => 'nessuno'.uniqid().'@example.com']);

        $a->assertSessionHasNoErrors();
        $b->assertSessionHasNoErrors();
        $this->assertSame($a->getSession()->get('status'), $b->getSession()->get('status'));
    }

    // --- Pagamenti -------------------------------------------------------------

    public function test_lo_stesso_pagamento_non_si_somma_due_volte(): void
    {
        [, $dep] = $this->makeTour();
        $booking = $this->booking($dep);
        $payment = Payment::create([
            'uuid' => (string) Str::uuid(), 'booking_id' => $booking->id, 'amount' => 100, 'currency' => 'EUR',
            'gateway' => 'stripe', 'status' => PaymentStatus::PENDING, 'gateway_response' => ['intent' => 'full'],
        ]);
        $controller = app(\App\Http\Controllers\PaymentController::class);
        $apply = new \ReflectionMethod($controller, 'applySuccessfulPayment');

        // Due copie "vecchie" dello stesso pagamento, come webhook e ritorno.
        $copyA = Payment::find($payment->id);
        $copyB = Payment::find($payment->id);
        $apply->invoke($controller, $copyA, 'pi_test');
        $apply->invoke($controller, $copyB, 'pi_test');

        $this->assertEqualsWithDelta(100, (float) $booking->fresh()->amount_paid, 0.001);
        $this->assertSame(BookingStatus::CONFIRMED, $booking->fresh()->status);
    }
}
