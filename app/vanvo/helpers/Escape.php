<?php
/**
 * Output escaping by context (see docs/HTTP_SECURITY.md). Escape when writing the page, never before storing.
 */

/** HTML text and quoted HTML attribute values. */
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * A PHP value as a JavaScript literal inside <script>. Nothing in the result can close the script element
 * or a string. Not for HTML attributes: there, put e(js($value)) in a data-* attribute and JSON.parse it.
 */
function js($value) {
    return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}
