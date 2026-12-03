<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MaintenancePayment;
use App\Services\MaintenanceFeeService;
use App\Support\PlatformSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Validation des paiements des frais de maintenance (super administrateur) : l'administrateur vérifie
 * sur son téléphone que l'argent est bien arrivé (référence, montant), puis valide ou refuse.
 */
class MaintenancePaymentController extends Controller
{
    public function __construct(private readonly MaintenanceFeeService $fees) {}

    public function index(Request $request, PlatformSettings $settings): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('statut', '');

        $history = MaintenancePayment::query()
            ->with(['user.faculty:id,name', 'reviewer:id,name'])
            ->where('status', '!=', MaintenancePayment::PENDING)
            ->when(in_array($status, [MaintenancePayment::APPROVED, MaintenancePayment::REJECTED], true), fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('payer_name', 'like', '%'.$search.'%')
                ->orWhere('reference', 'like', '%'.$search.'%')
                ->orWhere('payer_phone', 'like', '%'.$search.'%')))
            ->latest('reviewed_at')
            ->paginate(25)
            ->withQueryString();

        $monthTotal = MaintenancePayment::query()
            ->where('status', MaintenancePayment::APPROVED)
            ->where('reviewed_at', '>=', now()->startOfMonth())
            ->sum('amount');

        return view('admin.payments.index', [
            'pending' => MaintenancePayment::query()->pending()->with('user.faculty:id,name', 'user.promotion:id,name')->oldest()->get(),
            'history' => $history,
            'search' => $search,
            'statusFilter' => $status,
            'monthTotal' => number_format((int) $monthTotal, 0, ',', ' ').' '.($settings->string('fee_currency') ?: 'FC'),
            'feesEnabled' => $this->fees->enabled(),
        ]);
    }

    public function approve(Request $request, MaintenancePayment $payment): RedirectResponse
    {
        $this->fees->approve($payment, $request->user());

        return back()->with('status', 'Paiement de '.$payment->payer_name.' validé.');
    }

    public function reject(Request $request, MaintenancePayment $payment): RedirectResponse
    {
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:1000']]);
        $this->fees->reject($payment, $request->user(), $data['review_note'] ?? null);

        return back()->with('status', 'Paiement de '.$payment->payer_name.' refusé.');
    }
}
