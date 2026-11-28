<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/** Two-factor sign-in screens (CRM §24): set up, enter a code, manage, and a superadmin reset. */
class TwoFactorController extends Controller
{
    public function challenge(Request $request): View|RedirectResponse
    {
        if (!TwoFactor::enabled($request->user())) {
            return redirect()->route('two-factor.setup');
        }

        return view('admin.two-factor.challenge');
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $request->user();
        $key = 'two-factor:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['code' => 'Too many tries. Wait '.RateLimiter::availableIn($key).' seconds and try again.']);
        }
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
        if (!TwoFactor::verify($user, $code)) {
            RateLimiter::hit($key, 300);

            return back()->withErrors(['code' => 'That code is not right. Use the newest code from your app, or a recovery code.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put(TwoFactor::SESSION, now()->timestamp);

        return redirect()->intended(route('home'));
    }

    public function setup(Request $request): View
    {
        $user = $request->user();
        // Keep the same unconfirmed secret while the person is setting up (reloading the page must not change the QR).
        $secret = !TwoFactor::enabled($user) && TwoFactor::secret($user) ? TwoFactor::secret($user) : TwoFactor::begin($user);

        return view('admin.two-factor.setup', ['secret' => $secret, 'uri' => TwoFactor::uri($user, $secret), 'required' => TwoFactor::required($user)]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
        $codes = TwoFactor::confirm($request->user(), $code);
        if ($codes === null) {
            return back()->withErrors(['code' => 'That code is not right. Check the time on your phone and use the newest code.']);
        }
        $request->session()->put(TwoFactor::SESSION, now()->timestamp);

        return redirect()->route('security.manage')->with('recovery_codes', $codes);
    }

    public function manage(Request $request): View
    {
        $user = $request->user();

        return view('admin.two-factor.manage', [
            'enabled' => TwoFactor::enabled($user), 'required' => $user->hasAnyRole(TwoFactor::requiredRoles()),
            'left' => TwoFactor::recoveryLeft($user), 'codes' => session('recovery_codes'),
            'roles' => TwoFactor::requiredRoles(), 'allRoles' => \Spatie\Permission\Models\Role::orderBy('name')->pluck('name'),
        ]);
    }

    public function newCodes(Request $request): RedirectResponse
    {
        abort_unless(TwoFactor::enabled($request->user()), 422);

        return back()->with('recovery_codes', TwoFactor::newRecoveryCodes($request->user()))->with('message', 'New recovery codes made — the old ones no longer work.');
    }

    /** Turn it off for yourself — only when your role does not require it. */
    public function disable(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->hasAnyRole(TwoFactor::requiredRoles()), 403, 'Your role requires two-factor sign-in.');
        TwoFactor::reset($user, $user);
        $request->session()->forget(TwoFactor::SESSION);

        return back()->with('message', 'Two-factor sign-in is off.');
    }

    /** Lost phone: a superadmin clears someone's two-factor; they set it up again at their next sign-in. */
    public function reset(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->hasRole('superadmin') && $request->user()->id !== $user->id, 403);
        TwoFactor::reset($user, $request->user());

        return back()->with('message', 'Two-factor reset for '.$user->name.'. They set it up again at their next sign-in.');
    }

    public function roles(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasRole('superadmin'), 403);
        $roles = $request->validate(['roles' => ['nullable', 'array'], 'roles.*' => ['string', 'exists:roles,name']])['roles'] ?? [];
        \App\Models\Setting::set('mfa_required_roles', implode(',', array_unique(array_merge(['superadmin'], $roles))));

        return back()->with('message', 'Saved. Superadmin always needs two-factor.');
    }
}
