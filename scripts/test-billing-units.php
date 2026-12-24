<?php
// Billing calculations and period rules, run by test-billing.ps1. Prints one "PASS|FAIL<TAB>case<TAB>detail" per line.
// Uses the TEST database only; every row it adds is rolled back.
if (PHP_SAPI !== 'cli') exit;
$root = dirname(__DIR__);
require $root . '/app/vanvo/config/config.php';
require $root . '/app/vanvo/config/Database.php';
require $root . '/app/vanvo/services/BillingService.php';
if (DB_NAME !== 'apartment_test' || strpos(DB_HOST, 'port=3307') === false) exit("Refusing: not the test database\n");

function check($case, $expected, $actual) {
    echo ($expected === $actual ? 'PASS' : 'FAIL'), "\t$case\texpected ", json_encode($expected), ', got ', json_encode($actual), "\n";
}

$p = [9100, 17100, 19100];
foreach ([[0, 0], [3, 27300], [4, 36400], [5, 53500], [6, 70600], [7, 89700], [12, 185200]] as [$m3, $vnd]) {
    check("water $m3 m3, 1 person", $vnd, BillingService::waterCharge($m3, 1, $p)['total']);
}
check('water 12 m3, 2 persons: 8 + 4 m3', 141200, BillingService::waterCharge(12, 2, $p)['total']);
check('no water used: no tier line', [], BillingService::waterCharge(0, 1, $p)['lines']);

check('management 35 m2 x 6000', 210000, BillingService::managementFee('35.00', '6000'));
check('management 52.55 m2 x 6001, half up', 315353, BillingService::managementFee('52.55', 6001));
check('management 0.01 m2 x 50 = 0.5 -> 1', 1, BillingService::managementFee('0.01', 50));
check('management 0.01 m2 x 49 = 0.49 -> 0', 0, BillingService::managementFee('0.01', 49));
check('management: missing price', null, BillingService::managementFee('35.00', null));
check('management: negative area', null, BillingService::managementFee('-1.00', 6000));

check('money "3000000"', 3000000, BillingService::money('3000000'));
check('money "100000.00"', 100000, BillingService::money('100000.00'));
foreach (['-1', '1.5', '', null, '1e3', 'abc'] as $bad) check('money rejects ' . var_export($bad, true), null, BillingService::money($bad));

check('December -> January', '2025-12', BillingPeriod::previous('2026-01'));
check('previous inside a year', '2026-11', BillingPeriod::previous('2026-12'));
check('label', '01/2027', BillingPeriod::label('2027-01'));
foreach (['2026-01', '2026-12'] as $ok) check("period $ok is valid", true, BillingPeriod::isValid($ok));
foreach (['2026-13', '2026-00', '12-2026', '2026-1', "2026-01\n", '', null, ['2026-01']] as $bad) {
    check('period rejected: ' . json_encode($bad), false, BillingPeriod::isValid($bad));
}
check('application time zone', 'Asia/Ho_Chi_Minh', date_default_timezone_get());
check('17:30 UTC on 31/12 is already January in Vietnam', '2027-01', BillingPeriod::current(gmmktime(17, 30, 0, 12, 31, 2026)));
check('16:30 UTC on 31/12 is still December', '2026-12', BillingPeriod::current(gmmktime(16, 30, 0, 12, 31, 2026)));

// December closing value opens January, on the database (rolled back).
$billing = new BillingService;
try {
    Database::transaction(function () use ($billing) {
        $db = new Database;
        $db->query("INSERT INTO utility_readings (apartment_id, month, water_old, water_new) VALUES (3, '2030-12', 40, 55)");
        $db->execute();
        check('December -> January: opening from December', 55, $billing->meter(3, '2031-01')['opening']);
        check('December -> January: saved', null, $billing->saveReading(3, '2031-01', 61, 0));
        check('December -> January: usage', 6, $billing->meter(3, '2031-01')['usage']);
        check('an earlier period with later data cannot be edited', true, $billing->saveReading(3, '2030-12', 60) !== null);
        check('a gap month asks for the opening value', 'manual', $billing->meter(3, '2031-03')['opening_source']);
        check('gap month: opening below the last closing is refused', true, $billing->saveReading(3, '2031-03', 80, 60) !== null);
        check('gap month: accepted from the last closing', null, $billing->saveReading(3, '2031-03', 80, 61));
        throw new RuntimeException('rollback');
    });
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'rollback') throw $e;
}
