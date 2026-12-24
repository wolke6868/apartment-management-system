<?php
/**
 * The one rule for account e-mail addresses (see docs/AUTHENTICATION.md):
 * surrounding blanks are removed, "no address" is NULL, only printable ASCII is accepted,
 * and two addresses are the same when they differ only in letter case (as the UNIQUE index sees it).
 * The stored text keeps the letter case typed.
 */
class Email {
    const MAX_LENGTH = 100; // users.email

    /** Trimmed text, or null for an empty or non-string value. */
    public static function normalize($raw) {
        $value = is_string($raw) ? trim($raw) : '';
        return $value === '' ? null : $value;
    }

    public static function isValid($email) {
        return is_string($email) && strlen($email) <= self::MAX_LENGTH
            && preg_match('/\A[\x21-\x7e]+\z/', $email) === 1
            && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** Comparison form, for login matching and throttle counters. */
    public static function key($email) {
        return mb_strtolower((string)self::normalize($email), 'UTF-8');
    }
}
