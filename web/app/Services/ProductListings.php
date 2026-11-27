<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\DemandPool;
use App\Models\DirectOrder;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductListings
{
    public function save(User $actor, ?Product $product, array $data, array $files, array $documents = []): Product
    {
        $paths = [];
        try {
            return DB::transaction(function () use ($actor, $product, $data, $files, $documents, &$paths) {
                $supplier = Supplier::where('owner_id', $actor->supplierOwnerId())->lockForUpdate()->firstOrFail();
                abort_unless($actor->hasVerifiedEmail() && $actor->hasRole(Role::Supplier), 403);
                abort_if(in_array($supplier->status, ['rejected', 'suspended'], true), 403);
                if ($product) {
                    $product = Product::lockForUpdate()->findOrFail($product->id);
                    Gate::forUser($actor)->authorize('update', $product);
                    $this->revision($product, $data);
                } else {
                    $product = new Product(['supplier_id' => $supplier->id, 'slug' => Str::uuid()->toString(), 'revision' => 0]);
                }
                $attributes = collect($data)->only(['name', 'category', 'description', 'specification', 'unit', 'location', 'minimum_quantity', 'stock_quantity', 'dispatch_days'])->all();
                $attributes['served_markets'] = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $data['markets_text'])))));
                $attributes['price_minor'] = $this->minor($data['price']);
                if (array_key_exists('delivery_fee', $data)) {
                    $attributes['delivery_fee_minor'] = $data['delivery_fee'] === null ? null : $this->minor($data['delivery_fee']);
                }
                $tiers = [];
                $previousQuantity = (int) $data['minimum_quantity'];
                $previousPrice = $attributes['price_minor'];
                foreach ($data['tiers'] ?? [] as $index => $tier) {
                    $quantity = (int) $tier['minimum_quantity'];
                    $price = $this->minor($tier['price']);
                    if ($quantity <= $previousQuantity || $price >= $previousPrice) {
                        throw ValidationException::withMessages(['tiers.'.$index.'.price' => 'Tier '.($index + 1).' needs a higher quantity and a lower unit price than the preceding tier. Start above the minimum order quantity.']);
                    }
                    $tiers[] = ['minimum_quantity' => $quantity, 'price_minor' => $price];
                    $previousQuantity = $quantity;
                    $previousPrice = $price;
                }
                $attributes['price_tiers'] = $tiers;
                if ($product->exists && ($product->category !== $data['category'] || $product->unit !== $data['unit'] || $product->specification !== $data['specification'])
                    && (DirectOrder::query()->where('product_id', $product->id)->where('status', 'accepted')->whereNotNull('stock_reserved_at')->exists()
                        || DemandPool::query()->where('product_id', $product->id)->where('status', 'locked')->exists())) {
                    throw ValidationException::withMessages(['specification' => 'Finish or cancel reserved orders before changing the category, unit, or specification.']);
                }
                $product->fill($attributes);
                $product->currency = 'NGN';
                $product->status = 'draft';
                $product->published_at = null;
                $product->revision++;
                $product->save();
                if ($product->images()->count() + count($files) > 5) {
                    throw ValidationException::withMessages(['images' => 'Keep at most five active product images.']);
                }
                $position = (int) ($product->images()->max('sort_order') ?? 0);
                foreach ($files as $file) {
                    $photo = app(ProductPhotos::class)->store($file, $product->id);
                    $paths[] = $photo['path'];
                    $paths[] = $photo['thumbnail_path'];
                    $product->images()->create($photo + ['alt' => $data['image_alt'] ?: $product->name, 'sort_order' => ++$position]);
                }
                if ($product->documents()->count() + count($documents) > 5) {
                    throw ValidationException::withMessages(['technical_documents' => 'Keep at most five active technical documents.']);
                }
                foreach ($documents as $file) {
                    $path = $file->store('products/'.$product->id.'/technical', 'local');
                    if (! $path) {
                        throw new \RuntimeException('Unable to store technical document.');
                    }
                    $paths[] = $path;
                    $safe = preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '_', $file->getClientOriginalName());
                    $product->documents()->create(['path' => $path, 'original_name' => Str::limit($safe, 180, ''), 'mime_type' => $file->getMimeType(), 'size' => $file->getSize()]);
                }
                if (($data['intent'] ?? 'save') === 'submit') {
                    if (! $product->eligible() || ! $product->images()->exists()) {
                        throw ValidationException::withMessages(['intent' => 'Approval for this material and every served market, plus at least one photo, is required before submission. Your earlier saved draft is unchanged.']);
                    }
                    $product->status = 'under_review';
                    $product->submitted_at = now();
                    $product->save();
                }
                $this->audit($actor, $product, ($data['intent'] ?? 'save') === 'submit' ? 'product.submit' : 'product.saved', ($data['intent'] ?? 'save') === 'submit' ? 'Current product details saved and submitted for review.' : 'Product draft saved.');

                return $product;
            });
        } catch (\Throwable $error) {
            foreach ($paths as $path) {
                Storage::disk('local')->delete($path);
            } throw $error;
        }
    }

    public function transition(User $actor, Product $product, array $data, bool $review): Product
    {
        return DB::transaction(function () use ($actor, $product, $data, $review) {
            Supplier::whereKey($product->supplier_id)->lockForUpdate()->firstOrFail();
            $product = Product::lockForUpdate()->findOrFail($product->id);
            $this->validateAction($actor, $product, $data, $review);
            $action = $data['action'];
            $prior = $product->status;
            $product->status = match ($action) {
                'submit' => 'under_review','publish' => 'published','request_information' => 'needs_information','reject' => 'rejected','pause' => 'paused','retire' => 'retired'
            };
            $product->published_at = $action === 'publish' ? now() : null;
            if ($action === 'submit') {
                $product->submitted_at = now();
            }
            if ($review) {
                $product->reviewed_by = $actor->id;
                $product->reviewed_at = now();
                $product->review_reason = $data['reason'];
            }
            $product->revision++;
            $product->save();
            $this->audit($actor, $product, 'product.'.$action, $data['reason'] ?? 'Supplier listing action.', ['prior_status' => $prior]);

            return $product;
        });
    }

    public function validateAction(User $actor, Product $product, array $data, bool $review): void
    {
        $action = $data['action'];
        $prior = $product->status;
        if ($review) {
            Gate::forUser($actor)->authorize('review', $product);
            $allowed = ['under_review' => ['publish', 'request_information', 'reject'], 'published' => ['pause']];
        } else {
            Gate::forUser($actor)->authorize('own', $product);
            $allowed = ['draft' => ['submit', 'retire'], 'needs_information' => ['submit', 'retire'], 'paused' => ['submit', 'retire'], 'published' => ['pause', 'retire'], 'rejected' => ['retire']];
        }
        $this->revision($product, $data);
        if (! in_array($action, $allowed[$prior] ?? [], true)) {
            throw ValidationException::withMessages(['action' => 'This action is unavailable for the current listing state.']);
        }
        if (in_array($action, ['submit', 'publish'], true)) {
            if (! $product->eligible() || ! $product->images()->exists()) {
                throw ValidationException::withMessages(['action' => 'An approved supplier scope covering every declared market and at least one product image are required.']);
            }
        }
    }

    public function removeImage(User $actor, Product $product, int $imageId, array $data): void
    {
        DB::transaction(function () use ($actor, $product, $imageId, $data) {
            Supplier::whereKey($product->supplier_id)->lockForUpdate()->firstOrFail();
            $product = Product::lockForUpdate()->findOrFail($product->id);
            Gate::forUser($actor)->authorize('update', $product);
            $this->revision($product, $data);
            $product->images()->findOrFail($imageId)->delete();
            $product->revision++;
            $product->save();
            $this->audit($actor, $product, 'product.image_archived', 'Product image archived.', ['image_id' => $imageId]);
        });
    }

    public function updateImage(User $actor, Product $product, int $imageId, array $data): void
    {
        DB::transaction(function () use ($actor, $product, $imageId, $data) {
            Supplier::whereKey($product->supplier_id)->lockForUpdate()->firstOrFail();
            $product = Product::lockForUpdate()->findOrFail($product->id);
            Gate::forUser($actor)->authorize('update', $product);
            $this->revision($product, $data);
            $images = $product->images()->get();
            $image = $images->firstWhere('id', $imageId);
            abort_unless($image, 404);
            $image->alt = $data['alt'];
            $image->save();
            $ids = $images->pluck('id')->all();
            $index = array_search($imageId, $ids, true);
            $action = $data['action'];
            if ($action === 'main') {
                array_splice($ids, $index, 1);
                array_unshift($ids, $imageId);
            }
            if (in_array($action, ['earlier', 'later'], true)) {
                $next = $index + ($action === 'earlier' ? -1 : 1);
                if (! isset($ids[$next])) {
                    throw ValidationException::withMessages(['image' => 'That photo is already at the edge of the gallery.']);
                } [$ids[$index],$ids[$next]] = [$ids[$next], $ids[$index]];
            }
            foreach ($ids as $position => $id) {
                $product->images()->whereKey($id)->update(['sort_order' => $position]);
            }
            $product->revision++;
            $product->save();
            $this->audit($actor, $product, 'product.photo_updated', 'Photo order or description updated.');
        });
    }

    public function removeDocument(User $actor, Product $product, int $documentId, array $data): void
    {
        DB::transaction(function () use ($actor, $product, $documentId, $data) {
            Supplier::whereKey($product->supplier_id)->lockForUpdate()->firstOrFail();
            $product = Product::lockForUpdate()->findOrFail($product->id);
            Gate::forUser($actor)->authorize('update', $product);
            $this->revision($product, $data);
            $product->documents()->findOrFail($documentId)->delete();
            $product->revision++;
            $product->save();
            $this->audit($actor, $product, 'product.technical_archived', 'Technical document archived.');
        });
    }

    private function minor(string $amount): int
    {
        $parts = explode('.', $amount);

        return (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
    }

    private function revision(Product $product, array $data): void
    {
        if ($product->revision !== (int) $data['revision']) {
            throw ValidationException::withMessages(['revision' => 'The listing changed. Reload before continuing.']);
        }
    }

    private function audit(User $actor, Product $product, string $action, string $reason, array $context = []): void
    {
        AuditEvent::create(['actor_id' => $actor->id, 'subject_type' => 'product', 'subject_id' => $product->id, 'action' => $action, 'reason' => $reason, 'context' => array_merge($context, ['revision' => $product->revision, 'status' => $product->status, 'listing' => $product->only(['name', 'category', 'description', 'specification', 'unit', 'price_minor', 'price_tiers', 'delivery_fee_minor', 'minimum_quantity', 'stock_quantity', 'dispatch_days', 'served_markets', 'location']), 'image_ids' => $product->images()->pluck('id')->all(), 'photo_details' => $product->images()->get(['id', 'alt', 'sort_order'])->toArray(), 'technical_document_ids' => $product->documents()->pluck('id')->all()])]);
    }
}
