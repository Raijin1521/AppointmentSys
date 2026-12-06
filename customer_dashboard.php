<?php
declare(strict_types=1);
require_once __DIR__ . '/src/helpers.php';
$user = require_role('user');

$query = db()->prepare(
    "SELECT a.id, a.customer_name, a.customer_phone, a.starts_at, a.ends_at, a.status, a.notes,
            s.name AS service_name, COALESCE(d.service_total, s.price) AS price,
            d.amount AS deposit_amount, d.payment_method, d.reference_code, d.status AS deposit_status,
            COALESCE(p.paid_total, 0) AS paid_total,
            b.name AS barber_name
     FROM appointments a
     JOIN services s ON s.id = a.service_id
     JOIN barbers b ON b.id = a.barber_id
     LEFT JOIN appointment_deposits d ON d.appointment_id = a.id
     LEFT JOIN (SELECT appointment_id, SUM(amount) AS paid_total FROM appointment_payments WHERE status = 'paid' GROUP BY appointment_id) p ON p.appointment_id = a.id
     WHERE a.customer_id = ? ORDER BY a.starts_at DESC"
);
$query->execute([$user['id']]);
$appointments = $query->fetchAll();
$upcomingCount = count(array_filter($appointments, static fn(array $appointment): bool => $appointment['status'] !== 'cancelled' && strtotime($appointment['starts_at']) > time()));
$depositTotal = array_sum(array_map(static fn(array $appointment): float => $appointment['deposit_status'] === 'paid' ? (float) $appointment['deposit_amount'] : 0.0, $appointments));

page_start('My appointments');
?>
<section class="dashboard-heading"><div><p class="eyebrow">CUSTOMER ACCOUNT</p><h1>Good to see you, <em><?= h($user['name']) ?>.</em></h1><p class="muted">Your appointments, all in one place.</p></div><a class="button button-orange" href="book_appointment.php">Book a chair <span aria-hidden="true">↗</span></a></section>
<section class="customer-summary"><article><span>UPCOMING VISITS</span><strong><?= $upcomingCount ?></strong><small>Ready when you are</small></article><article><span>DEMO DEPOSITS</span><strong>$<?= h(number_format((float) $depositTotal, 2)) ?></strong><small>No real money collected</small></article><article><span>BOOKING STEPS</span><strong>01 - 02 - 03</strong><small>Choose, simulate, you're set</small></article></section>
<section class="panel customer-bookings"><div class="panel-heading"><div><p class="eyebrow">YOUR SCHEDULE</p><h2>Appointments</h2><p class="muted">See your deposit now and the full simulated payment after your scheduled service end.</p></div><a class="text-button" href="book_appointment.php">+ New appointment</a></div>
    <?php if ($appointments === []): ?><p class="empty-state">No appointments yet. Book your first visit when you're ready.</p>
    <?php else: ?>
        <div class="table-scroll"><table><thead><tr><th>Date &amp; time</th><th>Service</th><th>Barber</th><th>Status</th><th>Demo payments</th><th>Action</th></tr></thead><tbody>
        <?php foreach ($appointments as $appointment): ?>
            <tr>
                <td><?= h(date('D, M j, Y · g:i A', strtotime($appointment['starts_at']))) ?></td>
                <td><?= h($appointment['service_name']) ?><small>$<?= h(number_format((float) $appointment['price'], 2)) ?></small></td>
                <td><?= h($appointment['barber_name']) ?></td>
                <td><span class="status status-<?= h($appointment['status']) ?>"><?= h(ucwords(str_replace('_', ' ', $appointment['status']))) ?></span></td>
                <td><?php if ($appointment['status'] === 'completed'): ?><span class="deposit-pill is-paid">$<?= h(number_format((float) $appointment['paid_total'], 2)) ?> recorded</span><small>Completed demo payment · no real money</small><?php elseif ($appointment['deposit_status'] === 'refunded'): ?><span class="deposit-pill is-refunded">Demo payment refunded</span><?php elseif ($appointment['deposit_status'] === 'paid'): ?><span class="deposit-pill is-paid">Deposit · $<?= h(number_format((float) $appointment['deposit_amount'], 2)) ?></span><small><?= $appointment['payment_method'] === 'demo_wallet' ? 'Demo wallet' : 'Demo card' ?><br>Ref <?= h($appointment['reference_code']) ?></small><small>Balance $<?= h(number_format(max(0, (float) $appointment['price'] - (float) $appointment['paid_total']), 2)) ?> auto-recorded at scheduled end</small><?php elseif (in_array($appointment['status'], ['pending', 'confirmed'], true) && strtotime($appointment['starts_at']) > time()): ?><span class="deposit-pill is-none">Due</span><small><?= APPOINTMENT_DEPOSIT_PERCENT ?>% demo deposit to finish booking</small><a class="text-button" href="demo_checkout.php?appointment_id=<?= (int) $appointment['id'] ?>">Pay demo deposit</a><?php else: ?><span class="deposit-pill is-none">$<?= h(number_format((float) $appointment['paid_total'], 2)) ?> recorded</span><?php endif; ?></td>
                                <td><?php if (in_array($appointment['status'], ['pending', 'confirmed'], true) && strtotime($appointment['starts_at']) > time()): ?>
                    <div class="table-actions"><a class="text-button" href="reschedule_booking.php?appointment_id=<?= (int) $appointment['id'] ?>">Reschedule</a>
                    <form method="post" action="cancel_booking.php" data-confirm="The appointment will be cancelled, and any demo deposit will be marked refunded." data-confirm-title="Cancel this appointment?" data-confirm-label="Cancel appointment" data-confirm-tone="danger">
                        <?= csrf_field() ?><input type="hidden" name="appointment_id" value="<?= (int) $appointment['id'] ?>">
                        <button class="text-button danger-text" type="submit">Cancel</button>
                    </form></div>
                <?php else: ?><span class="muted">&mdash;</span><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>
<?php page_end(); ?>
