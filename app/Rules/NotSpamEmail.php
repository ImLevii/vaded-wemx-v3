<?php

namespace App\Rules;

use App\Support\SpamEmail;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Rejects throwaway / dot-stuffed Gmail addresses and second accounts on the
 * same Gmail inbox. Toggle: Admin › Settings › Authentication › Block Spam Emails.
 */
class NotSpamEmail implements ValidationRule
{
    public function __construct(private ?int $ignoreUserId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! SpamEmail::enabled() || ! is_string($value)) {
            return;
        }

        if (SpamEmail::reason($value) !== null) {
            $fail('This email address looks like a spam or throwaway address. Please use your real email address.');

            return;
        }

        if (SpamEmail::duplicateOf($value, $this->ignoreUserId)) {
            $fail('An account already exists for this email inbox.');
        }
    }
}
