<?php

namespace App\Http\Controllers;

use App\Models\DirectOrder;
use App\Models\OrderShipment;
use App\Models\Supplier;
use App\Notifications\DirectOrderUpdated;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShipmentController extends Controller
{
    public function index(Request $request): View
    {
        $orders = $this->scope($request)->whereIn('status', ['accepted', 'ready_for_pickup', 'dispatched', 'completed'])
            ->with('shipment')->latest()->orderByDesc('id')->paginate(20);

        return view('shipments.index', compact('orders'));
    }

    public function show(Request $request, string $order): View
    {
        $workspace = $this->workspace($request);
        $order = $this->scope($request)->with('shipment')->findOrFail($order);

        $poolOrders = $workspace === 'admin' && isset($order->offer['pool_id'])
            ? DirectOrder::query()->where('offer->pool_id', $order->offer['pool_id'])->with('shipment')->orderBy('id')->get()
            : collect();

        return view('shipments.show', compact('workspace', 'order', 'poolOrders'));
    }

    public function download(Request $request, string $order, int $event): StreamedResponse
    {
        $order = $this->scope($request)->with('shipment')->findOrFail($order);
        $entry = $order->shipment?->events[$event] ?? null;
        $path = $entry['document_path'] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $entry['type'].'-'.($event + 1).'.'.pathinfo($path, PATHINFO_EXTENSION), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function update(Request $request, string $order): RedirectResponse
    {
        $workspace = $this->workspace($request);
        $order = $this->scope($request)->findOrFail($order);
        $actions = match ($workspace) {
            'supplier' => ['pack', 'document', 'handoff', 'delay', 'failed_delivery'],
            'admin' => ['plan', 'hub_received', 'hub_dispatched', 'delay', 'failed_delivery', 'resolve'],
            default => ['receipt', 'shortage'],
        };
        $data = $request->validate([
            'action' => ['required', Rule::in($actions)],
            'version' => ['required', 'integer', 'min:0'],
            'batch_reference' => ['required_if:action,pack', 'nullable', 'string', 'max:100'],
            'packed_quantity' => ['required_if:action,pack', 'nullable', 'integer', 'min:1', 'max:100000000'],
            'carrier' => ['nullable', 'string', 'max:180'],
            'capacity' => ['required_if:action,plan', 'nullable', 'integer', 'min:1', 'max:100000000'],
            'instructions' => ['required_if:action,plan', 'nullable', 'string', 'max:1000'],
            'hub' => ['nullable', 'string', 'max:180'],
            'estimate' => ['nullable', 'date_format:Y-m-d'],
            'exception' => ['required_if:action,resolve', 'nullable', 'integer', 'min:0'],
            'issue' => ['required_if:action,shortage', 'nullable', Rule::in(['damaged', 'missing'])],
            'quantity' => ['required_if:action,receipt,shortage,hub_received,hub_dispatched', 'nullable', 'integer', 'min:1', 'max:100000000'],
            'note' => ['required_if:action,shortage,delay,failed_delivery,resolve', 'nullable', 'string', 'max:1000'],
            'document_type' => ['required_if:action,document', 'nullable', Rule::in(['packing_list', 'invoice', 'certificate'])],
            'document' => ['exclude_unless:action,document,receipt,shortage', 'required_if:action,document', 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:2048'],
        ]);
        $file = $data['document'] ?? null;
        $path = $file?->store('order-shipments', 'local');
        if ($file && ! $path) {
            $this->fail('The attachment could not be saved.');
        }

        try {
            DB::transaction(function () use ($request, $workspace, $order, $data, $path) {
                $supplier = Supplier::query()->lockForUpdate()->findOrFail($order->supplier_id);
                abort_if($workspace === 'supplier' && $supplier->owner_id !== $request->user()->supplierOwnerId(), 404);
                $order = DirectOrder::query()->lockForUpdate()->findOrFail($order->id);
                $shipment = $order->shipment()->first();
                $events = $shipment?->events ?? [];
                if (count($events) !== (int) $data['version']) {
                    $this->fail('Tracking has changed. Review the latest events before submitting again.');
                }

                $event = [
                    'type' => $data['action'],
                    'at' => now()->toIso8601String(),
                    'actor_id' => $request->user()->id,
                    'note' => $data['note'] ?? null,
                    'document_path' => $path,
                ];
                if ($data['action'] === 'pack') {
                    if ($shipment || ! $order->canStartHandoff() || ! $supplier->canSupply($order->offer['category'], $order->offer['market'])
                        || (int) $data['packed_quantity'] !== $order->offer['quantity']) {
                        $this->fail('Pack the exact reserved quantity on an accepted order before starting tracking.');
                    }
                    $order->shipment()->create([
                        'batch_reference' => $data['batch_reference'], 'packed_quantity' => $data['packed_quantity'], 'events' => [$event],
                    ]);
                } else {
                    if (! $shipment || ($data['action'] !== 'resolve' && ! in_array($order->status, ['accepted', 'ready_for_pickup', 'dispatched'], true))) {
                        $this->fail('This order has no active shipment.');
                    }
                    $event += $this->apply($order, $shipment, $supplier, $data);
                    $shipment->events = [...$events, $event];
                    $shipment->save();
                    $order->save();
                }

                if ($workspace !== 'buyer') {
                    $order->buyer->notify(new DirectOrderUpdated($order->id));
                }
                if ($workspace !== 'supplier') {
                    $supplier->owner?->notify(new DirectOrderUpdated($order->id));
                }
            }, 3);
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        return to_route($workspace.'.shipments.show', $order)->with('status', 'Tracking updated.');
    }

    private function apply(DirectOrder $order, OrderShipment $shipment, Supplier $supplier, array $data): array
    {
        $pickup = $order->offer['fulfillment'] === 'pickup';
        switch ($data['action']) {
            case 'plan':
                if ($order->status !== 'accepted' || (int) $data['capacity'] < $shipment->packed_quantity
                    || (! $pickup && blank($data['carrier'] ?? null)) || ($pickup && filled($data['hub'] ?? null))) {
                    $this->fail('Before handoff, confirm capacity for the full allocation. Delivery needs a carrier, and depot pickup cannot use a hub.');
                }
                $shipment->plan = [
                    'carrier' => $pickup ? null : $data['carrier'],
                    'capacity' => (int) $data['capacity'],
                    'instructions' => $data['instructions'],
                    'hub' => $data['hub'] ?? null,
                    'estimate' => $data['estimate'] ?? null,
                ];

                return ['plan' => $shipment->plan];

            case 'handoff':
                if (! $shipment->plan || ! $order->canStartHandoff() || ! $supplier->canSupply($order->offer['category'], $order->offer['market'])) {
                    $this->fail('Handoff requires an approved supplier, reserved stock and a logistics plan.');
                }
                $order->forceFill(['status' => $pickup ? 'ready_for_pickup' : 'dispatched', 'handoff_at' => now()]);

                break;

            case 'hub_received':
            case 'hub_dispatched':
                $hubReceived = $shipment->quantityFor('hub_received');
                $hubDispatched = $shipment->quantityFor('hub_dispatched');
                $quantity = (int) $data['quantity'];
                $maximum = $data['action'] === 'hub_received'
                    ? $shipment->packed_quantity - $hubReceived
                    : $hubReceived - $hubDispatched;
                if ($order->status !== 'dispatched' || empty($shipment->plan['hub']) || $quantity > $maximum) {
                    $this->fail('Hub arrival cannot exceed the packed quantity. Final dispatch cannot exceed the units received at the hub.');
                }

                return ['quantity' => $quantity];

            case 'receipt':
            case 'shortage':
                $viaHub = ! empty($shipment->plan['hub']);
                $sent = $viaHub ? $shipment->quantityFor('hub_dispatched') : $shipment->packed_quantity;
                if (! $order->canConfirmReceipt() || $sent === 0) {
                    $this->fail('Confirm receipt after pickup is ready or the final delivery leg has started.');
                }

                $quantity = (int) $data['quantity'];
                $limit = ($data['action'] === 'shortage' ? $shipment->packed_quantity : $sent) - $shipment->received_quantity;
                if ($quantity > $limit) {
                    $this->fail('The reported quantity exceeds the outstanding units for this shipment step.');
                }
                if ($data['action'] === 'shortage') {
                    return ['quantity' => $quantity, 'issue' => $data['issue'], 'case_open' => true];
                }

                $shipment->received_quantity += $quantity;
                if ($shipment->received_quantity === $shipment->packed_quantity) {
                    $order->forceFill(['status' => 'completed', 'completed_at' => now()]);
                }

                return ['quantity' => $quantity];

            case 'resolve':
                $exception = (int) $data['exception'];
                if (! array_key_exists($exception, $shipment->openExceptions())) {
                    $this->fail('This exception is already resolved or does not exist.');
                }

                return ['exception' => $exception];

            case 'document':
                return ['document_type' => $data['document_type']];

            case 'delay':
            case 'failed_delivery':
                return ['case_open' => true];
        }

        return [];
    }

    private function scope(Request $request): Builder
    {
        $workspace = $this->workspace($request);

        return DirectOrder::query()
            ->when($workspace === 'buyer', fn (Builder $query) => $query->where('buyer_id', $request->user()->id))
            ->when($workspace === 'supplier', fn (Builder $query) => $query->whereHas('supplier', fn (Builder $supplier) => $supplier->where('owner_id', $request->user()->supplierOwnerId())));
    }

    private function workspace(Request $request): string
    {
        if ($request->routeIs('admin.shipments.*')) {
            abort_unless($request->user()->canOperate('logistics'), 403);

            return 'admin';
        }

        return $request->routeIs('supplier.shipments.*') ? 'supplier' : 'buyer';
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['shipment' => $message]);
    }
}
