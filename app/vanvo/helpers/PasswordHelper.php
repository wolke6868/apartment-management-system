<?php
/**
 * The only place that hashes, verifies, generates and judges passwords (see docs/AUTHENTICATION.md).
 * Passwords are used exactly as typed: never trimmed, filtered or truncated.
 */
class PasswordHelper {
    const MIN_LENGTH = 15;       // characters; no second factor exists
    const MAX_LENGTH = 128;      // characters
    const MAX_BYTES = 1024;      // input larger than this is never hashed
    const BCRYPT_MAX_BYTES = 72; // bcrypt ignores everything after this
    const UNUSABLE = '!unset';   // stored for accounts that have no credential yet

    public static function algorithm() {
        return defined('PASSWORD_ARGON2ID') && in_array(PASSWORD_ARGON2ID, password_algos(), true)
            ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }

    public static function options() {
        return self::algorithm() === PASSWORD_BCRYPT
            ? ['cost' => 12]
            : ['memory_cost' => 65536, 'time_cost' => 3, 'threads' => 1];
    }

    public static function hash($password) {
        if (!self::acceptable($password)) throw new InvalidArgumentException('Password cannot be hashed.');
        $hash = password_hash($password, self::algorithm(), self::options());
        if (!is_string($hash) || $hash === '') throw new RuntimeException('Password hashing failed.');
        return $hash;
    }

    /** 'modern' (complete bcrypt/argon2 hash), 'legacy' (salted MD5) or 'invalid' (e.g. truncated). */
    public static function classify($hash, $salt) {
        $hash = (string)$hash;
        if (preg_match('/^\$2[aby]\$\d{2}\$[.\/A-Za-z0-9]{53}$/', $hash)
            || preg_match('/^\$argon2(id|i)\$v=\d+\$m=\d+,t=\d+,p=\d+\$[A-Za-z0-9+\/]+\$[A-Za-z0-9+\/]{43}$/', $hash)) {
            return 'modern';
        }
        if ((string)$salt !== '' && preg_match('/^[0-9a-f]{32}$/', $hash)) return 'legacy';
        return 'invalid';
    }

    /** Returns 'modern', 'legacy' or false. An invalid stored value never verifies. */
    public static function verify($password, $hash, $salt) {
        if (!is_string($password) || $password === '' || strlen($password) > self::MAX_BYTES) return false;
        $type = self::classify($hash, $salt);
        if ($type === 'modern') {
            if (strpos($hash, '$2') === 0 && strlen($password) > self::BCRYPT_MAX_BYTES) return false;
            return password_verify($password, $hash) ? 'modern' : false;
        }
        if ($type === 'legacy') {
            // Old code: md5(password . salt); its login form trimmed the input first.
            $match = hash_equals($hash, md5($password . $salt));
            $match = hash_equals($hash, md5(trim($password) . $salt)) || $match;
            return $match ? 'legacy' : false;
        }
        return false;
    }

    /** Hashing costs about the same as verifying; used when there is no account to verify. */
    public static function dummyVerify($password) {
        password_hash('timing-equaliser-' . random_int(0, PHP_INT_MAX), self::algorithm(), self::options());
    }

    public static function needsRehash($hash) {
        return password_needs_rehash($hash, self::algorithm(), self::options());
    }

    private static function acceptable($password) {
        return is_string($password) && $password !== '' && strlen($password) <= self::MAX_BYTES
            && strpos($password, "\0") === false
            && (self::algorithm() !== PASSWORD_BCRYPT || strlen($password) <= self::BCRYPT_MAX_BYTES);
    }

    /** Policy for NEW passwords chosen by a person. Returns a message, or null if acceptable. */
    public static function policyError($password, array $personal = []) {
        if (!is_string($password) || !mb_check_encoding($password, 'UTF-8') || strpos($password, "\0") !== false) {
            return 'Mật khẩu chứa ký tự không hợp lệ.';
        }
        $length = mb_strlen($password, 'UTF-8');
        if ($length < self::MIN_LENGTH) return 'Mật khẩu mới phải có ít nhất ' . self::MIN_LENGTH . ' ký tự.';
        if ($length > self::MAX_LENGTH || !self::acceptable($password)) {
            return self::algorithm() === PASSWORD_BCRYPT
                ? 'Mật khẩu quá dài (tối đa 72 byte).'
                : 'Mật khẩu mới không được dài quá ' . self::MAX_LENGTH . ' ký tự.';
        }
        if (self::isCommon($password, $personal)) return 'Mật khẩu này quá phổ biến hoặc dễ đoán. Hãy chọn mật khẩu khác.';
        return null;
    }

    private static function isCommon($password, array $personal) {
        $value = preg_replace('/\s+/u', '', mb_strtolower($password, 'UTF-8'));
        if ($value === '') return true;
        // one short unit repeated: aaaaaaaa, abcabcabc, 1234512345
        if (preg_match('/^(.{1,6})\1+.{0,5}$/us', $value)) return true;
        // long runs of a keyboard row, the alphabet or the digits
        foreach (['01234567890123456789', '98765432109876543210', 'abcdefghijklmnopqrstuvwxyzabcdefghijklmnopqrstuvwxyz',
                  'qwertyuiopasdfghjklzxcvbnmqwertyuiop', '1qaz2wsx3edc4rfv5tgb6yhn7ujm8ik9ol0p'] as $run) {
            if (strpos($run, $value) !== false) return true;
        }
        $list = array_flip(file(__DIR__ . '/common-passwords.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        if (isset($list[$value])) return true;
        // a common word (possibly repeated) padded with digits or symbols
        $core = preg_replace('/[^\p{L}]/u', '', $value);
        if (preg_match('/^(password|passw0rd|matkhau|qwerty|admin|administrator|welcome|iloveyou|letmein|apartment|chungcu)\1*$/u', $core)) return true;
        foreach ($personal as $item) {
            $item = preg_replace('/\s+/u', '', mb_strtolower((string)$item, 'UTF-8'));
            // personal data making up most of the password
            if (mb_strlen($item) >= 4 && mb_strpos($value, $item) !== false && mb_strlen($value) - mb_strlen($item) < 6) return true;
        }
        return false;
    }

    /** Random one-time password (about 116 bits). */
    public static function temporary($length = 20) {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $out = '';
        for ($i = 0; $i < $length; $i++) $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        return $out;
    }
}
