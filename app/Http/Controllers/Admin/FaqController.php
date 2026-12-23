<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Faq;
use App\Support\FaqChat;
use App\Support\Locales;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Gestione delle domande frequenti mostrate nella chat del sito.
 */
class FaqController extends Controller
{
    public function index(): View
    {
        $faqs = Faq::ordered()->get();

        return view('admin.faqs.index', [
            'faqs' => $faqs,
            'chatEnabled' => FaqChat::enabled(),
            'translatableLocales' => Locales::translatable(),
        ]);
    }

    public function create(): View
    {
        return view('admin.faqs.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);
        // Le nuove domande vanno in fondo alla lista.
        $validated['sort_order'] = (int) Faq::max('sort_order') + 1;

        $faq = Faq::create($validated);

        // Le traduzioni si compilano accanto al testo italiano già salvato.
        $message = Locales::translatable() !== []
            ? 'Domanda creata. Ora puoi aggiungere le traduzioni qui sotto.'
            : 'Domanda creata.';

        return redirect()->route('admin.faqs.edit', $faq)->with('success', $message);
    }

    public function edit(Faq $faq): View
    {
        return view('admin.faqs.edit', compact('faq'));
    }

    public function update(Request $request, Faq $faq): RedirectResponse
    {
        $faq->fill($this->validated($request));

        // Traduzioni di domanda e risposta per le lingue attive. Un campo vuoto
        // significa "usa l'italiano".
        $request->validate([
            'translations' => 'nullable|array',
            'translations.*.question' => 'nullable|string|max:255',
            'translations.*.answer' => 'nullable|string|max:'.Faq::ANSWER_MAX_LENGTH,
        ]);

        $submitted = $request->input('translations');
        if (is_array($submitted)) {
            foreach (Locales::translatable() as $locale) {
                if (isset($submitted[$locale]) && is_array($submitted[$locale])) {
                    $faq->setTranslations($locale, array_intersect_key(
                        $submitted[$locale],
                        array_flip(['question', 'answer'])
                    ));
                }
            }
        }

        $faq->save();

        return redirect()->route('admin.faqs.index')->with('success', 'Domanda aggiornata.');
    }

    public function destroy(Faq $faq): RedirectResponse
    {
        $faq->delete();

        return redirect()->route('admin.faqs.index')->with('success', 'Domanda eliminata.');
    }

    public function toggle(Faq $faq): RedirectResponse
    {
        $faq->update(['is_active' => ! $faq->is_active]);

        return back()->with('success', $faq->is_active ? 'Domanda visibile nella chat.' : 'Domanda nascosta dalla chat.');
    }

    public function reorder(Request $request): JsonResponse
    {
        $request->validate([
            'order' => 'required|array',
            'order.*' => 'integer|exists:faqs,id',
        ]);

        foreach (array_values($request->input('order')) as $position => $id) {
            Faq::whereKey($id)->update(['sort_order' => $position]);
        }

        // update() di massa non scatena gli eventi del modello.
        FaqChat::flush();

        return response()->json(['success' => true]);
    }

    /** Interruttore generale della chat sul sito. */
    public function toggleChat(Request $request): RedirectResponse
    {
        $enabled = $request->boolean('enabled');
        Settings::put([FaqChat::SETTING_KEY => $enabled]);

        return back()->with('success', $enabled ? 'Chat attivata sul sito.' : 'Chat disattivata sul sito.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'question' => 'required|string|max:255',
            'answer' => 'required|string|max:'.Faq::ANSWER_MAX_LENGTH,
            'is_active' => 'nullable|boolean',
        ]);

        $validated['is_active'] = $request->boolean('is_active');

        return $validated;
    }
}
