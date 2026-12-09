<?php

namespace Zapmed\SparCore\Livewire;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;
use Zapmed\SparCore\Contracts\OtpSender;
use Zapmed\SparCore\Services\SparPhone;

/**
 * Shared phone + one-time-code steps for the two public sign-up doors:
 *   - the counter flyer (SparJoin): anyone with a phone can scan it
 *   - the staff-shown counter QR (SparCounterClaim): one identified member
 *
 * Security rules this class enforces for both:
 *   - the code is sent to the typed number; knowing a number is not enough
 *   - verified state lives in the SERVER session, never in a public property
 *     (public properties can be edited by the browser)
 *   - sends are rate limited per phone and per IP so the page cannot be used
 *     to spend SMS credits or spam someone
 *   - the screen never says whether a number is already on file before the
 *     code is verified
 */
abstract class SparJoinBase extends Component
{
    public string $step = 'phone'; // phone | verify | details | done | expired
    public string $phone = '';
    public string $otp = '';
    public string $error = '';
    public string $maskedPhone = '';

    protected const SESSION_KEY = 'spar_join_verified';

    private const MAX_OTP_ATTEMPTS = 5;
    private const SENDS_PER_PHONE_PER_HOUR = 3;
    private const SENDS_PER_IP_PER_HOUR = 10;

    /** Who is this for: 'flyer' or 'counter'. Used for audit and wording. */
    abstract protected function mode(): string;

    /** Called after the code is verified. Must set $step / redirect. */
    abstract protected function onVerified(string $local): void;

    /** Subclasses can refuse to start (for example an expired counter QR). */
    protected function canStart(): bool
    {
        return true;
    }

    public function sendOtp(): void
    {
        $this->error = '';

        if (! $this->canStart()) {
            $this->step = 'expired';
            return;
        }

        $this->validate(['phone' => 'required|string|min:9|max:20']);

        $local = app(SparPhone::class)->normalise($this->phone);
        if ($local === null) {
            $this->error = 'Please enter a valid South African cellphone number, for example 082 123 4567.';
            return;
        }

        $ipKey = 'spar-join-ip:' . request()->ip();
        $phoneKey = 'spar-join-phone:' . sha1($local);
        if (RateLimiter::tooManyAttempts($ipKey, self::SENDS_PER_IP_PER_HOUR)
            || RateLimiter::tooManyAttempts($phoneKey, self::SENDS_PER_PHONE_PER_HOUR)) {
            $this->error = 'Too many codes requested. Please wait a while and try again, or ask at the counter.';
            return;
        }
        RateLimiter::hit($ipKey, 3600);
        RateLimiter::hit($phoneKey, 3600);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $sent = false;
        try {
            $sent = app(OtpSender::class)->sendOtp($local, $code);
        } catch (\Throwable $e) {
            Log::warning('SPAR join: OTP send threw', ['error' => $e->getMessage()]);
        }

        if (! $sent) {
            $this->error = 'We could not send a code to that number right now. Please ask at the counter.';
            return;
        }

        Cache::put($this->otpKey($local), ['code' => $code, 'attempts' => 0],
            now()->addMinutes((int) config('spar.link.otp_ttl_minutes', 10)));

        // Only ever shown on a developer machine or in tests, never on staging or live.
        if (app()->environment('local', 'testing')) {
            session()->flash('dev_otp', $code);
        }

        $this->phone = $local;
        $this->maskedPhone = app(SparPhone::class)->mask($local);
        $this->otp = '';
        $this->step = 'verify';
    }

    public function verifyOtp(): void
    {
        $this->error = '';
        $this->validate(['otp' => 'required|string|size:6']);

        $local = app(SparPhone::class)->normalise($this->phone);
        if ($local === null) {
            $this->step = 'phone';
            return;
        }

        $key = $this->otpKey($local);
        $cached = Cache::get($key);

        if (! $cached) {
            $this->error = 'That code has expired. Please request a new one.';
            $this->step = 'phone';
            return;
        }

        if (($cached['attempts'] ?? 0) >= self::MAX_OTP_ATTEMPTS) {
            Cache::forget($key);
            $this->error = 'Too many wrong codes. Please request a new one.';
            $this->step = 'phone';
            return;
        }

        $cached['attempts'] = ($cached['attempts'] ?? 0) + 1;
        Cache::put($key, $cached, now()->addMinutes((int) config('spar.link.otp_ttl_minutes', 10)));

        if (! hash_equals((string) $cached['code'], $this->otp)) {
            $this->error = 'That code is not right. Please try again.';
            return;
        }

        Cache::forget($key);
        $this->otp = '';
        $this->onVerified($local);
    }

    /** "Send it again" on the code screen. The same hourly limits apply. */
    public function resendOtp(): void
    {
        if ($this->step !== 'verify' || trim($this->phone) === '') {
            $this->step = 'phone';
            return;
        }

        $this->sendOtp();

        if ($this->error === '') {
            session()->flash('resent', true);
        }
    }

    public function back(): void
    {
        $this->step = 'phone';
        $this->otp = '';
        $this->error = '';
    }

    /** The verified-number record kept on the server. Null when nothing verified. */
    protected function verifiedPhone(): ?string
    {
        $state = session(self::SESSION_KEY);
        if (! is_array($state) || ($state['mode'] ?? null) !== $this->mode()) {
            return null;
        }

        // A verification is good for 30 minutes.
        if (($state['at'] ?? 0) < now()->subMinutes(30)->timestamp) {
            return null;
        }

        return $state['phone'] ?? null;
    }

    protected function rememberVerified(string $local): void
    {
        session([self::SESSION_KEY => ['phone' => $local, 'mode' => $this->mode(), 'at' => now()->timestamp]]);
    }

    protected function forgetVerified(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    private function otpKey(string $local): string
    {
        return 'spar_join_otp_' . $this->mode() . '_' . sha1(session()->getId() . '|' . $local);
    }

    public function render()
    {
        return view('spar::livewire.spar-join', ['mode' => $this->mode()])
            ->layout(config('spar.layouts.patient', 'layouts.spar-meds'));
    }
}
