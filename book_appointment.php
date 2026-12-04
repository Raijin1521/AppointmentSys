<?php
declare(strict_types=1);
require_once __DIR__ . '/src/helpers.php';
$user = require_role('user');
$pdo = db();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $barberId = filter_var($_POST['barber_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $date = trim((string) ($_POST['date'] ?? ''));
    $time = trim((string) ($_POST['time'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));

    if ($serviceId < 1 || $barberId < 1 || !valid_date($date) || !valid_time($time) || mb_strlen($phone) > 40) {
        $error = 'Choose a valid service, barber, date, and time.';
    } else {
        $serviceCheck = $pdo->prepare('SELECT price, duration_minutes FROM services WHERE id = ? AND is_active = 1');
        $serviceCheck->execute([$serviceId]);
        $serviceInfo = $serviceCheck->fetch();
        if (!$serviceInfo || (float) $serviceInfo['price'] <= 0) {
            $error = 'Choose an active service with a price greater than zero.';
        } elseif (!appointment_slot_is_available($pdo, $barberId, $serviceId, $date, $time)) {
            $error = 'That start time is unavailable or overlaps another appointment. Please choose a different listed time.';
        } else {
            $_SESSION['pending_checkout'] = [
                'service_id' => $serviceId,
                'barber_id' => $barberId,
                'date' => $date,
                'time' => $time,
                'phone' => $phone,
                'quoted_price' => (float) $serviceInfo['price'],
                'quoted_duration' => (int) $serviceInfo['duration_minutes'],
            ];
            redirect('demo_checkout.php');
        }
    }
}

$services = $pdo->query('SELECT id, name, price, duration_minutes, buffer_minutes FROM services WHERE is_active = 1 ORDER BY name')->fetchAll();
$barbers = $pdo->query('SELECT id, name FROM barbers WHERE is_active = 1 ORDER BY name')->fetchAll();
$selectedService = (int) ($_POST['service_id'] ?? $_GET['service_id'] ?? 0);
$selectedBarber = (int) ($_POST['barber_id'] ?? $_GET['barber_id'] ?? 0);
$selectedDate = (string) ($_POST['date'] ?? $_GET['date'] ?? '');
$slots = $selectedService > 0 && $selectedBarber > 0 && valid_date($selectedDate)
    ? available_start_times($pdo, $selectedBarber, $selectedService, $selectedDate)
    : [];

page_start('Book an appointment');
?>
<section class="dashboard-heading"><div><p class="eyebrow">BOOK YOUR VISIT</p><h1>Book a <em>chair.</em></h1><p class="muted">Choose a service and a time. A <?= APPOINTMENT_DEPOSIT_PERCENT ?>% demo deposit completes your booking; no real payment details or money are used.</p></div></section>
<section class="booking-page-grid">
    <div class="booking-forms">
    <form class="form-panel" method="get" action="book_appointment.php">
        <h2>Appointment details</h2>
        <label for="service-id">Service</label><select id="service-id" name="service_id" data-deposit-percent="<?= APPOINTMENT_DEPOSIT_PERCENT ?>" required>
            <option value="">Choose a service</option>
            <?php foreach ($services as $service): ?><option value="<?= (int) $service['id'] ?>" data-price="<?= h(number_format((float) $service['price'], 2, '.', '')) ?>" <?= $selectedService === (int) $service['id'] ? 'selected' : '' ?>><?= h($service['name']) ?> · $<?= h(number_format((float) $service['price'], 2)) ?> · <?= (int) $service['duration_minutes'] ?> min<?= (int) $service['buffer_minutes'] > 0 ? ' + ' . (int) $service['buffer_minutes'] . ' min cleanup' : '' ?></option><?php endforeach; ?>
        </select>
        <label for="barber-id">Barber</label><select id="barber-id" name="barber_id" required>
            <option value="">Choose a barber</option>
            <?php foreach ($barbers as $barber): ?><option value="<?= (int) $barber['id'] ?>" <?= $selectedBarber === (int) $barber['id'] ? 'selected' : '' ?>><?= h($barber['name']) ?></option><?php endforeach; ?>
        </select>
        <label for="date">Date</label><input id="date" name="date" type="date" required min="<?= h(date('Y-m-d')) ?>" value="<?= h($selectedDate) ?>">
        <button class="button button-dark filter-button" type="submit">Show available times</button>
    </form>
    <?php if ($selectedService > 0 && $selectedBarber > 0 && valid_date($selectedDate)): ?>
    <form class="form-panel" method="post" action="book_appointment.php">
        <h2>Choose a time</h2>
        <?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= h($error) ?></p><?php endif; ?>
        <?= csrf_field() ?>
        <input type="hidden" name="service_id" value="<?= $selectedService ?>">
        <input type="hidden" name="barber_id" value="<?= $selectedBarber ?>">
        <input type="hidden" name="date" value="<?= h($selectedDate) ?>">
        <fieldset class="slot-options"><legend>Available start times</legend>
            <?php if ($slots === []): ?><p class="empty-state">No open times were found. Try another date or barber.</p>
            <?php else: ?><div class="slot-grid"><?php foreach ($slots as $slot): ?><label class="slot-choice"><input type="radio" name="time" value="<?= h($slot) ?>" required <?= ($_POST['time'] ?? '') === $slot ? 'checked' : '' ?>><span><?= h(date('g:i A', strtotime($slot))) ?></span></label><?php endforeach; ?></div><?php endif; ?>
        </fieldset>
        <small class="muted slot-note">Start times are offered every 15 minutes. Availability is checked again before the demo deposit is recorded.</small>
        <label for="phone">Phone (optional)</label><input id="phone" name="phone" type="tel" maxlength="40" autocomplete="tel" value="<?= h($_POST['phone'] ?? '') ?>">
        <div class="booking-deposit-hint"><span class="payment-spark" aria-hidden="true">✦</span><div><strong>Demo deposit required</strong><small><?= APPOINTMENT_DEPOSIT_PERCENT ?>% now; the rest is due at the shop. No real payment is taken.</small></div><b data-booking-deposit>$0.00</b></div>
        <button class="button button-orange" type="submit" <?= $slots === [] ? 'disabled' : '' ?>>Continue to demo payment <span aria-hidden="true">→</span></button>
    </form>
    <?php endif; ?>
    </div>
    <aside class="booking-aside"><p class="eyebrow">YOUR BOOKING, IN THREE STEPS</p><h2>Simple from<br><em>start to finish.</em></h2><div class="booking-steps"><p><span>01</span><strong>Choose a service and open time</strong></p><p><span>02</span><strong>Pay the demo deposit</strong></p><p><span>03</span><strong>Track your appointment</strong></p></div><div class="booking-payment-preview"><span>DEPOSIT PREVIEW</span><strong data-booking-deposit>$0.00</strong><small><?= APPOINTMENT_DEPOSIT_PERCENT ?>% of the selected service</small></div><p class="payment-demo-note">Demo only. No real card, wallet, or payment connection is used.</p><a href="customer_dashboard.php">View your appointments</a></aside>
</section>
<script src="public/client.js" defer></script>
<?php page_end(); ?>
