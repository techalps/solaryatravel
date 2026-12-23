<?php

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\User;
use App\Support\FaqChat;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Chat FAQ del sito (fase 6): domande e risposte gestite dall'admin in tutte
 * le lingue attive, mostrate nel widget pubblico, con passaggio a WhatsApp.
 */
class FaqChatTest extends TestCase
{
    use DatabaseTransactions;

    private ?string $settingsBackup = null;

    protected function setUp(): void
    {
        parent::setUp();

        // L'interruttore della chat scrive sul file reale settings.json.
        $path = storage_path('app/settings.json');
        $this->settingsBackup = is_file($path) ? file_get_contents($path) : null;
        Cache::forget('app_settings');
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
        FaqChat::flush();

        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin', 'email_verified_at' => now()]);
    }

    /** Lingue attive per il test, sopra alle impostazioni reali. */
    private function activeLocales(array $locales, array $extra = []): void
    {
        $current = json_decode((string) @file_get_contents(storage_path('app/settings.json')), true) ?: [];
        Cache::put('app_settings', array_merge($current, ['active_locales' => $locales], $extra), 3600);
    }

    /**
     * Home in italiano: senza Accept-Language il client di test dichiara
     * l'inglese e SetLocale reindirizzerebbe a /en.
     */
    private function home(): \Illuminate\Testing\TestResponse
    {
        return $this->withHeader('Accept-Language', 'it')->get('/');
    }

    private function faq(array $attributes = []): Faq
    {
        return Faq::create(array_merge([
            'question' => 'Dove si trova il punto d\'imbarco?',
            'answer' => 'Al porto di Tropea, molo turistico.',
            'is_active' => true,
            'sort_order' => 0,
        ], $attributes));
    }

    public function test_admin_creates_a_faq_and_is_sent_to_translations(): void
    {
        $this->activeLocales(['it', 'en']);

        $response = $this->actingAs($this->admin())->post(route('admin.faqs.store'), [
            'question' => 'Cosa devo portare?',
            'answer' => "Costume, telo e crema solare.\nIl resto è a bordo.",
            'is_active' => '1',
        ]);

        $faq = Faq::where('question', 'Cosa devo portare?')->firstOrFail();
        $response->assertRedirect(route('admin.faqs.edit', $faq));
        $this->assertTrue($faq->is_active);

        $this->get(route('admin.faqs.edit', $faq))->assertOk()->assertSee('translations[en][question]', false);
        $this->get(route('admin.faqs.index'))->assertOk()->assertSee('Cosa devo portare?');
    }

    public function test_translations_are_saved_and_shown_with_italian_fallback(): void
    {
        $this->activeLocales(['it', 'en', 'de']);
        $faq = $this->faq();

        $this->actingAs($this->admin())->put(route('admin.faqs.update', $faq), [
            'question' => $faq->question,
            'answer' => $faq->answer,
            'is_active' => '1',
            'translations' => [
                'en' => ['question' => 'Where is the boarding point?', 'answer' => 'At Tropea harbour.'],
                'de' => ['question' => '', 'answer' => ''],
            ],
        ])->assertRedirect(route('admin.faqs.index'));

        $faq->refresh();
        $this->assertSame('Where is the boarding point?', $faq->translationFor('en', 'question'));
        $this->assertNull($faq->translationFor('de', 'question'));

        $this->assertSame([['q' => 'Where is the boarding point?', 'a' => 'At Tropea harbour.']], FaqChat::items('en'));
        // Tedesco non tradotto: la chat mostra l'italiano invece di un buco.
        $this->assertSame('Dove si trova il punto d\'imbarco?', FaqChat::items('de')[0]['q']);
    }

    public function test_public_pages_show_the_chat_with_the_visitor_language(): void
    {
        $this->activeLocales(['it', 'en']);
        $faq = $this->faq();
        $faq->setTranslations('en', ['question' => 'Where is the boarding point?', 'answer' => 'At Tropea harbour.']);
        $faq->save();

        $this->home()->assertOk()
            ->assertSee('id="faq-chat"', false)
            ->assertSee('punto d', false)
            ->assertSee(__('faq_chat.title', [], 'it'));

        $this->get('/en')->assertOk()
            ->assertSee('Where is the boarding point?')
            ->assertSee(__('faq_chat.title', [], 'en'))
            ->assertDontSee('molo turistico');
    }

