<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PaymentController as WebPaymentController;
use App\Models\MaintenancePayment;
use App\Services\MaintenanceFeeService;
use App\Support\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Frais de maintenance pour l'application mobile : même règles que la page web.
 */
class PaymentController extends Controller
{
    public function __construct(
        private readonly MaintenanceFeeService $fees,
        private readonly PlatformSettings $settings,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->payload($request));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(WebPaymentController::rules($this->settings));
        $this->fees->declare($request->user(), $data);

        return response()->json([
            'message' => 'Paiement enregistré. Il sera vérifié par l’administration ; vous gardez l’accès à vos cours en attendant.',
            ...$this->payload($request),
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $user = $request->user();
        $status = $this->fees->status($user);

        return [
            'fees' => [
                'required' => $status['required'],
                'state' => $status['state'], // not_required | paid | pending | due | overdue
                'blocked' => $status['blocked'],
                'amount' => $status['amount'],
                'frequency' => $this->settings->feePeriodLabel(),
                'period_label' => $status['period_label'],
                'deadline' => $status['deadline']?->toDateString(),
                'days_left' => $status['days_left'],
                'can_declare' => $status['can_declare'],
                'message' => $status['message'],
                'instructions' => $this->settings->string('fee_instructions'),
            ],
            'accounts' => $this->settings->mobileMoneyAccounts(),
            'payments' => MaintenancePayment::query()->where('user_id', $user->id)->latest()->limit(24)->get()
                ->map(fn (MaintenancePayment $p): array => [
                    'id' => $p->id,
                    'period_label' => $p->periodLabel(),
                    'amount' => $p->formattedAmount(),
                    'operator' => $p->operator,
                    'reference' => $p->reference,
                    'status' => $p->status,
                    'status_label' => $p->statusLabel(),
                    'review_note' => $p->review_note,
                    'created_at' => $p->created_at?->toIso8601String(),
                ])->all(),
        ];
    }
}
