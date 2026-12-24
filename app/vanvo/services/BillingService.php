<?php
require_once __DIR__ . '/BillingPeriod.php';

/**
 * The only place that computes, issues and collects a bill (see docs/BILLING_LOGIC.md).
 * Everything is read from the database; amounts are whole VND held in integers.
 * A missing or invalid source value is a "problem": the total is then unknown, never assumed to be 0.
 */
class BillingService {
    const TIER1_M3_PER_PERSON = 4;
    const TIER2_M3_PER_PERSON = 2;
    const MAX_TOTAL = 2147483647;      // bills.total_money is INT
    const MAX_METER = 10000000;
    const MONTHLY_UNIT = 'tháng';
    const ITEMS = ['rent', 'water', 'vehicle', 'service', 'management'];

    private $db;

    public function __construct() {
        $this->db = new Database;
    }

    // ------------------------------------------------------------------ pure calculations

    /** Whole, non-negative amount from a database value ("3000000" or "3000000.00"); null otherwise. */
    public static function money($value) {
        if ($value === null || !preg_match('/\A(\d{1,13})(\.0+)?\z/', (string)$value, $m)) return null;
        return (int)$m[1];
    }

    /**
     * Tier 1: 4 m3 per person, tier 2: the next 2 m3 per person, the rest at tier 3.
     * @param int[] $prices [tier1, tier2, tier3] in VND per m3
     */
    public static function waterCharge($usage, $members, array $prices) {
        $limits = [$members * self::TIER1_M3_PER_PERSON, $members * self::TIER2_M3_PER_PERSON, $usage];
        $names = ['Định mức 1', 'Định mức 2', 'Ngoài Đ.Mức'];
        $total = 0;
        $lines = [];
        foreach ($limits as $tier => $limit) {
            $volume = min($usage, $limit);
            if ($volume <= 0) continue;
            $cost = $volume * $prices[$tier];
            $lines[] = ['name' => $names[$tier], 'vol' => $volume, 'price' => $prices[$tier], 'total' => $cost];
            $total += $cost;
            $usage -= $volume;
        }
        return ['total' => $total, 'lines' => $lines];
    }

