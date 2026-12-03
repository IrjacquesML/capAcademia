<x-layouts.admin :title="$option->exists ? 'Modifier l’option' : 'Nouvelle option'">
    <a href="{{ route('admin.options.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline">← Options</a>
    <h1 class="mb-6 mt-3 text-2xl font-extrabold sm:text-3xl">{{ $option->exists ? 'Modifier l’option' : 'Nouvelle option' }}</h1>

    <form method="POST"
          action="{{ $option->exists ? route('admin.options.update', $option) : route('admin.options.store') }}"
          class="w-full max-w-lg rounded-2xl border bg-white p-5 sm:p-8">
        @csrf
        @if ($option->exists)
            @method('PUT')
        @endif

        <label class="mb-1.5 block text-sm font-semibold text-slate-700">Faculté</label>
        <select name="faculty_id" required class="mb-4 w-full rounded-xl border px-3.5 py-2.5">
            @foreach ($faculties as $faculty)
                <option value="{{ $faculty->id }}" @selected((string) old('faculty_id', $option->faculty_id) === (string) $faculty->id)>
                    {{ $faculty->name }}
                </option>
            @endforeach
        </select>

        <label class="mb-1.5 block text-sm font-semibold text-slate-700">Nom</label>
        <input name="name" value="{{ old('name', $option->name) }}" required class="mb-6 w-full rounded-lg border px-3 py-2">

        @if ($errors->any())
            <ul class="mb-4 list-disc rounded-xl border border-red-200 bg-red-50 py-3 pe-3 ps-8 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <button class="min-h-12 w-full rounded-xl bg-indigo-700 px-6 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800 sm:w-auto">Enregistrer</button>
    </form>
</x-layouts.admin>
