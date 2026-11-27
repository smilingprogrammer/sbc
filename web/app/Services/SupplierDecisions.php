<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\SupplierStatusChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SupplierDecisions
{
    public static function outcomes(Supplier $supplier): array
    {
        return match ($supplier->status) {
            'under_review' => ['approve', 'request_information', 'reject'], 'approved' => ['suspend'], 'suspended' => ['restore'], default => []
        };
    }

    public function validate(User $actor, Supplier $supplier, array $data): array
    {
        Gate::forUser($actor)->authorize('review', $supplier);
        if ($supplier->assigned_reviewer_id && $supplier->assigned_reviewer_id !== $actor->id) {
            throw ValidationException::withMessages(['decision' => 'This application is assigned to another reviewer. Reassign it before making a decision.']);
        }
        $approval = in_array($data['outcome'] ?? '', ['approve', 'restore'], true);
        $rules = ['outcome' => ['required', Rule::in(self::outcomes($supplier))], 'reason' => ['required', 'string', 'max:2000'], 'revision' => ['required', 'integer', 'min:0']];
        if ($approval) {
            $rules += ['checks.identity' => ['accepted'], 'checks.registration' => ['accepted'], 'checks.capability' => ['accepted'], 'approved_materials' => ['required', 'array', 'min:1'], 'approved_materials.*' => ['string', Rule::in($supplier->materials ?? [])], 'approved_markets' => ['required', 'array', 'min:1'], 'approved_markets.*' => ['string', Rule::in($supplier->markets ?? [])]];
            if (blank($supplier->evidence_notes) && ! $supplier->documents()->exists()) {
                throw ValidationException::withMessages(['decision' => 'Supporting evidence or references are required for approval.']);
            }
        }
        $valid = Validator::make($data, $rules, [], ['checks.identity' => 'business identity check', 'checks.registration' => 'registration evidence check', 'checks.capability' => 'capability and market check', 'approved_materials' => 'approved materials', 'approved_markets' => 'approved markets'])->validate();
        if ($supplier->revision !== (int) $valid['revision']) {
            throw ValidationException::withMessages(['decision' => 'This application has changed. Review the latest version before continuing.']);
        }

        return $valid;
    }

    public function commit(User $actor, Supplier $supplier, array $data): Supplier
    {
        return DB::transaction(function () use ($actor, $supplier, $data): Supplier {
            $locked = Supplier::whereKey($supplier->id)->lockForUpdate()->firstOrFail();
            $data = $this->validate($actor, $locked, $data);
            $prior = $locked->status;
            $status = match ($data['outcome']) {
                'approve','restore' => 'approved', 'request_information' => 'needs_information', 'reject' => 'rejected', 'suspend' => 'suspended'
            };
            if (in_array($data['outcome'], ['approve', 'restore'], true)) {
                $locked->approved_materials = array_values(array_unique($data['approved_materials']));
                $locked->approved_markets = array_values(array_unique($data['approved_markets']));
            }
            $locked->status = $status;
            $locked->reviewed_at = now();
            $locked->reviewed_by = $actor->id;
            $locked->decision_reason = $data['reason'];
            $locked->revision++;
            $locked->save();
            AuditEvent::create(['actor_id' => $actor->id, 'action' => 'supplier.'.$data['outcome'], 'subject_type' => 'supplier', 'subject_id' => $locked->id, 'reason' => $data['reason'], 'context' => ['from' => $prior, 'to' => $status, 'revision' => $locked->revision, 'materials' => $locked->approved_materials, 'markets' => $locked->approved_markets, 'checks' => $data['checks'] ?? [], 'evidence' => $locked->documents()->pluck('id')->all(), 'application' => ['name' => $locked->name, 'country' => $locked->country, 'reference' => $locked->registration_reference, 'materials' => $locked->materials, 'markets' => $locked->markets, 'capacity' => $locked->capacity]]]);
            $locked->owner?->notify(new SupplierStatusChanged($locked->id, $status, $data['reason']));

            return $locked;
        });
    }
}