    /** Area (up to 2 decimals) times price per m2, rounded half up to a whole VND. Null if invalid. */
    public static function managementFee($area, $pricePerM2) {
        if ($area === null || !preg_match('/\A(\d{1,8})(?:\.(\d{1,2}))?\z/', (string)$area, $m)) return null;
        $price = self::money($pricePerM2);
        if ($price === null) return null;
        $hundredths = (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
        return intdiv($hundredths * $price + 50, 100);
    }

    // ------------------------------------------------------------------ source data

    private function all($sql, array $params) {
        $this->db->query($sql);
        foreach ($params as $name => $value) $this->db->bind($name, $value);
        return $this->db->resultSet();
    }

    private function run($sql, array $params) {
        $this->db->query($sql);
        foreach ($params as $name => $value) $this->db->bind($name, $value);
        $this->db->execute();
    }

    private function one($sql, array $params) {
        $rows = $this->all($sql, $params);
        return $rows[0] ?? null;
    }

    /**
     * none: no bill row. paid. issued: computed here and waiting for payment.
     * unverified: an unpaid row without a trustworthy calculation (made before invoices were issued, or altered).
     */
    public static function state($bill) {
        if (!$bill) return 'none';
        if ((int)$bill->status === 1) return 'paid';
        return (int)$bill->status === 0 && $bill->issued_at !== null && self::snapshot($bill) !== null ? 'issued' : 'unverified';
    }

    /** The stored calculation of a bill, or null when there is none or it does not add up to the bill. */
    public static function snapshot($bill) {
        $data = is_string($bill->calculation_snapshot ?? null) ? json_decode($bill->calculation_snapshot, true) : null;
        if (!is_array($data) || ($data['period'] ?? null) !== $bill->month || !is_array($data['items'] ?? null)) return null;
        $sum = 0;
        foreach (self::ITEMS as $item) {
            $amount = $data['items'][$item] ?? null;
            if (!is_int($amount) || $amount < 0) return null;
            $sum += $amount;
        }
        return $sum === ($data['total'] ?? null) && $sum === (int)$bill->total_money ? $data : null;
    }

    /** Bills of earlier periods of an apartment, newest first. */
    public function earlierBills($apartmentId, $period) {
        return $this->all('SELECT * FROM bills WHERE room_id = :room AND month < :month ORDER BY month DESC',
            [':room' => $apartmentId, ':month' => $period]);
    }

    public function findBill($apartmentId, $period, $lock = false) {
        return $this->one('SELECT * FROM bills WHERE room_id = :room AND month = :month' . ($lock ? ' FOR UPDATE' : ''),
            [':room' => $apartmentId, ':month' => $period]);
    }

    /** The building's own water prices, else the general row; null when neither is usable. */
    public function waterPrices($buildingId) {
        $row = $this->one('SELECT * FROM utility_prices WHERE building_id = :b OR building_id IS NULL
                           ORDER BY (building_id IS NULL), id DESC LIMIT 1', [':b' => $buildingId]);
        if (!$row) return null;
        $prices = [self::money($row->price_lv1), self::money($row->price_lv2), self::money($row->price_lv3)];
        return in_array(null, $prices, true) ? null : $prices;
    }

    /**
     * Meter state of one period.
     * opening_source "previous": the closing value of the month before; "manual": there is no reading
     * for the month before, so it is typed in (never below the last known closing value, "floor").
     */
    public function meter($apartmentId, $period) {
        $reading = $this->one('SELECT * FROM utility_readings WHERE apartment_id = :a AND month = :m',
            [':a' => $apartmentId, ':m' => $period]);
        $last = $this->one('SELECT * FROM utility_readings WHERE apartment_id = :a AND month < :m ORDER BY month DESC LIMIT 1',
            [':a' => $apartmentId, ':m' => $period]);
        $lastClosing = $last && $last->water_new !== null && (int)$last->water_new >= (int)$last->water_old
            ? (int)$last->water_new : null;
        $fromPrevious = $lastClosing !== null && $last->month === BillingPeriod::previous($period);

        $opening = $fromPrevious ? $lastClosing : ($reading ? (int)$reading->water_old : null);
        $closing = $reading && $reading->water_new !== null ? (int)$reading->water_new : null;

        $problem = null;
        if ($closing === null) {
            $problem = 'Chưa ghi chỉ số nước của kỳ này.';
        } elseif ($fromPrevious && (int)$reading->water_old !== $lastClosing) {
            $problem = 'Chỉ số đầu kỳ đã lưu không khớp chỉ số cuối kỳ trước: hãy ghi lại chỉ số nước.';
        } elseif (!$fromPrevious && $lastClosing !== null && (int)$reading->water_old < $lastClosing) {
            $problem = 'Chỉ số đầu kỳ nhỏ hơn chỉ số đã ghi ở kỳ trước đó: hãy ghi lại chỉ số nước.';
        } elseif ((int)$reading->water_old < 0 || $closing < (int)$reading->water_old) {
            $problem = 'Chỉ số nước không hợp lệ (chỉ số mới nhỏ hơn chỉ số cũ).';
        }

        $inconsistent = $reading && $lastClosing !== null
            && ($fromPrevious ? (int)$reading->water_old !== $lastClosing : (int)$reading->water_old < $lastClosing);

        return [
            'stored_opening' => $reading ? (int)$reading->water_old : null,
            'warning' => $inconsistent ? 'Số đầu kỳ đã lưu (' . (int)$reading->water_old . ') không khớp số cuối đã ghi trước đó (' . $lastClosing . ').' : null,
            'opening' => $opening,
            'closing' => $closing,
            'usage' => $problem === null ? $closing - $opening : null,
            'opening_source' => $fromPrevious ? 'previous' : 'manual',
            'floor' => $lastClosing,
            'problem' => $problem,
        ];
    }

    // ------------------------------------------------------------------ the bill

    /** Bill of an apartment for a period, computed from current data. */
    public function quote($apartmentId, $period) {
        $room = $this->one('SELECT * FROM apartments WHERE id = :id', [':id' => $apartmentId]);
        if (!$room || !BillingPeriod::isValid($period)) throw new InvalidArgumentException('Unknown apartment or period.');
        $problems = [];

        $resident = $room->resident_id
            ? $this->one('SELECT * FROM residents WHERE id = :id', [':id' => $room->resident_id]) : null;
        if (!$resident) $problems[] = 'Phòng chưa có cư dân đứng tên.';
        // The schema links one resident to an apartment; the water quota counts those linked people.
        $members = 1;

        $rent = self::money($room->rent_price);
        if ($rent === null) $problems[] = 'Giá thuê của phòng không hợp lệ.';

        $management = self::managementFee($room->area, $room->management_price);
        if ($management === null) $problems[] = 'Diện tích hoặc đơn giá quản lý không hợp lệ.';

        // Services registered for this room, each once, and only services of this room's building.
        $services = $this->all('SELECT DISTINCT s.* FROM apartment_services a JOIN services s ON s.id = a.service_id
                                WHERE a.apartment_id = :a ORDER BY s.id', [':a' => $room->id]);
        $serviceFee = 0;
        foreach ($services as $service) {
            $price = self::money($service->price);
            if ((int)$service->building_id !== (int)$room->building_id || $price === null) {
                $problems[] = 'Dịch vụ đã đăng ký không hợp lệ: ' . $service->name;
                $serviceFee = null;
            } elseif (mb_strtolower(trim((string)$service->unit), 'UTF-8') !== self::MONTHLY_UNIT) {
                // Priced per use, per person, per m3...: the quantity is not recorded anywhere.
                $problems[] = 'Dịch vụ “' . $service->name . '” tính theo đơn vị “' . $service->unit
                    . '”: chưa có số lượng sử dụng nên chưa tính được phí.';
                $serviceFee = null;
            } elseif ($serviceFee !== null) {
                $serviceFee += $price;
            }
        }

        // Vehicles of the resident parked in this building.
        $vehicles = !$resident ? [] : $this->all(
            'SELECT v.*, b.building_id AS basement_building_id, b.fee_motorbike, b.fee_car
             FROM vehicles v LEFT JOIN basements b ON b.id = v.basement_id
             WHERE v.resident_id = :r AND v.building_id = :b ORDER BY v.id',
            [':r' => $resident->id, ':b' => $room->building_id]);
        $vehicleFee = 0;
        foreach ($vehicles as $vehicle) {
            $fee = (int)$vehicle->basement_building_id === (int)$room->building_id
                ? self::money($vehicle->vehicle_type === 'car' ? $vehicle->fee_car : $vehicle->fee_motorbike) : null;
            $vehicle->parking_fee = $fee;
            if ($fee === null) {
                $problems[] = 'Xe ' . $vehicle->license_plate . ' chưa thuộc hầm hợp lệ của tòa nhà.';
                $vehicleFee = null;
            } elseif ($vehicleFee !== null) {
                $vehicleFee += $fee;
            }
        }
        if ($vehicles) {
            $rooms = $this->one('SELECT COUNT(*) AS c FROM apartments WHERE resident_id = :r AND building_id = :b',
                [':r' => $resident->id, ':b' => $room->building_id]);
            if ((int)$rooms->c > 1) {
                // Vehicles belong to a person, not to a room: charging them on every room would double count.
                $problems[] = 'Cư dân đứng tên nhiều căn hộ trong tòa: chưa có quy tắc tính phí xe cho căn nào.';
                $vehicleFee = null;
            }
        }

        $meter = $this->meter($room->id, $period);
        $prices = $this->waterPrices($room->building_id);
        $water = null;
        $waterLines = [];
        if ($meter['problem'] !== null) $problems[] = $meter['problem'];
        if ($prices === null) $problems[] = 'Tòa nhà chưa có đơn giá nước.';
        if ($meter['usage'] !== null && $prices !== null) {
            $charge = self::waterCharge($meter['usage'], $members, $prices);
            $water = $charge['total'];
            $waterLines = $charge['lines'];
        }

        $items = ['rent' => $rent, 'water' => $water, 'vehicle' => $vehicleFee, 'service' => $serviceFee,
                  'management' => $management];
        $total = !$problems && !in_array(null, $items, true) ? array_sum($items) : null;
        if ($total !== null && $total > self::MAX_TOTAL) {
            $problems[] = 'Tổng tiền vượt quá giới hạn lưu trữ.';
            $total = null;
        }

        return [
            'period' => $period, 'room' => $room, 'resident' => $resident, 'members' => $members,
            'items' => $items, 'total' => $total, 'problems' => $problems,
            'meter' => $meter, 'water_prices' => $prices, 'water_lines' => $waterLines,
            'vehicles' => $vehicles, 'services' => $services,
        ];
    }

    /**
     * Fixes the bill of the current period: amounts are computed here and do not change afterwards.
     * $shownTotal is what the person issuing saw; it is only compared.
     * Returns 'ok', 'period', 'issued', 'paid', 'unverified', 'incomplete' or 'changed'.
     */
    public function issue($apartmentId, $period, $shownTotal) {
        if ($period !== BillingPeriod::current()) return 'period';
        return Database::transaction(function () use ($apartmentId, $period, $shownTotal) {
            // Serialises every bill and meter change of this apartment.
            $this->lockApartment($apartmentId);
            // An existing row is never overwritten, whatever its state.
            $state = self::state($this->findBill($apartmentId, $period, true));
            if ($state !== 'none') return $state;

            $quote = $this->quote($apartmentId, $period);
            if ($quote['total'] === null) return 'incomplete';
            if ($shownTotal !== $quote['total']) return 'changed';

            $snapshot = ['v' => 1, 'period' => $period, 'items' => $quote['items'], 'total' => $quote['total'],
                'water' => ['opening' => $quote['meter']['opening'], 'closing' => $quote['meter']['closing'],
                            'lines' => $quote['water_lines']]];
            // The owner is who the database ties to the room now; it never follows a later move.
            $account = $this->one("SELECT id FROM users WHERE id = :id AND role = 'resident'",
                [':id' => (int)$quote['resident']->user_id]);
            $this->run('INSERT INTO bills (room_id, month, total_money, issued_at, calculation_snapshot,
                                           billed_resident_id, billed_user_id, status)
                        VALUES (:room, :month, :total, :issued, :snapshot, :resident, :user, 0)',
                [':room' => $apartmentId, ':month' => $period, ':total' => $quote['total'], ':issued' => date('Y-m-d H:i:s'),
                 ':snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                 ':resident' => (int)$quote['resident']->id, ':user' => $account ? (int)$account->id : null]);
            return 'ok';
        });
    }

    /**
     * Records that the money of an issued bill (this period or an earlier one) was collected by hand.
     * The stored total is what is collected: nothing is recomputed.
     * Returns 'ok', 'period', 'none', 'paid', 'unverified' or 'changed'.
     */
    public function confirmPayment($apartmentId, $period, $shownTotal) {
        if (!BillingPeriod::isValid($period) || $period > BillingPeriod::current()) return 'period';
        return Database::transaction(function () use ($apartmentId, $period, $shownTotal) {
            $this->lockApartment($apartmentId);
            $bill = $this->findBill($apartmentId, $period, true);
            $state = self::state($bill);
            if ($state !== 'issued') return $state;
            if ($shownTotal !== (int)$bill->total_money) return 'changed';

            $this->run('UPDATE bills SET status = 1, paid_at = :paid WHERE id = :id AND status = 0',
                [':paid' => date('Y-m-d H:i:s'), ':id' => $bill->id]);
            return 'ok';
        });
    }
    private function lockApartment($apartmentId) {
        $this->one('SELECT id FROM apartments WHERE id = :id FOR UPDATE', [':id' => $apartmentId]);
    }

    // ------------------------------------------------------------------ meter readings

    public static function locksReading($bill) {
        return $bill && ((int)$bill->status === 1 || $bill->issued_at !== null);
    }

    /**
     * Saves the water meter of one period. $opening is used only when no reading exists for the month before.
     * Returns null on success, else the message for the user; nothing is written then.
     */
    public function saveReading($apartmentId, $period, $closing, $opening = null) {
        return Database::transaction(function () use ($apartmentId, $period, $closing, $opening) {
            $this->lockApartment($apartmentId);
            $bill = $this->findBill($apartmentId, $period, true);
            if (self::locksReading($bill)) return 'Hóa đơn kỳ này đã phát hành hoặc đã thanh toán: không thể sửa chỉ số.';
            if ($this->one('SELECT id FROM utility_readings WHERE apartment_id = :a AND month > :m LIMIT 1',
                    [':a' => $apartmentId, ':m' => $period])) {
                return 'Đã có chỉ số của kỳ sau: không thể sửa kỳ này.';
            }

            $meter = $this->meter($apartmentId, $period);
            if ($meter['opening_source'] === 'previous') {
                $opening = $meter['floor'];
            } else {
                $opening = $opening ?? $meter['opening'];
                if ($opening === null) return 'Chưa có chỉ số kỳ trước: hãy nhập chỉ số đầu kỳ.';
                if ($meter['floor'] !== null && $opening < $meter['floor']) {
                    return 'Chỉ số đầu kỳ không được nhỏ hơn chỉ số đã ghi trước đó (' . $meter['floor'] . ').';
                }
            }
            if ($closing < $opening) return 'Chỉ số mới không được nhỏ hơn chỉ số cũ (' . $opening . ').';

            // unique_reading (apartment_id, month) keeps one row per period.
            $this->run('INSERT INTO utility_readings (apartment_id, month, water_old, water_new) VALUES (:a, :m, :old, :new)
                        ON DUPLICATE KEY UPDATE water_old = VALUES(water_old), water_new = VALUES(water_new)',
                [':a' => $apartmentId, ':m' => $period, ':old' => $opening, ':new' => $closing]);
            return null;
        });
    }

    // ------------------------------------------------------------------ water prices

    /** Sets the water prices of one building only. The caller checks that the user may do this. */
    public function saveWaterPrices($buildingId, array $prices) {
        Database::transaction(function () use ($buildingId, $prices) {
            // The building row is the lock: the schema allows several price rows per building.
            $this->one('SELECT id FROM buildings WHERE id = :id FOR UPDATE', [':id' => $buildingId]);
            $params = [':b' => $buildingId, ':p1' => $prices[0], ':p2' => $prices[1], ':p3' => $prices[2]];
            if ($this->one('SELECT id FROM utility_prices WHERE building_id = :b LIMIT 1', [':b' => $buildingId])) {
                $this->run('UPDATE utility_prices SET price_lv1 = :p1, price_lv2 = :p2, price_lv3 = :p3 WHERE building_id = :b', $params);
            } else {
                $this->run('INSERT INTO utility_prices (building_id, price_lv1, price_lv2, price_lv3) VALUES (:b, :p1, :p2, :p3)', $params);
            }
        });
    }
}
