<x-layouts.app title="Mon profil">
    <section class="relative mb-6 overflow-hidden rounded-3xl bg-gradient-to-br from-indigo-900 via-indigo-800 to-indigo-600 p-6 text-white shadow-lift sm:p-8">
        <div aria-hidden="true" class="pointer-events-none absolute -right-16 -top-20 h-64 w-64 rounded-full bg-gold-400/25 blur-3xl"></div>
        <div class="relative flex items-center gap-5">
            <x-avatar :user="$user" size="h-20 w-20 text-2xl sm:h-24 sm:w-24 sm:text-3xl" />
            <div class="min-w-0">
                <h1 class="text-2xl font-extrabold text-white sm:text-3xl">Mon profil</h1>
                <p class="mt-1 truncate text-indigo-100">{{ $user->name }} · {{ $user->roleLabel() }}</p>
            </div>
        </div>
    </section>

    <section class="mb-6 rounded-2xl border bg-white p-5 sm:p-6">
        <h2 class="mb-4 font-bold text-indigo-950">Photo de profil</h2>
        <div class="flex flex-col items-start gap-4 sm:flex-row sm:items-center">
            @if ($user->profilePhotoUrl())
                <img src="{{ $user->profilePhotoUrl() }}" alt="Photo de profil de {{ $user->name }}"
                     class="h-24 w-24 rounded-full object-cover ring-4 ring-indigo-50">
            @else
                <div class="flex h-24 w-24 items-center justify-center rounded-full bg-indigo-50 text-3xl font-bold text-indigo-700 ring-4 ring-indigo-50"
                     aria-label="Aucune photo de profil">
                    {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
                </div>
            @endif
            <div>
                <form method="POST" action="{{ route('profile.photo.update') }}" enctype="multipart/form-data">
                    @csrf
                    <label for="profile-photo" class="mb-2 block text-sm font-semibold text-slate-700">Choisir une photo (JPG, PNG ou WebP, 2 Mo maximum)</label>
                    <input id="profile-photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" required
                           class="mb-3 block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-4 file:py-2 file:font-medium file:text-indigo-700">
                    @error('photo')
                        <p class="mb-3 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                    <button class="min-h-11 rounded-xl bg-indigo-700 px-4 py-2 text-sm font-semibold text-white shadow-lift hover:bg-indigo-800">
                        Enregistrer la photo
                    </button>
                </form>
                @if ($user->profile_photo_path)
                    <form method="POST" action="{{ route('profile.photo.delete') }}" class="mt-2">
                        @csrf
                        @method('DELETE')
                        <button class="text-sm text-red-700 hover:underline">Supprimer la photo</button>
                    </form>
                @endif
            </div>
        </div>
    </section>

    <h2 class="mb-3 text-lg font-bold text-indigo-950">Informations</h2>
    <dl class="divide-y overflow-hidden rounded-2xl border bg-white shadow-card">
        <div class="grid gap-1 px-5 py-4 sm:grid-cols-3">
            <dt class="text-sm font-medium text-slate-500">Nom</dt>
            <dd class="font-semibold text-indigo-950 sm:col-span-2">{{ $user->name }}</dd>
        </div>
        <div class="grid gap-1 px-5 py-4 sm:grid-cols-3">
            <dt class="text-sm font-medium text-slate-500">E-mail</dt>
            <dd class="font-medium text-slate-800 sm:col-span-2">{{ $user->email }}</dd>
        </div>
        <div class="grid gap-1 px-5 py-4 sm:grid-cols-3">
            <dt class="text-sm font-medium text-slate-500">Rôle</dt>
            <dd class="font-medium text-slate-800 sm:col-span-2">{{ $user->roleLabel() }}</dd>
        </div>
        <div class="grid gap-1 px-5 py-4 sm:grid-cols-3">
            <dt class="text-sm font-medium text-slate-500">Faculté</dt>
            <dd class="font-medium text-slate-800 sm:col-span-2">{{ $user->faculty?->name ?? '—' }}</dd>
        </div>
        <div class="grid gap-1 px-5 py-4 sm:grid-cols-3">
            <dt class="text-sm font-medium text-slate-500">Option</dt>
            <dd class="font-medium text-slate-800 sm:col-span-2">{{ $user->option?->name ?? '—' }}</dd>
        </div>
        <div class="grid gap-1 px-5 py-4 sm:grid-cols-3">
            <dt class="text-sm font-medium text-slate-500">Niveau</dt>
            <dd class="font-medium text-slate-800 sm:col-span-2">{{ $user->promotion?->name ?? '—' }}</dd>
        </div>
    </dl>

    <p class="mt-6 text-sm text-slate-500">
        Votre espace n’affiche que les cours de votre faculté, option et niveau.
    </p>

    @if ($user->isStudent())
        <section id="changer-de-classe" class="mt-8 rounded-2xl border bg-white p-5 shadow-card sm:p-6">
            <h2 class="mb-1 font-bold text-indigo-950">Changer de classe</h2>
            <p class="mb-4 text-sm text-slate-600">
                Vous changez de faculté, d’option ou de niveau ? Faites une demande : un administrateur la valide,
                puis vos cours sont mis à jour. Vous gardez votre classe actuelle en attendant ; votre progression est conservée.
            </p>

            @if ($classChange?->isPending())
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    <p class="font-semibold">Demande en attente de validation</p>
                    <p class="mt-1">Classe demandée : <strong>{{ $classChange->targetLabel() }}</strong></p>
                    <p class="mt-1 text-amber-800">Envoyée le {{ $classChange->created_at->format('d/m/Y à H:i') }}.</p>
                    <form method="POST" action="{{ route('profile.class-change.destroy', $classChange) }}" class="mt-3"
                          onsubmit="return confirm('Annuler votre demande de changement de classe ?');">
                        @csrf
                        @method('DELETE')
                        <button class="text-sm font-semibold text-red-700 hover:underline">Annuler la demande</button>
                    </form>
                </div>
            @else
                @if ($classChange && $classChange->reviewed_at && $classChange->reviewed_at->gt(now()->subDays(30)))
                    <div @class([
                        'mb-4 rounded-xl border p-4 text-sm',
                        'border-emerald-200 bg-emerald-50 text-emerald-900' => $classChange->status === \App\Models\ClassChangeRequest::APPROVED,
                        'border-red-200 bg-red-50 text-red-900' => $classChange->status === \App\Models\ClassChangeRequest::REJECTED,
                    ])>
                        <p class="font-semibold">
                            Dernière demande {{ mb_strtolower($classChange->statusLabel()) }} le {{ $classChange->reviewed_at->format('d/m/Y') }}
                            : {{ $classChange->targetLabel() }}
                        </p>
                        @if ($classChange->review_note)
                            <p class="mt-1">Message de l’administration : {{ $classChange->review_note }}</p>
                        @endif
                    </div>
                @endif

                <form method="POST" action="{{ route('profile.class-change.store') }}">
                    @csrf
                    <x-academic-cascade
                        :faculties="$classChoices['faculties']"
                        :options-json="$classChoices['optionsJson']"
                        :promotions="null"
                        :promotions-json="$classChoices['promotionsJson']"
                        :selected-faculty="old('faculty_id', $user->faculty_id)"
                        :selected-option="old('option_id', $user->option_id)"
                        :selected-promotion="old('promotion_id', $user->promotion_id)"
                    />

                    <label for="class-change-reason" class="mb-1.5 block text-sm font-semibold text-slate-700">Motif (facultatif)</label>
                    <textarea id="class-change-reason" name="reason" rows="2" maxlength="1000"
                              placeholder="Ex. : passage en L2, réorientation…"
                              class="mb-4 w-full rounded-xl border px-3.5 py-2.5">{{ old('reason') }}</textarea>

                    @if ($errors->classChange->any())
                        <ul class="mb-4 list-disc rounded-xl border border-red-200 bg-red-50 py-3 pe-3 ps-8 text-sm text-red-700">
                            @foreach ($errors->classChange->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    @endif

                    <button class="min-h-12 w-full rounded-xl bg-indigo-700 px-5 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800 sm:w-auto">
                        Envoyer la demande
                    </button>
                </form>
            @endif
        </section>
    @endif

    {{-- Frais de maintenance --}}
    @php $fee = app(\App\Services\MaintenanceFeeService::class)->status($user); @endphp
    @if ($fee['required'])
        <section class="mt-8 flex flex-col gap-3 rounded-2xl border bg-white p-5 shadow-card sm:flex-row sm:items-center sm:justify-between sm:p-6">
            <div>
                <h2 class="font-bold text-indigo-950">Frais de maintenance</h2>
                <p class="mt-1 text-sm text-slate-600">
                    {{ ucfirst($fee['period_label']) }} :
                    {{ match ($fee['state']) { 'paid' => 'payés ✓', 'pending' => 'paiement en cours de vérification', 'overdue' => 'impayés — accès aux cours suspendu', default => 'à payer' } }}
                </p>
            </div>
            <a href="{{ route('payments.show') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-indigo-200 px-4 font-semibold text-indigo-700 hover:bg-indigo-50">
                {{ $fee['state'] === 'paid' ? 'Voir mes paiements' : 'Payer' }}
            </a>
        </section>
    @endif

    {{-- Suppression du compte (exigence Play Store). Un super administrateur ne peut pas supprimer le sien. --}}
    @unless ($user->isSuperAdmin())
        <details id="supprimer-mon-compte" class="mt-8 rounded-2xl border border-red-200 bg-white p-5 sm:p-6" @if ($errors->deleteAccount->any()) open @endif>
            <summary class="flex min-h-11 cursor-pointer items-center font-bold text-red-800">Supprimer mon compte</summary>
            <p class="mt-3 text-sm text-slate-600">
                Votre compte, votre progression, vos résultats et vos brevets seront effacés <strong>définitivement</strong>.
                Les paiements déjà effectués restent enregistrés pour la comptabilité.
                <a href="{{ route('privacy') }}" class="font-semibold text-indigo-700 hover:underline">Politique de confidentialité</a>
            </p>
            <form method="POST" action="{{ route('account.destroy') }}" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end"
                  onsubmit="return confirm('Supprimer définitivement votre compte ? Cette action est irréversible.');">
                @csrf
                @method('DELETE')
                <div class="flex-1">
                    <label for="delete-password" class="mb-1.5 block text-sm font-semibold text-slate-700">Votre mot de passe, pour confirmer</label>
                    <input id="delete-password" type="password" name="password" required autocomplete="current-password"
                           class="min-h-11 w-full rounded-xl border px-3.5 py-2.5">
                    @error('password', 'deleteAccount')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
                <button class="min-h-11 rounded-xl bg-red-700 px-5 py-2 font-semibold text-white hover:bg-red-800">Supprimer définitivement</button>
            </form>
        </details>
    @endunless

    @if (auth()->user()->isPrivileged())
        <a href="{{ route('admin.dashboard') }}"
           class="mt-6 inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-indigo-700 px-5 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800 sm:w-auto">
            Administration
        </a>
    @endif
</x-layouts.app>
