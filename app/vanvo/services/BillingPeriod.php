<?php
/** A billing period is a calendar month written YYYY-MM, in the application time zone. */
class BillingPeriod {
    public static function isValid($value) {
        return is_string($value) && preg_match('/\A[1-9]\d{3}-(0[1-9]|1[0-2])\z/', $value) === 1;
    }

    /** Period that contains the instant $timestamp (default: now). */
    public static function current($timestamp = null) {
        return date('Y-m', $timestamp ?? time());
    }

    public static function previous($period) {
        [$year, $month] = array_map('intval', explode('-', $period));
        return $month === 1 ? sprintf('%04d-12', $year - 1) : sprintf('%04d-%02d', $year, $month - 1);
    }

    /** MM/YYYY, for people. */
    public static function label($period) {
        return substr($period, 5, 2) . '/' . substr($period, 0, 4);
    }
}
