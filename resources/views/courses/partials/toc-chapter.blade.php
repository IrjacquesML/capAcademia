{{--
    Entrée de sommaire d'un chapitre.
    - Sans intertitres : un lien direct vers le chapitre.
    - Avec intertitres : toucher le titre DÉPLIE la liste (sur téléphone, un titre à la fois lien et
      dépliant ne se déplie jamais au doigt) ; la première entrée mène au début du chapitre.
--}}
@php $sections = collect($chapter->readable()['headings'])->where('level', 3)->values(); @endphp
<li>
    @if ($sections->isEmpty())
        <a href="#chapitre-{{ $chapter->id }}" class="toc-link block py-0.5 ps-5 text-slate-800 hover:text-indigo-700 hover:underline"><span data-toc-done="{{ $chapter->id }}">{{ $chapter->is_done ? '✓ ' : '' }}</span>{{ $chapter->title }}</a>
    @else
        <details class="group/ch">
            <summary class="toc-link flex cursor-pointer list-none items-start gap-2 py-0.5 text-slate-800 hover:text-indigo-700">
                <span aria-hidden="true" class="mt-1 inline-block shrink-0 text-xs text-indigo-400 transition-transform group-open/ch:rotate-90">▸</span>
                <span class="min-w-0 flex-1"><span data-toc-done="{{ $chapter->id }}">{{ $chapter->is_done ? '✓ ' : '' }}</span>{{ $chapter->title }}</span>
                <span class="shrink-0 text-xs text-slate-400">{{ $sections->count() }}</span>
            </summary>
            <ol class="mb-1 ms-5 mt-1 space-y-0.5 border-s ps-3 text-sm">
                <li><a href="#chapitre-{{ $chapter->id }}" class="toc-link block py-0.5 font-medium text-indigo-700 hover:underline">↳ Début du chapitre</a></li>
                @foreach ($sections as $heading)
                    <li><a href="#{{ $heading['id'] }}" class="toc-link block py-0.5 text-slate-600 hover:text-indigo-700 hover:underline">{{ $heading['text'] }}</a></li>
                @endforeach
            </ol>
        </details>
    @endif
</li>
