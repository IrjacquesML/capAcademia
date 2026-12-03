{{-- Pied de page : textes et coordonnées définis par le super administrateur (Paramètres). --}}
@props(['light' => false])

@php
    $settings = app(\App\Support\PlatformSettings::class);
    $contacts = array_filter([
        'email' => $settings->string('contact_email'),
        'phone' => $settings->string('contact_phone'),
        'whatsapp' => $settings->string('contact_whatsapp'),
        'address' => $settings->string('contact_address'),
    ]);
    $muted = $light ? 'text-indigo-200' : 'text-slate-500';
    $link = $light ? 'text-white hover:underline' : 'text-indigo-700 hover:underline';
@endphp

<footer {{ $attributes->class(['text-center text-xs leading-relaxed sm:text-sm', $muted]) }}>
    @if ($settings->string('footer_text') !== '')
        <p class="whitespace-pre-line">{{ $settings->string('footer_text') }}</p>
    @endif
    @if ($contacts !== [])
        <p class="mt-1 flex flex-wrap items-center justify-center gap-x-3 gap-y-1">
            @isset($contacts['email'])
                <a href="mailto:{{ $contacts['email'] }}" class="{{ $link }}">{{ $contacts['email'] }}</a>
            @endisset
            @isset($contacts['phone'])
                <a href="tel:{{ preg_replace('/[^+0-9]/', '', $contacts['phone']) }}" class="{{ $link }}">{{ $contacts['phone'] }}</a>
            @endisset
            @isset($contacts['whatsapp'])
                <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $contacts['whatsapp']) }}" target="_blank" rel="noopener" class="{{ $link }}">WhatsApp : {{ $contacts['whatsapp'] }}</a>
            @endisset
            @isset($contacts['address'])
                <span>{{ $contacts['address'] }}</span>
            @endisset
        </p>
    @endif
    <p class="mt-1 flex flex-wrap items-center justify-center gap-x-3 gap-y-1">
        <span>© {{ now()->year }} {{ $settings->name() }}</span>
        <a href="{{ route('privacy') }}" class="{{ $link }}">Confidentialité</a>
        @if ($settings->string('footer_credit') !== '')
            <span>{{ $settings->string('footer_credit') }}</span>
        @endif
    </p>
</footer>
