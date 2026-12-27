<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidBvn implements ValidationRule
{
    /**
     * Known sequential, repeated, or test placeholder BVNs that must never be accepted.
     */
    private const BLOCKED_BVNS = [
        '00000000000',
        '11111111111',
        '22222222222',
        '33333333333',
        '44444444444',
        '55555555555',
        '66666666666',
        '77777777777',
        '88888888888',
        '99999999999',
        '01234567890',
        '12345678901',
        '12345678900',
        '12345678910',
        '98765432109',
        '09876543210',
        '22113344556',
        '22334455667',
        '11223344556',
        '00112233445',
    ];

    /**
     * Determine if the given string is a syntactically plausible 11-digit BVN.
     */
    public static function isValidFormat(mixed $value): bool
    {
        if (!is_string($value) && !is_int($value)) {
            return false;
        }

        $bvn = trim((string) $value);

        // Must be strictly 11 ASCII digits
        if (!preg_match('/^\d{11}$/', $bvn)) {
            return false;
        }

        if (in_array($bvn, self::BLOCKED_BVNS, true)) {
            return false;
        }

        // Reject repeated single digit or overly uniform digits (fewer than 3 unique digits)
        if (count(array_unique(str_split($bvn))) < 3) {
            return false;
        }

        // Reject 7+ consecutive ascending or descending sequential digits (e.g. 1234567..., 9876543...)
        $asc  = '01234567890';
        $desc = '09876543210';
        for ($i = 0; $i <= strlen($bvn) - 7; $i++) {
            $slice = substr($bvn, $i, 7);
            if (str_contains($asc, $slice) || str_contains($desc, $slice)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!self::isValidFormat($value)) {
            $fail('Please enter a valid 11-digit Bank Verification Number (BVN).');
        }
    }
}
