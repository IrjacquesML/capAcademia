<x-layouts.auth title="Mot de passe oublié" heading="Un oubli, ça arrive" tagline="Recevez un lien sécurisé par e-mail pour choisir un nouveau mot de passe.">
    <form method="POST" action="{{ route('password.email') }}">
        @csrf
        <h2 class="mb-2 text-2xl font-extrabold tracking-tight text-indigo-950">Mot de passe oublié</h2>
        <p class="mb-6 text-sm text-slate-600">Saisissez l’adresse e-mail associée à votre compte pour recevoir un lien de réinitialisation.</p>

        @if (session('status'))
            <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif

        <label for="email" class="mb-1.5 block text-sm font-semibold text-slate-700">E-mail</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"
               class="mb-4 min-h-12 w-full rounded-xl border px-4 py-3">
        @error('email')
            <p class="mb-4 text-sm text-red-600">{{ $message }}</p>
        @enderror

        <button class="min-h-12 w-full rounded-xl bg-indigo-700 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800">
            Envoyer le lien
        </button>
        <p class="mt-5 text-center text-sm">
            <a href="{{ route('login') }}" class="font-medium text-indigo-700 hover:underline">Retour à la connexion</a>
        </p>
    </form>
</x-layouts.auth>
