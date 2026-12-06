<?php
declare(strict_types=1);
require_once __DIR__ . '/src/helpers.php';
require_role('owner');

$pdo = db();
$today = date('Y-m-d');
$monthStart = date('Y-m-01 00:00:00');
$monthEnd = date('Y-m-01 00:00:00', strtotime('first day of next month'));
$nextWeek = date('Y-m-d H:i:s', strtotime('+7 days'));

$summary = $pdo->prepare(
    "SELECT
        SUM(CASE WHEN starts_at >= ? AND starts_at < ? AND status <> 'cancelled' THEN 1 ELSE 0 END) AS today_bookings,
        SUM(CASE WHEN starts_at >= ? AND starts_at < ? AND status = 'pending' THEN 1 ELSE 0 END) AS upcoming_week,
        SUM(CASE WHEN starts_at >= ? AND starts_at < ? AND status = 'completed' THEN 1 ELSE 0 END) AS completed_this_month,
        SUM(CASE WHEN starts_at >= ? AND starts_at < ? AND status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_this_month,
        COALESCE(SUM(CASE WHEN starts_at >= ? AND starts_at < ? AND status = 'completed' THEN COALESCE(p.paid_total, 0) ELSE 0 END), 0) AS revenue_this_month
     FROM appointments a
     JOIN services s ON s.id = a.service_id
     LEFT JOIN (SELECT appointment_id, SUM(amount) AS paid_total FROM appointment_payments WHERE status = 'paid' GROUP BY appointment_id) p ON p.appointment_id = a.id"
);
$summary->execute([
    $today . ' 00:00:00', $today . ' 23:59:59',
    date('Y-m-d H:i:s'), $nextWeek,
    $monthStart, $monthEnd,
    $monthStart, $monthEnd,
    $monthStart, $monthEnd,
]);
$overview = $summary->fetch();
$ownerTrendStart = (new DateTimeImmutable('today'))->modify('-14 days');
$ownerTrendEnd = (new DateTimeImmutable('tomorrow'))->setTime(0, 0);
$ownerTrendDays = [];
for ($dayOffset = 0; $dayOffset < 15; $dayOffset++) {
    $trendDate = $ownerTrendStart->modify('+' . $dayOffset . ' days');
    $ownerTrendDays[$trendDate->format('Y-m-d')] = ['label' => $trendDate->format('M j'), 'revenue' => 0.0, 'cuts' => 0];
}
$ownerTrendQuery = $pdo->prepare("SELECT DATE(a.starts_at) AS service_day, COUNT(*) AS completed_cuts, COALESCE(SUM(p.paid_total), 0) AS revenue
    FROM appointments a
    LEFT JOIN (SELECT appointment_id, SUM(amount) AS paid_total FROM appointment_payments WHERE status='paid' GROUP BY appointment_id) p ON p.appointment_id=a.id
    WHERE a.status='completed' AND a.starts_at>=? AND a.starts_at<? GROUP BY DATE(a.starts_at)");
$ownerTrendQuery->execute([$ownerTrendStart->format('Y-m-d 00:00:00'), $ownerTrendEnd->format('Y-m-d 00:00:00')]);
foreach ($ownerTrendQuery->fetchAll() as $trendRow) {
    $dateKey = (string) $trendRow['service_day'];
    if (isset($ownerTrendDays[$dateKey])) {
        $ownerTrendDays[$dateKey]['revenue'] = (float) $trendRow['revenue'];
        $ownerTrendDays[$dateKey]['cuts'] = (int) $trendRow['completed_cuts'];
    }
}
$ownerTrendTotal = array_sum(array_column($ownerTrendDays, 'revenue'));
$ownerTrendCuts = array_sum(array_column($ownerTrendDays, 'cuts'));
$ownerChartScale = max(100, ceil(max(array_column($ownerTrendDays, 'revenue')) / 100) * 100);
$ownerChartPoints = [];
foreach (array_values($ownerTrendDays) as $pointIndex => $trendDay) {
    $ownerChartPoints[] = [
        'x' => (int) round(66 + ($pointIndex * (656 / max(1, count($ownerTrendDays) - 1)))),
        'y' => (int) round(190 - (($trendDay['revenue'] / $ownerChartScale) * 128)),
        'label' => $trendDay['label'], 'revenue' => $trendDay['revenue'], 'cuts' => $trendDay['cuts'],
    ];
}
$ownerChartLine = implode(' ', array_map(static fn(array $point): string => $point['x'] . ',' . $point['y'], $ownerChartPoints));
$ownerChartArea = 'M ' . $ownerChartPoints[0]['x'] . ' 190 L ' . implode(' L ', array_map(static fn(array $point): string => $point['x'] . ' ' . $point['y'], $ownerChartPoints)) . ' L ' . $ownerChartPoints[count($ownerChartPoints) - 1]['x'] . ' 190 Z';

page_start('Store overview');
?>
<section class="dashboard-heading"><div><p class="eyebrow">OWNER OVERVIEW · <?= h(date('F Y')) ?></p><h1>How the shop is <em>doing.</em></h1><p class="muted">A read-only summary of bookings and recorded demo payments.</p></div></section>
<section class="admin-grid">
    <article class="panel"><p class="eyebrow">TODAY</p><h2><?= (int) $overview['today_bookings'] ?></h2><p class="muted">Non-cancelled bookings</p></article>
    <article class="panel"><p class="eyebrow">NEXT 7 DAYS</p><h2><?= (int) $overview['upcoming_week'] ?></h2><p class="muted">Pending bookings</p></article>
    <article class="panel"><p class="eyebrow">COMPLETED THIS MONTH</p><h2><?= (int) $overview['completed_this_month'] ?></h2><p class="muted">Appointments completed</p></article>
    <article class="panel"><p class="eyebrow">CANCELLED THIS MONTH</p><h2><?= (int) $overview['cancelled_this_month'] ?></h2><p class="muted">Appointments cancelled</p></article>
    <article class="panel"><p class="eyebrow">RECORDED DEMO PAYMENTS</p><h2>$<?= h(number_format((float) $overview['revenue_this_month'], 2)) ?></h2><p class="muted">Paid demo entries for completed visits</p></article>
</section>
<p class="form-note">These are simulated local payments only. The app does not charge real money.</p>
<section class="panel sales-chart-panel owner-sales-chart">
    <div class="sales-chart-heading"><div><p class="eyebrow">OWNER FINANCIAL OVERVIEW</p><h2>Recorded demo payments</h2><p>Completed service payments across the last 15 days.</p></div><div class="sales-chart-totals"><span><strong>$<?= h(number_format($ownerTrendTotal, 2)) ?></strong><small>demo payments</small></span><span><strong><?= (int) $ownerTrendCuts ?></strong><small>completed cuts</small></span></div></div>
    <div class="digital-chart-wrap"><svg class="digital-chart" viewBox="0 0 760 250" role="img" aria-labelledby="owner-sales-title owner-sales-description" preserveAspectRatio="xMidYMid meet">
        <title id="owner-sales-title">Recorded demo payments for the last fifteen days</title>
        <desc id="owner-sales-description">Daily simulated payments total $<?= h(number_format($ownerTrendTotal, 2)) ?> across <?= (int) $ownerTrendCuts ?> completed cuts.</desc>
        <defs><linearGradient id="owner-sales-line-gradient" x1="0" x2="1" y1="0" y2="0"><stop offset="0%" stop-color="#7bf7d3"/><stop offset="55%" stop-color="#63d8ff"/><stop offset="100%" stop-color="#ad9bff"/></linearGradient><linearGradient id="owner-sales-area-gradient" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="#5de2c4" stop-opacity=".27"/><stop offset="100%" stop-color="#5de2c4" stop-opacity="0"/></linearGradient><filter id="owner-sales-glow" x="-30%" y="-50%" width="160%" height="200%"><feGaussianBlur stdDeviation="4" result="blur"/><feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge></filter></defs>
        <rect x="0" y="0" width="760" height="250" rx="16" fill="#111c2b"/>
        <?php for ($tick = 0; $tick <= 4; $tick++): $tickY = 62 + ($tick * 32); $tickValue = $ownerChartScale * (4 - $tick) / 4; ?><line x1="54" y1="<?= $tickY ?>" x2="722" y2="<?= $tickY ?>" stroke="#ffffff" stroke-opacity=".09" stroke-dasharray="3 6"/><text x="45" y="<?= $tickY + 4 ?>" text-anchor="end" fill="#8797aa" font-size="9" font-family="Consolas,monospace">$<?= h(number_format($tickValue, 0)) ?></text><?php endfor; ?>
        <path d="<?= h($ownerChartArea) ?>" fill="url(#owner-sales-area-gradient)"/><polyline points="<?= h($ownerChartLine) ?>" fill="none" stroke="url(#owner-sales-line-gradient)" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" filter="url(#owner-sales-glow)"/>
        <?php foreach ($ownerChartPoints as $pointIndex => $point): ?><circle cx="<?= (int) $point['x'] ?>" cy="<?= (int) $point['y'] ?>" r="8" fill="#61e5cc" fill-opacity=".13"/><circle cx="<?= (int) $point['x'] ?>" cy="<?= (int) $point['y'] ?>" r="3.5" fill="#c8fff0" stroke="#52dfc3" stroke-width="2"><title><?= h($point['label']) ?>: $<?= h(number_format($point['revenue'], 2)) ?>, <?= (int) $point['cuts'] ?> cuts</title></circle><?php if (($pointIndex % 2) === 0 || $pointIndex === count($ownerChartPoints)-1): ?><text x="<?= (int) $point['x'] ?>" y="222" text-anchor="middle" fill="#aab7c6" font-size="8" font-family="Consolas,monospace"><?= h($point['label']) ?></text><?php endif; ?><?php endforeach; ?>
    </svg></div>
    <p class="sales-chart-note"><span aria-hidden="true"></span> Owner-only view. These local demo entries are simulated, not real payments.</p>
</section>
<?php page_end(); ?>
