<?php

namespace Tests\Feature;

use App\Models\User;
use App\Mail\UserWelcome;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Correzioni della verifica di sicurezza di dicembre 2026 (fase 1).
 */
class SecurityHardeningTest extends TestCase
{
    use DatabaseTransactions;

    /** Contenuto di settings.json prima del test, da ripristinare dopo. */
    private ?string $settingsBackup = null;

    protected function setUp(): void
    {
        parent::setUp();

        // SettingsController scrive sul file REALE storage/app/settings.json.
        $path = storage_path('app/settings.json');
        $this->settingsBackup = is_file($path) ? file_get_contents($path) : null;
    }

    protected function tearDown(): void
    {
        $path = storage_path('app/settings.json');

        if ($this->settingsBackup !== null) {
            file_put_contents($path, $this->settingsBackup);
        } elseif (is_file($path)) {
            @unlink($path);
        }

        Cache::forget('app_settings');
        parent::tearDown();
    }

    // ------------------------------------------------------- cambio email

    public function test_cambiare_email_nel_profilo_richiede_una_nuova_verifica(): void
    {
        Mail::fake();
        $user = User::factory()->create(['role' => 'customer']);

        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => $user->name,
                'email' => 'altro-cliente@example.com',
            ])
            ->assertRedirect(route('verification.notice'));

        $user->refresh();
        $this->assertSame('altro-cliente@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        // La verifica passa dalla mail di benvenuto, che contiene il link.
        Mail::assertSent(UserWelcome::class, fn ($m) => $m->hasTo('altro-cliente@example.com'));

        // Finché la nuova email non è verificata le prenotazioni restano chiuse.
        $this->actingAs($user)
            ->get(route('bookings.my'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_aggiornare_il_profilo_senza_cambiare_email_lascia_la_verifica(): void
    {
        Mail::fake();
        $user = User::factory()->create(['role' => 'customer']);

        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => 'Nome Nuovo',
                'email' => $user->email,
            ])
            ->assertRedirect(route('profile'));

        $this->assertNotNull($user->fresh()->email_verified_at);
        Mail::assertNothingSent();
    }

    // ------------------------------------------------- host dei link

    public function test_x_forwarded_host_non_cambia_l_host_dei_link(): void
    {
        $html = $this->withHeaders(['X-Forwarded-Host' => 'host-attaccante.example'])
            ->get(route('login'))
            ->getContent();

        $this->assertStringNotContainsString('host-attaccante.example', $html);
    }

    // ------------------------------------------- segreti nelle impostazioni

    private function settingsWithSecrets(): array
    {
        return [
            'site_name' => 'Solarya Travel',
            'site_email' => 'info@example.com',
            'currency' => 'EUR',
            'tax_rate' => 22,
            'booking_advance_days' => 90,
            'cancellation_guarantee_hours' => 24,
            'cancel_penalty_days_1' => 14,
            'cancel_penalty_refund_1' => 70,
            'cancel_penalty_days_2' => 7,
            'cancel_penalty_refund_2' => 50,
            'cancel_penalty_refund_under' => 0,
            'deposit_percentage' => 30,
            'balance_due_days' => 7,
            'deposit_min_days' => 7,
            'bank_transfer_expiry_hours' => 24,
            'min_participants' => 6,
            'min_participants_deadline_hours' => 24,
            'booking_cutoff_time' => '22:00',
            'default_seats' => 12,
            'payment_deadline_minutes' => 30,
            'stripe_secret_key' => 'sk_test_SEGRETO_STRIPE',
            'stripe_webhook_secret' => 'whsec_SEGRETO_WEBHOOK',
            'smtp_password' => 'SEGRETO_SMTP',
            'admin_smtp_password' => 'SEGRETO_SMTP_ADMIN',
        ];
    }

    public function test_la_pagina_impostazioni_non_contiene_i_segreti(): void
    {
        Cache::put('app_settings', $this->settingsWithSecrets(), 3600);
        $admin = User::factory()->create(['role' => 'system_admin']);

        $this->actingAs($admin)
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertDontSee('SEGRETO_STRIPE')
            ->assertDontSee('SEGRETO_WEBHOOK')
            ->assertDontSee('SEGRETO_SMTP')
            ->assertSee('Impostata · lascia vuoto per non cambiarla');
    }

    public function test_salvare_con_i_segreti_vuoti_li_lascia_invariati(): void
    {
        $settings = $this->settingsWithSecrets();
        Cache::put('app_settings', $settings, 3600);
        $admin = User::factory()->create(['role' => 'system_admin']);

        $payload = array_merge($settings, [
            'stripe_secret_key' => '',
            'stripe_webhook_secret' => '',
            'smtp_password' => '',
            'admin_smtp_password' => 'NUOVA_PASSWORD_ADMIN',
            'booking_cutoff_days' => 1,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.settings.update'), $payload)
            ->assertSessionHasNoErrors();

        $saved = json_decode(file_get_contents(storage_path('app/settings.json')), true);
        $this->assertSame('sk_test_SEGRETO_STRIPE', $saved['stripe_secret_key']);
        $this->assertSame('whsec_SEGRETO_WEBHOOK', $saved['stripe_webhook_secret']);
        $this->assertSame('SEGRETO_SMTP', $saved['smtp_password']);
        $this->assertSame('NUOVA_PASSWORD_ADMIN', $saved['admin_smtp_password']);
    }
}
