<?php

namespace App\Http\Controllers;

use App\Models\DirectOrder;
use App\Notifications\DirectOrderUpdated;
use App\Support\SimulatedCommerce;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TestOrderPaymentController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeTestPayments($request);
        $orders = DirectOrder::query()->where('status', 'accepted')
            ->whereNotNull('stock_reserved_at')->whereNotNull('offer->order_total_minor')->whereNull('offer->pool_id')
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(20);

        return view('orders.test-payments', compact('orders'));
    }

    public function store(Request $request, string $order): RedirectResponse
    {
        $this->authorizeTestPayments($request);
        $request->merge(['reference' => is_string($request->input('reference')) ? strtoupper($request->input('reference')) : null]);
        $data = $request->validate([
            'reference' => ['required', 'regex:/^TEST-[A-Z0-9-]{1,75}$/', Rule::unique('direct_orders', 'test_payment_reference')],
            'amount' => ['required', 'regex:/^\d{1,17}(\.\d{1,2})?$/D'],
        ], ['reference.regex' => 'Start the test reference with TEST- and use only letters, numbers and hyphens (for example, TEST-001).']);

        try {
            DB::transaction(function () use ($request, $order, $data) {
                $locked = DirectOrder::query()->lockForUpdate()->findOrFail($order);
                if (! $locked->canRecordTestPayment()) {
                    throw ValidationException::withMessages(['reference' => 'This order cannot receive a new test payment.']);
                }

                [$whole, $fraction] = array_pad(explode('.', $data['amount'], 2), 2, '');
                $minor = ltrim($whole.str_pad($fraction, 2, '0'), '0');
                if ($minor !== (string) $locked->offer['order_total_minor']) {
                    throw ValidationException::withMessages(['amount' => 'The simulated amount must match the saved order total.']);
                }

                $locked->forceFill([
                    'test_payment_amount_minor' => (int) $minor,
                    'test_payment_recorded_at' => now(),
                    'test_payment_recorded_by' => $request->user()->id,
                    'test_payment_reference' => $data['reference'],
                ])->save();
                $locked->buyer->notify(new DirectOrderUpdated($locked->id));
                $locked->supplier->owner?->notify(new DirectOrderUpdated($locked->id));
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['reference' => 'This test reference has already been used.']);
        }

        return to_route('admin.test-payments.index')->with('status', 'Test payment recorded. No funds were moved.');
    }

    private function authorizeTestPayments(Request $request): void
    {
        abort_unless(SimulatedCommerce::enabled(), 404);
        abort_unless($request->user()->canOperate('finance_initiate'), 403);
    }
}
