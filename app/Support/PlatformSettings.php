<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Paramètres de la plateforme définis par le super administrateur (identité, coordonnées, pied de page,
 * confidentialité, frais de maintenance…). Valeurs par défaut ci-dessous ; lecture mise en cache.
 */
class PlatformSettings
{
    private const CACHE_KEY = 'platform-settings';

    /** Fréquences de paiement proposées (nombre de mois → libellé). Diviseurs de 12 : périodes alignées sur l'année. */
    public const PERIODS = [
        1 => 'Mensuelle (chaque mois)',
        2 => 'Bimestrielle (tous les 2 mois)',
        3 => 'Trimestrielle (tous les 3 mois)',
        6 => 'Semestrielle (tous les 6 mois)',
        12 => 'Annuelle (une fois par an)',
    ];

    /** Opérateurs Mobile Money proposés dans le formulaire (texte libre accepté aussi). */
    public const OPERATORS = ['M-Pesa (Vodacom)', 'Orange Money', 'Airtel Money', 'Afrimoney (Africell)'];

    public const DEFAULTS = [
        // Identité
        'platform_name' => 'CapAcademia',
        'platform_tagline' => 'HEC-KIN · Campus numérique',
        'institution_name' => 'HEC-KIN',
        'logo_path' => null,
        // Coordonnées
        'contact_email' => '',
        'contact_phone' => '',
        'contact_whatsapp' => '',
        'contact_address' => '',
        // Pied de page
        'footer_text' => '',
        'footer_credit' => 'Plateforme développée par ML DATA : +243982401411',
        // Confidentialité (vide → texte type généré à partir du nom et des coordonnées)
        'privacy_policy' => '',
        // Frais de maintenance
        'fees_enabled' => '0',
        'fee_amount' => '1000',
        'fee_currency' => 'FC',
        'fee_period_months' => '1',
        // Calendrier : date limite = jour X du premier mois de chaque période ; cycle à partir du mois Y.
        'fee_due_day' => '10',
        'fee_start_month' => '1',
        // Délai accordé aux étudiants inscrits en cours de période (jours après l'inscription).
        'fee_grace_days' => '7',
        'fee_instructions' => '',
        'mobile_money_accounts' => '[]',
    ];

    /** @var array<string, string|null>|null */
    private ?array $values = null;

    public function get(string $key): ?string
    {
        $values = $this->all();

        return array_key_exists($key, $values) ? $values[$key] : (self::DEFAULTS[$key] ?? null);
    }

    public function string(string $key): string
    {
        return trim((string) $this->get($key));
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    public function bool(string $key): bool
    {
        return in_array($this->get($key), ['1', 'true', 'on'], true);
    }

    /**
     * @return array<string, string|null>
     */
    public function all(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        try {
            $stored = Cache::rememberForever(self::CACHE_KEY, fn (): array => Setting::query()->pluck('value', 'key')->all());
        } catch (Throwable) {
            $stored = []; // table absente (avant migration) : valeurs par défaut
        }

        return $this->values = array_merge(self::DEFAULTS, $stored);
    }

    /**
     * @param  array<string, string|int|bool|null>  $values
     */
    public function save(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => is_bool($value) ? ($value ? '1' : '0') : ($value === null ? null : (string) $value)],
            );
        }

        Cache::forget(self::CACHE_KEY);
        $this->values = null;
    }

    // ── Identité ────────────────────────────────────────────────────────────

    public function name(): string
    {
        return $this->string('platform_name') ?: self::DEFAULTS['platform_name'];
    }

    public function logoUrl(): string
    {
        $path = $this->string('logo_path');

        return $path !== '' ? Storage::disk('public')->url($path) : asset('images/logo-hec-kin.jpg');
    }

    // ── Frais de maintenance ───────────────────────────────────────────────

    public function feePeriodMonths(): int
    {
        $months = $this->int('fee_period_months');

        return array_key_exists($months, self::PERIODS) ? $months : 1;
    }

    /** Jour du mois (1–28) avant lequel payer, dans le premier mois de chaque période. */
    public function feeDueDay(): int
    {
        return max(1, min(28, $this->int('fee_due_day') ?: 10));
    }

    /** Mois de départ du cycle de paiement (1 = janvier … 10 = octobre). */
    public function feeStartMonth(): int
    {
        return max(1, min(12, $this->int('fee_start_month') ?: 1));
    }

    public function feePeriodLabel(): string
    {
        return match ($this->feePeriodMonths()) {
            1 => 'par mois',
            2 => 'tous les 2 mois',
            3 => 'par trimestre',
            6 => 'par semestre',
            12 => 'par an',
        };
    }

    public function formattedFee(): string
    {
        return number_format(max(0, $this->int('fee_amount')), 0, ',', ' ').' '.($this->string('fee_currency') ?: 'FC');
    }

    /**
     * Numéros Mobile Money qui reçoivent les paiements.
     *
     * @return list<array{operator: string, number: string, name: string}>
     */
    public function mobileMoneyAccounts(): array
    {
        $decoded = json_decode((string) $this->get('mobile_money_accounts'), true);

        return collect(is_array($decoded) ? $decoded : [])
            ->filter(fn ($row): bool => is_array($row) && filled($row['number'] ?? null))
            ->map(fn (array $row): array => [
                'operator' => trim((string) ($row['operator'] ?? '')),
                'number' => trim((string) $row['number']),
                'name' => trim((string) ($row['name'] ?? '')),
            ])
            ->values()
            ->all();
    }

    // ── Confidentialité ────────────────────────────────────────────────────

    public function privacyPolicy(): string
    {
        $custom = $this->string('privacy_policy');
        if ($custom !== '') {
            return $custom;
        }

        $name = $this->name();
        $contact = collect([$this->string('contact_email'), $this->string('contact_phone')])->filter()->implode(' · ')
            ?: 'adressez-vous à l’administration de votre établissement';

        return <<<TXT
        {$name} est une plateforme d’apprentissage en ligne. Cette politique explique quelles données nous collectons et comment nous les utilisons.

        Données collectées
        - Votre nom, votre adresse e-mail et votre mot de passe (enregistré chiffré).
        - Votre faculté, votre option et votre niveau d’études.
        - Votre photo de profil, si vous en ajoutez une.
        - Votre progression : chapitres lus, réponses et résultats aux interrogations, brevets obtenus.
        - Pour les frais de maintenance : l’opérateur Mobile Money, le numéro de téléphone payeur et la référence de la transaction.
        - Un journal technique des connexions (date, adresse IP), pour la sécurité des comptes.

        Utilisation
        Ces données servent uniquement à vous donner accès à vos cours, à suivre votre progression, à corriger vos interrogations, à délivrer vos brevets et à vérifier vos paiements. Elles ne sont ni vendues ni cédées à des tiers. Le contenu des cours (et non vos données personnelles) peut être traité par un service d’intelligence artificielle pour créer des questions.

        Accès
        Seuls les administrateurs de votre établissement peuvent consulter votre progression et vos paiements.

        Conservation et suppression
        Vos données sont conservées tant que votre compte existe. Vous pouvez supprimer votre compte à tout moment : connectez-vous, ouvrez « Mon profil » puis « Supprimer mon compte » (sur le site ou dans l’application). Votre compte, votre progression et vos résultats sont alors effacés définitivement ; seuls les paiements déjà effectués sont conservés, sous votre nom, pour la comptabilité.

        Contact
        Pour toute question sur vos données : {$contact}
        TXT;
    }
}
