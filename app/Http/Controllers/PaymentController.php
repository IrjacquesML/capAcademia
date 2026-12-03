<?php

namespace App\Http\Controllers;

use App\Models\MaintenancePayment;
use App\Services\MaintenanceFeeService;
use App\Support\PlatformSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Frais de maintenance côté étudiant : numéros Mobile Money, situation de la période, déclaration d'un paiement.
 */
class PaymentController extends Controller
{
    public function __construct(
        private readonly MaintenanceFeeService $fees,
        private readonly PlatformSettings $settings,
    ) {}

    public function show(Request $request): View
    {
        $user = $request->user();

        return view('payments.show', [
            'status' => $this->fees->status($user),
            'accounts' => $this->settings->mobileMoneyAccounts(),
            'instructions' => $this->settings->string('fee_instructions'),
            'periodLabel' => $this->settings->feePeriodLabel(),
            'payments' => MaintenancePayment::query()->where('user_id', $user->id)->latest()->limit(24)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(self::rules($this->settings));
        $this->fees->declare($request->user(), $data);

        return redirect()->route('payments.show')
            ->with('status', 'Paiement enregistré. Il sera vérifié par l’administration ; vous gardez l’accès à vos cours en attendant.');
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(PlatformSettings $settings): array
    {
        $operators = array_column($settings->mobileMoneyAccounts(), 'operator');

        return [
            'operator' => ['required', 'string', Rule::in($operators)],
            'payer_phone' => ['required', 'string', 'min:9', 'max:20', 'regex:/^[+0-9 ().-]+$/'],
            'reference' => ['required', 'string', 'min:4', 'max:100', 'regex:/^[A-Za-z0-9 .\/_-]+$/'],
        ];
    }
}
