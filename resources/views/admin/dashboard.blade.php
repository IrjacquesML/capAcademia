<x-layouts.admin title="Tableau de bord">
    <section class="relative mb-5 overflow-hidden rounded-3xl bg-gradient-to-br from-indigo-950 via-indigo-800 to-indigo-600 p-5 text-white shadow-lift sm:mb-8 sm:p-8">
        <div aria-hidden="true" class="pointer-events-none absolute -right-16 -top-20 h-64 w-64 rounded-full bg-gold-400/25 blur-3xl"></div>
        <div class="relative">
            <p class="inline-flex rounded-full bg-white/10 px-3 py-1 text-xs font-semibold uppercase tracking-wider text-gold-200 ring-1 ring-white/15">{{ $user->roleLabel() }}</p>
            <h1 class="mt-3 text-2xl font-extrabold text-white sm:text-3xl">Administration CapAcademia</h1>
            <p class="mt-2 max-w-2xl text-sm text-indigo-100 sm:text-base">
                {{ $user->isSuperAdmin()
                    ? 'Vous gérez toute la plateforme : facultés, utilisateurs, cours et imports Word.'
                    : 'Vous gérez les utilisateurs (étudiants et enseignants) et les cours de votre périmètre.' }}
            </p>
        </div>
    </section>

    <div class="mb-5 grid grid-cols-2 gap-2 sm:mb-8 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4">
        <div class="flex min-w-0 items-center gap-3 rounded-2xl border bg-white p-4 sm:gap-4 sm:p-5">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-700"><x-icon name="building" class="h-5 w-5" /></span>
            <div class="min-w-0">
                <p class="text-2xl font-extrabold tabular-nums text-indigo-950">{{ $stats['faculties'] }}</p>
                <p class="truncate text-xs font-medium text-slate-500 sm:text-sm">Facultés</p>
            </div>
        </div>
        <div class="flex min-w-0 items-center gap-3 rounded-2xl border bg-white p-4 sm:gap-4 sm:p-5">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-sky-50 text-sky-700"><x-icon name="users" class="h-5 w-5" /></span>
            <div class="min-w-0">
                <p class="text-2xl font-extrabold tabular-nums text-indigo-950">{{ $stats['users'] }}</p>
                <p class="truncate text-xs font-medium text-slate-500 sm:text-sm">Utilisateurs</p>
            </div>
        </div>
        <div class="flex min-w-0 items-center gap-3 rounded-2xl border bg-white p-4 sm:gap-4 sm:p-5">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700"><x-icon name="book" class="h-5 w-5" /></span>
            <div class="min-w-0">
                <p class="text-2xl font-extrabold tabular-nums text-indigo-950">{{ $stats['courses'] }}</p>
                <p class="truncate text-xs font-medium text-slate-500 sm:text-sm">Cours</p>
            </div>
        </div>
        <div class="flex min-w-0 items-center gap-3 rounded-2xl border bg-white p-4 sm:gap-4 sm:p-5">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gold-50 text-gold-700"><x-icon name="chart" class="h-5 w-5" /></span>
            <div class="min-w-0">
                <p class="text-2xl font-extrabold tabular-nums text-indigo-950">{{ $stats['published'] }}</p>
                <p class="truncate text-xs font-medium text-slate-500 sm:text-sm">Cours publiés</p>
            </div>
        </div>
    </div>

    <div class="mb-6 grid grid-cols-3 gap-2 sm:mb-8 sm:flex sm:flex-wrap sm:gap-3">
        <a href="{{ route('admin.courses.create') }}"
           class="flex aspect-square min-w-0 flex-col items-center justify-center gap-2 rounded-2xl bg-indigo-700 p-2 text-center text-[11px] font-medium leading-tight text-white shadow-sm hover:bg-indigo-800 sm:aspect-auto sm:min-h-11 sm:flex-row sm:px-4 sm:py-2 sm:text-sm">
            <x-icon name="plus" class="h-6 w-6 sm:h-4 sm:w-4" />
            Nouveau cours
        </a>
        <a href="{{ route('admin.courses.ai.create') }}"
           class="flex aspect-square min-w-0 flex-col items-center justify-center gap-2 rounded-2xl bg-gradient-to-br from-violet-600 to-indigo-700 p-2 text-center text-[11px] font-semibold leading-tight text-white shadow-sm hover:from-violet-700 hover:to-indigo-800 sm:aspect-auto sm:min-h-11 sm:flex-row sm:px-4 sm:py-2 sm:text-sm">
            <span aria-hidden="true" class="text-lg leading-none sm:text-base">✨</span>
            Créer avec l’IA
        </a>
        <a href="{{ route('admin.courses.import') }}"
           class="flex aspect-square min-w-0 flex-col items-center justify-center gap-2 rounded-2xl border border-indigo-200 bg-indigo-50 p-2 text-center text-[11px] font-medium leading-tight text-indigo-800 shadow-sm hover:border-indigo-400 sm:aspect-auto sm:min-h-11 sm:flex-row sm:px-4 sm:py-2 sm:text-sm">
            <x-icon name="import" class="h-6 w-6 sm:h-4 sm:w-4" />
            Importer un Word
        </a>
        <a href="{{ route('admin.courses.import.template') }}"
           class="flex aspect-square min-w-0 flex-col items-center justify-center gap-2 rounded-2xl border border-slate-200 bg-white p-2 text-center text-[11px] font-medium leading-tight text-slate-800 shadow-sm hover:border-indigo-300 sm:aspect-auto sm:min-h-11 sm:flex-row sm:px-4 sm:py-2 sm:text-sm">
            <x-icon name="download" class="h-6 w-6 sm:h-4 sm:w-4" />
            Modèle Word
        </a>
        <a href="{{ route('admin.users.create') }}"
           class="flex aspect-square min-w-0 flex-col items-center justify-center gap-2 rounded-2xl border border-slate-200 bg-white p-2 text-center text-[11px] font-medium leading-tight text-slate-800 shadow-sm hover:border-indigo-300 sm:aspect-auto sm:min-h-11 sm:flex-row sm:px-4 sm:py-2 sm:text-sm">
            <x-icon name="users" class="h-6 w-6 sm:h-4 sm:w-4" />
            Nouvel utilisateur
        </a>
        @if ($user->isSuperAdmin())
            <a href="{{ route('admin.faculties.create') }}"
               class="flex aspect-square min-w-0 flex-col items-center justify-center gap-2 rounded-2xl border border-slate-200 bg-white p-2 text-center text-[11px] font-medium leading-tight text-slate-800 shadow-sm hover:border-indigo-300 sm:aspect-auto sm:min-h-11 sm:flex-row sm:px-4 sm:py-2 sm:text-sm">
                <x-icon name="building" class="h-6 w-6 sm:h-4 sm:w-4" />
                Nouvelle faculté
            </a>
            <a href="{{ route('admin.options.create') }}"
               class="flex aspect-square min-w-0 flex-col items-center justify-center gap-2 rounded-2xl border border-slate-200 bg-white p-2 text-center text-[11px] font-medium leading-tight text-slate-800 shadow-sm hover:border-indigo-300 sm:aspect-auto sm:min-h-11 sm:flex-row sm:px-4 sm:py-2 sm:text-sm">
                <x-icon name="plus" class="h-6 w-6 sm:h-4 sm:w-4" />
                Nouvelle option
            </a>
            <a href="{{ route('admin.promotions.create') }}"
               class="flex aspect-square min-w-0 flex-col items-center justify-center gap-2 rounded-2xl border border-slate-200 bg-white p-2 text-center text-[11px] font-medium leading-tight text-slate-800 shadow-sm hover:border-indigo-300 sm:aspect-auto sm:min-h-11 sm:flex-row sm:px-4 sm:py-2 sm:text-sm">
                <x-icon name="plus" class="h-6 w-6 sm:h-4 sm:w-4" />
                Nouveau niveau
            </a>
        @endif
    </div>

    <div class="mb-8">
        <div class="mb-3 flex items-center justify-between sm:mb-4">
            <h2 class="text-lg font-bold text-indigo-950">Derniers mouvements</h2>
            <a href="{{ route('admin.notifications.index') }}" class="text-sm text-indigo-700">Tout voir</a>
        </div>

        <div class="overflow-hidden rounded-2xl border bg-white">
            @forelse ($latestActivity as $event)
                <a href="{{ $event->user ? route('admin.users.audit', $event->user) : route('admin.notifications.index') }}"
                   class="block border-b px-4 py-3 last:border-b-0 hover:bg-slate-50">
                    <p class="text-sm font-medium">{{ $event->user?->name ?? 'Utilisateur' }} · {{ $event->action->label() }}</p>
                    <p class="mt-0.5 line-clamp-2 text-xs text-slate-500">{{ $event->description() }}</p>
                    <p class="mt-1 text-[11px] text-slate-400">{{ $event->created_at?->format('d/m/Y H:i') }}</p>
                </a>
            @empty
                <p class="px-4 py-8 text-center text-sm text-slate-500">
                    Aucune notification pour le moment. Les chapitres lus et les interrogations terminées apparaîtront ici.
                </p>
            @endforelse
        </div>
    </div>

    <h2 class="mb-3 text-lg font-bold text-indigo-950 sm:mb-4">Derniers cours</h2>

    <div class="grid grid-cols-2 gap-3 sm:hidden">
        @forelse ($latestCourses as $course)
            <a href="{{ route('admin.courses.show', $course) }}"
               class="flex aspect-square min-w-0 flex-col items-center justify-center rounded-2xl border border-slate-200 bg-white p-3 text-center shadow-sm hover:border-indigo-300">
                <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-700">
                    <x-icon name="book" class="h-5 w-5" />
                </span>
                <p class="mt-3 line-clamp-2 text-sm font-medium leading-tight">{{ $course->title }}</p>
                <p class="mt-1 line-clamp-2 text-[11px] leading-tight text-slate-500">
                    {{ $course->faculty->name }} · {{ $course->option->name }}
                </p>
                <p class="mt-1 text-[11px] font-medium {{ $course->is_published ? 'text-emerald-700' : 'text-amber-700' }}">
                    {{ $course->is_published ? 'Publié' : 'Brouillon' }}
                </p>
            </a>
        @empty
            <p class="col-span-2 rounded-2xl border border-dashed bg-white p-8 text-center text-slate-500">
                Aucun cours pour le moment. Créez-en un ou importez un fichier Word.
            </p>
        @endforelse
    </div>

    <div class="hidden sm:block">
        @forelse ($latestCourses as $course)
            <a href="{{ route('admin.courses.show', $course) }}"
               class="mb-3 block rounded-xl border bg-white p-5 hover:border-indigo-300">
                <p class="font-medium">{{ $course->title }}</p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $course->faculty->name }} · {{ $course->option->name }} · Niveau {{ $course->promotion->name }}
                    · {{ $course->is_published ? 'Publié' : 'Brouillon' }}
                </p>
            </a>
        @empty
            <p class="rounded-2xl border-2 border-dashed border-slate-200 bg-white/60 p-8 text-center text-slate-500">
                Aucun cours pour le moment. Créez-en un ou importez un fichier Word.
            </p>
        @endforelse
    </div>
</x-layouts.admin>
