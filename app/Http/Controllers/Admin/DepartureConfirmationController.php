<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TourDeparture;
use App\Services\DepartureConfirmationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Conferma manuale delle partenze (anche sotto il minimo partecipanti) e
 * annullamento dell'intera partenza con rimborso totale a tutti.
 */
class DepartureConfirmationController extends Controller
{
    public function __construct(private DepartureConfirmationService $service) {}

    public function confirm(TourDeparture $departure): RedirectResponse
    {
        if ($departure->isCancelled()) {
            return back()->with('error', 'La partenza è annullata: non si può confermare.');
        }
        $this->service->confirm($departure, auth()->user());

        return back()->with('success', 'Partenza confermata: i clienti non vedono più l\'avviso "partenza non garantita".');
    }

    public function unconfirm(TourDeparture $departure): RedirectResponse
    {
        $this->service->unconfirm($departure);

        return back()->with('success', 'Conferma manuale rimossa: la partenza è confermata solo se raggiunge il minimo.');
    }

    public function cancelAll(Request $request, TourDeparture $departure): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
            'confirm_text' => 'required|in:ANNULLA',
        ], [
            'confirm_text.in' => 'Per procedere scrivi ANNULLA nel campo di conferma.',
            'confirm_text.required' => 'Per procedere scrivi ANNULLA nel campo di conferma.',
        ]);

        if ($departure->isCancelled()) {
            return back()->with('error', 'La partenza è già annullata.');
        }

        $summary = $this->service->cancelAndRefundAll($departure, $validated['reason']);

        $msg = "Partenza annullata. Prenotazioni annullate: {$summary['cancelled']}, rimborsato in totale € "
            .number_format($summary['refunded'], 2, ',', '.').'. Email inviate ai clienti.';
        if ($summary['manual'] !== []) {
            $msg .= ' Rimborsi a bonifico da fare a mano: '.implode(', ', $summary['manual']).'.';
        }

        $response = back()->with('success', $msg);
        if ($summary['failed'] !== []) {
            $response->with('error', 'Da controllare: '.implode('; ', $summary['failed']));
        }

        return $response;
    }
}
