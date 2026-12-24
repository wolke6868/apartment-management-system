<?php
/**
 * Central authorization (see docs/AUTHORIZATION.md).
 *
 * Rules of this class:
 *  - The role is re-read from the users table on every request; it is never taken from client data.
 *  - Manager scope comes only from building_managers.
 *  - The building of an object is read from the database, never from a request parameter.
 *  - Every denial ends the request.
 */
class Auth {
    const ADMIN = 'admin';
    const MANAGER = 'manager';
    const RESIDENT = 'resident';

    /** Set by the router for actions that answer JSON. */
    public static $expectsJson = false;

    private static $loaded = false;
    private static $user = null;
    private static $db = null;
    private static $managed = null;

    // ---------------------------------------------------------------- identity

    /**
     * Current user (id, role, must_change_password) or null. A session whose account is gone, needs a reset,
     * has an expired temporary password or an older auth_version is emptied.
     */
    public static function user() {
        if (self::$loaded) return self::$user;
        self::$loaded = true;

        $id = self::id($_SESSION['user_id'] ?? null);
        if ($id !== null) {
            $row = self::one('SELECT id, role, avatar, auth_version, reset_required, must_change_password,
                                     (temp_password_expires_at IS NOT NULL AND temp_password_expires_at <= NOW()) AS temp_expired
                              FROM users WHERE id = :id', [':id' => $id]);
            if ($row && in_array($row->role, [self::ADMIN, self::MANAGER, self::RESIDENT], true)
                && (int)$row->auth_version === (int)($_SESSION['auth_version'] ?? 0)
                && !$row->reset_required && !($row->must_change_password && $row->temp_expired)) {
                $_SESSION['role'] = $row->role; // views still read the session
                $_SESSION['user_avatar'] = $row->avatar;
                return self::$user = $row;
            }
        }
        if (isset($_SESSION['user_id']) || isset($_SESSION['role'])) {
            Session::reset();
        }
        return self::$user = null;
    }

    /** While a password change is pending the router allows only that page and logout. */
    public static function denyPendingPasswordChange() {
        if (self::wantsJson()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Bạn phải đổi mật khẩu trước khi tiếp tục.'], JSON_UNESCAPED_UNICODE);
        } else {
            header('location: ' . URLROOT . '/users/change_password');
        }
        exit;
    }

    private static function wantsJson() {
        return self::$expectsJson
            || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
            || strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
    }

    public static function isAdmin() {
        $user = self::user();
        return $user !== null && $user->role === self::ADMIN;
    }

    public static function requireLogin() {
        $user = self::user();
        if ($user === null) self::deny(401);
        return $user;
    }

    public static function requireRole(...$roles) {
        $user = self::requireLogin();
        if (!in_array($user->role, $roles, true)) self::deny(403);
        return $user;
    }

    // ---------------------------------------------------------------- building scope

    public static function managedBuildingIds() {
        if (self::$managed !== null) return self::$managed;
        $user = self::user();
        if ($user === null || $user->role !== self::MANAGER) return self::$managed = [];
        return self::$managed = self::column(
            'SELECT building_id AS v FROM building_managers WHERE manager_id = :id', [':id' => $user->id]);
    }

    /** Admin: any building. Manager: assigned buildings. Everyone else: none. */
    public static function canAccessBuilding($buildingId) {
        if (self::isAdmin()) return true;
        return in_array((int)$buildingId, self::managedBuildingIds(), true);
    }

    // ---------------------------------------------------------------- object guards
    // Each guard returns the database row, or ends the request with 404 / 403.

    public static function requireBuilding($id) {
        $row = self::find('SELECT * FROM buildings WHERE id = :id', $id);
        self::allow(self::canAccessBuilding($row->id));
        return $row;
    }

    public static function requireApartment($id) {
        $row = self::find('SELECT * FROM apartments WHERE id = :id', $id);
        self::allow(self::canAccessBuilding($row->building_id));
        return $row;
    }

    public static function requireBasement($id) {
        $row = self::find('SELECT * FROM basements WHERE id = :id', $id);
        self::allow(self::canAccessBuilding($row->building_id));
        return $row;
    }

    public static function requireService($id) {
        $row = self::find('SELECT * FROM services WHERE id = :id', $id);
        self::allow(self::canAccessBuilding($row->building_id));
        return $row;
    }

    public static function requireVehicle($id) {
        $row = self::find('SELECT v.*, b.building_id AS basement_building_id
                           FROM vehicles v LEFT JOIN basements b ON b.id = v.basement_id
                           WHERE v.id = :id', $id);
        self::allow(self::canAccessBuilding($row->building_id));
        if ($row->basement_building_id !== null) self::allow(self::canAccessBuilding($row->basement_building_id));
        return $row;
    }

    /*
     * Resident relations are stored in three places that can disagree. Only resident_building is maintained
     * by the application, so only it GRANTS access. The other two can only NARROW what a manager may change.
     */

    /** Buildings that grant access to the resident. */
    public static function residentBuildingIds($residentId) {
        return self::column('SELECT DISTINCT building_id AS v FROM resident_building WHERE resident_id = :id',
            [':id' => $residentId]);
    }

    /** Every building any record ties the resident to (including stale or conflicting ones). */
    private static function residentAllBuildingIds($residentId) {
        return self::column(
            'SELECT building_id AS v FROM resident_building WHERE resident_id = :a
             UNION SELECT building_id FROM residents WHERE id = :b AND building_id IS NOT NULL
             UNION SELECT building_id FROM apartments WHERE resident_id = :c',
            [':a' => $residentId, ':b' => $residentId, ':c' => $residentId]);
    }

    public static function residentInScope($residentId) {
        return self::isAdmin()
            || count(array_intersect(self::residentBuildingIds($residentId), self::managedBuildingIds())) > 0;
    }

    /** Read access: the manager is assigned to at least one of the resident's linked buildings. */
    public static function requireResident($id) {
        $row = self::find('SELECT * FROM residents WHERE id = :id', $id);
        self::allow(self::residentInScope($row->id));
        return $row;
    }

    /** Same rule as requireResidentControl, without ending the request. */
    public static function canControlResident($id) {
        return self::isAdmin()
            || (self::residentInScope($id) && !array_diff(self::residentAllBuildingIds($id), self::managedBuildingIds()));
    }

    /**
     * Changing or deleting the shared resident record affects every building of that resident,
     * so a manager needs a linked building and no record pointing outside the assigned buildings.
     */
    public static function requireResidentControl($id) {
        $row = self::requireResident($id);
        if (!self::isAdmin()) {
            self::allow(!array_diff(self::residentAllBuildingIds($row->id), self::managedBuildingIds()));
        }
        return $row;
    }

    /** The resident must already be linked to the building of the operation (all roles). */
    public static function requireResidentInBuilding($residentId, $buildingId) {
        $row = self::find('SELECT * FROM residents WHERE id = :id', $residentId);
        self::allow(in_array((int)$buildingId, self::residentBuildingIds($row->id), true));
        return $row;
    }

    /** Drops vehicles parked in buildings outside the current scope. */
    public static function filterVehicles(array $vehicles) {
        return array_values(array_filter($vehicles, function ($v) {
            return self::canAccessBuilding($v->building_id)
                && (!isset($v->basement_building_id) || self::canAccessBuilding($v->basement_building_id));
        }));
    }

    // ---------------------------------------------------------------- denial

    /** A positive integer id, or null for anything else. */
    public static function id($value) {
        if (is_int($value)) return $value > 0 ? $value : null;
        if (is_string($value) && ctype_digit($value) && (int)$value > 0) return (int)$value;
        return null;
    }

    public static function allow($condition) {
        if (!$condition) self::deny(403);
    }

    /**
     * 401: guest (pages redirect to the login form, JSON answers 401).
     * 403: logged in without permission. 404: unknown route or object.
     */
    public static function deny($status) {
        $json = self::wantsJson();
        $messages = [401 => 'Bạn cần đăng nhập.', 403 => 'Bạn không có quyền thực hiện thao tác này.', 404 => 'Không tìm thấy trang hoặc dữ liệu.'];
        $message = $messages[$status];

        if ($json) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
        } elseif ($status === 401) {
            header('location: ' . URLROOT . '/users/login');
        } else {
            http_response_code($status);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!DOCTYPE html><html lang="vi"><head><meta charset="UTF-8"><title>' . $status . '</title></head><body>'
               . '<h1>' . $status . '</h1><p>' . $message . '</p>'
               . '<p><a href="' . URLROOT . '/dashboard">Về trang chủ</a></p></body></html>';
        }
        exit;
    }

    // ---------------------------------------------------------------- database

    private static function statement($sql, array $params) {
        if (self::$db === null) self::$db = new Database();
        self::$db->query($sql);
        foreach ($params as $key => $value) self::$db->bind($key, $value);
        return self::$db;
    }

    private static function one($sql, array $params) {
        return self::statement($sql, $params)->single();
    }

    private static function column($sql, array $params) {
        return array_map(function ($row) { return (int)$row->v; }, self::statement($sql, $params)->resultSet());
    }

    private static function find($sql, $id) {
        $id = self::id($id);
        $row = $id === null ? null : self::one($sql, [':id' => $id]);
        if (!$row) self::deny(404);
        return $row;
    }
}
