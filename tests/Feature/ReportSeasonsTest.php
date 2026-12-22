<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Season;
use App\Models\Tour;
use App\Models\User;
use App\Support\ReportPeriod;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Stagioni nei report (richiesta cliente dic 2026): default 1/11 → 31/10,
 * date modificabili, archivio, confronto fra stagioni e intervallo libero.
 */
class ReportSeasonsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Season::query()->delete();
        $this->travelTo(Carbon::parse('2026-12-22 10:00:00'));
    }

    private function rp(array $query): ReportPeriod
    {
        return ReportPeriod::fromRequest(Request::create('/', 'GET', $query));
    }

    private function booking(string $date, float $total): Booking
    {
        $tour = Tour::create(['name' => 'T', 'slug' => 't-'.uniqid(), 'is_active' => true]);
        $dep = \App\Models\TourDeparture::create([
            'tour_id' => $tour->id, 'departure_date' => $date,
            'start_time' => '10:00:00', 'end_time' => '13:00:00',
            'status' => 'scheduled', 'price_modifier' => 1.0,
        ]);

        return Booking::create([
            'tour_id' => $tour->id,
            'tour_departure_id' => $dep->id,
            'booking_date' => $date,
            'seats' => 2,
            'base_price' => $total,
            'total_amount' => $total,
            'amount_paid' => $total,
            'currency' => 'EUR',
            'status' => BookingStatus::CONFIRMED,
            'customer_first_name' => 'A', 'customer_last_name' => 'B',
            'customer_email' => 'a'.uniqid().'@example.com',
            'source' => 'admin',
        ]);
    }

    public function test_stagione_di_default_dal_primo_novembre_al_31_ottobre(): void
    {
        $s = Season::forDate(Carbon::parse('2026-12-22'));
        $this->assertSame('2026-11-01', $s->start_date->toDateString());
        $this->assertSame('2027-10-31', $s->end_date->toDateString());
        $this->assertSame('Stagione 2026/27', $s->name);

        $prev = Season::forDate(Carbon::parse('2026-10-15'));
        $this->assertSame('2025-11-01', $prev->start_date->toDateString());
        $this->assertSame('2026-10-31', $prev->end_date->toDateString());
        $this->assertTrue($s->previous()->is($prev));
    }

    public function test_stagione_modificata_e_quella_dopo_si_attacca_senza_buchi(): void
    {
        $prev = Season::forDate(Carbon::parse('2026-01-10'));
        $prev->update(['end_date' => '2026-09-30']);
        $next = Season::forDate(Carbon::parse('2026-11-15')); // 2026/27 di default

        $gap = Season::forDate(Carbon::parse('2026-10-15'));
        $this->assertSame('2026-10-01', $gap->start_date->toDateString());
        $this->assertSame('2026-10-31', $gap->end_date->toDateString());
        $this->assertSame('2026-11-01', $next->start_date->toDateString());
    }

    public function test_periodo_stagione_confronta_con_la_precedente_o_con_quella_scelta(): void
    {
        $rp = $this->rp(['period' => 'season']);
        $this->assertSame('2026-11-01', $rp->start->toDateString());
        $this->assertSame('2025-11-01', $rp->compareStart->toDateString());
        $this->assertSame('Stagione 2025/26', $rp->compareLabel);

        $old = Season::forDate(Carbon::parse('2024-12-01'));
        $rp = $this->rp(['period' => 'season', 'compare' => $old->id]);
        $this->assertSame('2024-11-01', $rp->compareStart->toDateString());
        $this->assertSame(['period' => 'season', 'season' => $rp->season->id, 'compare' => $old->id], $rp->query());
    }

    public function test_intervallo_personalizzato_confronta_con_pari_durata_prima(): void
    {
        $rp = $this->rp(['period' => 'custom', 'from' => '2026-07-01', 'to' => '2026-07-10']);
        $this->assertSame('2026-07-01', $rp->start->toDateString());
        $this->assertSame('2026-07-10', $rp->end->toDateString());
        $this->assertSame('2026-06-21', $rp->compareStart->toDateString());
        $this->assertSame('2026-06-30', $rp->compareEnd->toDateString());

        // Date non valide: si torna al mese.
        $this->assertSame('month', $this->rp(['period' => 'custom', 'from' => 'x'])->key);
    }

    public function test_report_per_stagione_con_confronto_e_grafico_nov_ott(): void
    {
        $this->booking('2026-12-05', 500);   // stagione 2026/27, mese 2 (dic)
        $this->booking('2025-12-10', 300);   // stagione 2025/26, mese 2 (dic)
        $admin = User::factory()->create(['role' => 'system_admin']);

        $this->actingAs($admin)->get(route('admin.reports.index', ['period' => 'season']))
            ->assertOk()
            ->assertSee('Confronto')
            ->assertSee('Stagione 2026/27')
            ->assertSee('Stagione 2025/26');

        $res = $this->actingAs($admin)->get(route('admin.reports.revenue', ['period' => 'season']))->assertOk();
        $chart = $res->viewData('seasonChart');
        $this->assertSame('Nov 26', $chart['labels'][0]);
        $this->assertCount(12, $chart['labels']);
        $this->assertSame(500.0, $chart['current']['values'][1]);
        $this->assertSame(300.0, $chart['compare']['values'][1]);

        $this->actingAs($admin)->get(route('admin.reports.bookings', ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()->assertSee('Dal 01/12/2026 al 31/12/2026');
        $this->actingAs($admin)->get(route('admin.reports.occupancy', ['period' => 'season']))->assertOk();
    }

    public function test_pagina_stagioni_modifica_e_blocca_le_sovrapposizioni(): void
    {
        $admin = User::factory()->create(['role' => 'system_admin']);
        $this->actingAs($admin)->get(route('admin.reports.seasons'))->assertOk()->assertSee('Stagione 2026/27');

        $current = Season::current();
        $this->actingAs($admin)->put(route('admin.reports.seasons.update', $current), [
            'name' => 'Stagione 2027', 'start_date' => '2026-11-01', 'end_date' => '2027-09-30',
        ])->assertRedirect(route('admin.reports.seasons'));
        $this->assertSame('2027-09-30', $current->fresh()->end_date->toDateString());

        $prev = $current->previous();
        $this->actingAs($admin)->put(route('admin.reports.seasons.update', $prev), [
            'name' => $prev->name, 'start_date' => '2025-11-01', 'end_date' => '2026-12-31',
        ])->assertSessionHasErrors('start_date');
        $this->assertSame('2026-10-31', $prev->fresh()->end_date->toDateString());
    }
}
