<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Supplier extends Model
{
    use HasFactory;

    public const STATUSES = ['draft', 'under_review', 'needs_information', 'approved', 'rejected', 'suspended'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_demo' => 'boolean', 'materials' => 'array', 'markets' => 'array', 'approved_materials' => 'array', 'approved_markets' => 'array', 'revision' => 'integer', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(SupplierDocument::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_reviewer_id');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'needs_information'], true);
    }

    public function canSupply(string $material, string $market): bool
    {
        return $this->status === 'approved' && in_array($material, $this->approved_materials ?? [], true) && in_array($market, $this->approved_markets ?? [], true);
    }

    public static function businessKey(string $name): string
    {
        return hash('sha256', Str::lower(preg_replace('/\s+/u', ' ', trim($name))));
    }

    public function history(): HasMany
    {
        return $this->hasMany(AuditEvent::class, 'subject_id')->where('subject_type', 'supplier')->with('actor');
    }
}
