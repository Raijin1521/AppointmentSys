<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $location): never
{
    header('Location: ' . $location);
    exit;
}

function current_user(): ?array
{
    static $checked = false;
    static $user = null;

    if ($checked) {
        return $user;
    }
    $checked = true;

    $sessionUser = $_SESSION['user'] ?? null;
    if (!is_array($sessionUser) || !isset($sessionUser['id'])) {
        return null;
    }

    $query = db()->prepare('SELECT id, name, email, role FROM users WHERE id = ? AND is_active = 1 LIMIT 1');
    $query->execute([(int) $sessionUser['id']]);
    $user = $query->fetch() ?: null;

    if ($user === null) {
        unset($_SESSION['user']);
    } else {
        $user['id'] = (int) $user['id'];
        $_SESSION['user'] = $user;
    }

    return $user;
}

function dashboard_for_role(string $role): string
{
    return match ($role) {
        'user' => 'customer_dashboard.php',
        'admin' => 'admin_dashboard.php',
        'owner' => 'owner_dashboard.php',
        default => 'index.php',
    };
}

function require_role(string ...$roles): array
{
    $user = current_user();

    if ($user === null) {
        flash('error', 'Please log in to continue.');
        $loginWorkspace = in_array('owner', $roles, true) ? 'owner' : (in_array('admin', $roles, true) ? 'admin' : 'client');
        redirect('login.php?workspace=' . $loginWorkspace);
    }

    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        page_start('Access denied');
        echo '<section class="panel"><h1>Access denied</h1><p>Your account cannot open this page.</p>';
        echo '<a class="button button-dark" href="' . h(dashboard_for_role($user['role'])) . '">Back to your dashboard</a></section>';
        page_end();
        exit;
    }

    return $user;
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    $stored = $_SESSION['csrf_token'] ?? '';

    if (!is_string($submitted) || !is_string($stored) || $stored === '' || !hash_equals($stored, $submitted)) {
        http_response_code(400);
        exit('The form expired or could not be verified. Go back and try again.');
    }
}

function require_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit('This action requires a form submission.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function take_flash(): ?array
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($message) ? $message : null;
}

function page_start(string $title): void
{
    $user = current_user();
    $notice = take_flash();
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= h($title) ?> | Corner Chair</title>
        <link rel="stylesheet" href="public/styles.css?v=<?= (int) filemtime(__DIR__ . '/../public/styles.css') ?>">
    </head>
    <body>
    <header class="site-header">
        <a class="brand" href="index.php?workspace=<?= h(APP_WORKSPACE) ?>">CORNER<span>CHAIR</span></a>
        <nav aria-label="Main navigation">
            <?php if (APP_WORKSPACE === 'client'): ?><a href="index.php?workspace=<?= h(APP_WORKSPACE) ?>#services">Services</a><?php endif; ?>
            <?php if ($user === null): ?>
                <?php $pageName = basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')); ?>
                <?php if (APP_WORKSPACE === 'client'): ?>
                    <?php if ($pageName !== 'login.php'): ?><a href="login.php?workspace=client">Log in</a><?php endif; ?>
                    <?php if ($pageName !== 'login.php' && $pageName !== 'register.php'): ?><a class="nav-book" href="register.php">Create account</a><?php endif; ?>
                <?php endif; ?>
            <?php else: ?>
                <a href="<?= h(dashboard_for_role($user['role'])) ?>">Dashboard</a>
                <?php if (APP_WORKSPACE === 'admin'): ?><a href="login.php?workspace=owner" target="_blank" rel="noopener">Open owner tab</a><?php elseif (APP_WORKSPACE === 'owner'): ?><a href="login.php?workspace=admin" target="_blank" rel="noopener">Open admin tab</a><?php endif; ?>
                <form class="nav-form" method="post" action="logout.php?workspace=<?= h(APP_WORKSPACE) ?>" data-confirm="You can sign in again at any time." data-confirm-title="Log out of this workspace?" data-confirm-label="Log out">
                    <?= csrf_field() ?>
                    <button class="nav-link" type="submit">Log out</button>
                </form>
            <?php endif; ?>
        </nav>
    </header>
    <main class="page-main">
        <?php if ($notice !== null): ?>
            <p class="notice notice-<?= h($notice['type']) ?>" role="<?= $notice['type'] === 'availability' ? 'alert' : 'status' ?>" <?= $notice['type'] === 'availability' ? 'data-availability-popup' : '' ?>><?= h($notice['message']) ?></p>
        <?php endif; ?>
    <?php
}

