<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Support\AccountDestination;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BuyerOnboardingController extends Controller
{
    public function profile(Request $request): View
    {
        return view('onboarding.profile', ['workspace' => 'buyer', 'profile' => $request->user()->buyerProfile()->first()]);
    }

    public function saveProfile(Request $request): RedirectResponse
    {
        $data = $request->validate(['type' => ['required', 'in:individual,business'], 'business_name' => ['exclude_unless:type,business', 'required_if:type,business', 'nullable', 'string', 'max:255']]);
        $request->user()->buyerProfile()->updateOrCreate([], ['type' => $data['type'], 'business_name' => $data['type'] === 'business' ? $data['business_name'] : null]);

        return $request->user()->buyer_onboarded_at ? back()->with('status', 'Your profile has been saved.') : redirect()->route('buyer.onboarding.location');
    }

    public function location(Request $request): View|RedirectResponse
    {
        if (! $request->user()->buyerProfile()->first()) {
            return redirect()->route('buyer.onboarding.profile');
        }

        return view('onboarding.location', ['workspace' => 'buyer', 'profile' => $request->user()->buyerProfile()->first()]);
    }

    public function saveLocation(Request $request): RedirectResponse
    {
        $profile = $request->user()->buyerProfile()->first();
        if (! $profile) {
            return redirect()->route('buyer.onboarding.profile');
        }
        if ($request->input('action') === 'skip') {
            if (! $request->user()->buyer_onboarded_at) {
                $profile->update(['location_step_completed_at' => now()]);
            }
        } else {
            $data = $request->validate(['city' => ['required', 'string', 'max:120'], 'address_line' => ['nullable', 'string', 'max:255']]);
            $profile->update([...$data, 'location_step_completed_at' => now()]);
        }

        return $request->user()->buyer_onboarded_at ? back()->with('status', 'Your delivery location has been saved.') : redirect()->route('buyer.onboarding.welcome');
    }

    public function welcome(Request $request): View|RedirectResponse
    {
        $profile = $request->user()->buyerProfile()->first();
        if (! $profile || ! $profile->location_step_completed_at) {
            return redirect(AccountDestination::for($request->user(), 'buyer'));
        }

        return view('onboarding.welcome', ['workspace' => 'buyer']);
    }

    public function complete(Request $request): RedirectResponse
    {
        $profile = $request->user()->buyerProfile()->first();
        if (! $profile || ! $profile->location_step_completed_at) {
            return redirect(AccountDestination::for($request->user(), 'buyer'));
        }
        if (! $request->user()->buyer_onboarded_at) {
            $request->user()->forceFill(['buyer_onboarded_at' => now()])->save();
            AuditEvent::create(['actor_id' => $request->user()->id, 'action' => 'buyer.onboarded', 'subject_type' => 'user', 'subject_id' => $request->user()->id]);
        }

        return redirect()->route('catalog');
    }
}
