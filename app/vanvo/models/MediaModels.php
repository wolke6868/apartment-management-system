<?php
class MediaModels {
    private $db;

    public function __construct() {
        $this->db = new Database();
    }

    /** Current avatar name; inside a transaction the row stays locked until commit. */
    public function lockAvatar($userId) {
        $this->db->query('SELECT avatar FROM users WHERE id = :id FOR UPDATE');
        $this->db->bind(':id', (int)$userId);
        $row = $this->db->single();
        return $row ? $row->avatar : null;
    }

    public function lockBuildingImage($buildingId) {
        $this->db->query('SELECT image FROM buildings WHERE id = :id FOR UPDATE');
        $this->db->bind(':id', (int)$buildingId);
        $row = $this->db->single();
        return $row ? $row->image : null;
    }

    public function getBuildingImage($buildingId) {
        $this->db->query('SELECT image FROM buildings WHERE id = :id');
        $this->db->bind(':id', (int)$buildingId);
        return $this->db->single();
    }

    /** True if any row still points to the file. */
    public function isReferenced($kind, $name) {
        $this->db->query($kind === 'avatars'
            ? 'SELECT id FROM users WHERE avatar = :name LIMIT 1'
            : 'SELECT id FROM buildings WHERE image = :name LIMIT 1');
        $this->db->bind(':name', $name);
        return (bool)$this->db->single();
    }

    /** True if the resident profile of this account is linked to the building. */
    public function isResidentOfBuilding($userId, $buildingId) {
        $this->db->query('SELECT rb.id FROM residents r JOIN resident_building rb ON rb.resident_id = r.id
                          WHERE r.user_id = :uid AND rb.building_id = :bid LIMIT 1');
        $this->db->bind(':uid', (int)$userId);
        $this->db->bind(':bid', (int)$buildingId);
        return (bool)$this->db->single();
    }
}
