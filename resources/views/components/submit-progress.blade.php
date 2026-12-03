@props(['label' => 'Enregistrement en cours…', 'color' => 'bg-indigo-600'])

{{--
    Barre de progression affichée pendant l'envoi d'un formulaire.
    Placez ce composant DANS le <form> ; le script du layout admin l'affiche à la soumission.
--}}
<div data-submit-progress hidden {{ $attributes->merge(['class' => 'mb-4']) }} aria-live="polite">
    <p class="mb-2 text-sm font-medium text-slate-600">{{ $label }}</p>
    <div class="h-2 overflow-hidden rounded-full bg-slate-200" role="progressbar" aria-label="{{ $label }}">
        <div class="submit-progress-indeterminate h-full w-1/3 rounded-full {{ $color }}"></div>
    </div>
</div>
