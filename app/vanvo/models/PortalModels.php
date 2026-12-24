<?php
require_once APPROOT . '/services/BillingService.php';

/**
 * Read-only data of the resident portal. Every query starts from the signed-in account: no method accepts a
 * resident id, and a filter or a bill id from the request can only narrow what the account already owns.
 * See docs/RESIDENT_PORTAL.md.
 */
class PortalModels {
    private $db;

    public function __construct() {
        $this->db = new Database;
    }

    private function all($sql, array $params) {
        $this->db->query($sql);
        foreach ($params as $name => $value) $this->db->bind($name, $value);
        return $this->db->resultSet();
    }

    public function profiles($userId) {
        return $this->all('SELECT fullname, phone, email FROM residents WHERE user_id = :u ORDER BY id', [':u' => $userId]);
    }

    public function account($userId) {
        return $this->all('SELECT fullname, email, phone FROM users WHERE id = :u', [':u' => $userId])[0] ?? null;
    }

    /** Apartments currently registered to a profile of this account. */
    public function apartments($userId) {
        return $this->all('SELECT a.id, a.full_room_name, a.floor_number, a.area, a.status, b.name AS building_name
                           FROM apartments a
                           JOIN residents r ON r.id = a.resident_id
                           JOIN buildings b ON b.id = a.building_id
                           WHERE r.user_id = :u ORDER BY b.name, a.full_room_name', [':u' => $userId]);
    }

    /**
     * The one definition of "my bill": the owner recorded at issue time is both this account and a profile of
     * this account. A bill without a recorded owner (made before ownership was stored) belongs to nobody here.
     * Where the person lives now plays no part.
     * @param array $filter optional 'id', 'month' (YYYY-MM), 'year' (YYYY), 'room'
     */
    public function bills($userId, array $filter = []) {
        $sql = 'SELECT bl.*, a.full_room_name, b.name AS building_name
                FROM bills bl
                JOIN residents r ON r.id = bl.billed_resident_id
                JOIN apartments a ON a.id = bl.room_id
                JOIN buildings b ON b.id = a.building_id
                WHERE bl.billed_user_id = :owner AND r.user_id = :profile';
        $params = [':owner' => $userId, ':profile' => $userId];
        if (isset($filter['id'])) { $sql .= ' AND bl.id = :id'; $params[':id'] = $filter['id']; }
        if (isset($filter['month'])) { $sql .= ' AND bl.month = :month'; $params[':month'] = $filter['month']; }
        if (isset($filter['year'])) { $sql .= ' AND bl.month LIKE :year'; $params[':year'] = $filter['year'] . '-%'; }
        if (isset($filter['room'])) { $sql .= ' AND bl.room_id = :room'; $params[':room'] = $filter['room']; }
        $rows = $this->all($sql . ' ORDER BY bl.month DESC, a.full_room_name, bl.id', $params);
        foreach ($rows as $row) $this->describe($row);
        return $rows;
    }

    /** state, the amount that may be shown (null: not trustworthy) and the stored calculation. */
    private function describe($bill) {
        $bill->state = BillingService::state($bill);
        $bill->details = BillingService::snapshot($bill);
        $bill->amount = $bill->state === 'unverified' ? null : (int)$bill->total_money;
    }

    /** Services registered for the apartments of this account (only services of the same building). */
    public function services($userId) {
        return $this->all('SELECT DISTINCT s.id, s.name, s.description, s.price, s.unit, a.id AS room_id,
                                  a.full_room_name, b.name AS building_name
                           FROM apartment_services x
                           JOIN apartments a ON a.id = x.apartment_id
                           JOIN residents r ON r.id = a.resident_id
                           JOIN services s ON s.id = x.service_id AND s.building_id = a.building_id
                           JOIN buildings b ON b.id = a.building_id
                           WHERE r.user_id = :u ORDER BY a.full_room_name, s.name', [':u' => $userId]);
    }

    public function vehicles($userId) {
        return $this->all('SELECT v.vehicle_type, v.license_plate, v.brand, b.name AS building_name, m.name AS basement_name
                           FROM vehicles v
                           JOIN residents r ON r.id = v.resident_id
                           JOIN buildings b ON b.id = v.building_id
                           LEFT JOIN basements m ON m.id = v.basement_id AND m.building_id = v.building_id
                           WHERE r.user_id = :u ORDER BY v.license_plate', [':u' => $userId]);
    }

    /** Everything the resident home page shows. */
    public function overview($userId, $period) {
        $apartments = $this->apartments($userId);
        $bills = $this->bills($userId);
        $unpaid = array_values(array_filter($bills, function ($b) { return $b->state === 'issued'; }));
        return [
            'account' => $this->account($userId),
            'profile' => $this->profiles($userId)[0] ?? null,
            'apartments' => $apartments,
            'period' => $period,
            'current' => array_values(array_filter($bills, function ($b) use ($period) { return $b->month === $period; })),
            'unpaid_count' => count($unpaid),
            'unpaid_total' => array_sum(array_map(function ($b) { return $b->amount; }, $unpaid)),
            'services' => $this->services($userId),
            'vehicles' => $this->vehicles($userId),
        ];
    }
}
