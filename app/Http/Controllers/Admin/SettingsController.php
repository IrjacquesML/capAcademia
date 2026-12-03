<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MaintenanceFeeService;
use App\Support\PlatformSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\View\View;

/**
 * Paramètres de la plateforme (super administrateur) : identité et logo, coordonnées, pied de page,
 * politique de confidentialité, frais de maintenance et numéros Mobile Money.
 */
class SettingsController extends Controller
{
    public function __construct(private readonly PlatformSettings $settings) {}

    public function edit(MaintenanceFeeService $fees): View
    {
        return view('admin.settings.edit', [
            'settings' => $this->settings,
            'upcoming' => $fees->upcomingDeadlines(),
            'accounts' => $this->settings->mobileMoneyAccounts(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'platform_name' => ['required', 'string', 'max:60'],
            'platform_tagline' => ['nullable', 'string', 'max:120'],
            'institution_name' => ['nullable', 'string', 'max:120'],
            'logo' => ['nullable', File::image()->max('2mb')->types(['jpg', 'jpeg', 'png', 'webp'])],
            'remove_logo' => ['sometimes', 'boolean'],

            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'contact_whatsapp' => ['nullable', 'string', 'max:40'],
            'contact_address' => ['nullable', 'string', 'max:500'],

            'footer_text' => ['nullable', 'string', 'max:1000'],
            'footer_credit' => ['nullable', 'string', 'max:255'],
            'privacy_policy' => ['nullable', 'string', 'max:30000'],

            'fees_enabled' => ['sometimes', 'boolean'],
            'fee_amount' => ['required', 'integer', 'min:0', 'max:100000000'],
            'fee_currency' => ['required', 'string', 'max:10'],
            'fee_period_months' => ['required', 'integer', Rule::in(array_keys(PlatformSettings::PERIODS))],
            'fee_due_day' => ['required', 'integer', 'min:1', 'max:28'],
            'fee_start_month' => ['required', 'integer', 'min:1', 'max:12'],
            'fee_grace_days' => ['required', 'integer', 'min:0', 'max:90'],
            'fee_instructions' => ['nullable', 'string', 'max:2000'],

            'accounts' => ['nullable', 'array', 'max:20'],
            'accounts.*.operator' => ['nullable', 'string', 'max:60'],
            'accounts.*.number' => ['nullable', 'string', 'max:30', 'regex:/^[+0-9 ().-]*$/'],
            'accounts.*.name' => ['nullable', 'string', 'max:120'],
        ], [
            'accounts.*.number.regex' => 'Un numéro Mobile Money ne doit contenir que des chiffres, espaces et « + ».',
        ]);

        $accounts = collect($data['accounts'] ?? [])
            ->filter(fn (array $row): bool => filled($row['number'] ?? null))
            ->map(fn (array $row): array => [
                'operator' => trim((string) ($row['operator'] ?? '')) ?: 'Mobile Money',
                'number' => trim((string) $row['number']),
                'name' => trim((string) ($row['name'] ?? '')),
            ])
            ->values();

        if ($accounts->count() > 10) {
            return back()->withInput()->withErrors(['accounts' => '10 numéros Mobile Money au maximum.']);
        }

        $feesEnabled = $request->boolean('fees_enabled');
        if ($feesEnabled && $accounts->isEmpty()) {
            return back()->withInput()->withErrors(['accounts' => 'Ajoutez au moins un numéro Mobile Money avant d’activer les frais de maintenance.']);
        }

        $values = collect($data)->except(['logo', 'remove_logo', 'accounts', 'fees_enabled'])
            ->map(fn ($value) => $value === null ? '' : $value)
            ->all();
        $values['fees_enabled'] = $feesEnabled;
        $values['mobile_money_accounts'] = $accounts->toJson(JSON_UNESCAPED_UNICODE);

        $oldLogo = $this->settings->string('logo_path');
        if ($request->hasFile('logo')) {
            $values['logo_path'] = $request->file('logo')->storePublicly('branding', 'public');
        } elseif ($request->boolean('remove_logo')) {
            $values['logo_path'] = '';
        }

        $this->settings->save($values);

        if (array_key_exists('logo_path', $values) && $oldLogo !== '') {
            Storage::disk('public')->delete($oldLogo);
        }

        return redirect()->route('admin.settings.edit')->with('status', 'Paramètres enregistrés.');
    }
}
