<?php
class BillModels {
    private $db;

    public function __construct() {
        $this->db = new Database;
    }


    // Ghi nhận thanh toán: chỉ qua BillingService::confirmPayment.

    /** Bills that must stay reachable: a building or resident that has any cannot be deleted. */
    public function countByBuilding($building_id) {
        $this->db->query("SELECT COUNT(*) AS c FROM bills b JOIN apartments a ON a.id = b.room_id WHERE a.building_id = :id");
        $this->db->bind(':id', $building_id);
        return (int)$this->db->single()->c;
    }

    public function countByResident($resident_id) {
        $this->db->query("SELECT COUNT(*) AS c FROM bills WHERE billed_resident_id = :id");
        $this->db->bind(':id', $resident_id);
        return (int)$this->db->single()->c;
    }
}