{{-- The setup QR code for a new tablet, read at its first "Welcome" screen (6 taps open the reader). --}}
<div class="flex flex-col items-start gap-4 sm:flex-row">
    <img src="{{ $qr }}" alt="Cod QR pentru configurarea tabletei" width="320" height="320"
         class="rounded-lg border border-gray-200 bg-white p-2 dark:border-white/10" style="image-rendering: pixelated">
    <div class="space-y-2 text-sm">
        <p>Cod de asociere (pentru configurarea cu adb sau dacă tableta îl cere):</p>
        <p class="text-3xl font-bold tracking-widest">{{ $code }}</p>
        @if ($until)
            <p class="text-gray-500">Codul QR și codul de asociere sunt bune până la {{ \Illuminate\Support\Carbon::createFromTimestamp($until)->timezone(config('app.timezone'))->format('d.m.Y H:i') }}, pentru o singură tabletă.</p>
        @endif
        <p class="text-gray-500">Codul QR conține parola Wi-Fi scrisă mai sus: nu-l fotografia și nu-l trimite mai departe.</p>
    </div>
</div>
