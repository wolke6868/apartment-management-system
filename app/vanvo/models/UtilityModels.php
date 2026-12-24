<?php
// Writing meter readings and prices, and the billing rules, live in services/BillingService.php.
class UtilityModels extends Database {
    private $db;

    public function __construct() {
        $this->db = new Database;
    }

    public function getReadingByMonth($apartment_id, $month) {
        $this->db->query("SELECT * FROM utility_readings WHERE apartment_id = :aid AND month = :m");
        $this->db->bind(':aid', $apartment_id);
        $this->db->bind(':m', $month);
        return $this->db->single();
    }
}
