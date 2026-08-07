<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class NotProfane implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $normalized = strtr(strtolower($value), [
            '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's',
        ]);
        $normalized = preg_replace('/[^a-z]/', '', $normalized);

        foreach (config('profanity.words', []) as $word) {
            if ($word !== '' && str_contains($normalized, $word)) {
                $fail('The :attribute contains language that is not allowed.');

                return;
            }
        }
    }
}
