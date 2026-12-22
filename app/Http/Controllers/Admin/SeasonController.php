<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Season;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Stagioni dei report: elenco (archivio) e modifica di nome, inizio e fine.
 * Le stagioni non si sovrappongono; quelle mancanti si creano da sole con la
 * regola di default (1/11 → 31/10).
 */
class SeasonController extends Controller
{
    public function index(): View
    {
        // Garantisce anche la stagione successiva, così si può già impostarla.
        Season::forDate(Season::current()->end_date->copy()->addDay());

        return view('admin.reports.seasons', [
            'seasons' => Season::archive()->sortByDesc('start_date')->values(),
        ]);
    }

    public function update(Request $request, Season $season): RedirectResponse
    {
        $data = $this->validated($request, $season);
        $season->update($data);

        return redirect()->route('admin.reports.seasons')->with('success', 'Stagione "'.$season->name.'" aggiornata.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $season = Season::create($data);

        return redirect()->route('admin.reports.seasons')->with('success', 'Stagione "'.$season->name.'" creata.');
    }

    private function validated(Request $request, ?Season $season = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:60',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
        ], [
            'end_date.after' => 'La fine deve essere dopo l\'inizio.',
        ]);

        $start = Carbon::parse($data['start_date'])->toDateString();
        $end = Carbon::parse($data['end_date'])->toDateString();

        $overlap = Season::query()
            ->when($season, fn ($q) => $q->whereKeyNot($season->id))
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->first();
        if ($overlap) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'start_date' => 'Le date si sovrappongono a "'.$overlap->name.'" ('
                    .$overlap->start_date->format('d/m/Y').' → '.$overlap->end_date->format('d/m/Y').'). Modifica prima quella.',
            ]);
        }

        return ['name' => $data['name'], 'start_date' => $start, 'end_date' => $end];
    }
}
