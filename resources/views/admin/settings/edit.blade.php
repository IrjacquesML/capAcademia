<x-layouts.admin title="Paramètres de la plateforme">
    <x-page-header title="Paramètres de la plateforme"
                   subtitle="Identité, coordonnées, pied de page, confidentialité et frais de maintenance. Les changements s’appliquent immédiatement au site et à l’application." />

    @php
        $field = 'min-h-11 w-full rounded-xl border px-3.5 py-2.5';
        $label = 'mb-1.5 block text-sm font-semibold text-slate-700';
        $hint = 'mt-1 text-xs text-slate-500';
        $section = 'mb-6 rounded-2xl border bg-white p-5 sm:p-6';
        $old = fn (string $key) => old($key, $settings->get($key));
        $rows = old('accounts', $accounts);
        $rows = array_values(array_pad($rows, max(count($rows) + 1, 3), ['operator' => '', 'number' => '', 'name' => '']));
    @endphp

    @if ($errors->any())
        <ul class="mb-6 list-disc rounded-xl border border-red-200 bg-red-50 py-3 pe-3 ps-8 text-sm text-red-700" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    {{-- Sommaire des sections --}}
    <nav aria-label="Sections des paramètres" class="mb-6 -mx-1 flex gap-2 overflow-x-auto px-1 pb-1 text-sm">
        @foreach (['identite' => 'Identité', 'coordonnees' => 'Coordonnées', 'pied-de-page' => 'Pied de page', 'frais' => 'Frais de maintenance', 'confidentialite' => 'Confidentialité'] as $anchor => $name)
            <a href="#{{ $anchor }}" class="inline-flex min-h-10 shrink-0 items-center rounded-full border bg-white px-4 font-medium text-indigo-800 hover:bg-indigo-50">{{ $name }}</a>
        @endforeach
    </nav>

    <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        {{-- Identité --}}
        <section id="identite" class="{{ $section }} scroll-mt-20">
            <h2 class="mb-4 text-lg font-bold text-indigo-950">Identité et logo</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="platform_name" class="{{ $label }}">Nom de la plateforme</label>
                    <input id="platform_name" name="platform_name" required maxlength="60" value="{{ $old('platform_name') }}" class="{{ $field }}">
                </div>
                <div>
                    <label for="institution_name" class="{{ $label }}">Établissement</label>
                    <input id="institution_name" name="institution_name" maxlength="120" value="{{ $old('institution_name') }}" class="{{ $field }}">
                </div>
                <div class="sm:col-span-2">
                    <label for="platform_tagline" class="{{ $label }}">Sous-titre (sous le nom)</label>
                    <input id="platform_tagline" name="platform_tagline" maxlength="120" value="{{ $old('platform_tagline') }}" class="{{ $field }}">
                </div>
                <div class="sm:col-span-2">
                    <span class="{{ $label }}">Logo</span>
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                        <img src="{{ $settings->logoUrl() }}" alt="Logo actuel" class="h-20 w-20 shrink-0 rounded-xl border bg-white object-contain p-1">
                        <div class="min-w-0 flex-1">
                            <input id="logo" type="file" name="logo" accept="image/jpeg,image/png,image/webp"
                                   class="block w-full text-sm file:mr-3 file:min-h-10 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-4 file:py-2 file:font-medium file:text-indigo-700">
                            <p class="{{ $hint }}">JPG, PNG ou WebP, 2 Mo maximum. Image carrée de préférence.</p>
                            @if ($settings->string('logo_path') !== '')
                                <label class="mt-2 inline-flex min-h-10 items-center gap-2 text-sm text-slate-700">
                                    <input type="checkbox" name="remove_logo" value="1"> Revenir au logo d’origine
                                </label>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- Coordonnées --}}
        <section id="coordonnees" class="{{ $section }} scroll-mt-20">
            <h2 class="mb-1 text-lg font-bold text-indigo-950">Coordonnées</h2>
            <p class="mb-4 text-sm text-slate-500">Affichées dans le pied de page et la politique de confidentialité.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="contact_email" class="{{ $label }}">E-mail</label>
                    <input id="contact_email" type="email" name="contact_email" maxlength="255" value="{{ $old('contact_email') }}" class="{{ $field }}">
                </div>
                <div>
                    <label for="contact_phone" class="{{ $label }}">Téléphone</label>
                    <input id="contact_phone" type="tel" name="contact_phone" maxlength="40" value="{{ $old('contact_phone') }}" class="{{ $field }}">
                </div>
                <div>
                    <label for="contact_whatsapp" class="{{ $label }}">WhatsApp</label>
                    <input id="contact_whatsapp" type="tel" name="contact_whatsapp" maxlength="40" value="{{ $old('contact_whatsapp') }}" class="{{ $field }}">
                </div>
                <div>
                    <label for="contact_address" class="{{ $label }}">Adresse</label>
                    <input id="contact_address" name="contact_address" maxlength="500" value="{{ $old('contact_address') }}" class="{{ $field }}">
                </div>
            </div>
        </section>

        {{-- Pied de page --}}
        <section id="pied-de-page" class="{{ $section }} scroll-mt-20">
            <h2 class="mb-4 text-lg font-bold text-indigo-950">Pied de page</h2>
            <div class="grid gap-4">
                <div>
                    <label for="footer_text" class="{{ $label }}">Texte du pied de page</label>
                    <textarea id="footer_text" name="footer_text" rows="2" maxlength="1000" class="w-full rounded-xl border px-3.5 py-2.5"
                              placeholder="Ex. : Campus numérique de HEC-KIN — tous droits réservés.">{{ $old('footer_text') }}</textarea>
                </div>
                <div>
                    <label for="footer_credit" class="{{ $label }}">Mention du concepteur</label>
                    <input id="footer_credit" name="footer_credit" maxlength="255" value="{{ $old('footer_credit') }}" class="{{ $field }}">
                    <p class="{{ $hint }}">Aussi affichée en bas de l’écran de connexion de l’application.</p>
                </div>
            </div>
        </section>

        {{-- Frais de maintenance --}}
        <section id="frais" class="{{ $section }} scroll-mt-20">
            <h2 class="mb-1 text-lg font-bold text-indigo-950">Frais de maintenance</h2>
            <p class="mb-4 text-sm text-slate-500">
                Les étudiants envoient l’argent par Mobile Money à l’un des numéros ci-dessous, puis déclarent la référence de la transaction.
                Vous validez chaque paiement dans <a href="{{ route('admin.payments.index') }}" class="font-semibold text-indigo-700 hover:underline">Paiements</a>.
            </p>

            <label class="mb-5 flex min-h-11 items-start gap-3 rounded-xl border border-indigo-100 bg-indigo-50/60 p-4">
                <input type="checkbox" name="fees_enabled" value="1" class="mt-1 h-5 w-5" @checked(old('fees_enabled', $settings->bool('fees_enabled')))>
                <span>
                    <span class="block font-semibold text-indigo-950">Demander les frais de maintenance aux étudiants</span>
                    <span class="block text-sm text-slate-600">Décoché : aucun frais, aucun blocage. Coché : rappel aux étudiants, puis accès aux cours suspendu après le délai de grâce.</span>
                </span>
            </label>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label for="fee_amount" class="{{ $label }}">Montant par période</label>
                    <input id="fee_amount" type="number" name="fee_amount" min="0" step="1" required inputmode="numeric" value="{{ $old('fee_amount') }}" class="{{ $field }}">
                </div>
                <div>
                    <label for="fee_currency" class="{{ $label }}">Devise</label>
                    <input id="fee_currency" name="fee_currency" required maxlength="10" value="{{ $old('fee_currency') }}" class="{{ $field }}">
                </div>
                <div>
                    <label for="fee_period_months" class="{{ $label }}">Fréquence de paiement</label>
                    <select id="fee_period_months" name="fee_period_months" class="{{ $field }}">
                        @foreach (\App\Support\PlatformSettings::PERIODS as $months => $name)
                            <option value="{{ $months }}" @selected((int) $old('fee_period_months') === $months)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fee_start_month" class="{{ $label }}">Le cycle commence en</label>
                    <select id="fee_start_month" name="fee_start_month" class="{{ $field }}">
                        @foreach (range(1, 12) as $month)
                            <option value="{{ $month }}" @selected((int) $old('fee_start_month') === $month)>{{ ucfirst(\Illuminate\Support\Carbon::create(2026, $month, 1)->locale('fr')->translatedFormat('F')) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Quand payer --}}
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="fee_due_day" class="{{ $label }}">Les étudiants paient avant le</label>
                    <div class="flex items-center gap-2">
                        <input id="fee_due_day" type="number" name="fee_due_day" min="1" max="28" required inputmode="numeric" value="{{ $old('fee_due_day') }}" class="{{ $field }} max-w-24">
                        <span class="text-sm text-slate-600">du premier mois de chaque période</span>
                    </div>
                    <p class="{{ $hint }}">Après cette date, sans paiement déclaré, l’accès aux cours est suspendu. Jour 1 à 28.</p>
                </div>
                <div>
                    <label for="fee_grace_days" class="{{ $label }}">Délai pour les nouveaux inscrits (jours)</label>
                    <input id="fee_grace_days" type="number" name="fee_grace_days" min="0" max="90" required inputmode="numeric" value="{{ $old('fee_grace_days') }}" class="{{ $field }}">
                    <p class="{{ $hint }}">Un étudiant qui s’inscrit en cours de période a au moins ce nombre de jours pour payer.</p>
                </div>
            </div>

            {{-- Aperçu du calendrier (réglages enregistrés) --}}
            <div class="mt-4 rounded-xl bg-slate-50 p-4 text-sm text-slate-700">
                <p class="font-semibold text-indigo-950">Prochaines échéances (réglages enregistrés)</p>
                <ul class="mt-2 space-y-1">
                    @foreach ($upcoming as $item)
                        <li>{{ ucfirst($item['period']) }} : à payer avant le <strong>{{ $item['deadline']->locale('fr')->translatedFormat('j F Y') }}</strong></li>
                    @endforeach
                </ul>
                <p class="mt-2 text-xs text-slate-500">L’aperçu se met à jour après « Enregistrer les paramètres ».</p>
            </div>

            <h3 class="mb-2 mt-6 font-semibold text-indigo-950">Numéros Mobile Money qui reçoivent les paiements</h3>
            <datalist id="operators">
                @foreach (\App\Support\PlatformSettings::OPERATORS as $operator)
                    <option value="{{ $operator }}">
                @endforeach
            </datalist>
            <div class="space-y-3" data-accounts>
                @foreach ($rows as $i => $row)
                    <div class="grid gap-2 rounded-xl border p-3 sm:grid-cols-3 sm:border-0 sm:p-0" data-account-row>
                        <div>
                            <label for="account-{{ $i }}-operator" class="sr-only">Opérateur</label>
                            <input id="account-{{ $i }}-operator" name="accounts[{{ $i }}][operator]" list="operators" maxlength="60"
                                   value="{{ $row['operator'] ?? '' }}" placeholder="Opérateur (ex. M-Pesa)" class="{{ $field }}">
                        </div>
                        <div>
                            <label for="account-{{ $i }}-number" class="sr-only">Numéro</label>
                            <input id="account-{{ $i }}-number" name="accounts[{{ $i }}][number]" type="tel" inputmode="tel" maxlength="30"
                                   value="{{ $row['number'] ?? '' }}" placeholder="Numéro (ex. 0812345678)" class="{{ $field }}">
                        </div>
                        <div>
                            <label for="account-{{ $i }}-name" class="sr-only">Nom du titulaire</label>
                            <input id="account-{{ $i }}-name" name="accounts[{{ $i }}][name]" maxlength="120"
                                   value="{{ $row['name'] ?? '' }}" placeholder="Nom du titulaire (facultatif)" class="{{ $field }}">
                        </div>
                    </div>
                @endforeach
            </div>
            <button type="button" data-add-account class="mt-3 min-h-11 rounded-xl border border-indigo-200 px-4 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50">
                + Ajouter un numéro
            </button>
            <p class="{{ $hint }}">Pour retirer un numéro, videz son champ « Numéro ». 10 numéros au maximum.</p>

            <div class="mt-5">
                <label for="fee_instructions" class="{{ $label }}">Instructions pour les étudiants (facultatif)</label>
                <textarea id="fee_instructions" name="fee_instructions" rows="3" maxlength="2000" class="w-full rounded-xl border px-3.5 py-2.5"
                          placeholder="Ex. : Indiquez votre nom complet en motif du transfert. Les paiements sont vérifiés sous 24 h.">{{ $old('fee_instructions') }}</textarea>
            </div>
        </section>

        {{-- Confidentialité --}}
        <section id="confidentialite" class="{{ $section }} scroll-mt-20">
            <h2 class="mb-1 text-lg font-bold text-indigo-950">Politique de confidentialité</h2>
            <p class="mb-4 text-sm text-slate-500">
                Page publique : <a href="{{ route('privacy') }}" target="_blank" rel="noopener" class="font-semibold text-indigo-700 hover:underline">{{ route('privacy') }}</a>
                — c’est l’adresse à donner au Play Store. Laissez vide pour utiliser le texte type (qui reprend le nom et les coordonnées ci-dessus).
            </p>
            <label for="privacy_policy" class="sr-only">Texte de la politique de confidentialité</label>
            <textarea id="privacy_policy" name="privacy_policy" rows="12" maxlength="30000" class="w-full rounded-xl border px-3.5 py-2.5 text-sm"
                      placeholder="{{ \Illuminate\Support\Str::limit($settings->privacyPolicy(), 400) }}">{{ $old('privacy_policy') }}</textarea>
            <p class="{{ $hint }}">Texte simple : une ligne vide sépare les paragraphes ; une ligne commençant par « - » devient un élément de liste.</p>
        </section>

        <div class="sticky bottom-0 z-10 -mx-4 border-t bg-white/95 px-4 py-3 backdrop-blur sm:mx-0 sm:rounded-2xl sm:border">
            <button class="min-h-12 w-full rounded-xl bg-indigo-700 px-6 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800 sm:w-auto">
                Enregistrer les paramètres
            </button>
        </div>
    </form>

    <script>
        // « + Ajouter un numéro » : duplique la dernière ligne, vidée, avec de nouveaux index.
        document.querySelector('[data-add-account]')?.addEventListener('click', () => {
            const box = document.querySelector('[data-accounts]');
            const rows = box.querySelectorAll('[data-account-row]');
            if (rows.length >= 10) return;
            const index = rows.length;
            const row = rows[rows.length - 1].cloneNode(true);
            row.querySelectorAll('input').forEach((input) => {
                input.value = '';
                input.name = input.name.replace(/\[\d+\]/, `[${index}]`);
                input.id = input.id.replace(/-\d+-/, `-${index}-`);
            });
            row.querySelectorAll('label').forEach((label) => { label.htmlFor = label.htmlFor.replace(/-\d+-/, `-${index}-`); });
            box.appendChild(row);
            row.querySelector('input')?.focus();
        });
    </script>
</x-layouts.admin>
