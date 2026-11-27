<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\SupplierInvitation;
use App\Models\User;
use App\Notifications\SupplierInvited;
use App\Notifications\VerifyEmailCode;
use App\Services\SupplierInvitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SupplierInvitationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function reviewer(): User
    {
        $user = User::factory()->create();
        $user->roleAssignments()->create(['role' => Role::SupplierReviewer]);

        return $user;
    }

    private function data(array $overrides = []): array
    {
        return array_merge(['business_name' => 'Invited Materials', 'contact_name' => 'Review Contact', 'email' => 'invited@example.test', 'message' => 'Please complete the application.'], $overrides);
    }

    private function invitation(array $overrides = []): array
    {
        return app(SupplierInvitations::class)->create($this->reviewer(), $this->data($overrides));
    }

    private function acceptance(): array
    {
        return ['name' => 'Invited Contact', 'password' => 'invitation-password-123', 'password_confirmation' => 'invitation-password-123'];
    }

    public function test_admin_can_create_and_view_invitation_with_hashed_token_and_queued_notification(): void
    {
        $reviewer = $this->reviewer();
        $this->actingAs($reviewer)->get('/admin/invitations/create')->assertOk()->assertSee('Invite supplier');
        $this->post('/admin/invitations', $this->data())->assertRedirect();
        $invitation = SupplierInvitation::firstOrFail();
        $url = session('invitation_url');
        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertNotSame($token, $invitation->token_hash);
        $this->get(route('admin.invitations.show', $invitation))->assertOk()->assertSee('Invitation record');
        Notification::assertSentOnDemand(SupplierInvited::class);
    }

    public function test_acceptance_uses_invited_email_and_creates_unapproved_draft_with_source(): void
    {
        [$invitation,$token] = $this->invitation();
        $this->get(route('supplier.invitation.show', $token))->assertOk()->assertSee('Invited Materials');
        $this->post(route('supplier.invitation.accept', $token), [...$this->acceptance(), 'email' => 'forged@example.test', 'role' => 'access_administrator', 'status' => 'approved'])->assertRedirect('/supplier/verify-email');
        $user = User::where('email', $invitation->email)->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->canEnterWorkspace('admin'));
        $this->assertNull($user->email_verified_at);
        $supplier = $user->supplier()->firstOrFail();
        $this->assertSame('draft', $supplier->status);
        $this->assertSame('admin_invitation', $supplier->source);
        $this->assertSame('accepted', $invitation->fresh()->status);
        Notification::assertSentTo($user, VerifyEmailCode::class);
        $this->post('/supplier/sign-out')->assertRedirect();
        $this->post(route('supplier.invitation.accept', $token), $this->acceptance())->assertSessionHasErrors('invitation');
        $this->assertSame(1, User::where('email', $invitation->email)->count());
        $this->actingAs($this->reviewer())->post(route('admin.invitations.resend', $invitation))->assertSessionHasErrors('invitation');
        $this->post(route('admin.invitations.revoke', $invitation))->assertSessionHasErrors('invitation');
    }

    public function test_expired_revoked_and_accepted_links_do_not_create_accounts(): void
    {
        [$invitation,$token] = $this->invitation();
        $invitation->update(['expires_at' => now()->subMinute()]);
        $this->get(route('supplier.invitation.show', $token))->assertOk()->assertSee('Invitation unavailable')->assertDontSee($invitation->email);
        $this->post(route('supplier.invitation.accept', $token), $this->acceptance())->assertSessionHasErrors('invitation');
        $invitation->update(['expires_at' => now()->addDay(), 'status' => 'revoked']);
        $this->post(route('supplier.invitation.accept', $token), $this->acceptance())->assertSessionHasErrors('invitation');
        $invitation->update(['status' => 'accepted']);
        $this->post(route('supplier.invitation.accept', $token), $this->acceptance())->assertSessionHasErrors('invitation');
        $this->assertDatabaseMissing('users', ['email' => $invitation->email]);
    }

    public function test_resend_rotates_old_link_and_revocation_keeps_independent_signup_available(): void
    {
        [$invitation,$old] = $this->invitation();
        $reviewer = $this->reviewer();
        $this->actingAs($reviewer)->post(route('admin.invitations.resend', $invitation))->assertRedirect();
        $url = session('invitation_url');
        $new = basename(parse_url($url, PHP_URL_PATH));
        $this->assertNotSame($new, $old);
        $this->get(route('supplier.invitation.show', $old))->assertSee('Invitation unavailable');
        $this->post(route('admin.invitations.revoke', $invitation))->assertRedirect();
        $this->assertSame('revoked', $invitation->fresh()->status);
        $this->get(route('supplier.invitation.show', $new))->assertSee('Apply independently');
    }

    public function test_duplicate_business_or_email_is_rejected_and_revoked_invite_can_be_replaced(): void
    {
        [$invitation] = $this->invitation();
        $reviewer = $this->reviewer();
        $this->actingAs($reviewer)->post('/admin/invitations', $this->data(['business_name' => 'Other Name']))->assertSessionHasErrors('email');
        $this->post('/admin/invitations', $this->data(['email' => 'other@example.test']))->assertSessionHasErrors('business_name');
        $this->post(route('admin.invitations.revoke', $invitation))->assertRedirect();
        $this->post('/admin/invitations', $this->data())->assertRedirect();
        $this->assertDatabaseCount('supplier_invitations', 2);
    }

    public function test_existing_user_cannot_gain_supplier_role_by_invitation(): void
    {
        $user = User::factory()->create();
        $reviewer = $this->reviewer();
        $this->actingAs($reviewer)->post('/admin/invitations', $this->data(['email' => $user->email]))->assertSessionHasErrors('email');
        $this->assertFalse($user->canEnterWorkspace('supplier'));
    }

    public function test_non_reviewer_cannot_send_or_manage_invitations(): void
    {
        [$invitation] = $this->invitation();
        $user = User::factory()->create();
        $user->roleAssignments()->create(['role' => Role::AccessAdministrator]);
        $this->actingAs($user)->get('/admin/invitations')->assertForbidden();
        $this->post('/admin/invitations', $this->data())->assertForbidden();
        $this->post(route('admin.invitations.revoke', $invitation))->assertForbidden();
    }

    public function test_expired_invitations_can_be_renewed_but_not_when_a_newer_invitation_exists(): void
    {
        [$invitation] = $this->invitation();
        $invitation->update(['expires_at' => now()->subMinute()]);
        $this->actingAs($this->reviewer())->post(route('admin.invitations.resend', $invitation))->assertRedirect();
        $this->assertSame('invited', $invitation->fresh()->effectiveStatus());
        $invitation->refresh()->update(['expires_at' => now()->subMinute()]);
        $this->post('/admin/invitations', $this->data())->assertRedirect();
        $this->post(route('admin.invitations.resend', $invitation))->assertSessionHasErrors('invitation');
    }
}
