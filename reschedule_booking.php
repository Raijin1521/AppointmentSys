<?php
declare(strict_types=1);
require_once __DIR__ . '/src/helpers.php';
$user = require_role('user');
$pdo = db();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post();
    verify_csrf();
}

$appointmentId = filter_var($_POST['appointment_id'] ?? $_GET['appointment_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
if ($appointmentId < 1) {
    flash('error', 'Choose an appointment to reschedule.');
    redirect('customer_dashboard.php');
}

$find = $pdo->prepare(
    "SELECT a.id, a.service_id, a.barber_id, a.starts_at, a.ends_at, a.status,
            s.name AS service_name, s.duration_minutes, COALESCE(d.service_total, s.price) AS service_total,
            d.amount AS deposit_amount, d.status AS deposit_status, b.name AS barber_name
     FROM appointments a
     JOIN services s ON s.id = a.service_id
     JOIN barbers b ON b.id = a.barber_id
     LEFT JOIN appointment_deposits d ON d.appointment_id = a.id
     WHERE a.id = ? AND a.customer_id = ?
     LIMIT 1"
);
$find->execute([$appointmentId, $user['id']]);
$appointment = $find->fetch();
if (!$appointment || !in_array($appointment['status'], ['pending', 'confirmed'], true) || strtotime($appointment['starts_at']) <= time()) {
    flash('error', 'Only upcoming pending or confirmed appointments can be rescheduled.');
    redirect('customer_dashboard.php');
}

$selectedBarber = (int) ($_POST['barber_id'] ?? $_GET['barber_id'] ?? $appointment['barber_id']);
$selectedDate = (string) ($_POST['date'] ?? $_GET['date'] ?? date('Y-m-d', strtotime($appointment['starts_at'])));
$selectedTime = (string) ($_POST['time'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($selectedBarber < 1 || !valid_date($selectedDate) || !valid_time($selectedTime)) {
        $error = 'Choose a barber, a valid date, and one of the available start times.';
    } else {
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare(
                'SELECT a.service_id, a.barber_id, a.status, a.starts_at, s.duration_minutes, b.name AS old_barber_name
                 FROM appointments a JOIN services s ON s.id = a.service_id JOIN barbers b ON b.id = a.barber_id
                 WHERE a.id = ? AND a.customer_id = ? FOR UPDATE'
            );
            $lock->execute([$appointmentId, $user['id']]);
            $locked = $lock->fetch();
            if (!$locked || !in_array($locked['status'] ?? '', ['pending', 'confirmed'], true) || strtotime($locked['starts_at'] ?? '1970-01-01') <= time()) {
                $pdo->rollBack();
                flash('error', 'This appointment is no longer eligible for rescheduling.');
                redirect('customer_dashboard.php');
            }

            $serviceId = (int) $locked['service_id'];
            if (!appointment_slot_is_available($pdo, $selectedBarber, $serviceId, $selectedDate, $selectedTime, $appointmentId)) {
                $pdo->rollBack();
                $error = 'That time is no longer available or does not fit the barber schedule. Choose another open time.';
            } else {
                $start = new DateTimeImmutable($selectedDate . ' ' . $selectedTime);
                $end = $start->modify('+' . (int) $locked['duration_minutes'] . ' minutes');
                $save = $pdo->prepare(
                    'UPDATE appointments SET barber_id = ?, starts_at = ?, ends_at = ?
                     WHERE id = ? AND customer_id = ? AND status IN (\'pending\', \'confirmed\')'
                );
                $save->execute([
                    $selectedBarber, $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'), $appointmentId, $user['id'],
                ]);
                $newBarberQuery = $pdo->prepare('SELECT name FROM barbers WHERE id = ?');
                $newBarberQuery->execute([$selectedBarber]);
                $newBarberName = (string) $newBarberQuery->fetchColumn();
                $changeDetails = 'Moved from ' . $locked['old_barber_name'] . ' on '
                    . date('M j, Y g:i A', strtotime($locked['starts_at'])) . ' to ' . $newBarberName . ' on '
                    . date('M j, Y g:i A', strtotime($start->format('Y-m-d H:i:s')));
                record_admin_activity($pdo, $user, 'client rescheduled', 'appointment', $appointmentId, $changeDetails);
                $pdo->commit();
                flash('success', 'Your appointment was rescheduled. Its service and demo deposit are unchanged.');
                redirect('customer_dashboard.php');
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}

$barbers = $pdo->query('SELECT id, name FROM barbers WHERE is_active = 1 ORDER BY name')->fetchAll();
$slots = $selectedBarber > 0 && valid_date($selectedDate)
    ? available_start_times($pdo, $selectedBarber, (int) $appointment['service_id'], $selectedDate, $appointmentId)
    : [];

page_start('Reschedule appointment');
?>
<section class="dashboard-heading"><div><p class="eyebrow">UPDATE YOUR VISIT</p><h1>Find a new <em>time.</em></h1><p class="muted">Your current appointment stays in place until you confirm a new available time.</p></div><a class="text-button" href="customer_dashboard.php">Back to appointments</a></section>
<section class="booking-page-grid">
    <div class="booking-forms">
        <form class="form-panel" method="get" action="reschedule_booking.php">
            <input type="hidden" name="appointment_id" value="<?= (int) $appointmentId ?>">
            <h2><?= h($appointment['service_name']) ?></h2>
            <p class="muted">Currently <?= h(date('D, M j, Y', strtotime($appointment['starts_at']))) ?> at <?= h(date('g:i A', strtotime($appointment['starts_at']))) ?> with <?= h($appointment['barber_name']) ?>.</p>
            <label for="barber-id">Barber</label><select id="barber-id" name="barber_id" required>
                <?php foreach ($barbers as $barber): ?><option value="<?= (int) $barber['id'] ?>" <?= $selectedBarber === (int) $barber['id'] ? 'selected' : '' ?>><?= h($barber['name']) ?></option><?php endforeach; ?>
            </select>
            <label for="date">New date</label><input id="date" name="date" type="date" required min="<?= h(date('Y-m-d')) ?>" value="<?= h($selectedDate) ?>">
            <button class="button button-dark filter-button" type="submit">Show available times</button>
        </form>
        <form class="form-panel" method="post" action="reschedule_booking.php" data-confirm="Your current appointment stays in place unless the new slot is available and saved." data-confirm-title="Save the new appointment time?" data-confirm-label="Save new time">
            <input type="hidden" name="appointment_id" value="<?= (int) $appointmentId ?>">
            <input type="hidden" name="barber_id" value="<?= $selectedBarber ?>">
            <input type="hidden" name="date" value="<?= h($selectedDate) ?>">
            <?= csrf_field() ?>
            <h2>Choose a new start time</h2>
            <?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= h($error) ?></p><?php endif; ?>
            <fieldset class="slot-options"><legend>Available start times</legend>
                <?php if ($slots === []): ?><p class="empty-state">No open times for this barber and date. Try another date or barber.</p>
                <?php else: ?><div class="slot-grid"><?php foreach ($slots as $slot): ?><label class="slot-choice"><input type="radio" name="time" value="<?= h($slot) ?>" required <?= $selectedTime === $slot ? 'checked' : '' ?>><span><?= h(date('g:i A', strtotime($slot))) ?></span></label><?php endforeach; ?></div><?php endif; ?>
            </fieldset>
            <p class="form-note">The service and any demo deposit stay the same. We check the barber's schedule and other appointments again before saving.</p>
            <button class="button button-orange" type="submit" <?= $slots === [] ? 'disabled' : '' ?>>Confirm new time</button>
        </form>
    </div>
    <aside class="booking-aside"><p class="eyebrow">NO DOUBLE BOOKINGS</p><h2>Choose an<br><em>open slot.</em></h2><p>Your original time is only released after the new time is saved. If another client takes a slot first, choose a different time.</p><div class="booking-payment-preview"><span>DEMO DEPOSIT</span><strong><?= $appointment['deposit_status'] === 'paid' ? '$' . h(number_format((float) $appointment['deposit_amount'], 2)) : 'Not paid' ?></strong><small>Rescheduling does not collect another demo payment.</small></div></aside>
</section>
<?php page_end(); ?>