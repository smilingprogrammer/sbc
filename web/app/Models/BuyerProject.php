<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BuyerProject extends Model
{
    protected $fillable = ['buyer_id', 'name'];

    public function lines(): HasMany
    {
        return $this->hasMany(BoqLine::class);
    }
}
