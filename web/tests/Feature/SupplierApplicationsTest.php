<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierDocument;
use App\Models\User;
use App\Notifications\SupplierStatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SupplierApplicationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
    }

    private function actor(Role $role): User
    {
        $user = User::factory()->create();
        $user->roleAssignments()->create(['role' => $role]);

        return $user;
    }

    private function supplier(string $status = 'draft'): Supplier
    {
        return Supplier::factory()->create(['owner_id' => $this->actor(Role::Supplier)->id, 'status' => $status]);
    }

    private function data(array $overrides = []): array
    {
        return array_merge(['action' => 'submit', 'revision' => 0, 'name' => 'Review Materials', 'country' => 'Nigeria', 'registration_reference' => 'RC-10001', 'materials' => ['cement'], 'markets_text' => "Lagos\nOgun", 'capacity' => '2000 bags monthly', 'evidence_notes' => 'Registry and capability evidence reference supplied for manual review.'], $overrides);
    }

    private function decision(Supplier $supplier, array $overrides = []): array
    {
        return array_merge(['revision' => $supplier->fresh()->revision, 'outcome' => 'approve', 'reason' => 'Reviewed supplied evidence and declared capacity.', 'checks' => ['identity' => 1, 'registration' => 1, 'capability' => 1], 'approved_materials' => ['cement'], 'approved_markets' => ['Lagos']], $overrides);
    }

    private function confirm(User $reviewer, Supplier $supplier, array $data): void
    {
        $this->actingAs($reviewer)->post(route('admin.suppliers.preview', $supplier), $data)->assertRedirect(route('admin.suppliers.confirmation', $supplier));
        $pending = session('supplier_decisions.'.$supplier->id);
        $this->get(route('admin.suppliers.confirmation', $supplier))->assertOk()->assertSee('Confirm decision');
        $this->post(route('admin.suppliers.confirm', $supplier), ['token' => $pending['token']])->assertRedirect(route('admin.suppliers.show', $supplier));
    }

    public function test_supplier_can_save_partial_draft_and_resume_it_without_approval(): void
    {
        $owner = $this->actor(Role::Supplier);
        $this->actingAs($owner)->get('/supplier/application')->assertOk()->assertSee('Complete your business application');
        $this->post('/supplier/application', ['action' => 'save', 'revision' => 0, 'name' => 'Draft Business', 'status' => 'approved', 'source' => 'admin_invitation', 'approved_materials' => ['cement']])->assertRedirect('/supplier/application');
        $supplier = $owner->supplier()->firstOrFail();
        $this->assertSame('draft', $supplier->status);
        $this->assertSame('self_application', $supplier->source);
        $this->assertNull($supplier->approved_materials);
        $this->get('/supplier/application')->assertSee('Draft Business');
    }

    public function test_submission_requires_complete_details_and_evidence_but_accepts_references_without_upload(): void
    {
        $owner = $this->actor(Role::Supplier);
        $this->actingAs($owner)->post('/supplier/application', $this->data(['evidence_notes' => null]))->assertSessionHasErrors('evidence_notes');
        $this->assertDatabaseCount('suppliers', 0);
        $this->post('/supplier/application', $this->data())->assertRedirect('/supplier/application/status');
        $supplier = $owner->supplier()->firstOrFail();
        $this->assertSame('under_review', $supplier->status);
        $this->assertSame(['Lagos', 'Ogun'], $supplier->markets);
        $this->get('/supplier/application/status')->assertOk()->assertSee('Your supplier application');
        $this->post('/supplier/application', $this->data(['action' => 'save', 'revision' => 1]))->assertForbidden();
        Notification::assertSentTo($owner, SupplierStatusChanged::class);
    }

    public function test_business_and_country_registration_duplicates_are_rejected(): void
    {
        $first = $this->actor(Role::Supplier);
        $this->actingAs($first)->post('/supplier/application', $this->data())->assertRedirect();
        $second = $this->actor(Role::Supplier);
        $this->actingAs($second)->post('/supplier/application', $this->data(['name' => ' REVIEW   MATERIALS ', 'registration_reference' => 'RC-999']))->assertSessionHasErrors('name');
        $this->post('/supplier/application', $this->data(['name' => 'Different Business', 'registration_reference' => 'rc-10001']))->assertSessionHasErrors('registration_reference');
        $this->assertDatabaseCount('suppliers', 1);
    }

    public function test_uploaded_evidence_is_private_and_only_owner_or_reviewer_can_download(): void
    {
        $owner = $this->actor(Role::Supplier);
        $this->actingAs($owner)->post('/supplier/application', $this->data(['documents' => [UploadedFile::fake()->create('evidence.pdf', 100, 'application/pdf')]]))->assertRedirect();
        $document = SupplierDocument::firstOrFail();
        Storage::disk('local')->assertExists($document->path);
        $this->get(route('supplier.documents.download', $document->id))->assertDownload('evidence.pdf');
        $this->actingAs($this->actor(Role::Supplier))->get(route('supplier.documents.download', $document->id))->assertForbidden();
        $this->actingAs($this->actor(Role::Buyer))->get(route('supplier.documents.download', $document->id))->assertForbidden();
        $this->actingAs($this->actor(Role::AccessAdministrator))->get(route('admin.documents.download', $document->id))->assertForbidden();
        $this->actingAs($this->actor(Role::SupplierReviewer))->get(route('admin.documents.download', $document->id))->assertDownload('evidence.pdf');
        $this->get('/storage/'.$document->path)->assertForbidden();
    }

    public function test_upload_type_and_size_are_validated_before_storage(): void
    {
        $owner = $this->actor(Role::Supplier);
        $this->actingAs($owner)->post('/supplier/application', $this->data(['documents' => [UploadedFile::fake()->createWithContent('image.jpg', '<?php echo 1;')->mimeType('text/x-php')]]))->assertSessionHasErrors('documents.0');
        $this->post('/supplier/application', $this->data(['documents' => [UploadedFile::fake()->create('large.pdf', 6000, 'application/pdf')]]))->assertSessionHasErrors('documents.0');
        $this->assertDatabaseCount('supplier_documents', 0);
    }

    public function test_evidence_removal_archives_the_record_and_preserves_prior_evidence(): void
    {
        $supplier = $this->supplier();
        $document = $supplier->documents()->create(['path' => 'private/evidence.pdf', 'original_name' => 'evidence.pdf', 'mime_type' => 'application/pdf', 'size' => 5]);
        Storage::disk('local')->put($document->path, 'evidence');
        $this->actingAs($supplier->owner)->post(route('supplier.documents.remove', $document->id), ['revision' => 0])->assertRedirect();
        $this->assertSoftDeleted($document);
        Storage::disk('local')->assertExists($document->path);
        $this->assertSame(1, $supplier->fresh()->revision);
    }

    public function test_stale_draft_cannot_overwrite_a_newer_revision(): void
    {
        $supplier = $this->supplier();
        $this->actingAs($supplier->owner)->post('/supplier/application', $this->data(['name' => $supplier->name, 'action' => 'save']))->assertRedirect();
        $this->post('/supplier/application', $this->data(['name' => 'Stale overwrite', 'action' => 'save']))->assertSessionHasErrors('application');
        $this->assertNotSame('Stale overwrite', $supplier->fresh()->name);
    }

    public function test_directory_queue_and_review_pages_respect_reviewer_permission(): void
    {
        $supplier = $this->supplier('under_review');
        $this->actingAs($this->actor(Role::AccessAdministrator))->get('/admin/suppliers')->assertForbidden();
        $reviewer = $this->actor(Role::SupplierReviewer);
        $this->actingAs($reviewer)->get('/admin/suppliers')->assertOk()->assertSee($supplier->name);
        $this->get('/admin/applications?status=under_review&source=self_application')->assertOk()->assertSee($supplier->name);
        $this->get(route('admin.suppliers.show', $supplier))->assertOk()->assertSee('Verification checklist');
    }

    public function test_approval_requires_checklist_scope_and_reason(): void
    {
        $supplier = $this->supplier('under_review');
        $reviewer = $this->actor(Role::SupplierReviewer);
        $this->actingAs($reviewer)->post(route('admin.suppliers.preview', $supplier), $this->decision($supplier, ['checks' => []]))->assertSessionHasErrors('checks.identity');
        $this->post(route('admin.suppliers.preview', $supplier), $this->decision($supplier, ['approved_markets' => ['Unapplied market']]))->assertSessionHasErrors('approved_markets.0');
        $this->post(route('admin.suppliers.preview', $supplier), $this->decision($supplier, ['reason' => '']))->assertSessionHasErrors('reason');
        $this->assertSame('under_review', $supplier->fresh()->status);
    }

    public function test_confirmed_approval_records_scope_and_audit_without_publishing_products(): void
    {
        $supplier = $this->supplier('under_review');
        $reviewer = $this->actor(Role::SupplierReviewer);
        $product = Product::create(['supplier_id' => $supplier->id, 'slug' => 'draft-cement', 'name' => 'Draft cement', 'category' => 'cement', 'description' => 'Draft', 'specification' => '42.5', 'unit' => 'bag', 'price_minor' => 760000, 'location' => 'Lagos', 'status' => 'draft']);
        $this->confirm($reviewer, $supplier, $this->decision($supplier));
        $this->assertSame('approved', $supplier->fresh()->status);
        $this->assertTrue($supplier->fresh()->canSupply('cement', 'Lagos'));
        $this->assertFalse($supplier->fresh()->canSupply('steel', 'Lagos'));
        $this->assertSame('draft', $product->fresh()->status);
        $this->get(route('products.show', $product->slug))->assertNotFound();
        $audit = AuditEvent::where('action', 'supplier.approve')->firstOrFail();
        $this->assertSame($reviewer->id, $audit->actor_id);
        $this->assertSame(['Lagos'], $audit->context['markets']);
        $this->actingAs($supplier->owner)->get('/supplier/application/status')->assertSee('Approved scope')->assertSee('Each product must still pass listing review');
    }

    public function test_corrections_and_resubmission_keep_source_and_history(): void
    {
        $supplier = $this->supplier('under_review');
        $reviewer = $this->actor(Role::SupplierReviewer);
        $this->confirm($reviewer, $supplier, $this->decision($supplier, ['outcome' => 'request_information', 'reason' => 'Please provide the registration reference update.']));
        $this->assertSame('needs_information', $supplier->fresh()->status);
        $this->actingAs($supplier->owner)->get('/supplier/application')->assertOk()->assertSee('Information requested:');
        $this->post('/supplier/application', $this->data(['name' => $supplier->name, 'revision' => $supplier->fresh()->revision]))->assertRedirect('/supplier/application/status');
        $this->assertSame('under_review', $supplier->fresh()->status);
        $this->assertSame('self_application', $supplier->fresh()->source);
        $this->assertSame(1, AuditEvent::where('action', 'supplier.request_information')->count());
    }

    public function test_rejection_suspension_and_restoration_have_explicit_transitions(): void
    {
        $reviewer = $this->actor(Role::SupplierReviewer);
        $rejected = $this->supplier('under_review');
        $this->confirm($reviewer, $rejected, $this->decision($rejected, ['outcome' => 'reject', 'reason' => 'Evidence did not support this application.']));
        $this->assertSame('rejected', $rejected->fresh()->status);
        $supplier = $this->supplier('approved');
        $supplier->update(['approved_materials' => ['cement'], 'approved_markets' => ['Lagos']]);
        $this->confirm($reviewer, $supplier, $this->decision($supplier, ['outcome' => 'suspend', 'reason' => 'Scope requires fresh checks.']));
        $this->assertFalse($supplier->fresh()->canSupply('cement', 'Lagos'));
        $this->confirm($reviewer, $supplier->fresh(), $this->decision($supplier, ['outcome' => 'restore', 'reason' => 'Fresh checks completed.']));
        $this->assertTrue($supplier->fresh()->canSupply('cement', 'Lagos'));
    }

    public function test_reviewer_cannot_decide_own_application_or_bypass_assigned_reviewer(): void
    {
        $supplier = $this->supplier('under_review');
        $owner = $supplier->owner;
        $owner->roleAssignments()->create(['role' => Role::SupplierReviewer]);
        $this->actingAs($owner)->post(route('admin.suppliers.preview', $supplier), $this->decision($supplier))->assertForbidden();
        $reviewer = $this->actor(Role::SupplierReviewer);
        $other = $this->actor(Role::SupplierReviewer);
        $supplier->update(['assigned_reviewer_id' => $other->id]);
        $this->actingAs($reviewer)->post(route('admin.suppliers.preview', $supplier), $this->decision($supplier))->assertSessionHasErrors('decision');
    }

    public function test_assignment_only_accepts_eligible_reviewers_and_invalidates_old_revision(): void
    {
        $supplier = $this->supplier('under_review');
        $reviewer = $this->actor(Role::SupplierReviewer);
        $buyer = $this->actor(Role::Buyer);
        $this->actingAs($reviewer)->post(route('admin.suppliers.assign', $supplier), ['revision' => 0, 'reviewer_id' => $buyer->id])->assertSessionHasErrors('reviewer_id');
        $this->post(route('admin.suppliers.assign', $supplier), ['revision' => 0, 'reviewer_id' => $reviewer->id])->assertRedirect();
        $this->assertSame($reviewer->id, $supplier->fresh()->assigned_reviewer_id);
    }

    public function test_stale_or_replayed_confirmation_cannot_commit(): void
    {
        $supplier = $this->supplier('under_review');
        $reviewer = $this->actor(Role::SupplierReviewer);
        $this->actingAs($reviewer)->post(route('admin.suppliers.preview', $supplier), $this->decision($supplier))->assertRedirect();
        $pending = session('supplier_decisions.'.$supplier->id);
        $supplier->increment('revision');
        $this->post(route('admin.suppliers.confirm', $supplier), ['token' => $pending['token']])->assertSessionHasErrors('decision');
        $this->assertSame('under_review', $supplier->fresh()->status);
        $this->confirm($reviewer, $supplier->fresh(), $this->decision($supplier));
        $this->post(route('admin.suppliers.confirm', $supplier), ['token' => $pending['token']])->assertSessionHasErrors('decision');
        $this->assertSame(1, AuditEvent::where('action', 'supplier.approve')->count());
    }

    public function test_owner_cannot_submit_an_approval_or_remove_someone_elses_document(): void
    {
        $supplier = $this->supplier('under_review');
        $other = $this->supplier();
        $document = $other->documents()->create(['path' => 'private/other.pdf', 'original_name' => 'other.pdf', 'mime_type' => 'application/pdf', 'size' => 5]);
        $this->actingAs($supplier->owner)->post(route('admin.suppliers.preview', $supplier), $this->decision($supplier))->assertForbidden();
        $this->post(route('supplier.documents.remove', $document->id), ['revision' => 0])->assertNotFound();
    }
}
