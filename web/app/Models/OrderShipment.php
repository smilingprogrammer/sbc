<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderShipment extends Model
{
    protected $guarded = ['id'];

    public function quantityFor(string $type): int
    {
        return collect($this->events)->where('type', $type)->sum('quantity');
    }

    public function openExceptions(): array
    {
        $resolved = array_column(array_filter($this->events, fn (array $event) => $event['type'] === 'resolve'), 'exception');

        return array_filter($this->events, fn (array $event, int $index) => ($event['case_open'] ?? false) && ! in_array($index, $resolved, true), ARRAY_FILTER_USE_BOTH);
    }

    protected function casts(): array
    {
        return ['plan' => 'array', 'events' => 'array', 'packed_quantity' => 'integer', 'received_quantity' => 'integer'];
    }
}
