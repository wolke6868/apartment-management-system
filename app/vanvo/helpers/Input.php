<?php
/** Type checks for request values. Each method returns the value, or null when it is not acceptable. */
class Input {
    /** A whole number between $min and $max. */
    public static function int($value, $min = 0, $max = 2147483647) {
        if (!is_string($value) || !preg_match('/^\d{1,10}$/', trim($value))) return null;
        $number = (int)trim($value);
        return $number >= $min && $number <= $max ? $number : null;
    }

    /** A non-negative amount or size such as "200000" or "52.5": no sign, exponent or thousands separator. */
    public static function amount($value, $max = 2147483647) {
        if (!is_string($value) || !preg_match('/^\d{1,13}(\.\d+)?$/', trim($value))) return null;
        return (float)trim($value) <= $max ? trim($value) : null;
    }

    /** Trimmed, non-empty text of at most $max characters. */
    public static function text($value, $max) {
        if (!is_string($value)) return null;
        $value = trim($value);
        return $value !== '' && mb_strlen($value, 'UTF-8') <= $max ? $value : null;
    }

    public static function oneOf($value, array $allowed) {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }
}