function page_end(): void
{
    ?>
    </main>
    <footer><a class="brand" href="index.php?workspace=<?= h(APP_WORKSPACE) ?>">CORNER<span>CHAIR</span></a><p>Appointments made easy.</p><span>© <?= date('Y') ?> CORNER CHAIR</span></footer>
    <script src="public/app.js?v=<?= (int) filemtime(__DIR__ . '/../public/app.js') ?>" defer></script>
    </body>
    </html>
    <?php
}

function valid_date(string $date): bool
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

function valid_time(string $time): bool
{
    if (!preg_match('/^\d{2}:\d{2}$/', $time)) {
        return false;
    }

    $parsed = DateTimeImmutable::createFromFormat('!H:i', $time);

    return $parsed !== false && $parsed->format('H:i') === $time;
}

function appointment_slot_guidance(PDO $pdo, int $barberId, int $serviceId, string $date, string $time, ?int $excludeAppointmentId = null, bool $recurring = false): string
{
    $barberQuery = $pdo->prepare('SELECT name, is_active FROM barbers WHERE id = ?');
    $barberQuery->execute([$barberId]);
    $barber = $barberQuery->fetch();
    if (!$barber || !(bool) $barber['is_active']) {
        return 'That barber is unavailable for new bookings. Choose an active barber.';
    }

    if (!valid_date($date) || !valid_time($time)) {
        return 'Choose a valid date and time, then try again.';
    }

    $start = new DateTimeImmutable($date . ' ' . $time);
    $dateLabel = $start->format('D, M j');
    $weekday = (int) $start->format('N');
    $scheduleQuery = $pdo->prepare('SELECT start_time, end_time FROM barber_schedules WHERE barber_id = ? AND day_of_week = ?');
    $scheduleQuery->execute([$barberId, $weekday]);
    $hours = $scheduleQuery->fetch();
    if (!$hours) {
        return $barber['name'] . ' is not scheduled on ' . $dateLabel . ' (day off or no hours set). Choose another barber or date.';
    }

    $serviceQuery = $pdo->prepare('SELECT duration_minutes, buffer_minutes, is_active FROM services WHERE id = ?');
    $serviceQuery->execute([$serviceId]);
    $service = $serviceQuery->fetch();
    if (!$service || !(bool) $service['is_active']) {
        return 'That service is unavailable. Choose an active service and try again.';
    }

    $open = new DateTimeImmutable($date . ' ' . $hours['start_time']);
    $close = new DateTimeImmutable($date . ' ' . $hours['end_time']);
    $serviceEnd = $start->modify('+' . (int) $service['duration_minutes'] . ' minutes');
    $blockedEnd = $serviceEnd->modify('+' . (int) $service['buffer_minutes'] . ' minutes');

    if ($start <= new DateTimeImmutable()) {
        $reason = 'That time has already passed. Choose a future time.';
    } elseif ($start < $open || $blockedEnd > $close) {
        $reason = $barber['name'] . ' works ' . $open->format('g:i A') . '–' . $close->format('g:i A') . ' on ' . $dateLabel . '. This service needs ' . (int) $service['duration_minutes'] . ' minutes plus ' . (int) $service['buffer_minutes'] . ' minutes for cleanup, so that start time is outside the available hours.';
    } else {
        $conflictQuery = $pdo->prepare("SELECT a.starts_at, a.ends_at, s.buffer_minutes FROM appointments a JOIN services s ON s.id = a.service_id WHERE a.barber_id = ? AND a.status <> 'cancelled' AND a.starts_at < ? AND DATE_ADD(a.ends_at, INTERVAL s.buffer_minutes MINUTE) > ?" . ($excludeAppointmentId !== null ? ' AND a.id <> ?' : '') . ' ORDER BY a.starts_at LIMIT 1');
        $conflictParams = [$barberId, $blockedEnd->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')];
        if ($excludeAppointmentId !== null) {
            $conflictParams[] = $excludeAppointmentId;
        }
        $conflictQuery->execute($conflictParams);
        $conflict = $conflictQuery->fetch();
        if ($conflict) {
            $reason = 'That time on ' . $dateLabel . ' overlaps another appointment or its cleanup buffer (' . date('g:i A', strtotime($conflict['starts_at'])) . '–' . date('g:i A', strtotime($conflict['ends_at'])) . ').';
        } else {
            $reason = 'That time is no longer available for this barber.';
        }
    }

    $openTimes = available_start_times($pdo, $barberId, $serviceId, $date, $excludeAppointmentId);
    if ($openTimes !== []) {
        $laterTimes = array_values(array_filter($openTimes, static fn(string $slot): bool => $slot > $time));
        $earlierTimes = array_values(array_filter($openTimes, static fn(string $slot): bool => $slot <= $time));
        $suggestions = array_slice(array_merge($laterTimes, $earlierTimes), 0, 3);
        $formatted = array_map(static fn(string $slot): string => (new DateTimeImmutable($date . ' ' . $slot))->format('g:i A'), $suggestions);
        $reason .= ' Try these open times for this barber on ' . $dateLabel . ': ' . implode(', ', $formatted) . '.';
    } else {
        $reason .= ' No open times remain for this barber that day. Try another barber or date.';
    }

    if ($recurring) {
        $reason .= ' The recurring series was not saved.';
    } else {
        $reason .= ' No appointment was saved.';
    }

    return $reason;
}
// Booking transactions lock this barber's schedule row so simultaneous requests serialize.
function appointment_slot_is_available(
    PDO $pdo,
    int $barberId,
    int $serviceId,
    string $date,
    string $time,
    ?int $excludeAppointmentId = null,
    bool $allowPast = false
): bool {
    if (!valid_date($date) || !valid_time($time) || (int) substr($time, 3, 2) % 15 !== 0) {
        return false;
    }

    $start = new DateTimeImmutable($date . ' ' . $time);
    if (!$allowPast && $start <= new DateTimeImmutable()) {
        return false;
    }

    $weekday = (int) $start->format('N');
    $lock = $pdo->inTransaction() ? ' FOR UPDATE' : '';
    $schedule = $pdo->prepare(
        'SELECT s.start_time, s.end_time FROM barber_schedules s
         JOIN barbers b ON b.id = s.barber_id
         WHERE s.barber_id = ? AND s.day_of_week = ? AND b.is_active = 1' . $lock
    );
    $schedule->execute([$barberId, $weekday]);
    $hours = $schedule->fetch();

    if (!$hours) {
        return false;
    }

    $serviceLock = $pdo->inTransaction() ? ' FOR UPDATE' : '';
    $service = $pdo->prepare('SELECT duration_minutes, buffer_minutes FROM services WHERE id = ? AND is_active = 1' . $serviceLock);
    $service->execute([$serviceId]);
    $serviceInfo = $service->fetch();

    if (!$serviceInfo) {
        return false;
    }

    $serviceEnd = $start->modify('+' . (int) $serviceInfo['duration_minutes'] . ' minutes');
    $blockedEnd = $serviceEnd->modify('+' . (int) $serviceInfo['buffer_minutes'] . ' minutes');
    $opening = new DateTimeImmutable($date . ' ' . $hours['start_time']);
    $closing = new DateTimeImmutable($date . ' ' . $hours['end_time']);

    if ($start < $opening || $blockedEnd > $closing) {
        return false;
    }

    $sql = "SELECT a.id FROM appointments a
            JOIN services s ON s.id = a.service_id
            WHERE a.barber_id = ? AND a.status <> 'cancelled'
              AND a.starts_at < ? AND DATE_ADD(a.ends_at, INTERVAL s.buffer_minutes MINUTE) > ?";
    $params = [$barberId, $blockedEnd->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')];

    if ($excludeAppointmentId !== null) {
        $sql .= ' AND a.id <> ?';
        $params[] = $excludeAppointmentId;
    }

    $sql .= ' LIMIT 1';
    $conflict = $pdo->prepare($sql);
    $conflict->execute($params);

    return $conflict->fetch() === false;
}

// Start times are offered in 15-minute increments; service duration and cleanup buffers determine whether each one fits.
function available_start_times(PDO $pdo, int $barberId, int $serviceId, string $date, ?int $excludeAppointmentId = null): array
{
    if (!valid_date($date)) {
        return [];
    }

    $weekday = (int) (new DateTimeImmutable($date))->format('N');
    $schedule = $pdo->prepare(
        'SELECT start_time, end_time FROM barber_schedules WHERE barber_id = ? AND day_of_week = ?'
    );
    $schedule->execute([$barberId, $weekday]);
    $hours = $schedule->fetch();

    if (!$hours) {
        return [];
    }

    $open = new DateTimeImmutable($date . ' ' . $hours['start_time']);
    $close = new DateTimeImmutable($date . ' ' . $hours['end_time']);
    $minute = (int) $open->format('i');
    $offset = (15 - ($minute % 15)) % 15;
    if ($offset > 0) {
        $open = $open->modify('+' . $offset . ' minutes');
    }
    $slots = [];

    for ($slot = $open; $slot < $close; $slot = $slot->modify('+15 minutes')) {
        $time = $slot->format('H:i');
        if (appointment_slot_is_available($pdo, $barberId, $serviceId, $date, $time, $excludeAppointmentId)) {
            $slots[] = $time;
        }
    }

    return $slots;
}

function record_admin_activity(PDO $pdo, array $actor, string $action, string $entityType, ?int $entityId, string $details = ''): void
{
    $statement = $pdo->prepare('INSERT INTO admin_activity (actor_id, action, entity_type, entity_id, details) VALUES (?, ?, ?, ?, ?)');
    $statement->execute([$actor['id'], $action, $entityType, $entityId, mb_substr($details, 0, 1000)]);
}

function complete_appointment_with_demo_payment(PDO $pdo, int $appointmentId, ?int $actorId = null, bool $onlyWhenDue = false): bool
{
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $appointmentQuery = $pdo->prepare('SELECT a.status, a.ends_at, a.customer_name, s.price FROM appointments a JOIN services s ON s.id = a.service_id WHERE a.id = ? FOR UPDATE');
        $appointmentQuery->execute([$appointmentId]);
        $appointment = $appointmentQuery->fetch();
        $completableStatuses = $onlyWhenDue ? ['pending', 'confirmed'] : ['pending', 'confirmed', 'no_show'];
        if (!$appointment || !in_array($appointment['status'], $completableStatuses, true)) {
            if ($ownsTransaction) $pdo->commit();
            return false;
        }

        if ($onlyWhenDue && new DateTimeImmutable($appointment['ends_at']) > new DateTimeImmutable()) {
            if ($ownsTransaction) $pdo->commit();
            return false;
        }

        $depositQuery = $pdo->prepare('SELECT service_total, amount, status FROM appointment_deposits WHERE appointment_id = ? FOR UPDATE');
        $depositQuery->execute([$appointmentId]);
        $deposit = $depositQuery->fetch();
        $serviceTotal = $deposit ? (float) $deposit['service_total'] : (float) $appointment['price'];
        $depositPaid = $deposit && $deposit['status'] === 'paid' ? (float) $deposit['amount'] : 0.0;
        $remainder = round(max(0, $serviceTotal - $depositPaid), 2);
        $paymentType = $depositPaid > 0 ? 'balance' : 'full';

        if ($remainder > 0) {
            $existingPayment = $pdo->prepare('SELECT id FROM appointment_payments WHERE appointment_id = ? AND payment_type = ? FOR UPDATE');
            $existingPayment->execute([$appointmentId, $paymentType]);
            if (!$existingPayment->fetchColumn()) {
                $reference = 'AUTO-' . strtoupper(bin2hex(random_bytes(10)));
                $payment = $pdo->prepare("INSERT INTO appointment_payments (appointment_id, payment_type, payment_method, amount, reference_code, status) VALUES (?, ?, 'demo_auto', ?, ?, 'paid')");
                $payment->execute([$appointmentId, $paymentType, $remainder, $reference]);
            }
        }

        $complete = $pdo->prepare("UPDATE appointments SET status = 'completed' WHERE id = ? AND status IN ('pending', 'confirmed', 'no_show')");
        $complete->execute([$appointmentId]);
        if ($complete->rowCount() !== 1) {
            if ($ownsTransaction) $pdo->rollBack();
            return false;
        }

        $queue = $pdo->prepare("UPDATE walk_in_queue SET status = 'served' WHERE appointment_id = ? AND status = 'scheduled'");
        $queue->execute([$appointmentId]);
        $action = $onlyWhenDue ? 'auto completed' : 'completed';
        $details = ($onlyWhenDue ? 'Scheduled end reached' : 'Marked completed by admin')
            . ' | demo payment recorded $' . number_format($serviceTotal, 2)
            . ' (deposit $' . number_format($depositPaid, 2) . ', remaining $' . number_format($remainder, 2) . ')';
        $activity = $pdo->prepare('INSERT INTO admin_activity (actor_id, action, entity_type, entity_id, details) VALUES (?, ?, ?, ?, ?)');
        $activity->execute([$actorId, $action, 'appointment', $appointmentId, mb_substr($details, 0, 1000)]);

        if ($ownsTransaction) $pdo->commit();
        return true;
    } catch (Throwable $exception) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

function auto_complete_due_appointments(PDO $pdo, ?int $actorId = null): int
{
    $cutoff = (new DateTimeImmutable())->format('Y-m-d H:i:s');
    $enabledAt = $pdo->query('SELECT enabled_at FROM appointment_automation WHERE id = 1')->fetchColumn();
    $due = $pdo->prepare("SELECT id FROM appointments WHERE status IN ('pending', 'confirmed') AND ends_at <= ? AND ends_at >= ? ORDER BY ends_at, id LIMIT 100");
    $due->execute([$cutoff, $enabledAt ?: $cutoff]);
    $appointmentIds = array_map('intval', $due->fetchAll(PDO::FETCH_COLUMN));
    $completed = 0;

    foreach ($appointmentIds as $appointmentId) {
        if (complete_appointment_with_demo_payment($pdo, $appointmentId, $actorId, true)) {
            $completed++;
        }
    }

    return $completed;
}

function refund_demo_deposit(PDO $pdo, int $appointmentId): bool
{
    $refund = $pdo->prepare("UPDATE appointment_deposits SET status = 'refunded', refunded_at = CURRENT_TIMESTAMP WHERE appointment_id = ? AND status = 'paid'");
    $refund->execute([$appointmentId]);
    $paymentRefund = $pdo->prepare("UPDATE appointment_payments SET status = 'refunded', refunded_at = CURRENT_TIMESTAMP WHERE appointment_id = ? AND status = 'paid'");
    $paymentRefund->execute([$appointmentId]);

    return $refund->rowCount() === 1 || $paymentRefund->rowCount() > 0;
}
