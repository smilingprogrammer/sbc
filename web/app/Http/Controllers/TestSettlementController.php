<?php

namespace App\Http\Controllers;

use App\Models\DirectOrder;
use App\Notifications\DirectOrderUpdated;
use App\Services\TestSettlement;
use App\Support\SimulatedCommerce;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TestSettlementController extends Controller
{
    public function index(Request $request, TestSettlement $settlement): View
    {
        $workspace = $this->workspace($request);
        $orders = $this->scope($request)
            ->where(fn (Builder $query) => $query->whereNotNull('test_payment_recorded_at')->orWhereNotNull('offer->pool_id'))
            ->latest('created_at')->orderByDesc('id')->paginate(20);
        $balances = $orders->getCollection()->mapWithKeys(fn (DirectOrder $order) => [$order->id => $settlement->balance($order)]);

        return view('settlements.index', compact('orders', 'balances', 'workspace'));
    }

    public function show(Request $request, string $order, TestSettlement $settlement): View
    {
        $workspace = $this->workspace($request);
        $order = $this->scope($request)->with('supplier')->findOrFail($order);
        $balance = $settlement->balance($order);
        $entries = $order->testSettlementEntries()->latest('id')->get();

        return view('settlements.show', compact('order', 'entries', 'balance', 'workspace'));
    }

    public function update(Request $request, string $order, TestSettlement $settlement): RedirectResponse
    {
        $this->workspace($request);
        $data = $request->validate([
            'action' => ['required', Rule::in(['prepare', 'approve', 'confirm', 'fail', 'retry', 'void'])],
            'entry_id' => ['required_unless:action,prepare', 'nullable', 'integer', 'min:1'],
            'version' => ['required_unless:action,prepare', 'nullable', 'integer', 'min:1'],
            'amount_minor' => ['required_if:action,prepare', 'nullable', 'integer', 'min:1'],
            'note' => ['required', 'string', 'max:1000'],
            'reference' => ['required_if:action,confirm', 'nullable', 'regex:/^TEST-PAYOUT-[A-Z0-9-]{1,68}$/D'],
        ], [
            'reference.regex' => 'Start the reference with TEST-PAYOUT- and follow it with up to 68 uppercase letters, numbers or hyphens.',
        ]);

        abort_unless($request->user()->canOperate($data['action'] === 'approve' ? 'finance_approve' : 'finance_initiate'), 403);

        try {
            DB::transaction(function () use ($request, $order, $settlement, $data) {
                $order = DirectOrder::query()->lockForUpdate()->findOrFail($order);
                $actor = $request->user();
                $action = $data['action'];
                $balance = $settlement->balance($order);
                $event = $settlement->record($actor, $action, $data['note']);

                if ($action === 'prepare') {
                    $amount = (int) $data['amount_minor'];
                    if ($balance['prepared'] > 0 || $amount !== $balance['available']) {
                        $settlement->fail('Prepare the current eligible balance after any existing preparation is closed.');
                    }
                    $order->testSettlementEntries()->create([
                        'kind' => 'payout', 'status' => 'prepared', 'amount_minor' => $amount,
                        'created_by' => $actor->id, 'history' => [$event],
                    ]);

                    return;
                }

                $entry = $order->testSettlementEntries()->where('kind', 'payout')->lockForUpdate()->findOrFail($data['entry_id']);
                $expected = match ($action) {
                    'approve' => ['prepared'],
                    'confirm', 'fail' => ['approved'],
                    'retry' => ['failed'],
                    'void' => ['prepared', 'approved', 'failed'],
                };
                if (count($entry->history) !== (int) $data['version'] || ! in_array($entry->status, $expected, true) || ($action === 'approve' && $entry->created_by === $actor->id)) {
                    $settlement->fail('This action is unavailable. Payout approval requires a different staff member.');
                }
                if (in_array($action, ['approve', 'confirm', 'retry'], true)
                    && ($order->status !== 'completed' || $balance['mismatch'] || $entry->amount_minor > $balance['remaining'] - $balance['held'])) {
                    $settlement->fail('The eligible amount changed. Void this preparation and review the balance.');
                }

                $entry->status = match ($action) {
                    'approve', 'retry' => 'approved',
                    'confirm' => 'simulated',
                    'fail' => 'failed',
                    'void' => 'voided',
                };
                if ($action === 'approve') {
                    $entry->approved_by = $actor->id;
                }
                if ($action === 'confirm') {
                    $entry->reference = $data['reference'];
                    $order->supplier->owner?->notify(new DirectOrderUpdated($order->id));
                }
                $entry->history = [...$entry->history, $event];
                $entry->save();
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $settlement->fail('This simulated confirmation reference was already used.');
        }

        return to_route('admin.settlements.show', $order)->with('status', 'Test ledger updated. No funds moved.');
    }

    private function scope(Request $request): Builder
    {
        return DirectOrder::query()->when($this->workspace($request) === 'supplier',
            fn (Builder $query) => $query->whereHas('supplier', fn (Builder $supplier) => $supplier->where('owner_id', $request->user()->supplierOwnerId())));
    }

    private function workspace(Request $request): string
    {
        abort_unless(SimulatedCommerce::enabled(), 404);
        if ($request->routeIs('admin.settlements.*')) {
            abort_unless($request->user()->canOperate('finance'), 403);

            return 'admin';
        }

        return 'supplier';
    }
}
