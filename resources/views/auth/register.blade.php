<x-layouts.auth title="Créer un compte" heading="Rejoignez CapAcademia" tagline="Créez votre compte étudiant pour accéder à vos cours.">
    <form method="POST" action="{{ route('register') }}">
        @csrf
        <h2 class="text-2xl font-extrabold tracking-tight text-indigo-950">Créer un compte étudiant</h2>
        <p class="mb-6 mt-1 text-sm text-slate-500">Choisissez votre faculté, votre option et votre niveau pour accéder à vos cours.</p>

        <label for="name" class="mb-1.5 block text-sm font-semibold text-slate-700">Nom complet</label>
        <input id="name" type="text" name="name" value="{{ old('name') }}" required autocomplete="name"
               class="mb-4 min-h-12 w-full rounded-xl border px-4 py-3">

        <label for="email" class="mb-1.5 block text-sm font-semibold text-slate-700">E-mail</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"
               class="mb-4 min-h-12 w-full rounded-xl border px-4 py-3">

        <label for="password" class="mb-1.5 block text-sm font-semibold text-slate-700">Mot de passe</label>
        <input id="password" type="password" name="password" required minlength="8" autocomplete="new-password"
               class="mb-4 min-h-12 w-full rounded-xl border px-4 py-3">

        <label for="password_confirmation" class="mb-1.5 block text-sm font-semibold text-slate-700">Confirmer le mot de passe</label>
        <input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"
               class="mb-4 min-h-12 w-full rounded-xl border px-4 py-3">

        <x-academic-cascade
            :faculties="$faculties"
            :options-json="$optionsJson"
            :promotions="null"
            :promotions-json="$promotionsJson"
            :selected-faculty="old('faculty_id')"
            :selected-option="old('option_id')"
            :selected-promotion="old('promotion_id')"
        />

        @if ($errors->any())
            <ul class="mb-4 list-disc rounded-xl border border-red-200 bg-red-50 py-3 pe-3 ps-8 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <button class="min-h-12 w-full rounded-xl bg-indigo-700 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800">
            Créer mon compte
        </button>
        <p class="mt-4 text-center text-sm text-slate-600">
            Vous avez déjà un compte ?
            <a href="{{ route('login') }}" class="font-medium text-indigo-700 hover:underline">Se connecter</a>
        </p>
    </form>
</x-layouts.auth>
