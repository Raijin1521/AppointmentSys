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
        COALESCE(SUM(CASE WHEN starts_at >= ? AND starts_at < ? AND status = 'completed' THEN s.price ELSE 0 END), 0) AS revenue_this_month
     FROM appointments a
     JOIN services s ON s.id = a.service_id"
);
$summary->execute([
    $today . ' 00:00:00', $today . ' 23:59:59',
    date('Y-m-d H:i:s'), $nextWeek,
    $monthStart, $monthEnd,
    $monthStart, $monthEnd,
    $monthStart, $monthEnd,
]);
$overview = $summary->fetch();

page_start('Store overview');
?>
<section class="dashboard-heading"><div><p class="eyebrow">OWNER OVERVIEW · <?= h(date('F Y')) ?></p><h1>How the shop is <em>doing.</em></h1><p class="muted">A read-only summary of bookings and completed service revenue.</p></div></section>
<section class="admin-grid">
    <article class="panel"><p class="eyebrow">TODAY</p><h2><?= (int) $overview['today_bookings'] ?></h2><p class="muted">Non-cancelled bookings</p></article>
    <article class="panel"><p class="eyebrow">NEXT 7 DAYS</p><h2><?= (int) $overview['upcoming_week'] ?></h2><p class="muted">Pending bookings</p></article>
    <article class="panel"><p class="eyebrow">COMPLETED THIS MONTH</p><h2><?= (int) $overview['completed_this_month'] ?></h2><p class="muted">Appointments completed</p></article>
    <article class="panel"><p class="eyebrow">CANCELLED THIS MONTH</p><h2><?= (int) $overview['cancelled_this_month'] ?></h2><p class="muted">Appointments cancelled</p></article>
    <article class="panel"><p class="eyebrow">COMPLETED SERVICE VALUE</p><h2>$<?= h(number_format((float) $overview['revenue_this_month'], 2)) ?></h2><p class="muted">This month, based on current service prices</p></article>
</section>
<p class="form-note">Revenue is an estimate based on current service prices, not a record of payments received.</p>
<?php page_end(); ?>
