{{-- Stato della partenza rispetto al minimo partecipanti (email al cliente).
     Variabile richiesta: $booking. Niente se il tour non prevede un minimo. --}}
@php
    $depStatus = app(\App\Services\DepartureConfirmationService::class)->statusForBooking($booking);
@endphp
@if($depStatus && $depStatus['required'])
    @if($depStatus['confirmed'])
        <div style="background:#f0fdf4;border-left:4px solid #16a34a;padding:14px;border-radius:6px;margin-top:14px;">
            <p style="margin:0;font-size:13px;color:#166534;line-height:1.6;">
                <strong>✓ {{ __('tours.booking.departure_confirmed') }}.</strong> {{ __('tours.booking.departure_confirmed_hint') }}
            </p>
        </div>
    @else
        @php
            $waLink = \App\Support\WhatsApp::businessLink(__('tours.booking.departure_whatsapp_message', [
                'tour' => $booking->tour ? tdb($booking->tour, 'name') : '',
                'date' => $booking->departure->departure_date->format('d/m/Y'),
                'time' => \Carbon\Carbon::parse($booking->departure->start_time)->format('H:i'),
            ]));
        @endphp
        <div style="background:#fff8e6;border-left:4px solid #f59e0b;padding:14px;border-radius:6px;margin-top:14px;">
            <p style="margin:0 0 6px 0;font-size:13px;color:#78350f;line-height:1.6;"><strong>{{ __('tours.booking.departure_not_guaranteed') }}</strong></p>
            <p style="margin:0;font-size:13px;color:#78350f;line-height:1.6;">
                {{ \App\Support\Settings::minParticipantsNotice($depStatus['minimum']) }}
            </p>
            @if($waLink)
                <p style="margin:10px 0 0 0;font-size:13px;">
                    <a href="{{ $waLink }}" style="color:#15803d;font-weight:700;">{{ __('tours.booking.departure_whatsapp_cta') }}</a>
                </p>
            @endif
        </div>
    @endif
@endif