    public function test_chat_is_hidden_without_active_faqs(): void
    {
        $this->activeLocales(['it']);
        $this->faq(['is_active' => false]);

        $this->home()->assertOk()->assertDontSee('id="faq-chat"', false);
        $this->assertFalse(FaqChat::visible('it'));
    }

    public function test_general_switch_turns_the_chat_off_and_on(): void
    {
        $this->activeLocales(['it']);
        $this->faq();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.faqs.toggle-chat'), ['enabled' => 0])->assertRedirect();
        $this->assertFalse(FaqChat::enabled());
        $this->home()->assertOk()->assertDontSee('id="faq-chat"', false);

        $this->actingAs($admin)->post(route('admin.faqs.toggle-chat'), ['enabled' => 1])->assertRedirect();
        $this->assertTrue(FaqChat::enabled());
        $this->home()->assertOk()->assertSee('id="faq-chat"', false);

        // Le altre impostazioni del file non vanno perse.
        if ($this->settingsBackup !== null) {
            $before = json_decode($this->settingsBackup, true) ?: [];
            $after = json_decode(file_get_contents(storage_path('app/settings.json')), true);
            foreach ($before as $key => $value) {
                $this->assertSame($value, $after[$key] ?? null, "Impostazione persa: {$key}");
            }
        }
    }

    public function test_toggle_hides_a_single_question(): void
    {
        $this->activeLocales(['it']);
        $keep = $this->faq(['question' => 'Domanda visibile?', 'sort_order' => 1]);
        $hide = $this->faq(['question' => 'Domanda da nascondere?', 'sort_order' => 2]);

        $this->assertCount(2, FaqChat::items('it'));

        $this->actingAs($this->admin())->post(route('admin.faqs.toggle', $hide))->assertRedirect();

        $this->assertSame(['Domanda visibile?'], array_column(FaqChat::items('it'), 'q'));
        $this->assertTrue($keep->fresh()->is_active);
    }

    public function test_reorder_changes_the_chat_order(): void
    {
        $this->activeLocales(['it']);
        $a = $this->faq(['question' => 'Prima?', 'sort_order' => 0]);
        $b = $this->faq(['question' => 'Seconda?', 'sort_order' => 1]);

        $this->assertSame(['Prima?', 'Seconda?'], array_column(FaqChat::items('it'), 'q'));

        $this->actingAs($this->admin())
            ->postJson(route('admin.faqs.reorder'), ['order' => [$b->id, $a->id]])
            ->assertOk();

        // La cache viene svuotata anche dal riordino (update di massa).
        $this->assertSame(['Seconda?', 'Prima?'], array_column(FaqChat::items('it'), 'q'));
    }

    public function test_answer_markup_cannot_break_out_of_the_page(): void
    {
        $this->activeLocales(['it']);
        $this->faq(['answer' => '</script><script>alert(1)</script><img src=x onerror=alert(2)>']);

        $html = $this->home()->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror', $html);
    }

    public function test_validation_limits_lengths(): void
    {
        $this->actingAs($this->admin())->post(route('admin.faqs.store'), [
            'question' => '',
            'answer' => str_repeat('a', Faq::ANSWER_MAX_LENGTH + 1),
        ])->assertSessionHasErrors(['question', 'answer']);

        $this->assertSame(0, Faq::count());
    }

    public function test_delete_removes_the_question_from_the_chat(): void
    {
        $this->activeLocales(['it']);
        $faq = $this->faq();
        $this->assertCount(1, FaqChat::items('it'));

        $this->actingAs($this->admin())->delete(route('admin.faqs.destroy', $faq))->assertRedirect(route('admin.faqs.index'));

        $this->assertSame([], FaqChat::items('it'));
    }

    public function test_customers_cannot_manage_faqs(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'email_verified_at' => now()]);

        $this->actingAs($customer)->get(route('admin.faqs.index'))->assertStatus(403);
        $this->actingAs($customer)->post(route('admin.faqs.store'), ['question' => 'x?', 'answer' => 'y'])->assertStatus(403);
        $this->assertSame(0, Faq::count());
    }

    public function test_operator_link_uses_the_business_whatsapp_number(): void
    {
        $this->activeLocales(['it'], ['whatsapp_number' => '+39 333 123 4567']);
        $this->faq();

        $this->home()->assertOk()
            ->assertSee('https:\/\/wa.me\/393331234567', false)
            ->assertSee(__('faq_chat.operator_cta', [], 'it'));
    }
}
