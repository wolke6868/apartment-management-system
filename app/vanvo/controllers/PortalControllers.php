<?php
require_once APPROOT . '/services/BillingPeriod.php';

/** Bill history of the signed-in resident. Read only: there is no action here that changes anything. */
class PortalControllers extends Controller {
    private $userId;
    private $portal;

    public function __construct() {
        $this->userId = (int)Auth::requireRole(Auth::RESIDENT)->id;
        $this->portal = $this->model('Portal');
    }

    public function bills() {
        if (!$this->requireProfile()) return;

        // Invalid filter values are ignored; valid ones only narrow the account's own bills.
        $text = function ($name) { return is_string($_GET[$name] ?? null) ? $_GET[$name] : ''; };
        $filter = [];
        if (BillingPeriod::isValid($text('month'))) $filter['month'] = $text('month');
        if (preg_match('/\A20\d\d\z/', $text('year'))) $filter['year'] = $text('year');
        if (($room = Auth::id($text('room'))) !== null) $filter['room'] = $room;
        $status = in_array($text('status'), ['unpaid', 'paid'], true) ? $text('status') : '';

        $all = $this->portal->bills($this->userId);
        $bills = $filter ? $this->portal->bills($this->userId, $filter) : $all;
        if ($status !== '') {
            $wanted = $status === 'paid' ? 'paid' : 'issued';
            $bills = array_values(array_filter($bills, function ($b) use ($wanted) { return $b->state === $wanted; }));
        }

        $years = $rooms = [];
        foreach ($all as $bill) {
            $years[substr($bill->month, 0, 4)] = true;
            $rooms[(int)$bill->room_id] = $bill->full_room_name;
        }
        $this->view('portal/bills', ['bills' => $bills, 'has_history' => (bool)$all, 'years' => array_keys($years),
            'rooms' => $rooms, 'filter' => $filter, 'status' => $status]);
    }

    public function bill($id) {
        if (!$this->requireProfile()) return;
        $id = Auth::id($id);
        $bill = $id === null ? null : ($this->portal->bills($this->userId, ['id' => $id])[0] ?? null);
        // Somebody else's bill answers exactly like a bill that does not exist.
        if (!$bill) Auth::deny(404);
        $this->view('portal/bill', ['bill' => $bill]);
    }

    private function requireProfile() {
        if ($this->model('Resident')->hasProfile($this->userId)) return true;
        $this->view('dashboard/resident_unlinked');
        return false;
    }
}
