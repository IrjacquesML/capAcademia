<x-layouts.admin title="Suivi de l’import">
    <a href="{{ route('admin.courses.import') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline">← Importer un autre fichier</a>
    <h1 class="mb-2 mt-3 text-2xl font-extrabold sm:text-3xl">Suivi de l’import</h1>
    <p class="mb-6 text-slate-600">Fichier : <strong>{{ $import->original_name }}</strong></p>

    @if (! $import->isFinished())
        <noscript><meta http-equiv="refresh" content="5"></noscript>
        <div data-import-status data-url="{{ route('admin.courses.import.status', $import) }}"
             class="mb-6 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-4 text-sm text-indigo-900" aria-live="polite">
            <p class="mb-2 font-semibold" data-import-label>
                {{ $import->status === \App\Models\CourseImport::PROCESSING
                    ? 'Création du cours, des chapitres et des banques de questions…'
                    : 'En attente de traitement…' }}
            </p>
            <div class="h-3 overflow-hidden rounded-full bg-indigo-200">
                <div role="progressbar" aria-label="Import en cours" class="import-progress-bar h-full w-full rounded-full bg-indigo-600"></div>
            </div>
            <p class="mt-2">Cette page se met à jour toute seule ; vous pouvez la quitter, l’import continue.</p>
            <p data-import-stalled @class(['mt-2 rounded-lg bg-amber-100 px-3 py-2 text-amber-900', 'hidden' => ! $import->toStatusPayload()['stalled']])>
                L’import n’a pas encore démarré. Vérifiez que la file d’attente tourne
                (<code>php artisan queue:work</code>, ou double-cliquez sur <code>demarrer.bat</code>).
            </p>
        </div>
        <style>
            .import-progress-bar { background-image: linear-gradient(45deg, rgba(255,255,255,.25) 25%, transparent 25%, transparent 50%, rgba(255,255,255,.25) 50%, rgba(255,255,255,.25) 75%, transparent 75%); background-size: 1rem 1rem; animation: import-stripes 1s linear infinite; }
            @keyframes import-stripes { to { background-position: 1rem 0; } }
            @media (prefers-reduced-motion: reduce) { .import-progress-bar { animation: none; } }
        </style>
        <script>
            (() => {
                const box = document.querySelector('[data-import-status]');
                if (!box) return;
                let status = @json($import->status);

                const refresh = async () => {
                    try {
                        const response = await fetch(box.dataset.url, { headers: { Accept: 'application/json' } });
                        if (!response.ok) return;
                        const p = await response.json();

                        // Terminé (ou en échec) : on recharge pour afficher le résultat et le rapport rendus par le serveur.
                        if (p.status === 'completed' || p.status === 'failed') {
                            window.location.reload();
                            return;
                        }

                        if (p.status !== status) {
                            status = p.status;
                            box.querySelector('[data-import-label]').textContent = status === 'processing'
                                ? 'Création du cours, des chapitres et des banques de questions…'
                                : 'En attente de traitement…';
                        }
                        box.querySelector('[data-import-stalled]').classList.toggle('hidden', !p.stalled);
                    } catch {
                        // Réseau momentanément indisponible : on réessaiera au prochain tour.
                    }
                };

                setInterval(refresh, 2000);
            })();
        </script>
    @elseif ($import->status === \App\Models\CourseImport::COMPLETED)
        <div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-4 text-sm text-emerald-900">
            <p class="font-semibold">Cours importé : {{ $import->chapters_count }} chapitre(s), {{ $import->questions_count }} question(s).</p>
            @if ($import->course_id)
                <a href="{{ route('admin.courses.show', $import->course_id) }}"
                   class="mt-3 inline-flex items-center rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white hover:bg-emerald-800">
                    Ouvrir le cours
                </a>
            @endif
        </div>
    @else
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-4 text-sm text-red-800">
            <p class="font-semibold">L’import a échoué : aucun cours n’a été créé.</p>
            <p class="mt-1">{{ $import->error }}</p>
        </div>
    @endif

    @if (($import->report ?? []) !== [])
        <div class="rounded-xl border bg-white p-6 text-sm">
            <p class="mb-3 font-semibold text-slate-900">
                {{-- Un PDF produit surtout des remarques (sommaire ignoré, découpage retenu), pas des rejets. --}}
                @if ($import->rows_rejected > 0)
                    Rapport : {{ $import->rows_rejected }} ligne(s) ou question(s) ignorée(s)
                @else
                    Rapport d’import
                @endif
            </p>
            <ul class="list-disc space-y-1 ps-5 text-slate-700">
                @foreach ($import->report as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ul>
        </div>
    @endif
</x-layouts.admin>
