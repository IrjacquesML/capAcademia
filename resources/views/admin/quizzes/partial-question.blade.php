@php
    $choices = array_values($question['choices'] ?? ['', '', '', '']);
    while (count($choices) < 4) {
        $choices[] = '';
    }
    $type = $question['type'] ?? 'multiple_choice';
    $correct = (string) ($question['correct'] ?? '0');
@endphp

<div data-question class="rounded-2xl border bg-white p-5 sm:p-6">
    <div class="mb-4 flex items-start justify-between gap-3">
        <p class="font-medium">Question</p>
        <button type="button" data-remove class="text-sm text-red-600">Retirer</button>
    </div>

    <label class="mb-1.5 block text-sm font-semibold text-slate-700">Énoncé</label>
    <textarea name="questions[{{ $index }}][prompt]" rows="2" required
              class="mb-4 w-full rounded-xl border px-3.5 py-2.5">{{ $question['prompt'] ?? '' }}</textarea>

    @if (! empty($question['image_url']))
        <div data-question-image class="mb-4 flex items-start gap-3">
            <input type="hidden" name="questions[{{ $index }}][image_url]" value="{{ $question['image_url'] }}">
            <img src="{{ $question['image_url'] }}" alt="Illustration de la question" class="max-h-32 rounded-lg border bg-white object-contain">
            <button type="button" class="text-sm text-red-600 hover:underline"
                    onclick="const box = this.closest('[data-question-image]'); box.querySelector('input').value = ''; box.querySelector('img').remove(); this.remove();">
                Retirer l’image
            </button>
        </div>
    @endif

    <div class="mb-4 grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1.5 block text-sm font-semibold text-slate-700">Type</label>
            <select name="questions[{{ $index }}][type]" data-type class="w-full rounded-xl border px-3.5 py-2.5">
                <option value="multiple_choice" @selected($type === 'multiple_choice')>Choix multiples</option>
                <option value="text" @selected($type === 'text')>Réponse libre</option>
            </select>
        </div>
        <div>
            <label class="mb-1.5 block text-sm font-semibold text-slate-700">Points</label>
            <input type="number" name="questions[{{ $index }}][points]" min="1" max="20"
                   value="{{ $question['points'] ?? 1 }}" class="w-full rounded-xl border px-3.5 py-2.5">
        </div>
    </div>

    <div data-mcq class="{{ $type === 'text' ? 'hidden' : '' }}">
        <p class="mb-2 text-sm text-slate-600">Propositions — cochez la bonne réponse.</p>
        @foreach ($choices as $choiceIndex => $choice)
            <label class="mb-2 flex items-center gap-2">
                <input type="radio" name="questions[{{ $index }}][correct]" value="{{ $choiceIndex }}"
                       @checked($correct === (string) $choiceIndex)>
                <input name="questions[{{ $index }}][choices][{{ $choiceIndex }}]" value="{{ $choice }}"
                       placeholder="Proposition {{ $choiceIndex + 1 }}"
                       class="w-full rounded-xl border px-3.5 py-2.5">
            </label>
        @endforeach
    </div>

    <div data-text class="{{ $type === 'text' ? '' : 'hidden' }}">
        <label class="mb-1.5 block text-sm font-semibold text-slate-700">Réponses acceptées (une par ligne)</label>
        <textarea name="questions[{{ $index }}][accepted_text]" rows="3"
                  class="w-full rounded-xl border px-3.5 py-2.5"
                  placeholder="Python&#10;python">{{ $question['accepted_text'] ?? '' }}</textarea>
    </div>
</div>
