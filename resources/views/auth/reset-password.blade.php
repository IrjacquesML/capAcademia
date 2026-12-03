<x-layouts.auth title="Nouveau mot de passe" heading="Nouveau mot de passe" tagline="Choisissez un mot de passe d’au moins 8 caractères.">
    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <h2 class="mb-6 text-2xl font-extrabold tracking-tight text-indigo-950">Choisir un nouveau mot de passe</h2>

        <label for="email" class="mb-1.5 block text-sm font-semibold text-slate-700">E-mail</label>
        <input id="email" type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="email"
               class="mb-4 min-h-12 w-full rounded-xl border px-4 py-3">

        <label for="password" class="mb-1.5 block text-sm font-semibold text-slate-700">Nouveau mot de passe</label>
        <input id="password" type="password" name="password" required minlength="8" autocomplete="new-password"
               class="mb-4 min-h-12 w-full rounded-xl border px-4 py-3">

        <label for="password_confirmation" class="mb-1.5 block text-sm font-semibold text-slate-700">Confirmer le mot de passe</label>
        <input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"
               class="mb-4 min-h-12 w-full rounded-xl border px-4 py-3">

        @if ($errors->any())
            <ul class="mb-4 list-disc rounded-xl border border-red-200 bg-red-50 py-3 pe-3 ps-8 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <button class="min-h-12 w-full rounded-xl bg-indigo-700 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800">
            Réinitialiser le mot de passe
        </button>
    </form>
</x-layouts.auth>
