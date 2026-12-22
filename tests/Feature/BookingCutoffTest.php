<?php

namespace Tests\Feature;

use App\Models\Catamaran;
use App\Models\Tour;
use App\Models\TourPeriod;
use App\Services\DepartureGeneratorService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Chiusura prenotazioni: si prenota fino a un orario di N giorni prima della
 * partenza (0 = il giorno stesso; globale, con override per-tour).
 * L'admin (includePast) la ignora.
 */
class BookingCutoffTest extends TestCase
{
    use DatabaseTransactions;

    private ?string $settingsBackup = null;

    protected function setUp(): void
    {
        parent::setUp();
        $path = storage_path('app/settings.json');
        $this->settingsBackup = is_file($path) ? file_get_contents($path) : null;
    }

    protected function tearDown(): void
    {
        $path = storage_path('app/settings.json');
        if ($this->settingsBackup === null) {
            @unlink($path);
        } else {
            file_put_contents($path, $this->settingsBackup);
        }
        Cache::forget('app_settings');
        parent::tearDown();
    }

    private function setGlobal(string $key, mixed $value): void
    {
        $path = storage_path('app/settings.json');
        $data = is_file($path) ? (json_decode(file_get_contents($path), true) ?: []) : [];
        $data[$key] = $value;
        file_put_contents($path, json_encode($data));
        Cache::forget('app_settings');
    }

    private function setGlobalCutoff(string $time): void
    {
        $this->setGlobal('booking_cutoff_time', $time);
    }

    private function tourWithDailyDepartures(?string $cutoff = null, ?int $days = null): Tour
    {
        $cat = Catamaran::create(['name' => 'Cat', 'slug' => 'cat-'.uniqid(), 'capacity' => 10, 'is_active' => true]);
        $tour = Tour::create([
            'name' => 'T', 'slug' => 't-'.uniqid(), 'is_active' => true,
            'booking_on_request' => false,
            'booking_cutoff_time' => $cutoff ? $cutoff.':00' : null,
            'booking_cutoff_days' => $days,
        ]);
        $tour->catamarans()->attach($cat->id);
        TourPeriod::create([
            'tour_id' => $tour->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(20)->toDateString(),
            'weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'times' => ['10:00'],
            'base_price' => 100,
        ]);
        return $tour;
    }

    public function test_deadline_e_lorario_del_giorno_prima(): void
    {
        $tour = $this->tourWithDailyDepartures('22:00');
        $depAt = now()->addDays(5)->setTime(10, 0);
        $deadline = $tour->bookingDeadlineFor($depAt);

        // Partenza il giorno X ore 10 → deadline il giorno X-1 alle 22:00.
        $this->assertEquals($depAt->copy()->subDay()->format('Y-m-d').' 22:00', $deadline->format('Y-m-d H:i'));
    }

    public function test_override_per_tour_ha_priorita_sul_globale(): void
    {
        $this->setGlobalCutoff('22:00');
        $tour = $this->tourWithDailyDepartures('12:00'); // override
        $this->assertSame('12:00', $tour->effectiveCutoffTime());

        $tourGlobal = $this->tourWithDailyDepartures(null); // usa globale
        $this->assertSame('22:00', $tourGlobal->effectiveCutoffTime());
    }

    public function test_admin_ignora_il_cutoff(): void
    {
        $tour = $this->tourWithDailyDepartures('22:00');
        $svc = app(DepartureGeneratorService::class);

        // includePast=true (admin) → include anche partenze oltre la deadline.
        $all = $svc->generate($tour, now(), now()->addDays(3), true);
        $public = $svc->generate($tour, now(), now()->addDays(3), false);

        $this->assertGreaterThanOrEqual($public->count(), $all->count());
    }

    public function test_senza_giorni_impostati_resta_il_giorno_prima(): void
    {
        $this->setGlobal('booking_cutoff_days', null);
        $tour = $this->tourWithDailyDepartures('22:00');
        $this->assertSame(1, $tour->effectiveCutoffDays());
    }

    public function test_giorni_globali_e_override_per_tour(): void
    {
        $this->setGlobal('booking_cutoff_days', 3);
        $global = $this->tourWithDailyDepartures('18:00');
        $own = $this->tourWithDailyDepartures('18:00', 0);

        $depAt = now()->addDays(10)->setTime(10, 0);
        $this->assertSame(3, $global->effectiveCutoffDays());
        $this->assertEquals($depAt->copy()->subDays(3)->format('Y-m-d').' 18:00', $global->bookingDeadlineFor($depAt)->format('Y-m-d H:i'));
        $this->assertSame(0, $own->effectiveCutoffDays());
    }

    public function test_zero_giorni_si_prenota_il_giorno_stesso_fino_all_orario(): void
    {
        $tour = $this->tourWithDailyDepartures('08:00', 0);
        $depAt = now()->addDays(2)->setTime(10, 0);

        $this->assertEquals($depAt->format('Y-m-d').' 08:00', $tour->bookingDeadlineFor($depAt)->format('Y-m-d H:i'));
    }

    public function test_zero_giorni_non_va_mai_oltre_la_partenza(): void
    {
        // 0 giorni + 22:00 su una partenza delle 10:00 → chiude alle 10:00.
        $tour = $this->tourWithDailyDepartures('22:00', 0);
        $depAt = now()->addDays(2)->setTime(10, 0);

        $this->assertEquals($depAt->format('Y-m-d H:i'), $tour->bookingDeadlineFor($depAt)->format('Y-m-d H:i'));
    }

    public function test_zero_giorni_la_partenza_di_oggi_resta_prenotabile_sul_sito(): void
    {
        $this->travelTo(now()->startOfDay()->setTime(7, 0));
        $tour = $this->tourWithDailyDepartures('09:00', 0);
        $public = app(DepartureGeneratorService::class)->generate($tour, now(), now(), false);
        $this->assertCount(1, $public, 'alle 07:00 la partenza delle 10:00 di oggi è prenotabile (chiude alle 09:00)');

        $this->travelTo(now()->startOfDay()->setTime(9, 30));
        $public = app(DepartureGeneratorService::class)->generate($tour->fresh(), now(), now(), false);
        $this->assertCount(0, $public, 'dopo le 09:00 la partenza di oggi non è più prenotabile');
    }

    public function test_impostazioni_per_tour_salvano_giorni_e_orario(): void
    {
        $admin = \App\Models\User::factory()->create(['role' => 'system_admin']);
        $tour = $this->tourWithDailyDepartures();

        $this->actingAs($admin)->post(route('admin.settings.tour-cutoffs'), [
            'cutoff' => [$tour->id => '07:30'],
            'cutoff_days' => [$tour->id => '0'],
        ])->assertRedirect();

        $tour->refresh();
        $this->assertSame(0, $tour->booking_cutoff_days);
        $this->assertSame('07:30', $tour->effectiveCutoffTime());

        // Vuoto = torna al globale.
        $this->actingAs($admin)->post(route('admin.settings.tour-cutoffs'), [
            'cutoff' => [$tour->id => ''],
            'cutoff_days' => [$tour->id => ''],
        ]);
        $this->assertNull($tour->fresh()->booking_cutoff_days);
    }
}
