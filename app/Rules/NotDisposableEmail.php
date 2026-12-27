<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NotDisposableEmail implements ValidationRule
{
    private const DISPOSABLE_DOMAINS = [
        '10minutemail.com',
        '10minutemail.net',
        '10minutemail.org',
        '20minutemail.com',
        '33mail.com',
        'anonbox.net',
        'burnermail.io',
        'discard.email',
        'dispostable.com',
        'dropmail.me',
        'emailondeck.com',
        'fakeinbox.com',
        'getairmail.com',
        'getnada.com',
        'grr.la',
        'guerrillamail.biz',
        'guerrillamail.com',
        'guerrillamail.de',
        'guerrillamail.info',
        'guerrillamail.net',
        'guerrillamail.org',
        'guerrillamailblock.com',
        'harakirimail.com',
        'inboxbear.com',
        'incognitomail.org',
        'mailcatch.com',
        'maildrop.cc',
        'mailinator.com',
        'mailinator.net',
        'mailnesia.com',
        'mailnull.com',
        'mintemail.com',
        'moakt.com',
        'mohmal.com',
        'mytemp.email',
        'nada.email',
        'pokemail.net',
        'sharklasers.com',
        'spam4.me',
        'temp-mail.io',
        'temp-mail.org',
        'tempail.com',
        'tempmail.com',
        'tempmail.net',
        'tempmailo.com',
        'tempr.email',
        'throwawaymail.com',
        'trashmail.com',
        'trashmail.me',
        'trashmail.net',
        'yopmail.com',
        'yopmail.fr',
        'yopmail.net',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $email = strtolower(trim((string) $value));
        $atPos = strrpos($email, '@');
        if ($atPos === false) {
            return;
        }

        $domain = substr($email, $atPos + 1);
        if ($domain === '') {
            return;
        }

        foreach (self::DISPOSABLE_DOMAINS as $blocked) {
            if ($domain === $blocked || str_ends_with($domain, '.' . $blocked)) {
                $fail('Temporary or disposable email addresses are not permitted.');
                return;
            }
        }
    }
}
