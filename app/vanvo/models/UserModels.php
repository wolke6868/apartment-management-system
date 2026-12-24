<?php
class UserModels {
    private $db;

    public function __construct() {
        $this->db = new Database();
    }

    // 1. Tìm user bằng Email
    public function findUserByEmail($email) {
        $this->db->query("SELECT * FROM users WHERE email = :email");
        $this->db->bind(':email', $email);
        return $this->db->single();
    }

    // 2. Tìm user bằng Số điện thoại
    public function findUserByPhone($phone) {
        $this->db->query("SELECT * FROM users WHERE phone = :phone");
        $this->db->bind(':phone', $phone);
        return $this->db->single(); // Trả về object user hoặc false
    }

    // 3. Lấy thông tin user bằng ID
    public function getUserById($id) {
        $this->db->query("SELECT * FROM users WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    /** The account for a login name (users.email is unique; NULL accounts cannot log in). */
    public function findLoginAccount($email) {
        $email = Email::normalize($email);
        if ($email === null) return false;
        $this->db->query("SELECT *, (temp_password_expires_at IS NOT NULL AND temp_password_expires_at <= NOW()) AS temp_expired
                          FROM users WHERE email = :email LIMIT 2");
        $this->db->bind(':email', $email);
        $rows = $this->db->resultSet();
        // The column collation ignores accents and some invisible characters. Require the same text (ignoring
        // case), or variants of one address would each get their own throttle counters.
        return count($rows) === 1 && Email::key($rows[0]->email) === Email::key($email)
            ? $rows[0] : false;
    }

    /** True if another account (not $exceptId) already uses this phone or non-empty e-mail. */
    public function identifierTaken($phone, $email, $exceptId = 0) {
        $this->db->query("SELECT id FROM users WHERE id <> :id AND (phone = :phone OR (:e1 <> '' AND email = :e2)) LIMIT 1");
        $this->db->bind(':id', (int)$exceptId);
        $this->db->bind(':phone', $phone);
        $this->db->bind(':e1', Email::normalize($email));
        $this->db->bind(':e2', Email::normalize($email));
        return (bool)$this->db->single();
    }

    /**
     * The only way an account is created. With $issue the result carries a random temporary password
     * that must be changed at first login; without it the account cannot log in until an admin issues one.
     * The plain temporary password exists only in the returned array.
     */
    public function createAccount($fullname, $email, $phone, $role, $issue) {
        $email = Email::normalize($email);
        if ($email !== null && !Email::isValid($email)) throw new InvalidArgumentException('Invalid e-mail address.');
        $temporary = ($issue && $email !== null) ? PasswordHelper::temporary() : null;
        $hash = $temporary === null ? PasswordHelper::UNUSABLE : PasswordHelper::hash($temporary);

        $this->db->query('INSERT INTO users (fullname, email, phone, password, salt, role, avatar,
                                             must_change_password, reset_required, temp_password_expires_at)
                          VALUES (:name, :email, :phone, :pass, \'\', :role, \'default_user.png\', 1, :reset,
                                  IF(:issued = 1, NOW() + INTERVAL ' . (int)TEMP_PASSWORD_HOURS . ' HOUR, NULL))');
        $this->db->bind(':name', $fullname);
        $this->db->bind(':email', $email);
        $this->db->bind(':phone', $phone);
        $this->db->bind(':pass', $hash);
        $this->db->bind(':role', $role);
        $this->db->bind(':reset', $temporary === null ? 1 : 0);
        $this->db->bind(':issued', $temporary === null ? 0 : 1);
        $this->db->execute();
        return ['id' => (int)$this->db->lastInsertId(), 'fullname' => $fullname, 'email' => $email, 'password' => $temporary];
    }

    /** Replaces the credential with a new temporary password and ends every session of the account. */
    public function issueTemporaryPassword($id) {
        $temporary = PasswordHelper::temporary();
        $this->db->query('UPDATE users SET password = :pass, salt = \'\', must_change_password = 1, reset_required = 0,
                          temp_password_expires_at = NOW() + INTERVAL ' . (int)TEMP_PASSWORD_HOURS . ' HOUR,
                          password_changed_at = NULL, auth_version = auth_version + 1 WHERE id = :id');
        $this->db->bind(':pass', PasswordHelper::hash($temporary));
        $this->db->bind(':id', (int)$id);
        $this->db->execute();
        return $temporary;
    }

    /** A password chosen by the user. Other sessions become invalid through auth_version. */
    public function changePassword($id, $password) {
        $this->db->query('UPDATE users SET password = :pass, salt = \'\', must_change_password = 0, reset_required = 0,
                          temp_password_expires_at = NULL, password_changed_at = NOW(),
                          auth_version = auth_version + 1 WHERE id = :id');
        $this->db->bind(':pass', PasswordHelper::hash($password));
        $this->db->bind(':id', (int)$id);
        return $this->db->execute();
    }

    /**
     * Replaces the stored hash of the same password after a successful login (legacy MD5 or old parameters).
     * The old value in the WHERE clause keeps a concurrent change from being overwritten.
     */
    public function upgradeHash($id, $oldHash, $password, $forceChange) {
        $this->db->query('UPDATE users SET password = :pass, salt = \'\',
                          must_change_password = IF(:force = 1, 1, must_change_password)
                          WHERE id = :id AND password = :old');
        $this->db->bind(':pass', PasswordHelper::hash($password));
        $this->db->bind(':force', $forceChange ? 1 : 0);
        $this->db->bind(':id', (int)$id);
        $this->db->bind(':old', $oldHash);
        return $this->db->execute();
    }

    public function requirePasswordChange($id) {
        $this->db->query('UPDATE users SET must_change_password = 1 WHERE id = :id');
        $this->db->bind(':id', (int)$id);
        return $this->db->execute();
    }

    public function revokeSessions($id) {
        $this->db->query('UPDATE users SET auth_version = auth_version + 1 WHERE id = :id');
        $this->db->bind(':id', (int)$id);
        return $this->db->execute();
    }

    public function setEmail($id, $email) {
        if (!Email::isValid($email)) throw new InvalidArgumentException('Invalid e-mail address.');
        $this->db->query('UPDATE users SET email = :email WHERE id = :id');
        $this->db->bind(':email', $email);
        $this->db->bind(':id', (int)$id);
        return $this->db->execute();
    }

    // 5. Cập nhật Profile
    public function updateProfile($id, $fullname, $phone, $avatar = null) {
        if($avatar) {
            $sql = "UPDATE users SET fullname = :name, phone = :phone, avatar = :avatar WHERE id = :id";
        } else {
            $sql = "UPDATE users SET fullname = :name, phone = :phone WHERE id = :id";
        }
        $this->db->query($sql);
        $this->db->bind(':id', $id);
        $this->db->bind(':name', $fullname);
        $this->db->bind(':phone', $phone);
        if($avatar) {
            $this->db->bind(':avatar', $avatar);
        }
        return $this->db->execute();
    }
}
?>
