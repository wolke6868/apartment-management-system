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
        // All scripts, styles and fonts are local. 'unsafe-inline' remains because the views still use
        // inline <script>, style= and on...= handlers, so this policy does NOT stop injected inline code.
        // The only other origin is the optional administrative-unit API of the add-building form.
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; "
            . "img-src 'self' data: blob:; font-src 'self'; connect-src 'self' https://provinces.open-api.vn; "
            . "form-action 'self'; frame-ancestors 'none'; object-src 'none'; base-uri 'self'");
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }
}
