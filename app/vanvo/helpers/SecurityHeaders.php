<?php
/**
 * Headers of every PHP response (see docs/HTTP_SECURITY.md). A later header() call of an action
 * (media caching, issued credentials) replaces the value set here.
 */
class SecurityHeaders {
    public static function send() {
        header_remove('X-Powered-By');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        // Deliberately no script-src/style-src yet: the views still use inline code and CDN files.
        header("Content-Security-Policy: frame-ancestors 'none'; object-src 'none'; base-uri 'self'");
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }
}
