{{--
    Enregistrement AUTOMATIQUE de la lecture d'un chapitre : aucun bouton à toucher.
    Repère invisible placé à la fin du contenu. Si le chapitre est enveloppé d'un bloc [data-read-zone], c'est
    ce bloc qui est surveillé : dès qu'une partie du chapitre reste à l'écran DWELL_MS, il compte comme lu.
    Sinon, c'est la fin du chapitre qui doit rester visible. La lecture est envoyée en arrière-plan et la
    page se met à jour :
      [data-read-status="ID"]  → « ✓ Chapitre lu »
      [data-toc-done="ID"]     → coche dans le sommaire (chapitres sans interrogation)
      [data-done-count]        → compteur « x / y chapitre(s) faits »
      [data-final-lock]        → remplacé par le lien vers l'évaluation finale quand elle s'ouvre
      [data-next-link]         → lien vers le chapitre suivant, s'il vient d'être débloqué
    Sans JavaScript, le bouton classique (<noscript>) reste disponible.
--}}
@props(['course', 'chapter', 'read' => false, 'countsAsDone' => false])

<span data-auto-read="{{ route('chapters.read', [$course, $chapter]) }}"
      data-chapter="{{ $chapter->id }}"
      data-read="{{ $read ? 1 : 0 }}"
      data-counts-as-done="{{ $countsAsDone ? 1 : 0 }}"
      aria-hidden="true" class="block h-px w-full"></span>
<noscript>
    @unless ($read)
        <form method="POST" action="{{ route('chapters.read', [$course, $chapter]) }}" class="mt-2">
            @csrf
            <input type="hidden" name="ancre" value="chapitre-{{ $chapter->id }}">
            <button class="rounded-xl border border-indigo-200 bg-white px-4 py-2 text-sm font-semibold text-indigo-700">J’ai lu ce chapitre</button>
        </form>
    @endunless
</noscript>

@once
    <script>
        (() => {
            const token = @json(csrf_token());
            const DWELL_MS = 1500; // chapitre (ou sa fin) visible pendant 1,5 s

            const markDone = (id, data) => {
                document.querySelectorAll(`[data-read-status="${id}"]`).forEach((el) => {
                    el.innerHTML = '<span class="font-semibold text-emerald-700">✓ Chapitre lu</span>';
                });
                const sentinel = document.querySelector(`[data-auto-read][data-chapter="${id}"]`);
                if (sentinel?.dataset.countsAsDone === '1') {
                    document.querySelectorAll(`[data-toc-done="${id}"]`).forEach((el) => { el.textContent = '✓ '; });
                    document.querySelectorAll('[data-done-count]').forEach((el) => { el.textContent = String(Number(el.textContent) + 1); });
                }
                const lock = document.querySelector('[data-final-lock]');
                if (lock && data.final?.unlocked) {
                    const link = document.createElement('a');
                    link.href = data.final.url;
                    link.className = 'mt-5 inline-flex min-h-12 items-center rounded-xl bg-indigo-700 px-6 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800';
                    link.textContent = 'Commencer : ' + data.final.title.toLowerCase();
                    lock.replaceWith(link);
                }
                document.querySelectorAll('[data-next-link]').forEach((el) => {
                    if (data.next_url) { el.href = data.next_url; el.hidden = false; el.style.display = ''; }
                });
            };

            const send = async (sentinel) => {
                if (sentinel.dataset.sending || sentinel.dataset.read === '1') return;
                sentinel.dataset.sending = '1';
                try {
                    const response = await fetch(sentinel.dataset.autoRead, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    if (!response.ok) throw new Error(String(response.status));
                    sentinel.dataset.read = '1';
                    markDone(sentinel.dataset.chapter, await response.json());
                } catch {
                    // Réseau indisponible : nouvel essai la prochaine fois que le chapitre sera visible.
                } finally {
                    delete sentinel.dataset.sending;
                }
            };

            const start = () => {
                const sentinels = [...document.querySelectorAll('[data-auto-read][data-read="0"]')];
                if (!sentinels.length || !('IntersectionObserver' in window)) return;
                const timers = new Map();
                const sentinelOf = new Map(); // zone surveillée → repère du chapitre
                const observer = new IntersectionObserver((entries) => entries.forEach((entry) => {
                    const zone = entry.target;
                    const el = sentinelOf.get(zone);
                    clearTimeout(timers.get(zone));
                    if (entry.isIntersecting && el.dataset.read !== '1') {
                        timers.set(zone, setTimeout(() => send(el).then(() => { if (el.dataset.read === '1') observer.unobserve(zone); }), DWELL_MS));
                    }
                }));
                sentinels.forEach((el) => {
                    const zone = el.closest('[data-read-zone]') ?? el;
                    sentinelOf.set(zone, el);
                    observer.observe(zone);
                });
            };

            document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
        })();
    </script>
@endonce
