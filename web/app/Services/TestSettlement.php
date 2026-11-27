<?php

namespace App\Services;

use App\Models\DirectOrder;
use App\Models\PoolContribution;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class TestSettlement
{
    public function balance(DirectOrder $order): array
    {
        $gross = (int) ($order->offer['order_total_minor'] ?? 0);
        $recorded = $order->test_payment_recorded_at ? ($order->test_payment_amount_minor ?? $gross) : null;
        if (isset($order->offer['pool_id'])) {
            $recorded = PoolContribution::query()->where('direct_order_id', $order->id)
                ->where('status', 'allocated')->whereNotNull('test_funded_at')->value('amount_minor');
        }
        $funded = (int) $recorded;

        $entries = $order->testSettlementEntries()->get();
        $refunds = $entries->where('kind', 'refund')->where('status', 'simulated')->sum('amount_minor');
        $paid = $entries->where('kind', 'payout')->where('status', 'simulated')->sum('amount_minor');
        $prepared = $entries->where('kind', 'payout')->whereIn('status', ['prepared', 'approved', 'failed'])->sum('amount_minor');
        $remaining = max(0, $funded - $refunds - $paid);
        $held = min($remaining, $order->disputes()->whereIn('status', ['open', 'proposed'])->get()
            ->sum(fn ($case) => max($case->held_minor, $case->proposal['amount_minor'] ?? 0)));

        return [
            'gross' => $gross, 'funded' => $funded, 'refunds' => $refunds,
            'paid' => $paid, 'prepared' => $prepared, 'held' => $held, 'remaining' => $remaining,
            'available' => $order->status === 'completed' && $funded === $gross ? max(0, $remaining - $held - $prepared) : 0,
            'mismatch' => $recorded !== null && $funded !== $gross,
        ];
    }

    public function record(User $actor, string $action, string $note): array
    {
        return ['at' => now()->toIso8601String(), 'actor_id' => $actor->id, 'action' => $action, 'note' => $note];
    }

    public function fail(string $message): never
    {
        throw ValidationException::withMessages(['settlement' => $message]);
    }
}
