<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\BuyerProfile;
use App\Models\EmailVerificationCode;
use App\Models\User;
use App\Notifications\PortalResetPassword;
use App\Notifications\VerifyEmailCode;
use App\Services\EmailVerification;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AccountOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private function account(Role $role = Role::Buyer, bool $verified = true): User
    {
        $user = User::factory()->create(['email_verified_at' => $verified ? now() : null]);
        $user->roleAssignments()->create(['role' => $role]);

        return $user;
    }

    private function signupData(array $overrides = []): array
    {
        return array_merge(['name' => 'Review Buyer', 'email' => 'newbuyer@example.test', 'password' => 'account-password-123', 'password_confirmation' => 'account-password-123'], $overrides);
    }

    public function test_staging_signup_can_skip_verification_without_skipping_buyer_onboarding(): void
    {
        Notification::fake();
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->app->instance('env', 'staging');
        config(['auth.skip_signup_verification' => true]);
        $this->post('/buyer/register', $this->signupData())->assertRedirect('/buyer/onboarding/profile');
        $user = User::where('email', 'newbuyer@example.test')->firstOrFail();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->buyer_onboarded_at);
        Notification::assertNothingSent();
    }

    public function test_production_signup_still_requires_verification_when_skip_flag_is_set(): void
    {
        Notification::fake();
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->app->instance('env', 'production');
        config(['auth.skip_signup_verification' => true]);
        $this->post('/buyer/register', $this->signupData())->assertRedirect('/buyer/verify-email');
        $this->assertFalse(User::where('email', 'newbuyer@example.test')->firstOrFail()->hasVerifiedEmail());
    }

    private function latestCode(User $user): string
    {
        return Notification::sent($user, VerifyEmailCode::class)->last()->code;
    }

    public function test_sign_in_returns_to_the_same_portal_without_bypassing_onboarding(): void
    {
        $user = $this->account();
        $user->forceFill(['buyer_onboarded_at' => now(), 'password' => 'Local-review-2026!'])->save();
        $credentials = ['email' => $user->email, 'password' => 'Local-review-2026!'];
        $this->get('/buyer/cart')->assertRedirect(route('buyer.login'));
        $this->post('/buyer/sign-in', $credentials)->assertRedirect(route('buyer.cart.index'));
        foreach (['https://outside.example/buyer/cart', url('/admin/team')] as $target) {
            $this->post('/buyer/sign-out');
            $this->withSession(['url.intended' => $target])->post('/buyer/sign-in', $credentials)->assertRedirect(route('buyer.home'));
        }
        $this->post('/buyer/sign-out');
        $user->forceFill(['buyer_onboarded_at' => null])->save();
        $this->withSession(['url.intended' => route('buyer.cart.index')])->post('/buyer/sign-in', $credentials)->assertRedirect(route('buyer.onboarding.profile'));
    }

    public function test_buyer_registration_hashes_password_and_ignores_privileged_fields(): void
    {
        Notification::fake();
        $this->post('/buyer/register', $this->signupData(['email' => 'NEWBUYER@example.test', 'role' => 'access_administrator', 'email_verified_at' => now(), 'buyer_onboarded_at' => now()]))->assertRedirect('/buyer/verify-email');
        $user = User::where('email', 'newbuyer@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('account-password-123', $user->password));
        $this->assertFalse($user->canEnterWorkspace('admin'));
        $this->assertFalse($user->canEnterWorkspace('supplier'));
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->buyer_onboarded_at);
        Notification::assertSentTo($user, VerifyEmailCode::class);
        $record = EmailVerificationCode::where('user_id', $user->id)->firstOrFail();
        $this->assertTrue(Hash::check($this->latestCode($user), $record->code_hash));
        $this->assertNotSame($this->latestCode($user), $record->code_hash);
        $this->assertDatabaseHas('audit_events', ['action' => 'account.created', 'actor_id' => $user->id]);
    }

    public function test_supplier_can_register_without_invitation_but_does_not_become_an_approved_business(): void
    {
        Notification::fake();
        $this->post('/supplier/register', $this->signupData())->assertRedirect('/supplier/verify-email');
        $user = User::firstOrFail();
        $this->assertTrue($user->canEnterWorkspace('supplier'));
        $this->assertFalse($user->canEnterWorkspace('buyer'));
        $this->assertDatabaseCount('suppliers', 0);
        $this->assertDatabaseCount('products', 0);
        $this->get('/supplier')->assertRedirect('/supplier/verify-email');
    }

    public function test_registration_validation_and_duplicate_email_do_not_add_roles(): void
    {
        $user = $this->account(Role::Supplier);
        $this->post('/buyer/register', $this->signupData(['email' => strtoupper($user->email)]))->assertSessionHasErrors('email');
        $this->assertFalse($user->canEnterWorkspace('buyer'));
        $this->post('/buyer/register', $this->signupData(['password_confirmation' => 'different']))->assertSessionHasErrors('password');
        $this->post('/buyer/register', $this->signupData(['email' => ['invalid']]))->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_staff_registration_does_not_exist(): void
    {
        $this->get('/admin/register')->assertNotFound();
        $this->post('/admin/register', $this->signupData())->assertNotFound();
    }

    public function test_verification_code_is_single_use_and_opens_profile_step(): void
    {
        Notification::fake();
        $user = $this->account(verified: false);
        app(EmailVerification::class)->send($user, 'buyer');
        $this->actingAs($user)->post('/buyer/verify-email', ['code' => $this->latestCode($user)])->assertRedirect('/buyer/onboarding/profile');
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseMissing('email_verification_codes', ['user_id' => $user->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'contact.verified']);
    }

    public function test_incorrect_codes_consume_attempts_and_correct_code_is_blocked_after_limit(): void
    {
        Notification::fake();
        $user = $this->account(verified: false);
        app(EmailVerification::class)->send($user, 'buyer');
        $code = $this->latestCode($user);
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->post('/buyer/verify-email', ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->post('/buyer/verify-email', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertSame(5, EmailVerificationCode::first()->attempts);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_expired_code_and_another_users_code_cannot_verify_account(): void
    {
        Notification::fake();
        $user = $this->account(verified: false);
        app(EmailVerification::class)->send($user, 'buyer');
        $code = $this->latestCode($user);
        $other = $this->account(verified: false);
        $this->actingAs($other)->post('/buyer/verify-email', ['code' => $code, 'user_id' => $user->id])->assertSessionHasErrors('code');
        $this->travel(11)->minutes();
        $this->actingAs($user)->post('/buyer/verify-email', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertNull($other->fresh()->email_verified_at);
    }

    public function test_resending_waits_a_minute_and_invalidates_previous_code(): void
    {
        Notification::fake();
        $user = $this->account(verified: false);
        app(EmailVerification::class)->send($user, 'buyer');
        $firstHash = EmailVerificationCode::first()->code_hash;
        $this->actingAs($user)->post('/buyer/verification-code')->assertSessionHasErrors('code');
        $this->travel(61)->seconds();
        $this->post('/buyer/verification-code')->assertRedirect();
        $this->assertNotSame($firstHash, EmailVerificationCode::first()->code_hash);
        $this->assertSame(2, Notification::sent($user, VerifyEmailCode::class)->count());
    }

    public function test_unverified_user_cannot_skip_into_onboarding_or_workspace(): void
    {
        $user = $this->account(verified: false);
        $this->actingAs($user)->get('/buyer')->assertRedirect('/buyer/verify-email');
        $this->get('/buyer/onboarding/profile')->assertRedirect('/buyer/verify-email');
        $this->post('/buyer/onboarding/complete')->assertRedirect('/buyer/verify-email');
    }

    public function test_complete_buyer_journey_persists_business_and_optional_location_then_welcome(): void
    {
        $user = $this->account();
        $this->actingAs($user)->get('/buyer')->assertRedirect('/buyer/onboarding/profile');
        $this->post('/buyer/onboarding/profile', ['type' => 'business'])->assertSessionHasErrors('business_name');
        $this->post('/buyer/onboarding/profile', ['type' => 'business', 'business_name' => 'Review Construction', 'user_id' => 999])->assertRedirect('/buyer/onboarding/location');
        $this->get('/buyer/onboarding/location')->assertOk()->assertSee('Where do you need materials?');
        $this->post('/buyer/onboarding/location', ['action' => 'save', 'city' => 'Lagos', 'address_line' => 'Review site'])->assertRedirect('/buyer/onboarding/welcome');
        $this->get('/buyer/onboarding/welcome')->assertOk()->assertSee('ready to explore');
        $this->post('/buyer/onboarding/complete')->assertRedirect('/');
        $this->assertNotNull($user->fresh()->buyer_onboarded_at);
        $this->assertDatabaseHas('buyer_profiles', ['user_id' => $user->id, 'type' => 'business', 'business_name' => 'Review Construction', 'city' => 'Lagos']);
        $this->get('/buyer')->assertOk()->assertSee('Edit buying profile');
    }

    public function test_optional_location_can_be_skipped_but_profile_cannot_be_skipped(): void
    {
        $user = $this->account();
        $this->actingAs($user)->post('/buyer/onboarding/complete')->assertRedirect('/buyer/onboarding/profile');
        $this->post('/buyer/onboarding/profile', ['type' => 'individual', 'business_name' => 'Ignored'])->assertRedirect('/buyer/onboarding/location');
        $this->post('/buyer/onboarding/complete')->assertRedirect('/buyer/onboarding/location');
        $this->post('/buyer/onboarding/location', ['action' => 'skip'])->assertRedirect('/buyer/onboarding/welcome');
        $this->assertDatabaseHas('buyer_profiles', ['user_id' => $user->id, 'business_name' => null, 'city' => null]);
        $this->post('/buyer/onboarding/complete')->assertRedirect('/');
    }

    public function test_profile_and_location_edits_cannot_overwrite_another_buyers_data(): void
    {
        $other = BuyerProfile::factory()->create(['business_name' => 'Other business', 'type' => 'business']);
        $user = $this->account();
        $user->forceFill(['buyer_onboarded_at' => now()])->save();
        BuyerProfile::factory()->create(['user_id' => $user->id, 'type' => 'business', 'business_name' => 'Before']);
        $this->actingAs($user)->post('/buyer/onboarding/profile', ['type' => 'individual', 'user_id' => $other->user_id])->assertRedirect();
        $this->post('/buyer/onboarding/location', ['city' => 'Ikeja', 'user_id' => $other->user_id])->assertRedirect();
        $this->assertSame('Other business', $other->fresh()->business_name);
        $this->assertNull($other->fresh()->city);
        $this->assertSame('Ikeja', $user->fresh()->buyerProfile->city);
        $this->assertNull($user->fresh()->buyerProfile->business_name);
    }

    public function test_supplier_cannot_access_buyer_onboarding(): void
    {
        $user = $this->account(Role::Supplier);
        $this->actingAs($user)->get('/buyer/onboarding/profile')->assertForbidden();
        $this->post('/buyer/onboarding/profile', ['type' => 'individual'])->assertForbidden();
    }

    public function test_sign_in_resumes_unfinished_setup_at_correct_step(): void
    {
        $user = $this->account();
        BuyerProfile::factory()->create(['user_id' => $user->id]);
        $this->post('/buyer/sign-in', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/buyer/onboarding/location');
    }

    public function test_sign_ins_from_one_address_do_not_consume_the_password_recovery_limit(): void
    {
        $user = $this->account();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('buyer.login.store'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();
            $this->post(route('buyer.logout'));
        }

        $this->post(route('buyer.password.email'), ['email' => $user->email])->assertRedirect(route('buyer.password.sent'));
    }

    public function test_recovery_is_neutral_and_does_not_send_for_wrong_workspace(): void
    {
        Notification::fake();
        $user = $this->account(Role::Supplier);
        $this->post('/buyer/forgot-password', ['email' => $user->email])->assertRedirect('/buyer/reset-link-sent');
        $this->post('/buyer/forgot-password', ['email' => 'absent@example.test'])->assertRedirect('/buyer/reset-link-sent');
        Notification::assertNothingSent();
        $this->assertDatabaseCount('buyer_password_reset_tokens', 0);
        $this->get('/buyer/reset-link-sent')->assertSee('If an account with that email');
    }

    public function test_reset_link_and_token_are_portal_specific_and_single_use(): void
    {
        Notification::fake();
        $user = $this->account();
        $this->post('/buyer/forgot-password', ['email' => strtoupper($user->email)])->assertRedirect('/buyer/reset-link-sent');
        $notification = Notification::sent($user, PortalResetPassword::class)->first();
        $this->assertStringContainsString('/buyer/reset-password/', $notification->toMail($user)->actionUrl);
        $this->assertTrue(Hash::check($notification->token, DB::table('buyer_password_reset_tokens')->value('token')));
        $data = ['email' => $user->email, 'token' => $notification->token, 'password' => 'a-new-password-456', 'password_confirmation' => 'a-new-password-456'];
        $this->post('/supplier/reset-password', $data)->assertSessionHasErrors('email');
        $this->post('/buyer/reset-password', $data)->assertRedirect('/buyer/sign-in');
        $this->assertTrue(Hash::check('a-new-password-456', $user->fresh()->password));
        $this->assertDatabaseCount('buyer_password_reset_tokens', 0);
        $this->post('/buyer/reset-password', $data)->assertSessionHasErrors('email');
        $this->assertDatabaseHas('audit_events', ['action' => 'password.reset', 'actor_id' => $user->id]);
    }

    public function test_reset_tokens_expire_and_password_confirmation_is_required(): void
    {
        $user = $this->account();
        $token = Password::broker('buyer')->createToken($user);
        $data = ['email' => $user->email, 'token' => $token, 'password' => 'a-new-password-456', 'password_confirmation' => 'mismatch'];
        $this->post('/buyer/reset-password', $data)->assertSessionHasErrors('password');
        $this->travel(61)->minutes();
        $data['password_confirmation'] = $data['password'];
        $this->post('/buyer/reset-password', $data)->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_password_reset_revokes_persisted_sessions(): void
    {
        $user = $this->account();
        DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $token = Password::broker('buyer')->createToken($user);
        $this->post('/buyer/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'new-password-for-reset', 'password_confirmation' => 'new-password-for-reset'])->assertRedirect('/buyer/sign-in');
        $this->assertDatabaseMissing('sessions', ['id' => 'old-session']);
    }

    public function test_staff_recovery_only_sends_to_a_staff_account(): void
    {
        Notification::fake();
        $user = $this->account(Role::SupplierReviewer);
        $this->post('/admin/forgot-password', ['email' => $user->email])->assertRedirect('/admin/reset-link-sent');
        Notification::assertSentTo($user, PortalResetPassword::class, fn ($notice) => $notice->workspace === 'admin');
    }

    public function test_password_hashing_boundaries_return_validation_errors_instead_of_server_errors(): void
    {
        foreach ([str_repeat('a', 73), str_repeat('é', 37), "long-passphrase\0-invalid"] as $password) {
            $this->post('/buyer/register', $this->signupData(['password' => $password, 'password_confirmation' => $password]))->assertSessionHasErrors('password');
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_signup_to_marketplace_runs_as_one_continuous_buyer_session(): void
    {
        Notification::fake();
        $this->post('/buyer/register', $this->signupData())->assertRedirect('/buyer/verify-email');
        $user = User::firstOrFail();
        $this->post('/buyer/verify-email', ['code' => $this->latestCode($user)])->assertRedirect('/buyer/onboarding/profile');
        $this->get('/buyer/onboarding/profile')->assertOk();
        $this->post('/buyer/onboarding/profile', ['type' => 'individual'])->assertRedirect('/buyer/onboarding/location');
        $this->post('/buyer/onboarding/location', ['action' => 'skip'])->assertRedirect('/buyer/onboarding/welcome');
        $this->get('/buyer/onboarding/welcome')->assertOk();
        $this->post('/buyer/onboarding/complete')->assertRedirect('/');
        $this->get('/')->assertOk();
        $this->assertNotNull($user->fresh()->buyer_onboarded_at);
    }
}
