<x-layouts.admin :title="$user->exists ? 'Modifier l’utilisateur' : 'Nouvel utilisateur'">
    <a href="{{ route('admin.users.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline">← Utilisateurs</a>
    @if ($user->exists)
        <a href="{{ route('admin.users.audit', $user) }}" class="ml-4 text-sm text-indigo-700">Rapport d’audit</a>
    @endif
    <h1 class="mb-6 mt-3 text-2xl font-extrabold sm:text-3xl">{{ $user->exists ? 'Modifier l’utilisateur' : 'Nouvel utilisateur' }}</h1>

    <form method="POST"
          action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}"
          class="w-full max-w-lg rounded-2xl border bg-white p-5 sm:p-8">
        @csrf
        @if ($user->exists)
            @method('PUT')
        @endif

        <label class="mb-1.5 block text-sm font-semibold text-slate-700">Nom</label>
        <input name="name" value="{{ old('name', $user->name) }}" required class="mb-4 w-full rounded-xl border px-3.5 py-2.5">

        <label class="mb-1.5 block text-sm font-semibold text-slate-700">E-mail</label>
        <input type="email" name="email" value="{{ old('email', $user->email) }}" required class="mb-4 w-full rounded-xl border px-3.5 py-2.5">

        <label class="mb-1.5 block text-sm font-semibold text-slate-700">Mot de passe {{ $user->exists ? '(laisser vide pour ne pas changer)' : '' }}</label>
        <input type="password" name="password" @required(! $user->exists) minlength="8" class="mb-4 w-full rounded-xl border px-3.5 py-2.5">

        <label class="mb-1.5 block text-sm font-semibold text-slate-700">Rôle</label>
        <select name="role" id="role" required class="mb-4 w-full rounded-xl border px-3.5 py-2.5">
            @foreach ($roles as $role)
                <option value="{{ $role->value }}" @selected(old('role', $user->role?->value) === $role->value)>
                    {{ $role->label() }}
                </option>
            @endforeach
        </select>

        <x-academic-cascade
            :faculties="$faculties"
            :options-json="$optionsJson"
            :promotions="$promotions"
            :selected-faculty="old('faculty_id', $user->faculty_id ?? $actor->faculty_id)"
            :selected-option="old('option_id', $user->option_id)"
            :selected-promotion="old('promotion_id', $user->promotion_id)"
            :lock-faculty="$actor->isAdmin() && (bool) $actor->faculty_id"
            :require-option="false"
            :require-promotion="false"
        />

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
