<?php

namespace App\Http\Controllers\Office;

use App\Domain\Support\DomainException as RuleBroken;
use App\Http\Controllers\Controller;
use App\Security\PasswordReset;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * "Forgot your username?" and "Forgot your password?" on the back-office sign-in page (see PasswordReset). Each answer
 * reads the same whether the account exists or not; ten tries a minute from one computer.
 */
class PasswordResetController extends Controller
{
    public function __construct(private readonly PasswordReset $reset) {}

    private function limit(Request $request): void
    {
        $key = 'office-reset:'.sha1((string) $request->ip());
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['login' => 'Too many tries. Wait '.RateLimiter::availableIn($key).' seconds, then try again.']);
        }
        RateLimiter::hit($key);
    }

    /** @param  callable(): array  $do */
    private function attempt(string $field, callable $do): JsonResponse
    {
        try {
            return response()->json($do());
        } catch (DomainException|RuleBroken $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    public function username(Request $request): JsonResponse
    {
        $this->limit($request);
        $d = $request->validate(['login' => ['required', 'string', 'max:255']], ['login.*' => 'Enter your e-mail address or phone number.']);

        return $this->attempt('login', function () use ($d) {
            $this->reset->sendUsername($d['login']);

            return ['message' => 'If an account has that e-mail address or phone number, its username is on the way there. Check your messages.'];
        });
    }

    public function start(Request $request): JsonResponse
    {
        $this->limit($request);
        $d = $request->validate(['login' => ['required', 'string', 'max:255']], ['login.*' => 'Enter your e-mail or username.']);

        return $this->attempt('login', fn () => match ($this->reset->start($d['login'])) {
            'admin' => ['step' => 'asked', 'message' => 'If that is your account, the people who manage users here have been asked to set a new password. They will tell you when it is done; then you choose your own when you sign in.'],
            default => ['step' => 'code', 'message' => 'If that is your account, a code is on the way to its phone and e-mail. It works for 10 minutes.'],
        });
    }

    public function code(Request $request): JsonResponse
    {
        $this->limit($request);
        $d = $request->validate(['code' => ['required', 'string', 'max:12']], ['code.*' => 'Enter the code from the message.']);

        return $this->attempt('code', fn () => ['step' => $this->reset->checkCode($d['code'])]);
    }

    public function second(Request $request): JsonResponse
    {
        $this->limit($request);
        $d = $request->validate(['code' => ['nullable', 'string', 'max:12'], 'recovery_code' => ['nullable', 'string', 'max:40']]);

        return $this->attempt('code', function () use ($d) {
            $this->reset->checkSecond($d['code'] ?? null, $d['recovery_code'] ?? null);

            return ['step' => 'new'];
        });
    }

    public function choose(Request $request): JsonResponse
    {
        $this->limit($request);
        $d = $request->validate(['password' => ['required', 'string', 'max:255', Password::min(12), 'confirmed']],
            ['password.confirmed' => 'The two passwords are not the same.', 'password.required' => 'Choose a new password.']);

        return $this->attempt('password', function () use ($d) {
            $user = $this->reset->choose($d['password']);

            return ['step' => 'done', 'login' => $user->username, 'message' => 'Your new password is saved. Sign in with it now.'];
        });
    }
}
