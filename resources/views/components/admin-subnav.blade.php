@props(['items' => []])

{{--
    Onglets d'une rubrique de l'administration (ex. Utilisateurs : Comptes / Changements de classe).
    $items : liste de ['label' => …, 'route' => nom de route, 'active' => motif(s) routeIs, 'badge' => ?int]
--}}
<nav {{ $attributes->merge(['class' => 'mb-6 -mx-1 flex gap-1 overflow-x-auto border-b border-slate-200 px-1']) }} aria-label="Sous-menu">
    @foreach ($items as $item)
        @php($isActive = request()->routeIs(...(array) ($item['active'] ?? $item['route'])))
        <a href="{{ route($item['route']) }}"
           @if ($isActive) aria-current="page" @endif
           @class([
               '-mb-px inline-flex min-h-11 items-center gap-1.5 whitespace-nowrap border-b-2 px-3 py-2 text-sm',
               'border-indigo-700 font-semibold text-indigo-800' => $isActive,
               'border-transparent font-medium text-slate-500 hover:border-slate-300 hover:text-slate-800' => ! $isActive,
           ])>
            {{ $item['label'] }}
            @if (! empty($item['badge']))
                <span class="inline-flex min-w-5 items-center justify-center rounded-full bg-amber-500 px-1.5 text-[11px] font-bold text-white"
                      aria-label="{{ $item['badge'] }} en attente">{{ $item['badge'] }}</span>
            @endif
        </a>
    @endforeach
</nav>
