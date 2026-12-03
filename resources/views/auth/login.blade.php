<x-layouts.auth title="Connexion">
    <form method="POST" action="{{ route('login') }}">
        @csrf
        <h2 class="text-2xl font-extrabold tracking-tight text-indigo-950">Connexion</h2>
        <p class="mb-6 mt-1 text-sm text-slate-500">Heureux de vous revoir sur CapAcademia.</p>

        @if (session('status'))
            <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif

        <label for="email" class="mb-1.5 block text-sm font-semibold text-slate-700">E-mail</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username"
               placeholder="prenom.nom@univ.test"
               class="mb-4 min-h-12 w-full rounded-xl border px-4 py-3">

        <div class="mb-1.5 flex items-center justify-between">
            <label for="password" class="block text-sm font-semibold text-slate-700">Mot de passe</label>
            <a href="{{ route('password.request') }}" class="text-sm font-medium text-indigo-700 hover:underline">Mot de passe oublié ?</a>
        </div>
        <input id="password" type="password" name="password" required autocomplete="current-password"
               class="mb-4 min-h-12 w-full rounded-xl border px-4 py-3">

        @error('email')
            <p class="mb-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ $message }}</p>
        @enderror

        <button class="min-h-12 w-full rounded-xl bg-indigo-700 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800">
            Se connecter
        </button>

        <div class="my-6 flex items-center gap-3 text-xs uppercase tracking-wider text-slate-400">
            <span class="h-px flex-1 bg-slate-200"></span> Nouveau sur la plateforme ? <span class="h-px flex-1 bg-slate-200"></span>
        </div>

        <a href="{{ route('register') }}"
           class="flex min-h-12 w-full items-center justify-center rounded-xl border-2 border-indigo-100 font-semibold text-indigo-800 hover:border-indigo-300 hover:bg-indigo-50">
            Créer un compte étudiant
        </a>
    </form>
</x-layouts.auth>
