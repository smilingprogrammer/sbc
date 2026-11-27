<?php

namespace App\Http\Controllers;

use App\Models\DirectOrder;
use App\Models\OrderDispute;
use App\Models\User;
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

class OrderDisputeController extends Controller
{
    public function index(Request $request): View
    {
        $workspace = $this->workspace($request);
        $status = $request->validate(['status' => ['nullable', Rule::in(['open', 'proposed', 'closed'])]])['status'] ?? null;
        $cases = $this->scope($request)->with('order')->when($status, fn (Builder $query) => $query->where('status', $status))
            ->latest('id')->paginate(20)->withQueryString();

        return view('disputes.index', compact('cases', 'workspace', 'status'));
    }

    public function show(Request $request, int $case): View
    {
        $workspace = $this->workspace($request);
        $case = $this->scope($request)->with('order.shipment')->findOrFail($case);
        $event = $case->order->shipment?->events[$case->shipment_event] ?? [];

        $actors = $workspace === 'admin' ? User::query()->whereKey(array_column($case->history, 'actor_id'))->pluck('name', 'id') : collect();

        return view('disputes.show', compact('case', 'workspace', 'event', 'actors'));
    }

    public function store(Request $request, string $order, TestSettlement $settlement): RedirectResponse
    {
        $data = $request->validate([
            'event' => ['required', 'integer', 'min:0'],
            'note' => ['required', 'string', 'max:2000'],
        ]);

        $case = DB::transaction(function () use ($request, $order, $data, $settlement) {
            $order = DirectOrder::query()->where('buyer_id', $request->user()->id)->lockForUpdate()->findOrFail($order);
            $eventIndex = (int) $data['event'];
            $existing = $order->disputes()->where('shipment_event', $eventIndex)->first();
            if ($existing) {
                return $existing;
            }

            $event = $order->shipment?->openExceptions()[$eventIndex] ?? null;
            if (! $event) {
                $settlement->fail('Choose an open exception on this shipment.');
            }
            $quantity = (int) ($event['quantity'] ?? $order->offer['quantity']);
            $unitPrice = (int) $order->offer['unit_price_minor'];
            $case = $order->disputes()->create([
                'shipment_event' => $eventIndex,
                'affected_quantity' => $quantity,
                'held_minor' => $quantity * $unitPrice,
                'response_due_at' => now()->addDays(3),
                'history' => [$settlement->record($request->user(), 'opened', $data['note'])],
            ]);
            $order->supplier->owner?->notify(new DirectOrderUpdated($order->id));

            return $case;
        }, 3);

        return to_route('buyer.disputes.show', $case)->with('status', 'Case opened for review.');
    }

