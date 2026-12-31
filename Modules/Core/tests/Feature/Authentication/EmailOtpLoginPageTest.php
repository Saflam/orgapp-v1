<?php

namespace Modules\Core\Tests\Feature\Authentication;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Modules\Core\Models\OtpChallenge;
use Modules\Core\Notifications\OtpNotification;
use Modules\Core\Services\OtpService;
use Tests\TestCase;

class EmailOtpLoginPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_requesting_email_otp_persists_a_nested_session_challenge_for_the_verification_page(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $response = $this->post(route('login.request-otp'), [
            'email' => $user->email,
        ]);

        $response->assertRedirect(route('login.verify.form'));
        $this->assertNotNull(session('auth.otp_challenge_id'));
        $this->assertSame($user->email, session('auth.otp_email'));

        $this->get(route('login.verify.form'))
            ->assertOk()
            ->assertSee('Code expires in');

        $this->assertDatabaseHas('otp_challenges', [
            'id' => session('auth.otp_challenge_id'),
            'user_id' => $user->id,
            'purpose' => 'login',
            'channel' => 'email',
        ]);
    }

    public function test_verification_page_displays_expiry_and_resend_timers(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $challenge = app(OtpService::class)->create($user, 'login', 'email', $user->email)['challenge'];

        $response = $this->withSession([
            'auth.otp_challenge_id' => $challenge->id,
            'auth.otp_email' => $user->email,
            'auth.otp_resend_available_at' => now()->addSeconds(30)->timestamp,
        ])->get(route('login.verify.form'));

        $response->assertOk();
        $response->assertSee('Code expires in');
        $response->assertSee('Resend OTP');
        $response->assertSee('otp-expiry-countdown', false);
    }

    public function test_resending_otp_creates_a_new_challenge_and_invalidates_the_previous_code(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $old = app(OtpService::class)->create($user, 'login', 'email', $user->email);
        $oldChallenge = $old['challenge'];

        $response = $this->withSession([
            'auth.otp_challenge_id' => $oldChallenge->id,
            'auth.otp_email' => $user->email,
            'auth.otp_resend_available_at' => now()->subSecond()->timestamp,
        ])->post(route('login.verify.resend'));

        $response->assertRedirect(route('login.verify.form'));
        $newChallengeId = session('auth.otp_challenge_id');

        $this->assertNotSame($oldChallenge->id, $newChallengeId);
        $this->assertTrue($oldChallenge->fresh()->expires_at->isPast());
        $this->assertTrue(OtpChallenge::query()->findOrFail($newChallengeId)->expires_at->isFuture());
        $this->assertFalse(app(OtpService::class)->verify($oldChallenge->fresh(), $old['code']));
        Notification::assertSentTo(new AnonymousNotifiable, OtpNotification::class);
    }

    public function test_resending_otp_is_blocked_during_the_cooldown(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $challenge = app(OtpService::class)->create($user, 'login', 'email', $user->email)['challenge'];

        $response = $this->withSession([
            'auth.otp_challenge_id' => $challenge->id,
            'auth.otp_email' => $user->email,
            'auth.otp_resend_available_at' => now()->addSeconds(30)->timestamp,
        ])->post(route('login.verify.resend'));

        $response->assertRedirect();
        $this->assertSame($challenge->id, session('auth.otp_challenge_id'));
        $this->assertDatabaseCount('otp_challenges', 1);
    }
}
