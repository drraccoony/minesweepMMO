<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Translation\PotentiallyTranslatedString;

class ValidTurnstile implements ValidationRule
{
    public function __construct(private readonly ?string $ip = null) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            $fail('Please complete the verification challenge.');

            return;
        }

        $secret = config('services.turnstile.secret_key');
        if (! $secret) {
            return;
        }

        try {
            $response = Http::asForm()
                ->timeout(5)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret' => $secret,
                    'response' => $value,
                    'remoteip' => $this->ip,
                ]);
        } catch (\Throwable $e) {
            Log::warning('Turnstile verification request failed.', ['message' => $e->getMessage()]);
            $fail('Could not verify you are human. Please try again.');

            return;
        }

        if (! $response->json('success', false)) {
            $fail('Verification failed. Please try again.');
        }
    }
}
