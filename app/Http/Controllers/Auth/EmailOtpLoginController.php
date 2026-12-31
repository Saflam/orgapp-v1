<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Models\OtpChallenge;
use Modules\Core\Services\AuthenticationService;
use App\Support\Organization\OrganizationResolver;

class EmailOtpLoginController
{
    public function showLogin(
        Request $request,
        OrganizationResolver $organizationResolver,
    ): View|RedirectResponse {
        if ($request->user()) {
            return redirect()->to($this->homeDestination($request, $organizationResolver));
        }

        return view('auth.login');
    }

    public function requestOtp(Request $request, AuthenticationService $authenticationService, OrganizationResolver $organizationResolver): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        // Tenant-host login can use that organization's WhatsApp permissions and channel.
        // Central-host login has no tenant context and therefore keeps email-only OTP.
        $organization = $organizationResolver->resolve($request->getHost());
        $result = $authenticationService->requestEmailOtp($validated['email'], $organization);

        // Session Store::put(array) treats array keys as literal keys. It does
        // not interpret dotted keys as nested paths, while get()/has() do.
        // Store the values under a real nested 'auth' array so the next request
        // can retrieve them with auth.otp_challenge_id, auth.otp_email, etc.
        $request->session()->put('auth', array_merge(
            (array) $request->session()->get('auth', []),
            [
                'otp_challenge_id' => $result['challenge']->id,
                'otp_email' => $validated['email'],
                'otp_resend_available_at' => now()->addSeconds(30)->timestamp,
            ],
        ));

        return redirect()->route('login.verify.form')
            ->with('status', 'A sign-in code has been sent to your email address. If WhatsApp is enabled for this organization and a phone number is available, it may also be sent to WhatsApp.');
    }

    public function showVerify(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('auth.otp_challenge_id')) {
            return redirect()->route('login')
                ->withErrors(['email' => 'Request a sign-in code first.']);
        }

        $challenge = OtpChallenge::query()->find($request->session()->get('auth.otp_challenge_id'));

        if (! $challenge || $challenge->purpose !== 'login' || $challenge->channel !== 'email') {
            $request->session()->forget(['auth.otp_challenge_id', 'auth.otp_email', 'auth.otp_resend_available_at']);

            return redirect()->route('login')->withErrors(['email' => 'Request a new sign-in code.']);
        }

        return view('auth.verify-otp', [
            'email' => $request->session()->get('auth.otp_email'),
            'otpExpiresAt' => $challenge->expires_at->timestamp * 1000,
            'resendAvailableAt' => ((int) $request->session()->get('auth.otp_resend_available_at', now()->timestamp)) * 1000,
        ]);
    }

    public function resendOtp(
        Request $request,
        AuthenticationService $authenticationService,
        OrganizationResolver $organizationResolver,
    ): RedirectResponse {
        $challengeId = $request->session()->get('auth.otp_challenge_id');
        $email = $request->session()->get('auth.otp_email');
        $challenge = $challengeId ? OtpChallenge::query()->find($challengeId) : null;

        if (! $challenge || ! is_string($email) || $challenge->purpose !== 'login' || $challenge->channel !== 'email' || strcasecmp($challenge->destination, $email) !== 0) {
            $request->session()->forget(['auth.otp_challenge_id', 'auth.otp_email', 'auth.otp_resend_available_at']);

            return redirect()->route('login')->withErrors(['email' => 'Your sign-in session has expired. Please request a new code.']);
        }

        $resendAvailableAt = (int) $request->session()->get('auth.otp_resend_available_at', 0);
        if ($resendAvailableAt > now()->timestamp) {
            return back()->with('status', 'Please wait before requesting another code.');
        }

        $organization = $organizationResolver->resolve($request->getHost());
        $result = $authenticationService->requestEmailOtp($email, $organization);

        // Only invalidate the previous code after the replacement has been issued.
        $challenge->forceFill(['expires_at' => now()])->save();

        $request->session()->put('auth', array_merge(
            (array) $request->session()->get('auth', []),
            [
                'otp_challenge_id' => $result['challenge']->id,
                'otp_email' => $email,
                'otp_resend_available_at' => now()->addSeconds(30)->timestamp,
            ],
        ));

        return redirect()->route('login.verify.form')
            ->with('status', 'A new sign-in code has been sent.');
    }

    public function verifyOtp(
        Request $request,
        AuthenticationService $authenticationService,
        OrganizationResolver $organizationResolver,
    ): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'digits:6'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $challengeId = $request->session()->get('auth.otp_challenge_id');
        $challenge = OtpChallenge::query()->findOrFail($challengeId);

        $authenticationService->verifyEmailOtp($challenge, $validated['code'], (bool) ($validated['remember'] ?? false));

        $request->session()->regenerate();
        $request->session()->forget(['auth.otp_challenge_id', 'auth.otp_email', 'auth.otp_resend_available_at']);

        // Browser login always lands on the public home page. The intended URL
        // is deliberately ignored so roles, permissions, and protected-page
        // redirects cannot change the post-login destination.
        return redirect()->to($this->homeDestination($request, $organizationResolver))
            ->with('status', 'You are now signed in.');
    }


    /**
     * Return the public homepage for the current host, whether central or tenant.
     */
    private function homeDestination(
        Request $request,
        OrganizationResolver $organizationResolver,
    ): string {
        return $organizationResolver->resolve($request->getHost()) !== null
            ? '/home'
            : '/';
    }

}
