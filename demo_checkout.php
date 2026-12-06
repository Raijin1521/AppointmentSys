<?php
declare(strict_types=1);
require_once __DIR__ . '/src/helpers.php';
$user = require_role('user');
$pdo = db();
$error = '';
$existingAppointmentId = filter_var($_POST['appointment_id'] ?? $_GET['appointment_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$pendingCheckout = $_SESSION['pending_checkout'] ?? null;
$booking = null;

if ($existingAppointmentId > 0) {
    $appointmentQuery = $pdo->prepare(
        "SELECT a.id, a.service_id, a.barber_id, a.starts_at, a.ends_at, a.status, a.customer_phone,
                s.name AS service_name, s.price, s.duration_minutes, b.name AS barber_name,
                d.id AS deposit_id, d.amount AS deposit_amount, d.payment_method, d.reference_code
         FROM appointments a
         JOIN services s ON s.id = a.service_id
         JOIN barbers b ON b.id = a.barber_id
         LEFT JOIN appointment_deposits d ON d.appointment_id = a.id
         WHERE a.id = ? AND a.customer_id = ?
         LIMIT 1"
    );
    $appointmentQuery->execute([$existingAppointmentId, $user['id']]);
    $appointment = $appointmentQuery->fetch();
    if (!$appointment) {
        flash('error', 'That appointment could not be found.');
        redirect('customer_dashboard.php');
    }
    if ($appointment['deposit_id'] !== null) {
        flash('success', 'A demo deposit is already recorded for this appointment.');
        redirect('customer_dashboard.php');
    }
    if (!in_array($appointment['status'], ['pending', 'confirmed'], true) || strtotime($appointment['starts_at']) <= time()) {
        flash('error', 'A deposit can only be added to an upcoming active appointment.');
        redirect('customer_dashboard.php');
    }
    $booking = [
        'appointment_id' => (int) $appointment['id'],
        'service_id' => (int) $appointment['service_id'],
        'barber_id' => (int) $appointment['barber_id'],
        'service_name' => $appointment['service_name'],
        'barber_name' => $appointment['barber_name'],
        'price' => (float) $appointment['price'],
        'duration_minutes' => (int) $appointment['duration_minutes'],
        'date' => date('Y-m-d', strtotime($appointment['starts_at'])),
        'time' => date('H:i', strtotime($appointment['starts_at'])),
        'phone' => $appointment['customer_phone'],
    ];
} elseif (is_array($pendingCheckout)) {
    $serviceId = filter_var($pendingCheckout['service_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $barberId = filter_var($pendingCheckout['barber_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $date = (string) ($pendingCheckout['date'] ?? '');
    $time = (string) ($pendingCheckout['time'] ?? '');
    $phone = (string) ($pendingCheckout['phone'] ?? '');
    $serviceQuery = $pdo->prepare('SELECT name, price, duration_minutes FROM services WHERE id = ? AND is_active = 1');
    $serviceQuery->execute([$serviceId]);
    $service = $serviceQuery->fetch();
    $barberQuery = $pdo->prepare('SELECT name FROM barbers WHERE id = ? AND is_active = 1');
    $barberQuery->execute([$barberId]);
    $barberName = $barberQuery->fetchColumn();

    if (!$service || !$barberName || !valid_date($date) || !valid_time($time) || mb_strlen($phone) > 40 || (float) $service['price'] <= 0) {
        unset($_SESSION['pending_checkout']);
        flash('error', 'Your booking details expired. Please choose a service and time again.');
        redirect('book_appointment.php');
    }
    if (!appointment_slot_is_available($pdo, $barberId, $serviceId, $date, $time)) {
        unset($_SESSION['pending_checkout']);
        flash('error', 'That time is no longer available. Please choose another open time.');
        redirect('book_appointment.php?service_id=' . $serviceId . '&barber_id=' . $barberId . '&date=' . rawurlencode($date));
    }
    $pendingCheckout['quoted_price'] = (float) $service['price'];
    $pendingCheckout['quoted_duration'] = (int) $service['duration_minutes'];
    $_SESSION['pending_checkout'] = $pendingCheckout;
    $booking = [
        'appointment_id' => 0,
        'service_id' => $serviceId,
        'barber_id' => $barberId,
        'service_name' => $service['name'],
        'barber_name' => $barberName,
        'price' => (float) $service['price'],
        'duration_minutes' => (int) $service['duration_minutes'],
        'date' => $date,
        'time' => $time,
        'phone' => $phone,
    ];
} else {
    flash('error', 'Choose an appointment time before opening checkout.');
    redirect('book_appointment.php');
}

$depositAmount = round($booking['price'] * APPOINTMENT_DEPOSIT_PERCENT / 100, 2);
if ($depositAmount <= 0) {
    flash('error', 'This service needs a price before a deposit can be collected.');
    redirect('book_appointment.php');
}
$remainingAmount = max(0, round($booking['price'] - $depositAmount, 2));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post();
    verify_csrf();
    $paymentMethod = (string) ($_POST['payment_method'] ?? '');
    if (!in_array($paymentMethod, ['demo_wallet', 'demo_card'], true)) {
        $error = 'Choose one of the demo payment methods to continue.';
    } else {
        try {
            $pdo->beginTransaction();
            if ($existingAppointmentId > 0) {
                $lock = $pdo->prepare(
                    "SELECT a.id, a.service_id, a.starts_at, a.status, s.price
                     FROM appointments a JOIN services s ON s.id = a.service_id
                     WHERE a.id = ? AND a.customer_id = ? FOR UPDATE"
                );
                $lock->execute([$existingAppointmentId, $user['id']]);
                $lockedAppointment = $lock->fetch();
                $existingDeposit = $pdo->prepare('SELECT id FROM appointment_deposits WHERE appointment_id = ? FOR UPDATE');
                $existingDeposit->execute([$existingAppointmentId]);
                if (!$lockedAppointment || $existingDeposit->fetchColumn() || !in_array($lockedAppointment['status'] ?? '', ['pending', 'confirmed'], true) || strtotime($lockedAppointment['starts_at'] ?? '1970-01-01') <= time()) {
                    $pdo->rollBack();
                    $error = 'This appointment is no longer eligible for a demo deposit.';
                } else {
                    $booking['price'] = (float) $lockedAppointment['price'];
                    $depositAmount = round($booking['price'] * APPOINTMENT_DEPOSIT_PERCENT / 100, 2);
                    $appointmentId = $existingAppointmentId;
                }
            } elseif (!appointment_slot_is_available($pdo, $booking['barber_id'], $booking['service_id'], $booking['date'], $booking['time'])) {
                $pdo->rollBack();
                unset($_SESSION['pending_checkout']);
                flash('error', 'That time was just booked by someone else. Please select another available time.');
                redirect('book_appointment.php?service_id=' . (int) $booking['service_id'] . '&barber_id=' . (int) $booking['barber_id'] . '&date=' . rawurlencode($booking['date']));
            } else {
                $serviceLock = $pdo->prepare('SELECT price, duration_minutes FROM services WHERE id = ? AND is_active = 1 FOR UPDATE');
                $serviceLock->execute([$booking['service_id']]);
                $currentService = $serviceLock->fetch();
                if (!$currentService || (float) $currentService['price'] <= 0) {
                    $pdo->rollBack();
                    $error = 'This service is no longer available for online booking.';
                } elseif ((float) $currentService['price'] !== (float) $booking['price'] || (int) $currentService['duration_minutes'] !== (int) $booking['duration_minutes']) {
                    $pdo->rollBack();
                    flash('notice', 'The service details changed. Review the updated deposit before continuing.');
                    redirect('demo_checkout.php');
                } else {
                    $start = new DateTimeImmutable($booking['date'] . ' ' . $booking['time']);
                    $end = $start->modify('+' . (int) $currentService['duration_minutes'] . ' minutes');
                    $insertAppointment = $pdo->prepare(
                        'INSERT INTO appointments (customer_id, customer_name, customer_email, customer_phone, barber_id, service_id, starts_at, ends_at, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $insertAppointment->execute([
                        $user['id'], $user['name'], $user['email'], $booking['phone'], $booking['barber_id'], $booking['service_id'],
                        $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'), $user['id'],
                    ]);
                    $appointmentId = (int) $pdo->lastInsertId();
                    $booking['price'] = (float) $currentService['price'];
                }
            }

            if ($pdo->inTransaction()) {
                if ($depositAmount <= 0) {
                    $pdo->rollBack();
                    $error = 'This service needs a price before a deposit can be collected.';
                } else {
                    $reference = 'DEMO-' . strtoupper(bin2hex(random_bytes(5)));
                    $saveDeposit = $pdo->prepare('INSERT INTO appointment_deposits (appointment_id, service_total, amount, payment_method, reference_code) VALUES (?, ?, ?, ?, ?)');
                    $saveDeposit->execute([$appointmentId, $booking['price'], $depositAmount, $paymentMethod, $reference]);
                    $savePayment = $pdo->prepare("INSERT INTO appointment_payments (appointment_id, payment_type, payment_method, amount, reference_code, status) VALUES (?, 'deposit', ?, ?, ?, 'paid')");
                    $savePayment->execute([$appointmentId, $paymentMethod, $depositAmount, $reference]);
                    $eventAction = $existingAppointmentId > 0 ? 'client paid deposit' : 'client booked';
                    $paymentLabel = $paymentMethod === 'demo_wallet' ? 'Demo wallet' : 'Demo card';
                    $eventDetails = $booking['service_name'] . ' with ' . $booking['barber_name'] . ' on '
                        . date('M j, Y', strtotime($booking['date'])) . ' at ' . date('g:i A', strtotime($booking['time']))
                        . ' | Service $' . number_format((float) $booking['price'], 2)
                        . ' | Demo deposit $' . number_format($depositAmount, 2) . ' via ' . $paymentLabel
                        . ' | Ref ' . $reference;
                    record_admin_activity($pdo, $user, $eventAction, 'appointment', $appointmentId, $eventDetails);
                    $pdo->commit();
                    unset($_SESSION['pending_checkout']);
                    flash('success', 'Demo deposit complete. No real payment was taken. Your appointment is now in your bookings.');
                    redirect('customer_dashboard.php');
                }
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}

$dueNow = $depositAmount;
$dueLater = max(0, round($booking['price'] - $dueNow, 2));
page_start('Demo deposit checkout');
?>
<section class="demo-checkout-hero"><div><p class="eyebrow">LOCAL DEMO CHECKOUT</p><h1>Secure your<br><em>appointment.</em></h1><p>This is a payment simulation for testing. No real money moves and no card or wallet details are collected.</p></div><div class="demo-orbit" aria-hidden="true"><span>DEMO</span><i></i><b></b></div></section>
<div class="checkout-stepper" aria-label="Booking steps"><span class="is-done"><b>1</b>Choose a time</span><i></i><span class="is-current"><b>2</b>Demo deposit</span><i></i><span><b>3</b>Appointment ready</span></div>
<section class="checkout-layout">
    <div class="panel checkout-method-panel">
        <p class="eyebrow">STEP 2 OF 3</p><h2>Choose a demo method</h2><p class="muted">Both options simulate a successful deposit. They do not connect to a bank, wallet, or payment provider.</p>
        <?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= h($error) ?></p><?php endif; ?>
        <form method="post" action="demo_checkout.php<?= $existingAppointmentId > 0 ? '?appointment_id=' . (int) $existingAppointmentId : '' ?>" class="demo-payment-form" data-payment-confirm data-amount="<?= h(number_format($dueNow, 2, '.', '')) ?>">
            <?= csrf_field() ?><?php if ($existingAppointmentId > 0): ?><input type="hidden" name="appointment_id" value="<?= (int) $existingAppointmentId ?>"><?php endif; ?>
            <label class="demo-method"><input type="radio" name="payment_method" value="demo_wallet" checked><span class="method-icon wallet-icon" aria-hidden="true">W</span><span><strong>Demo wallet</strong><small>Instant simulated payment</small></span><b class="method-check">✓</b></label>
            <label class="demo-method"><input type="radio" name="payment_method" value="demo_card"><span class="method-icon card-icon" aria-hidden="true">▰</span><span><strong>Demo card</strong><small>Test checkout, no card number needed</small></span><b class="method-check">✓</b></label>
            <div class="demo-privacy-note"><span aria-hidden="true">✦</span><p><strong>Safe to test</strong><br>No card number, PIN, password, or real payment account is requested.</p></div>
            <button class="button button-orange" type="submit">Simulate $<?= h(number_format($dueNow, 2)) ?> deposit <span aria-hidden="true">→</span></button>
        </form>
        <?php if ($existingAppointmentId === 0): ?><p class="checkout-back-link"><a href="book_appointment.php?service_id=<?= (int) $booking['service_id'] ?>&amp;barber_id=<?= (int) $booking['barber_id'] ?>&amp;date=<?= h($booking['date']) ?>">Back to choose another time</a></p><?php else: ?><p class="checkout-back-link"><a href="customer_dashboard.php">Return to my appointments</a></p><?php endif; ?>
    </div>
    <aside class="panel checkout-receipt"><p class="eyebrow">BOOKING SUMMARY</p><h2><?= h($booking['service_name']) ?></h2><div class="receipt-detail"><span>Barber</span><strong><?= h($booking['barber_name']) ?></strong></div><div class="receipt-detail"><span>Date &amp; time</span><strong><?= h(date('D, M j', strtotime($booking['date']))) ?> at <?= h(date('g:i A', strtotime($booking['time']))) ?></strong></div><div class="receipt-detail"><span>Service total</span><strong>$<?= h(number_format($booking['price'], 2)) ?></strong></div><div class="receipt-detail deposit-row"><span>Demo deposit (<?= APPOINTMENT_DEPOSIT_PERCENT ?>%)</span><strong>$<?= h(number_format($dueNow, 2)) ?></strong></div><div class="receipt-detail"><span>Remaining at the shop</span><strong>$<?= h(number_format($dueLater, 2)) ?></strong></div><div class="receipt-total"><span>DUE NOW</span><strong>$<?= h(number_format($dueNow, 2)) ?></strong></div><p class="receipt-footnote">Your time is checked again when you complete the simulation. If another booking takes the slot, no appointment or deposit record will be created.</p></aside>
</section>
<?php page_end(); ?>