    public function update(Request $request, int $case, TestSettlement $settlement): RedirectResponse
    {
        $workspace = $this->workspace($request);
        $case = $this->scope($request)->findOrFail($case);
        $actions = match ($workspace) {
            'admin' => ['claim', 'propose', 'approve', 'return'],
            default => ['respond'],
        };
        $data = $request->validate([
            'action' => ['required', Rule::in($actions)],
            'note' => ['required_unless:action,claim', 'nullable', 'string', 'max:2000'],
            'outcome' => ['required_if:action,propose', 'nullable', Rule::in(['replacement', 'partial_refund', 'refund', 'no_adjustment'])],
            'amount' => ['nullable', 'regex:/^\d{1,17}(\.\d{1,2})?$/D'],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        try {
            DB::transaction(function () use ($request, $case, $data, $settlement, $workspace) {
                $order = DirectOrder::query()->lockForUpdate()->findOrFail($case->direct_order_id);
                abort_if($workspace === 'supplier' && $order->supplier->owner_id !== $request->user()->supplierOwnerId(), 404);
                $case = $order->disputes()->lockForUpdate()->findOrFail($case->id);
                if ($case->status === 'closed' || count($case->history) !== (int) $data['version']) {
                    $settlement->fail('This case changed. Review its latest activity before submitting.');
                }

                $actor = $request->user();
                $note = $data['note'] ?? '';
                switch ($data['action']) {
                    case 'claim':
                        if ($case->assigned_to || $case->status !== 'open') {
                            $settlement->fail('This case already has an owner.');
                        }
                        $case->assigned_to = $actor->id;
                        break;

                    case 'respond':
                        if ($case->status === 'proposed') {
                            $case->status = 'open';
                            $case->proposal = null;
                            $case->proposed_by = null;
                        }
                        break;

                    case 'propose':
                        if ($case->assigned_to !== $actor->id || $case->status !== 'open') {
                            $settlement->fail('Only the assigned staff member can propose an outcome on an open case.');
                        }
                        $amount = $this->amount($order, $case, $data, $settlement);
                        $case->forceFill([
                            'status' => 'proposed', 'proposed_by' => $actor->id,
                            'proposal' => ['outcome' => $data['outcome'], 'amount_minor' => $amount, 'note' => $note],
                        ]);
                        $note = ucfirst(str_replace('_', ' ', $data['outcome'])).'. '.$note;
                        break;

                    case 'approve':
                    case 'return':
                        if ($case->status !== 'proposed' || $case->proposed_by === $actor->id) {
                            $settlement->fail('A different staff member must review the proposed outcome.');
                        }
                        if ($data['action'] === 'return') {
                            $case->forceFill(['status' => 'open', 'proposal' => null, 'proposed_by' => null]);
                            break;
                        }
                        $this->postRefund($order, $case, $actor, $settlement);
                        $case->forceFill(['status' => 'closed', 'approved_by' => $actor->id, 'closed_at' => now()]);
                        break;
                }

                $case->history = [...$case->history, $settlement->record($actor, $data['action'], $note)];
                $case->save();
                if ($workspace !== 'buyer') {
                    $order->buyer->notify(new DirectOrderUpdated($order->id));
                }
                if ($workspace !== 'supplier') {
                    $order->supplier->owner?->notify(new DirectOrderUpdated($order->id));
                }
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $settlement->fail('The adjustment has already been recorded.');
        }

        return to_route($workspace.'.disputes.show', $case)->with('status', 'Case updated.');
    }

    private function amount(DirectOrder $order, OrderDispute $case, array $data, TestSettlement $settlement): int
    {
        if (! in_array($data['outcome'], ['refund', 'partial_refund'], true)) {
            return 0;
        }
        abort_unless(SimulatedCommerce::enabled(), 404);
        if ($data['outcome'] === 'refund') {
            if ($case->affected_quantity !== $order->offer['quantity']) {
                $settlement->fail('A full refund requires the entire allocation to be affected.');
            }

            return (int) $order->offer['order_total_minor'];
        }

        [$whole, $fraction] = array_pad(explode('.', $data['amount'] ?? '0', 2), 2, '');
        $minor = ltrim($whole.str_pad($fraction, 2, '0'), '0');
        if ($minor === '' || filter_var($minor, FILTER_VALIDATE_INT) === false || (int) $minor > $case->held_minor) {
            $settlement->fail('Enter an amount up to the goods value affected by this case.');
        }

        return (int) $minor;
    }

    private function postRefund(DirectOrder $order, OrderDispute $case, User $actor, TestSettlement $settlement): void
    {
        $amount = $case->proposal['amount_minor'];
        if ($amount === 0) {
            return;
        }

        abort_unless(SimulatedCommerce::enabled(), 404);
        $balance = $settlement->balance($order);
        if ($balance['mismatch'] || $amount > $balance['remaining'] - $balance['prepared']) {
            $settlement->fail('The adjustment exceeds the uncommitted simulated funds for this order.');
        }

        $order->testSettlementEntries()->create([
            'order_dispute_id' => $case->id, 'kind' => 'refund', 'status' => 'simulated',
            'amount_minor' => $amount, 'created_by' => $case->proposed_by, 'approved_by' => $actor->id,
            'reference' => 'TEST-CASE-'.$case->id,
            'history' => [$settlement->record($actor, 'simulated', 'Approved test adjustment. No funds moved.')],
        ]);
    }

    private function scope(Request $request): Builder
    {
        return OrderDispute::query()->whereHas('order', function (Builder $order) use ($request) {
            match ($this->workspace($request)) {
                'buyer' => $order->where('buyer_id', $request->user()->id),
                'supplier' => $order->whereHas('supplier', fn (Builder $supplier) => $supplier->where('owner_id', $request->user()->supplierOwnerId())),
                default => null,
            };
        });
    }

    private function workspace(Request $request): string
    {
        if ($request->routeIs('admin.disputes.*')) {
            abort_unless($request->user()->canOperate('support'), 403);

            return 'admin';
        }

        return $request->routeIs('supplier.disputes.*') ? 'supplier' : 'buyer';
    }
}
