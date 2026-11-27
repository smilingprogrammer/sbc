<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Supplier;
use App\Models\SupplierDocument;
use App\Models\User;
use App\Notifications\SupplierStatusChanged;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SupplierApplications
{
    public function save(User $actor, array $data, array $files, bool $submit): Supplier
    {
        abort_unless($actor->hasVerifiedEmail() && $actor->hasRole(Role::Supplier), 403);
        $paths = [];
        try {
            return DB::transaction(function () use ($actor, $data, $files, $submit, &$paths): Supplier {
                User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
                $supplier = Supplier::where('owner_id', $actor->id)->lockForUpdate()->first();
                if ($supplier) {
                    Gate::forUser($actor)->authorize('update', $supplier);
                }
                if (($supplier?->revision ?? 0) !== (int) $data['revision']) {
                    throw ValidationException::withMessages(['application' => 'Your application changed. Reload it before saving again.']);
                }
                $key = Supplier::businessKey($data['name']);
                $registryKey = ! empty($data['country']) && ! empty($data['registration_reference']) ? hash('sha256', Str::lower(trim($data['country'])).'|'.Str::upper(preg_replace('/\s+/u', '', $data['registration_reference']))) : null;
                if (Supplier::where('business_key', $key)->when($supplier, fn ($q) => $q->whereKeyNot($supplier->id))->exists()) {
                    throw ValidationException::withMessages(['name' => 'This business already has an application. Contact SBC if you need access.']);
                }
                if ($registryKey && Supplier::where('registry_key', $registryKey)->when($supplier, fn ($q) => $q->whereKeyNot($supplier->id))->exists()) {
                    throw ValidationException::withMessages(['registration_reference' => 'An application already uses this registration reference for that country.']);
                }
                $supplier ??= new Supplier(['owner_id' => $actor->id, 'status' => 'draft', 'source' => 'self_application']);
                $priorStatus = $supplier->status;
                $markets = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\n,]+/u', $data['markets_text'] ?? '')))));
                if ($submit && ! $markets) {
                    throw ValidationException::withMessages(['markets_text' => 'Add at least one market or delivery area.']);
                }
                $supplier->fill(['name' => trim($data['name']), 'business_key' => $key, 'registry_key' => $registryKey, 'country' => $data['country'] ?? null, 'registration_reference' => $data['registration_reference'] ?? null, 'materials' => $data['materials'] ?? [], 'markets' => $markets, 'capacity' => $data['capacity'] ?? null, 'evidence_notes' => $data['evidence_notes'] ?? null]);
                $supplier->save();
                if ($supplier->documents()->count() + count($files) > config('suppliers.max_documents')) {
                    throw ValidationException::withMessages(['documents' => 'Keep no more than five active supporting files.']);
                }
                foreach ($files as $file) {
                    $path = $file->store('suppliers/'.$supplier->id.'/evidence', 'local');
                    if (! $path) {
                        throw new \RuntimeException('Evidence could not be stored.');
                    }
                    $paths[] = $path;
                    $safeName = preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '_', $file->getClientOriginalName());
                    $supplier->documents()->create(['path' => $path, 'original_name' => Str::limit($safeName, 180, ''), 'mime_type' => $file->getMimeType(), 'size' => $file->getSize()]);
                }
                if ($submit && ! $supplier->documents()->exists() && blank($supplier->evidence_notes)) {
                    throw ValidationException::withMessages(['evidence_notes' => 'Add a supporting file or an evidence reference before submitting.']);
                }
                $supplier->revision++;
                if ($submit) {
                    $supplier->status = 'under_review';
                    $supplier->submitted_at = now();
                }
                $supplier->save();
                AuditEvent::create(['actor_id' => $actor->id, 'action' => $submit ? 'supplier.submitted' : 'supplier.draft_saved', 'subject_type' => 'supplier', 'subject_id' => $supplier->id, 'context' => ['from' => $priorStatus, 'to' => $supplier->status, 'revision' => $supplier->revision, 'documents' => $supplier->documents()->pluck('id')->all()]]);
                if ($submit) {
                    $actor->notify(new SupplierStatusChanged($supplier->id, 'under_review', 'Your application has been submitted for review.'));
                }

                return $supplier;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($paths);
            if ($exception instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['application' => 'This business or registration reference was just used by another application. Reload and review the details.']);
            }
            throw $exception;
        }
    }

    public function removeDocument(User $actor, SupplierDocument $document, int $revision): void
    {
        DB::transaction(function () use ($actor, $document, $revision): void {
            $supplier = Supplier::whereKey($document->supplier_id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('update', $supplier);
            if ($supplier->revision !== $revision) {
                throw ValidationException::withMessages(['application' => 'Your application changed. Reload it before removing a file.']);
            }
            $document->delete();
            $supplier->increment('revision');
            AuditEvent::create(['actor_id' => $actor->id, 'action' => 'supplier.document_archived', 'subject_type' => 'supplier', 'subject_id' => $supplier->id, 'context' => ['document_id' => $document->id, 'revision' => $supplier->revision]]);
        });
    }
}
