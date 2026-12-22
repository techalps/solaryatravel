{{-- Stato della partenza rispetto al minimo partecipanti, prima e dopo il
     pagamento. Variabile richiesta: $booking. --}}
@php
    $depStatus = app(\App\Services\DepartureConfirmationService::class)->statusForBooking($booking);
@endphp
@if($depStatus && $depStatus['required'])
    @if($depStatus['confirmed'])
        <div class="alert border-0 rounded-3 mb-30" style="background:rgba(22,163,74,.08);color:#166534">
            <i class="fa-solid fa-circle-check me-1"></i>
            <strong>{{ __('tours.booking.departure_confirmed') }}.</strong> {{ __('tours.booking.departure_confirmed_hint') }}
        </div>
    @else
        @php
            $waLink = \App\Support\WhatsApp::businessLink(__('tours.booking.departure_whatsapp_message', [
                'tour' => $booking->tour ? tdb($booking->tour, 'name') : '',
                'date' => $booking->departure->departure_date->format('d/m/Y'),
                'time' => \Carbon\Carbon::parse($booking->departure->start_time)->format('H:i'),
            ]));
        @endphp
        <div class="alert border-0 rounded-3 mb-30" style="background:rgba(245,158,11,.1);color:#92400e">
            <strong class="d-block mb-1"><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ __('tours.booking.departure_not_guaranteed') }}</strong>
            <span class="d-block mb-2">{{ \App\Support\Settings::minParticipantsNotice($depStatus['minimum']) }}</span>
            @if($waLink)
                <a href="{{ $waLink }}" target="_blank" rel="noopener" class="btn btn-sm rounded-pill fw-semibold" style="background:#25D366;color:#fff">
                    <i class="fa-brands fa-whatsapp me-1"></i>{{ __('tours.booking.departure_whatsapp_cta') }}
                </a>
            @endif
        </div>
    @endif
@endif
