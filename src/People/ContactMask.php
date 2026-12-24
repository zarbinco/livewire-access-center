<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\People;

/**
 * Hides most of an email address or phone number, so the page shows enough
 * to tell people apart without exposing their contact details.
 */
final class ContactMask
{
    public static function mask(string $contact): string
    {
        $contact = trim($contact);

        if ($contact === '') {
            return '';
        }

        if (str_contains($contact, '@')) {
            [$local, $domain] = explode('@', $contact, 2);

            return mb_substr($local, 0, 1).'***@'.$domain;
        }

        $length = mb_strlen($contact);

        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        $keep = $length >= 8 ? 3 : 1;

        return mb_substr($contact, 0, $keep).str_repeat('*', $length - $keep - 2).mb_substr($contact, -2);
    }
}
