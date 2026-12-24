<?php
/**
 * Failed-attempt limits kept in the database, so a new session or cookie does not reset them.
 * An attempt is counted BEFORE the password is checked, under a row lock, so parallel requests
 * cannot exceed the limit. Blocks are temporary; a blocked attempt does not extend them.
 */
class LoginThrottleModels {
    // scope => [attempts before the first block, first block seconds, longest block seconds]
    const LIMITS = [
        'pair'  => [5, 30, 900],    // identifier + source address
        'ip'    => [30, 30, 900],   // source address
        'email' => [100, 60, 60],   // identifier from anywhere: short, so others cannot lock the owner out for long
        'pw'    => [5, 30, 900],    // current-password checks of a logged-in user
    ];
    const FORGET_AFTER = 3600;      // seconds without attempts after which the count restarts

    private $db;

    public function __construct() {
        $this->db = new Database();
    }

    /** Source address as seen by the server. X-Forwarded-For is ignored: no trusted proxy exists. */
    public static function source() {
        return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }

    public static function loginKeys($email) {
        $email = mb_strtolower(trim($email), 'UTF-8');
        return ['pair' => $email . '|' . self::source(), 'ip' => self::source(), 'email' => $email];
    }

    /** Counts one attempt for every key. False (and nothing counted) if any of them is blocked. */
    public function attempt(array $keys) {
        $this->db->query('DELETE FROM login_throttle WHERE last_attempt_at < NOW() - INTERVAL 1 DAY');
        $this->db->execute();
        $hashed = $this->hashed($keys);
        $count = function () use ($hashed) {
            $rows = [];
            foreach ($hashed as $key => $scope) {
                $this->db->query('INSERT INTO login_throttle (throttle_key, failures, last_attempt_at) VALUES (:k, 0, NOW())
                                  ON DUPLICATE KEY UPDATE throttle_key = throttle_key');
                $this->db->bind(':k', $key);
                $this->db->execute();
                $this->db->query('SELECT failures, blocked_until > NOW() AS blocked,
                                         TIMESTAMPDIFF(SECOND, last_attempt_at, NOW()) AS age
                                  FROM login_throttle WHERE throttle_key = :k FOR UPDATE');
                $this->db->bind(':k', $key);
                $rows[$key] = $this->db->single();
                if ($rows[$key]->blocked) return false;
            }
            foreach ($hashed as $key => $scope) {
                list($limit, $first, $longest) = self::LIMITS[$scope];
                $count = ($rows[$key]->age >= self::FORGET_AFTER ? 0 : (int)$rows[$key]->failures) + 1;
                $seconds = $count >= $limit ? (int)min($longest, $first * pow(2, min($count - $limit, 10))) : 0;
                $this->db->query('UPDATE login_throttle SET failures = :f, last_attempt_at = NOW(),
                                  blocked_until = IF(:s1 > 0, NOW() + INTERVAL :s2 SECOND, NULL) WHERE throttle_key = :k');
                $this->db->bind(':f', $count);
                $this->db->bind(':s1', $seconds);
                $this->db->bind(':s2', $seconds);
                $this->db->bind(':k', $key);
                $this->db->execute();
            }
            return true;
        };
        // Parallel requests can deadlock; retry, and let the error through (no login) if it persists.
        for ($try = 1; ; $try++) {
            try {
                return Database::transaction($count);
            } catch (PDOException $e) {
                if ($e->getCode() !== '40001' || $try >= 3) throw $e;
            }
        }
    }

    /** The attempt succeeded: forget the identifier counters and take it back from the address counter. */
    public function succeeded(array $keys) {
        foreach ($this->hashed($keys) as $key => $scope) {
            if ($scope === 'ip') {
                $this->db->query('UPDATE login_throttle SET blocked_until = IF(failures > :l, blocked_until, NULL),
                                  failures = IF(failures > 0, failures - 1, 0) WHERE throttle_key = :k');
                $this->db->bind(':l', self::LIMITS['ip'][0]);
            } else {
                $this->db->query('DELETE FROM login_throttle WHERE throttle_key = :k');
            }
            $this->db->bind(':k', $key);
            $this->db->execute();
        }
    }

    // sha256 keys (no e-mail or address stored in clear), in a fixed order to avoid deadlocks
    private function hashed(array $keys) {
        $out = [];
        foreach ($keys as $scope => $value) $out[hash('sha256', $scope . '|' . $value)] = $scope;
        ksort($out);
        return $out;
    }
}
