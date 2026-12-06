<?php
declare(strict_types=1);
require_once __DIR__ . '/src/helpers.php';
$admin = require_role('admin');
$pdo = db();
$adminSections = [
    'overview' => 'Overview',
    'services' => 'Services & team',

    'schedules' => 'Schedules',
    'frontdesk' => 'Front desk',
    'calendar' => 'Calendar',
    'reports' => 'Reports',
];
$section = (string) ($_GET['section'] ?? 'overview');
if (in_array($section, ['walkins', 'appointments'], true)) {
    $section = 'frontdesk';
}
if (!isset($adminSections[$section])) {
    $section = 'overview';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post();
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'auto_complete_due') {
        header('Content-Type: application/json; charset=utf-8');
        $completedCount = auto_complete_due_appointments($pdo, (int) $admin['id']);
        if ($completedCount > 0) {
            flash('success', $completedCount . ' appointment(s) automatically completed. Demo payment recorded; linked walk-ins marked served.');
        }
        echo json_encode(['completed' => $completedCount]);
        exit;
    }
    $actionSections = [
        'save_service' => 'services', 'delete_service' => 'services',
        'save_staff' => 'services', 'delete_staff' => 'services',

        'save_schedule' => 'schedules', 'delete_schedule' => 'schedules',
        'add_walk_in' => 'frontdesk', 'update_walk_in' => 'frontdesk',
        'save_appointment' => 'frontdesk', 'cancel_series' => 'calendar',
        'quick_update_status' => 'calendar', 'cancel_appointment' => 'calendar',
    ];
    $returnSection = $actionSections[$action] ?? 'overview';

    if ($action === 'save_service') {
        $id = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
        $duration = filter_var($_POST['duration_minutes'] ?? null, FILTER_VALIDATE_INT);
        $buffer = filter_var($_POST['buffer_minutes'] ?? 0, FILTER_VALIDATE_INT);
        if ($name === '' || mb_strlen($name) > 120 || mb_strlen($description) > 500 || $price === false || $price < 0 || !$duration || $duration > 1440 || $buffer === false || $buffer < 0 || $buffer > 180) {
            flash('error', 'Enter a service name, non-negative price, valid duration, and buffer between 0 and 180 minutes.');
        } else {
            try {
                if ($id > 0) {
                    $save = $pdo->prepare('UPDATE services SET name = ?, description = ?, price = ?, duration_minutes = ?, buffer_minutes = ?, is_active = 1 WHERE id = ?');
                    $save->execute([$name, $description, $price, $duration, $buffer, $id]);
                } else {
                    $save = $pdo->prepare('INSERT INTO services (name, description, price, duration_minutes, buffer_minutes) VALUES (?, ?, ?, ?, ?)');
                    $save->execute([$name, $description, $price, $duration, $buffer]);
                }
                flash('success', 'Service saved.');
            } catch (PDOException $exception) {
                if (($exception->errorInfo[0] ?? '') === '23000') {
                    flash('error', 'A service with that name already exists.');
                } else {
                    throw $exception;
                }
            }
        }
    } elseif ($action === 'delete_service') {
        $id = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        try {
            $delete = $pdo->prepare('DELETE FROM services WHERE id = ?');
            $delete->execute([$id]);
            flash($delete->rowCount() === 1 ? 'success' : 'error', $delete->rowCount() === 1 ? 'Service deleted.' : 'Service not found.');
        } catch (PDOException $exception) {
            if (($exception->errorInfo[0] ?? '') === '23000') {
                $deactivate = $pdo->prepare('UPDATE services SET is_active = 0 WHERE id = ?');
                $deactivate->execute([$id]);
                flash('success', 'This service has appointment history, so it was hidden from booking and its records were preserved.');
            } else {
                throw $exception;
            }
        }
    } elseif ($action === 'save_staff') {
        $id = filter_var($_POST['staff_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $name = trim((string) ($_POST['name'] ?? ''));
        $specialties = trim((string) ($_POST['specialties'] ?? ''));
        $isActive = filter_var($_POST['is_active'] ?? 1, FILTER_VALIDATE_INT);
        if ($name === '' || mb_strlen($name) > 120 || mb_strlen($specialties) > 500 || !in_array($isActive, [0, 1], true)) {
            flash('error', 'Enter a valid barber name, specialties, and status.');
        } else {
            if ($id > 0) {
                $save = $pdo->prepare('UPDATE barbers SET name = ?, specialties = ?, is_active = ? WHERE id = ?');
                $save->execute([$name, $specialties, $isActive, $id]);
                record_admin_activity($pdo, $admin, 'updated', 'barber', $id, $name . ' | ' . $specialties . ' | ' . ($isActive ? 'active' : 'inactive'));
            } else {
                $save = $pdo->prepare('INSERT INTO barbers (name, specialties, is_active) VALUES (?, ?, ?)');
                $save->execute([$name, $specialties, $isActive]);
                record_admin_activity($pdo, $admin, 'created', 'barber', (int) $pdo->lastInsertId(), $name . ' | ' . $specialties);
            }
            flash('success', 'Barber staff record saved.');
        }
    } elseif ($action === 'delete_staff') {
        $id = filter_var($_POST['staff_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        try {
            $delete = $pdo->prepare('DELETE FROM barbers WHERE id = ?');
            $delete->execute([$id]);
            flash($delete->rowCount() === 1 ? 'success' : 'error', $delete->rowCount() === 1 ? 'Barber staff record deleted.' : 'Barber staff record not found.');
        } catch (PDOException $exception) {
            if (($exception->errorInfo[0] ?? '') === '23000') {
                $deactivate = $pdo->prepare('UPDATE barbers SET is_active = 0 WHERE id = ?');
                $deactivate->execute([$id]);
                flash('success', 'This barber has appointment history, so the staff record was deactivated and the records were preserved.');
            } else {
                throw $exception;
            }
        }
    } elseif ($action === 'save_schedule') {
        $barberId = filter_var($_POST['barber_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $day = filter_var($_POST['day_of_week'] ?? null, FILTER_VALIDATE_INT);
        $start = trim((string) ($_POST['start_time'] ?? ''));
        $end = trim((string) ($_POST['end_time'] ?? ''));
        $barberCheck = $pdo->prepare('SELECT id FROM barbers WHERE id = ? AND is_active = 1');
        $barberCheck->execute([$barberId]);
        if (!$barberId || !$barberCheck->fetchColumn() || $day === false || $day < 1 || $day > 7 || !valid_time($start) || !valid_time($end) || $start >= $end) {
            flash('error', 'Choose valid opening and closing times, or use the off-day button.');
        } else {
            $save = $pdo->prepare('INSERT INTO barber_schedules (barber_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE start_time = VALUES(start_time), end_time = VALUES(end_time)');
            $save->execute([$barberId, $day, $start, $end]);
            flash('success', 'Working hours saved.');
        }
    } elseif ($action === 'delete_schedule') {
        $barberId = filter_var($_POST['barber_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $day = filter_var($_POST['day_of_week'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        if ($barberId < 1 || $day < 1 || $day > 7) {
            flash('error', 'Choose a valid barber and weekday.');
        } else {
            $delete = $pdo->prepare('DELETE FROM barber_schedules WHERE barber_id = ? AND day_of_week = ?');
            $delete->execute([$barberId, $day]);
            flash('success', 'That day is now marked as an off day.');
        }
    } elseif ($action === 'add_walk_in') {
        $name = trim((string) ($_POST['customer_name'] ?? ''));
        $phone = trim((string) ($_POST['customer_phone'] ?? ''));
        $serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $barberId = filter_var($_POST['barber_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $serviceCheck = $pdo->prepare('SELECT id FROM services WHERE id = ? AND is_active = 1');
        $serviceCheck->execute([$serviceId]);
        $validPreferredBarber = true;
        if ($barberId > 0) {
            $barberCheck = $pdo->prepare('SELECT id FROM barbers WHERE id = ? AND is_active = 1');
            $barberCheck->execute([$barberId]);
            $validPreferredBarber = (bool) $barberCheck->fetchColumn();
        }
        if ($name === '' || mb_strlen($name) > 120 || mb_strlen($phone) > 40 || $serviceId < 1 || !$serviceCheck->fetchColumn() || !$validPreferredBarber) {
            flash('error', 'Enter a guest name, valid service, and optional phone number.');
        } else {
            $add = $pdo->prepare('INSERT INTO walk_in_queue (customer_name, customer_phone, service_id, preferred_barber_id) VALUES (?, ?, ?, ?)');
            $add->execute([$name, $phone, $serviceId, $barberId ?: null]);
            flash('success', 'Guest added to the walk-in queue.');
        }
    } elseif ($action === 'update_walk_in') {
        $queueId = filter_var($_POST['queue_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $status = (string) ($_POST['status'] ?? '');
        if ($queueId > 0 && in_array($status, ['served', 'cancelled'], true)) {
            $update = $pdo->prepare("UPDATE walk_in_queue SET status = ? WHERE id = ? AND status = 'waiting'");
            $update->execute([$status, $queueId]);
            flash($update->rowCount() === 1 ? 'success' : 'error', $update->rowCount() === 1 ? 'Queue status updated.' : 'Waiting guest not found.');
        } else {
            flash('error', 'Choose a waiting guest and a valid queue action.');
        }
    } elseif ($action === 'save_appointment') {
        $appointmentId = filter_var($_POST['appointment_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $customerId = filter_var($_POST['customer_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $barberId = filter_var($_POST['barber_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $date = trim((string) ($_POST['date'] ?? ''));
        $time = trim((string) ($_POST['time'] ?? ''));
        $name = trim((string) ($_POST['customer_name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['customer_email'] ?? '')));
        $phone = trim((string) ($_POST['customer_phone'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        $status = (string) ($_POST['status'] ?? 'pending');

        if ($name === '' && $customerId === 0 || mb_strlen($name) > 120 || $email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) || mb_strlen($phone) > 40 || mb_strlen($notes) > 1000 || $serviceId < 1 || $barberId < 1 || !valid_date($date) || !valid_time($time) || !in_array($status, ['pending', 'confirmed', 'completed', 'no_show', 'cancelled'], true) || $appointmentId === 0 && !in_array($status, ['pending', 'confirmed'], true)) {
            flash('error', 'Complete the appointment details with valid values.');
        } elseif ($customerId > 0) {
            $customerLookup = $pdo->prepare("SELECT id, name, email FROM users WHERE id = ? AND role = 'user' AND is_active = 1");
            $customerLookup->execute([$customerId]);
            $customer = $customerLookup->fetch();
            if (!$customer) {
                flash('error', 'Select a valid customer account or leave it as a walk-in.');
            } else {
                $email = $customer['email'];
                $name = trim((string) ($_POST['customer_name'] ?? '')) ?: $customer['name'];
                save_admin_appointment($pdo, $admin, $appointmentId, $customerId, $name, $email, $phone, $barberId, $serviceId, $date, $time, $status, $notes, (string) ($_POST['repeat_cadence'] ?? ''), (string) ($_POST['repeat_until'] ?? ''), (int) ($_POST['queue_id'] ?? 0));
            }
        } else {
            save_admin_appointment($pdo, $admin, $appointmentId, null, $name, $email, $phone, $barberId, $serviceId, $date, $time, $status, $notes, (string) ($_POST['repeat_cadence'] ?? ''), (string) ($_POST['repeat_until'] ?? ''), (int) ($_POST['queue_id'] ?? 0));
        }
    } elseif ($action === 'cancel_series') {
        $seriesId = filter_var($_POST['series_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $cancelSeries = $pdo->prepare("UPDATE appointments SET status = 'cancelled' WHERE recurrence_series_id = ? AND status IN ('pending', 'confirmed') AND starts_at >= NOW()");
        $cancelSeries->execute([$seriesId]);
        if ($cancelSeries->rowCount() > 0) {
            $refundSeries = $pdo->prepare("UPDATE appointment_deposits d JOIN appointments a ON a.id = d.appointment_id SET d.status = 'refunded', d.refunded_at = CURRENT_TIMESTAMP WHERE a.recurrence_series_id = ? AND a.status = 'cancelled' AND d.status = 'paid'");
            $refundSeries->execute([$seriesId]);
            $refundLedgerSeries = $pdo->prepare("UPDATE appointment_payments p JOIN appointments a ON a.id = p.appointment_id SET p.status = 'refunded', p.refunded_at = CURRENT_TIMESTAMP WHERE a.recurrence_series_id = ? AND a.status = 'cancelled' AND p.status = 'paid'");
            $refundLedgerSeries->execute([$seriesId]);
            record_admin_activity($pdo, $admin, 'cancelled', 'recurring series', $seriesId, $cancelSeries->rowCount() . ' future visits cancelled');
        }
        flash($cancelSeries->rowCount() > 0 ? 'success' : 'error', $cancelSeries->rowCount() > 0 ? 'Future appointments in the series were cancelled.' : 'No upcoming pending or confirmed appointments were found for that series.');
    } elseif ($action === 'quick_update_status') {
        $id = filter_var($_POST['appointment_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $status = (string) ($_POST['status'] ?? '');
        $validStatuses = ['pending', 'confirmed', 'completed', 'no_show', 'cancelled'];
        if ($id < 1 || !in_array($status, $validStatuses, true)) {
            flash('error', 'Choose a valid appointment status.');
        } else {
            $existing = $pdo->prepare('SELECT status, ends_at FROM appointments WHERE id = ?');
            $existing->execute([$id]);
            $existingAppointment = $existing->fetch(PDO::FETCH_ASSOC);
            if (!$existingAppointment) {
                flash('error', 'Appointment not found.');
            } elseif ($existingAppointment['status'] === 'completed') {
                flash('error', 'This appointment is completed and locked.');
            } elseif (new DateTimeImmutable($existingAppointment['ends_at']) <= new DateTimeImmutable()) {
                flash('error', 'The scheduled service end has passed. This appointment status is locked.');
            } elseif ($status === 'completed') {
                if (complete_appointment_with_demo_payment($pdo, $id, (int) $admin['id'])) {
                    flash('success', 'Guest marked served. The remaining demo payment was recorded and linked walk-ins were updated.');
                } else {
                    flash('error', 'Could not complete this appointment or record its demo payment.');
                }
            } elseif ($status === $existingAppointment['status']) {
                flash('success', 'Appointment status is already ' . str_replace('_', ' ', $status) . '.');
            } else {
                $oldStatus = (string) $existingAppointment['status'];
                $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
                $update = $pdo->prepare("UPDATE appointments SET status = ? WHERE id = ? AND status = ? AND status <> 'completed' AND ends_at > ?");
                $update->execute([$status, $id, $oldStatus, $now]);
                if ($update->rowCount() !== 1) {
                    flash('error', 'This appointment changed while you were editing it. Reload the Calendar and try again.');
                } else {
                    if ($status === 'cancelled') {
                        $queueUpdate = $pdo->prepare("UPDATE walk_in_queue SET status = 'cancelled' WHERE appointment_id = ? AND status = 'scheduled'");
                        $queueUpdate->execute([$id]);
                        refund_demo_deposit($pdo, $id);
                    } elseif ($status === 'no_show') {
                        $queueUpdate = $pdo->prepare("UPDATE walk_in_queue SET status = 'cancelled' WHERE appointment_id = ? AND status = 'scheduled'");
                        $queueUpdate->execute([$id]);
                    }
                    record_admin_activity($pdo, $admin, 'status changed', 'appointment', $id, $oldStatus . ' to ' . $status);
                    flash('success', $status === 'no_show' ? 'No-show recorded. No automatic payment was taken.' : 'Appointment status updated.');
                }
            }
        }
        $returnStatus = in_array($_POST['return_status'] ?? 'all', ['all', 'pending', 'confirmed', 'completed', 'no_show', 'cancelled'], true) ? (string) $_POST['return_status'] : 'all';
        if ($returnStatus !== 'all' && $returnStatus !== $status) {
            $returnStatus = 'all';
        }
        $returnFilters = [
            'view' => in_array($_POST['return_view'] ?? 'list', ['day', 'week', 'list'], true) ? $_POST['return_view'] : 'list',
            'date' => valid_date((string) ($_POST['return_date'] ?? '')) ? $_POST['return_date'] : date('Y-m-d'),
            'barber_id' => filter_var($_POST['return_barber'] ?? 0, FILTER_VALIDATE_INT) ?: 0,
            'status' => $returnStatus,
            'q' => mb_substr(trim((string) ($_POST['return_q'] ?? '')), 0, 120),
        ];
        $returnFilters['section'] = 'calendar';
        redirect('admin_dashboard.php?' . http_build_query($returnFilters));
    } elseif ($action === 'cancel_appointment') {
        $id = filter_var($_POST['appointment_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        $cancel = $pdo->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = ? AND status IN ('pending', 'confirmed', 'no_show') AND ends_at > ?");
        $cancel->execute([$id, $now]);
        if ($cancel->rowCount() === 1) {
            record_admin_activity($pdo, $admin, 'cancelled', 'appointment', $id, 'Cancelled from master calendar');
            refund_demo_deposit($pdo, $id);
            $queueCancel = $pdo->prepare("UPDATE walk_in_queue SET status = 'cancelled' WHERE appointment_id = ? AND status = 'scheduled'");
            $queueCancel->execute([$id]);
        }
        flash($cancel->rowCount() === 1 ? 'success' : 'error', $cancel->rowCount() === 1 ? 'Appointment cancelled.' : 'Appointment not found.');
    }

    redirect('admin_dashboard.php?section=' . rawurlencode($returnSection));
}

// Reconcile due bookings on dashboard loads as a fallback if polling was paused.
$autoCompletedOnLoad = auto_complete_due_appointments($pdo, (int) $admin['id']);
if ($autoCompletedOnLoad > 0) {
    flash('success', $autoCompletedOnLoad . ' appointment(s) reached their scheduled end. Demo payment was recorded and linked walk-ins were marked served.');
}

// Validate and save admin-created or edited bookings with the same overlap rules as customer bookings.
function save_admin_appointment(PDO $pdo, array $admin, int $appointmentId, ?int $customerId, string $name, string $email, string $phone, int $barberId, int $serviceId, string $date, string $time, string $status, string $notes, string $cadence = '', string $repeatUntil = '', int $queueId = 0): void
{
    $pdo->beginTransaction();
    try {
        if ($queueId > 0 && $appointmentId === 0) {
            $queueLock = $pdo->prepare("SELECT id FROM walk_in_queue WHERE id = ? AND status = 'waiting' FOR UPDATE");
            $queueLock->execute([$queueId]);
            if (!$queueLock->fetchColumn()) {
                $pdo->rollBack();
                flash('error', 'That walk-in is no longer waiting in the queue.');
                return;
            }
        }
        $occurrenceDates = [$date];
        if ($appointmentId === 0 && $cadence !== '') {
            if (!in_array($cadence, ['weekly', 'biweekly'], true) || !valid_date($repeatUntil) || $repeatUntil <= $date || $repeatUntil > date('Y-m-d', strtotime($date . ' +1 year')) || $status !== 'pending') {
                $pdo->rollBack();
                flash('error', 'Choose a weekly or bi-weekly series that ends within one year. Recurring bookings must be pending.');
                return;
            }
            $step = $cadence === 'weekly' ? '+1 week' : '+2 weeks';
            for ($nextDate = (new DateTimeImmutable($date))->modify($step); $nextDate->format('Y-m-d') <= $repeatUntil; $nextDate = $nextDate->modify($step)) {
                $occurrenceDates[] = $nextDate->format('Y-m-d');
                if (count($occurrenceDates) > 53) {
                    $pdo->rollBack();
                    flash('error', 'A recurring series can contain at most 53 appointments.');
                    return;
                }
            }
            if (count($occurrenceDates) < 2) {
                $pdo->rollBack();
                flash('error', 'Choose an end date that includes at least one repeat appointment.');
                return;
            }
        }

        if ($status !== 'cancelled') {
            foreach ($occurrenceDates as $occurrenceDate) {
                if (!appointment_slot_is_available($pdo, $barberId, $serviceId, $occurrenceDate, $time, $appointmentId ?: null, $appointmentId > 0)) {
                    $pdo->rollBack();
                    $guidance = appointment_slot_guidance($pdo, $barberId, $serviceId, $occurrenceDate, $time, $appointmentId ?: null, $cadence !== '');
                    $_SESSION['frontdesk_draft'] = ['appointment_id' => $appointmentId, 'customer_id' => $customerId ?? 0, 'customer_name' => $name, 'customer_email' => $email, 'customer_phone' => $phone, 'barber_id' => $barberId, 'service_id' => $serviceId, 'date' => $date, 'time' => $time, 'status' => $status, 'notes' => $notes, 'repeat_cadence' => $cadence, 'repeat_until' => $repeatUntil, 'queue_id' => $queueId];
                    flash('availability', $guidance);
                    return;
                }
            }
        }

        $durationQuery = $pdo->prepare('SELECT duration_minutes FROM services WHERE id = ?');
        $durationQuery->execute([$serviceId]);
        $duration = (int) $durationQuery->fetchColumn();
        if ($duration < 1 || !valid_time($time)) {
            $pdo->rollBack();
            flash('error', 'Choose a valid active service and start time.');
            return;
        }
        $start = new DateTimeImmutable($date . ' ' . $time);
        $end = $start->modify('+' . $duration . ' minutes');

        if ($appointmentId > 0) {
            $oldQuery = $pdo->prepare('SELECT status, ends_at FROM appointments WHERE id = ? FOR UPDATE');
            $oldQuery->execute([$appointmentId]);
            $oldAppointment = $oldQuery->fetch(PDO::FETCH_ASSOC);
            if (!$oldAppointment) {
                $pdo->rollBack();
                flash('error', 'Appointment not found.');
                return;
            }
            $oldStatus = (string) $oldAppointment['status'];
            if ($oldStatus === 'completed' || new DateTimeImmutable($oldAppointment['ends_at']) <= new DateTimeImmutable()) {
                $pdo->rollBack();
                flash('error', 'The scheduled service end has passed or the appointment is completed. Its status and booking details are locked.');
                return;
            }
            $savedStatus = $status === 'completed' ? $oldStatus : $status;
            $save = $pdo->prepare('UPDATE appointments SET customer_id = ?, customer_name = ?, customer_email = ?, customer_phone = ?, barber_id = ?, service_id = ?, starts_at = ?, ends_at = ?, status = ?, notes = ? WHERE id = ?');
            $save->execute([$customerId, $name, $email, $phone, $barberId, $serviceId, $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'), $savedStatus, $notes, $appointmentId]);
            if ($status === 'completed' && $oldStatus !== 'completed') {
                if (!complete_appointment_with_demo_payment($pdo, $appointmentId, (int) $admin['id'])) {
                    $pdo->rollBack();
                    flash('error', 'Could not complete this appointment or record its demo payment.');
                    return;
                }
            } elseif (in_array($status, ['cancelled', 'no_show'], true)) {
                $queueUpdate = $pdo->prepare("UPDATE walk_in_queue SET status = 'cancelled' WHERE appointment_id = ? AND status = 'scheduled'");
                $queueUpdate->execute([$appointmentId]);
                if ($status === 'cancelled') {
                    refund_demo_deposit($pdo, $appointmentId);
                }
            }
        } else {
            if ($status === 'completed') {
                $pdo->rollBack();
                flash('error', 'Create the appointment first. It will be completed automatically at its scheduled end.');
                return;
            }
            $seriesId = null;
            if (count($occurrenceDates) > 1) {
                $series = $pdo->prepare('INSERT INTO recurring_series (cadence, ends_on, created_by) VALUES (?, ?, ?)');
                $series->execute([$cadence, $repeatUntil, $admin['id']]);
                $seriesId = (int) $pdo->lastInsertId();
            }
            $save = $pdo->prepare('INSERT INTO appointments (customer_id, customer_name, customer_email, customer_phone, barber_id, service_id, starts_at, ends_at, status, notes, created_by, recurrence_series_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($occurrenceDates as $index => $occurrenceDate) {
                $occurrenceStart = new DateTimeImmutable($occurrenceDate . ' ' . $time);
                $occurrenceEnd = $occurrenceStart->modify('+' . $duration . ' minutes');
                $save->execute([$customerId, $name, $email, $phone, $barberId, $serviceId, $occurrenceStart->format('Y-m-d H:i:s'), $occurrenceEnd->format('Y-m-d H:i:s'), $status, $notes, $admin['id'], $seriesId]);
                if ($index === 0) {
                    $firstAppointmentId = (int) $pdo->lastInsertId();
                }
            }
            if ($queueId > 0) {
                $queueUpdate = $pdo->prepare("UPDATE walk_in_queue SET status = 'scheduled', appointment_id = ? WHERE id = ? AND status = 'waiting'");
                $queueUpdate->execute([$firstAppointmentId, $queueId]);
            }
        }
        record_admin_activity($pdo, $admin, $appointmentId > 0 ? 'updated' : 'created', 'appointment', $appointmentId > 0 ? $appointmentId : ($firstAppointmentId ?? null), count($occurrenceDates) > 1 ? count($occurrenceDates) . ' visit recurring series' : $name . ' | ' . $date . ' ' . $time);
        $pdo->commit();
        flash('success', $appointmentId > 0 ? 'Appointment updated.' : (count($occurrenceDates) > 1 ? count($occurrenceDates) . ' recurring appointments created.' : 'Appointment created.'));
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

$services = in_array($section, ['services', 'frontdesk'], true)
    ? $pdo->query('SELECT * FROM services ORDER BY is_active DESC, name')->fetchAll()
    : [];
$serviceEditId = filter_var($_GET['edit_service'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$serviceEditing = null;
foreach ($services as $service) {
    if ((int) $service['id'] === $serviceEditId) {
        $serviceEditing = $service;
        break;
    }
}
$staff = in_array($section, ['services', 'schedules', 'frontdesk', 'calendar'], true)
    ? $pdo->query('SELECT id, name, specialties, is_active FROM barbers ORDER BY is_active DESC, name')->fetchAll()
    : [];

$customers = $section === 'frontdesk'
    ? $pdo->query("SELECT id, name, email FROM users WHERE role = 'user' AND is_active = 1 ORDER BY name")->fetchAll()
    : [];
$schedules = $section === 'schedules'
    ? $pdo->query('SELECT barber_id, day_of_week, start_time, end_time FROM barber_schedules')->fetchAll()
    : [];
$scheduleMap = [];
foreach ($schedules as $schedule) {
    $scheduleMap[(int) $schedule['barber_id']][(int) $schedule['day_of_week']] = $schedule;
}
$todayStart = date('Y-m-d 00:00:00');
$tomorrowStart = date('Y-m-d 00:00:00', strtotime('+1 day'));
$dailySummary = ['total_appointments' => 0, 'pending_requests' => 0, 'completed_cuts' => 0, 'estimated_revenue' => 0];
if ($section === 'overview') {
    $dailySummaryQuery = $pdo->prepare("SELECT COUNT(*) AS total_appointments,
    COALESCE(SUM(a.status = 'pending'), 0) AS pending_requests,
    COALESCE(SUM(a.status = 'completed'), 0) AS completed_cuts,
    COALESCE(SUM(CASE WHEN a.status = 'completed' THEN COALESCE(p.paid_total, 0) ELSE 0 END), 0) AS estimated_revenue
    FROM appointments a JOIN services s ON s.id = a.service_id
    LEFT JOIN (SELECT appointment_id, SUM(amount) AS paid_total FROM appointment_payments WHERE status = 'paid' GROUP BY appointment_id) p ON p.appointment_id = a.id
    WHERE a.starts_at >= ? AND a.starts_at < ? AND a.status <> 'cancelled'");
$dailySummaryQuery->execute([$todayStart, $tomorrowStart]);
$dailySummary = $dailySummaryQuery->fetch();
}

$calendarView = in_array($_GET['view'] ?? 'list', ['day', 'week', 'list'], true) ? (string) ($_GET['view'] ?? 'list') : 'list';
$calendarDate = valid_date((string) ($_GET['date'] ?? '')) ? (string) $_GET['date'] : date('Y-m-d');
$calendarBarber = filter_var($_GET['barber_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$calendarStatus = in_array($_GET['status'] ?? 'all', ['all', 'pending', 'confirmed', 'completed', 'no_show', 'cancelled'], true) ? (string) ($_GET['status'] ?? 'all') : 'all';
$calendarSearch = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 120);
$rangeStart = new DateTimeImmutable($calendarDate . ' 00:00:00');
if ($calendarView === 'week') {
    $rangeStart = $rangeStart->modify('monday this week');
}
$rangeEnd = $calendarView === 'day' ? $rangeStart->modify('+1 day') : ($calendarView === 'week' ? $rangeStart->modify('+7 days') : null);
$records = [];
if ($section === 'calendar') {
$recordSql = 'SELECT a.*, s.name AS service_name, s.price AS service_price, b.name AS barber_name, d.amount AS deposit_amount, d.service_total AS deposit_service_total, d.payment_method, d.reference_code, d.status AS deposit_status, q.status AS queue_status, COALESCE(p.paid_total, 0) AS paid_total FROM appointments a JOIN services s ON s.id = a.service_id JOIN barbers b ON b.id = a.barber_id LEFT JOIN appointment_deposits d ON d.appointment_id = a.id LEFT JOIN walk_in_queue q ON q.appointment_id = a.id LEFT JOIN (SELECT appointment_id, SUM(amount) AS paid_total FROM appointment_payments WHERE status = \'paid\' GROUP BY appointment_id) p ON p.appointment_id = a.id';
$recordConditions = [];
$recordParams = [];
if ($rangeEnd !== null) {
    $recordConditions[] = 'a.starts_at >= ? AND a.starts_at < ?';
    $recordParams[] = $rangeStart->format('Y-m-d H:i:s');
    $recordParams[] = $rangeEnd->format('Y-m-d H:i:s');
}
if ($calendarBarber > 0) {
    $recordConditions[] = 'a.barber_id = ?';
    $recordParams[] = $calendarBarber;
}
if ($calendarStatus !== 'all') {
    $recordConditions[] = 'a.status = ?';
    $recordParams[] = $calendarStatus;
}
if ($calendarSearch !== '') {
    $recordConditions[] = '(a.customer_name LIKE ? OR a.customer_email LIKE ? OR a.customer_phone LIKE ? OR s.name LIKE ? OR b.name LIKE ?)';
    $searchTerm = '%' . $calendarSearch . '%';
    array_push($recordParams, $searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm);
}
if ($recordConditions !== []) {
    $recordSql .= ' WHERE ' . implode(' AND ', $recordConditions);
}
$recordSql .= ' ORDER BY a.starts_at ' . ($calendarView === 'list' ? 'DESC' : 'ASC');
$recordQuery = $pdo->prepare($recordSql);
$recordQuery->execute($recordParams);
$records = $recordQuery->fetchAll();
}
if ($section === 'calendar' && ($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="appointments-' . date('Y-m-d') . '.csv"');
    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Date', 'Start', 'End', 'Customer', 'Email', 'Phone', 'Service', 'Barber', 'Status', 'Notes']);
    foreach ($records as $record) {
        $row = [date('Y-m-d', strtotime($record['starts_at'])), date('H:i', strtotime($record['starts_at'])), date('H:i', strtotime($record['ends_at'])), $record['customer_name'], $record['customer_email'], $record['customer_phone'], $record['service_name'], $record['barber_name'], $record['status'], $record['notes']];
        foreach ($row as &$cell) {
            $cell = (string) $cell;
            if (preg_match('/^[=+@\\-\\t\\r]/', $cell)) {
                $cell = "'" . $cell;
            }
        }
        unset($cell);
        fputcsv($output, $row);
    }
    fclose($output);
    exit;
}
$barberReport = [];
$activity = [];
$clientActivity = [];
if ($section === 'overview') {
    $clientActivity = $pdo->query("SELECT l.*, u.name AS actor_name FROM admin_activity l LEFT JOIN users u ON u.id = l.actor_id WHERE l.action LIKE 'client %' ORDER BY l.created_at DESC LIMIT 8")->fetchAll();
}
if ($section === 'reports') {
$reportStart = (new DateTimeImmutable('today'))->modify('-14 days');
$reportEnd = (new DateTimeImmutable('tomorrow'))->setTime(0, 0);
$reportStartSql = $reportStart->format('Y-m-d 00:00:00');
$reportEndSql = $reportEnd->format('Y-m-d 00:00:00');
$closeDate = valid_date((string) ($_GET['close_date'] ?? '')) ? (string) $_GET['close_date'] : date('Y-m-d');
$closeStart = $closeDate . ' 00:00:00';
$closeEnd = (new DateTimeImmutable($closeDate))->modify('+1 day')->format('Y-m-d 00:00:00');
$dailyCloseQuery = $pdo->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(status='completed'),0) AS completed, COALESCE(SUM(status='pending'),0) AS pending, COALESCE(SUM(status='confirmed'),0) AS confirmed, COALESCE(SUM(status='cancelled'),0) AS cancelled, COALESCE(SUM(status='no_show'),0) AS no_show FROM appointments WHERE starts_at >= ? AND starts_at < ?");
$dailyCloseQuery->execute([$closeStart, $closeEnd]);
$dailyClose = $dailyCloseQuery->fetch();
$dailyQueueQuery = $pdo->prepare("SELECT COALESCE(SUM(status='served'),0) AS served, COALESCE(SUM(status='waiting'),0) AS waiting, COALESCE(SUM(status='scheduled'),0) AS scheduled, COALESCE(SUM(status='cancelled'),0) AS removed FROM walk_in_queue WHERE created_at >= ? AND created_at < ?");
$dailyQueueQuery->execute([$closeStart, $closeEnd]);
$dailyQueue = $dailyQueueQuery->fetch();
$dailyPaymentQuery = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN payment_type='deposit' AND created_at>=? AND created_at<? THEN amount ELSE 0 END),0) AS deposits, COALESCE(SUM(CASE WHEN payment_type IN ('balance','full') AND created_at>=? AND created_at<? THEN amount ELSE 0 END),0) AS settlements, COALESCE(SUM(CASE WHEN status='refunded' AND refunded_at>=? AND refunded_at<? THEN amount ELSE 0 END),0) AS refunds, COALESCE(SUM(CASE WHEN created_at>=? AND created_at<? THEN amount ELSE 0 END),0) AS paid_total FROM appointment_payments");
$dailyPaymentQuery->execute([$closeStart, $closeEnd, $closeStart, $closeEnd, $closeStart, $closeEnd, $closeStart, $closeEnd]);
$dailyPayments = $dailyPaymentQuery->fetch();
$barberReportQuery = $pdo->prepare("SELECT b.id, b.name, b.is_active,
    COUNT(CASE WHEN a.status <> 'cancelled' THEN a.id END) AS total_bookings,
    COALESCE(SUM(a.status = 'pending'), 0) AS pending_count,
    COALESCE(SUM(a.status = 'confirmed'), 0) AS confirmed_count,
    COALESCE(SUM(a.status = 'completed'), 0) AS completed_count,
    COALESCE(SUM(CASE WHEN a.status IN ('pending','confirmed','completed') THEN TIMESTAMPDIFF(MINUTE, a.starts_at, a.ends_at) ELSE 0 END), 0) AS booked_minutes
    FROM barbers b
    LEFT JOIN appointments a ON a.barber_id = b.id AND a.starts_at >= ? AND a.starts_at < ?
    GROUP BY b.id ORDER BY b.is_active DESC, b.name");
$barberReportQuery->execute([$reportStartSql, $reportEndSql]);
$barberReport = $barberReportQuery->fetchAll();
$scheduleRows = $pdo->query('SELECT barber_id, day_of_week, start_time, end_time FROM barber_schedules')->fetchAll();
$scheduledMinutes = [];
foreach ($scheduleRows as $scheduleRow) {
    $scheduledMinutes[(int) $scheduleRow['barber_id']][(int) $scheduleRow['day_of_week']] = max(0, (int) ((strtotime($scheduleRow['end_time']) - strtotime($scheduleRow['start_time'])) / 60));
}
foreach ($barberReport as &$barberStats) {
    $minutes = 0;
    for ($day = $reportStart; $day < $reportEnd; $day = $day->modify('+1 day')) {
        $minutes += $scheduledMinutes[(int) $barberStats['id']][(int) $day->format('N')] ?? 0;
    }
    $barberStats['scheduled_minutes'] = $minutes;
    $barberStats['utilization'] = $minutes > 0 ? min(100, (int) round((int) $barberStats['booked_minutes'] / $minutes * 100)) : 0;
}
unset($barberStats);
$serviceDemandQuery = $pdo->prepare("SELECT s.id, s.name, COUNT(a.id) AS bookings, COALESCE(SUM(a.status='completed'),0) AS completed FROM services s LEFT JOIN appointments a ON a.service_id=s.id AND a.starts_at>=? AND a.starts_at<? AND a.status<>'cancelled' WHERE s.is_active=1 GROUP BY s.id ORDER BY bookings DESC,s.name LIMIT 8");
$serviceDemandQuery->execute([$reportStartSql, $reportEndSql]);
$serviceDemand = $serviceDemandQuery->fetchAll();
$busyHoursQuery = $pdo->prepare("SELECT HOUR(starts_at) AS service_hour, COUNT(*) AS bookings FROM appointments WHERE starts_at>=? AND starts_at<? AND status IN ('pending','confirmed','completed') GROUP BY HOUR(starts_at) ORDER BY bookings DESC,service_hour LIMIT 5");
$busyHoursQuery->execute([$reportStartSql, $reportEndSql]);
$busyHours = $busyHoursQuery->fetchAll();
$activity = $pdo->query('SELECT l.*, u.name AS actor_name FROM admin_activity l LEFT JOIN users u ON u.id = l.actor_id ORDER BY l.created_at DESC LIMIT 20')->fetchAll();
}
$walkIns = $section === 'frontdesk'
    ? $pdo->query('SELECT q.*, s.name AS service_name, b.name AS barber_name FROM walk_in_queue q JOIN services s ON s.id = q.service_id LEFT JOIN barbers b ON b.id = q.preferred_barber_id ORDER BY FIELD(q.status, \'waiting\', \'scheduled\', \'served\', \'cancelled\'), q.created_at')->fetchAll()
    : [];
$frontDeskDraft = is_array($_SESSION['frontdesk_draft'] ?? null) ? $_SESSION['frontdesk_draft'] : [];
unset($_SESSION['frontdesk_draft']);
$queuePrefillId = filter_var($_GET['queue_id'] ?? ($frontDeskDraft['queue_id'] ?? null), FILTER_VALIDATE_INT) ?: 0;
$queuePrefill = null;
if ($section === 'frontdesk' && $queuePrefillId > 0) {
    $queueLookup = $pdo->prepare("SELECT * FROM walk_in_queue WHERE id = ? AND status = 'waiting'");
    $queueLookup->execute([$queuePrefillId]);
    $queuePrefill = $queueLookup->fetch() ?: null;
}
$editId = filter_var($_GET['edit'] ?? ($frontDeskDraft['appointment_id'] ?? null), FILTER_VALIDATE_INT) ?: 0;
$editing = null;
$editingLocked = false;
if ($section === 'frontdesk' && $editId > 0) {
    $find = $pdo->prepare('SELECT * FROM appointments WHERE id = ?');
    $find->execute([$editId]);
    $editing = $find->fetch() ?: null;
    if ($editing && ($editing['status'] === 'completed' || new DateTimeImmutable($editing['ends_at']) <= new DateTimeImmutable())) {
        $editingLocked = true;
        $editing = null;
    }
}
$bookingValues = [
    'appointment_id' => $editing['id'] ?? 0,
    'customer_id' => $editing['customer_id'] ?? 0,
    'customer_name' => $editing['customer_name'] ?? $queuePrefill['customer_name'] ?? '',
    'customer_email' => $editing['customer_email'] ?? '',
    'customer_phone' => $editing['customer_phone'] ?? $queuePrefill['customer_phone'] ?? '',
    'service_id' => $editing['service_id'] ?? $queuePrefill['service_id'] ?? 0,
    'barber_id' => $editing['barber_id'] ?? $queuePrefill['preferred_barber_id'] ?? 0,
    'date' => isset($editing['starts_at']) ? date('Y-m-d', strtotime($editing['starts_at'])) : ($queuePrefill ? $calendarDate : ''),
    'time' => isset($editing['starts_at']) ? date('H:i', strtotime($editing['starts_at'])) : '',
    'status' => $editing['status'] ?? 'pending',
    'notes' => $editing['notes'] ?? '',
    'repeat_cadence' => '',
    'repeat_until' => '',
    'queue_id' => $queuePrefill['id'] ?? 0,
];
$bookingValues = array_replace($bookingValues, $frontDeskDraft);

page_start('Admin management');
?>
<section class="dashboard-heading admin-hero"><div class="admin-hero-copy"><p class="eyebrow">ADMIN WORKSPACE</p><h1><?= h($adminSections[$section]) ?></h1><p class="muted">Choose a section to manage the shop. Your changes stay organized by task.</p><a class="admin-home-link" href="admin_dashboard.php?section=overview">← Back to overview</a></div>
    <div class="admin-carousel" data-admin-carousel aria-label="Admin quick guide">
        <div class="admin-carousel-track">
            <article class="admin-slide is-active" data-slide="0"><span>01 / SET UP</span><h2>Start with your team</h2><p>Add services and barbers, then set each barber’s weekly hours.</p></article>
            <article class="admin-slide" data-slide="1" hidden><span>02 / BOOK</span><h2>Schedule every guest</h2><p>Create an appointment or add a walk-in, then choose a service, barber, date, and time.</p></article>
            <article class="admin-slide" data-slide="2" hidden><span>03 / STAY ON TRACK</span><h2>Review the calendar</h2><p>Confirm requests, reschedule visits, update their status, and check reports.</p></article>
        </div>
        <div class="admin-carousel-controls"><button type="button" data-carousel-prev aria-label="Previous guide tip">←</button><div class="admin-carousel-dots" aria-label="Choose guide tip"><button type="button" data-carousel-dot="0" aria-label="Guide tip 1" aria-current="true"></button><button type="button" data-carousel-dot="1" aria-label="Guide tip 2"></button><button type="button" data-carousel-dot="2" aria-label="Guide tip 3"></button></div><button type="button" data-carousel-next aria-label="Next guide tip">→</button></div>
    </div>
</section>

<div class="admin-menu" role="navigation" aria-label="Admin dashboard sections">
    <span class="admin-menu-label">JUMP TO</span>
    <?php foreach ($adminSections as $sectionKey => $sectionName): ?><a href="admin_dashboard.php?section=<?= h($sectionKey) ?>" <?= $section === $sectionKey ? 'aria-current="page"' : '' ?>><?= h($sectionName) ?></a><?php endforeach; ?>
</div>

<div class="section-intro"><div><p class="eyebrow">YOU ARE IN</p><h2><?= h($adminSections[$section]) ?></h2></div><p><?= match ($section) { 'overview' => 'A quick look at today and a guide to the main admin tasks.', 'services' => 'Set up what the shop offers and who is available to serve guests.', 'schedules' => 'Set each barber\'s regular working hours and off days.', 'frontdesk' => 'Add a walk-in or book a guest, then manage the waiting queue in one place.', 'calendar' => 'Find bookings, update statuses, reschedule, or export your list.', 'reports' => 'Close out a day, review team capacity, and see which services and times are busiest.' } ?></p></div>
<p class="notice notice-info">Automatic service-end updates run while an admin tab is open. The page checks every 30 seconds. Payments are simulated locally; no real money is charged.</p>

<?php if ($section === 'overview'): ?>
<section class="admin-grid daily-summary">
    <article class="panel"><p class="eyebrow">TODAY'S BOOKINGS</p><h2><?= (int) $dailySummary['total_appointments'] ?></h2><p class="muted">Excludes cancelled appointments</p></article>
    <article class="panel"><p class="eyebrow">PENDING REQUESTS</p><h2><?= (int) $dailySummary['pending_requests'] ?></h2><p class="muted">Awaiting confirmation</p></article>
    <article class="panel"><p class="eyebrow">COMPLETED CUTS</p><h2><?= (int) $dailySummary['completed_cuts'] ?></h2><p class="muted">Completed today</p></article>
    <article class="panel"><p class="eyebrow">RECORDED DEMO PAYMENTS</p><h2>$<?= h(number_format((float) $dailySummary['estimated_revenue'], 2)) ?></h2><p class="muted">Simulated payments for completed visits</p></article>
</section>
<?php endif; ?>

<?php if ($section === 'overview'): ?>
<section class="panel"><div class="panel-heading"><div><p class="eyebrow">CLIENT BOOKINGS</p><h2>Recent client activity</h2></div><a class="text-button" href="admin_dashboard.php?section=calendar">Open calendar</a></div>
    <?php if ($clientActivity === []): ?><p class="empty-state">Client bookings, demo deposits, reschedules, and cancellations will appear here.</p>
    <?php else: ?><div class="admin-list"><?php foreach ($clientActivity as $entry): ?><article class="admin-list-row"><div><strong><?= h($entry['actor_name'] ?? 'Former account') ?> <?= h($entry['action']) ?> appointment #<?= (int) $entry['entity_id'] ?></strong><small><?= h($entry['details']) ?></small></div><small><?= h(date('M j, g:i A', strtotime($entry['created_at']))) ?></small></article><?php endforeach; ?></div><?php endif; ?>
</section>
<?php endif; ?>

<?php if ($section === 'services'): ?>
<section class="admin-grid">
    <div class="panel" id="service-editor"><div class="panel-heading"><div><p class="eyebrow">MENU</p><h2>Services</h2></div></div>
        <form class="compact-form" method="post" action="admin_dashboard.php">
            <?= csrf_field() ?><input type="hidden" name="action" value="save_service"><input type="hidden" name="service_id" value="<?= (int) ($serviceEditing['id'] ?? 0) ?>">
            <label>Service name<input name="name" maxlength="120" required value="<?= h($serviceEditing['name'] ?? '') ?>"></label>
            <label>Price<input name="price" type="number" min="0" step="0.01" required value="<?= h($serviceEditing['price'] ?? '') ?>"></label>
            <label>Duration (minutes)<input name="duration_minutes" type="number" min="1" max="1440" required value="<?= h($serviceEditing['duration_minutes'] ?? '') ?>"></label>
            <label>Cleanup buffer (minutes)<input name="buffer_minutes" type="number" min="0" max="180" required value="<?= h($serviceEditing['buffer_minutes'] ?? 0) ?>"></label>
            <label>Description<input name="description" maxlength="500" value="<?= h($serviceEditing['description'] ?? '') ?>"></label>
            <button class="button button-orange" type="submit"><?= $serviceEditing ? 'Save service' : 'Add service' ?></button>
            <?php if ($serviceEditing): ?><a class="text-button" href="admin_dashboard.php?section=services#service-editor">Stop editing</a><?php endif; ?>
        </form>
        <div class="admin-list"><?php foreach ($services as $service): ?><article class="admin-list-row <?= $service['is_active'] ? '' : 'is-inactive' ?>">
            <div><strong><?= h($service['name']) ?></strong><small>$<?= h(number_format((float) $service['price'], 2)) ?> · <?= (int) $service['duration_minutes'] ?> min · <?= (int) $service['buffer_minutes'] ?> min cleanup<?= $service['is_active'] ? '' : ' · Hidden' ?></small></div>
            <div class="table-actions"><a class="text-button" href="admin_dashboard.php?section=services&amp;edit_service=<?= (int) $service['id'] ?>#service-editor">Edit</a><?php if ($service['is_active']): ?><form method="post" action="admin_dashboard.php"><?= csrf_field() ?><input type="hidden" name="action" value="delete_service"><input type="hidden" name="service_id" value="<?= (int) $service['id'] ?>"><button class="text-button danger-text" type="submit">Remove</button></form><?php endif; ?></div>
        </article><?php endforeach; ?></div>
    </div>

    <div class="panel"><div class="panel-heading"><div><p class="eyebrow">TEAM</p><h2>Barber staff</h2></div></div>
        <form class="compact-form" method="post" action="admin_dashboard.php">
            <?= csrf_field() ?><input type="hidden" name="action" value="save_staff">
            <label>Name<input name="name" maxlength="120" required></label>
            <label>Specialties<input name="specialties" maxlength="500" placeholder="Fades, beard trims"></label>
            <label>Status<select name="is_active"><option value="1">Active</option><option value="0">Inactive</option></select></label>
            <button class="button button-orange" type="submit">Add barber</button>
        </form>
        <div class="admin-list"><?php foreach ($staff as $barber): ?><article class="staff-card <?= $barber['is_active'] ? '' : 'is-inactive' ?>">
            <form class="compact-form" method="post" action="admin_dashboard.php">
                <?= csrf_field() ?><input type="hidden" name="action" value="save_staff"><input type="hidden" name="staff_id" value="<?= (int) $barber['id'] ?>">
                <label>Name<input name="name" maxlength="120" required value="<?= h($barber['name']) ?>"></label>
                <label>Specialties<input name="specialties" maxlength="500" value="<?= h($barber['specialties']) ?>" placeholder="Fades, beard trims"></label>
                <label>Status<select name="is_active"><option value="1" <?= (int) $barber['is_active'] === 1 ? 'selected' : '' ?>>Active</option><option value="0" <?= (int) $barber['is_active'] === 0 ? 'selected' : '' ?>>Inactive</option></select></label>
                <button class="text-button" type="submit">Save staff</button>
            </form>
            <?php if ($barber['is_active']): ?><form method="post" action="admin_dashboard.php"><?= csrf_field() ?><input type="hidden" name="action" value="delete_staff"><input type="hidden" name="staff_id" value="<?= (int) $barber['id'] ?>"><button class="text-button danger-text" type="submit">Remove staff</button></form><?php else: ?><span class="muted">Inactive</span><?php endif; ?>
        </article><?php endforeach; ?></div>
    </div>
</section>

<?php endif; ?>

<?php if ($section === 'schedules'): ?>
<section class="panel"><div class="panel-heading"><div><p class="eyebrow">WEEKLY HOURS</p><h2>Barber schedules</h2></div></div>
    <?php if ($staff === []): ?><p class="empty-state">Add barber staff before setting working hours.</p><?php endif; ?>
    <?php foreach ($staff as $barber): ?><details class="schedule-details"><summary><?= h($barber['name']) ?><?= $barber['is_active'] ? '' : ' · Inactive' ?></summary>
        <div class="schedule-grid"><?php for ($day = 1; $day <= 7; $day++): $hours = $scheduleMap[(int) $barber['id']][$day] ?? null; ?>
            <form class="schedule-day" method="post" action="admin_dashboard.php">
                <?= csrf_field() ?><input type="hidden" name="barber_id" value="<?= (int) $barber['id'] ?>"><input type="hidden" name="day_of_week" value="<?= $day ?>">
                <strong><?= h(['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'][$day]) ?></strong>
                <label>Opens<input type="time" step="900" name="start_time" value="<?= h($hours['start_time'] ?? '') ?>" <?= $barber['is_active'] ? '' : 'disabled' ?>></label>
                <label>Closes<input type="time" step="900" name="end_time" value="<?= h($hours['end_time'] ?? '') ?>" <?= $barber['is_active'] ? '' : 'disabled' ?>></label>
                <?php if ($barber['is_active']): ?><button class="text-button" type="submit" name="action" value="save_schedule">Save hours</button><button class="text-button danger-text" type="submit" name="action" value="delete_schedule">Off day</button><?php endif; ?>
                <?php if (!$hours): ?><small class="muted">Off day</small><?php endif; ?>
            </form>
        <?php endfor; ?></div>
    </details><?php endforeach; ?>
</section>

<?php endif; ?>

<?php if ($section === 'frontdesk'): ?>
<section class="admin-grid frontdesk-layout">
    <ol class="frontdesk-steps" aria-label="How to use the front desk"><li><b>1 · ADD</b>Add a walk-in, or skip to booking.</li><li><b>2 · BOOK</b>Choose a barber, date, and time.</li><li><b>3 · FINISH</b>It completes at the scheduled end. Mark No-show if they do not arrive.</li></ol>
    <div class="panel frontdesk-queue-panel"><div class="panel-heading"><div><p class="eyebrow">WALK-IN QUEUE</p><h2>Guests waiting</h2></div><span class="count-label"><?= count(array_filter($walkIns, static fn(array $walkIn): bool => $walkIn['status'] === 'waiting')) ?> waiting</span></div>
        <p class="muted">Add a walk-in, then choose Schedule. After the booked service ends, the admin page automatically marks the guest served and records a simulated payment. No real money is charged.</p>
        <form class="compact-form frontdesk-intake-form" method="post" action="admin_dashboard.php">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_walk_in">
            <label>Guest name<input name="customer_name" maxlength="120" required></label>
            <label>Phone<input name="customer_phone" maxlength="40"></label>
            <label>Service<select name="service_id" required><?php foreach ($services as $service): ?><?php if ($service['is_active']): ?><option value="<?= (int) $service['id'] ?>"><?= h($service['name']) ?> · <?= (int) $service['duration_minutes'] ?> min</option><?php endif; ?><?php endforeach; ?></select></label>
            <label>Preferred barber<select name="barber_id"><option value="0">Any available barber</option><?php foreach ($staff as $barber): ?><?php if ($barber['is_active']): ?><option value="<?= (int) $barber['id'] ?>"><?= h($barber['name']) ?></option><?php endif; ?><?php endforeach; ?></select></label>
            <button class="button button-orange" type="submit">Add to waiting queue</button>
        </form>
        <div class="admin-list frontdesk-queue-list">
            <?php if ($walkIns === []): ?><p class="empty-state">No walk-ins yet. Add a guest above, or book them directly.</p><?php endif; ?>
            <?php foreach ($walkIns as $walkIn): ?><article class="admin-list-row"><div><strong><?= h($walkIn['customer_name']) ?></strong><small><?= h($walkIn['service_name']) ?> · <?= h($walkIn['barber_name'] ?: 'Any barber') ?> · <?= h($walkIn['customer_phone'] ?: 'No phone') ?></small><small><span class="status status-<?= h($walkIn['status']) ?>"><?= h(ucwords($walkIn['status'])) ?></span></small></div>
                <?php if ($walkIn['status'] === 'waiting'): ?><div class="table-actions"><a class="text-button" href="admin_dashboard.php?section=frontdesk&amp;queue_id=<?= (int) $walkIn['id'] ?>#booking-form">Schedule</a><form method="post" action="admin_dashboard.php"><?= csrf_field() ?><input type="hidden" name="action" value="update_walk_in"><input type="hidden" name="queue_id" value="<?= (int) $walkIn['id'] ?>"><button class="text-button" type="submit" name="status" value="served" aria-label="Mark as served without booking">Mark served (no booking)</button><button class="text-button danger-text" type="submit" name="status" value="cancelled">Remove</button></form></div><?php elseif ($walkIn['appointment_id']): ?><small>Appointment #<?= (int) $walkIn['appointment_id'] ?></small><a class="text-button" href="admin_dashboard.php?section=calendar&amp;view=list&amp;q=<?= h(rawurlencode($walkIn['customer_name'])) ?>">View booking</a><?php endif; ?>
            </article><?php endforeach; ?>
        </div>
    </div>

    <div class="panel frontdesk-booking-panel" id="booking-form"><div class="panel-heading"><div><p class="eyebrow">APPOINTMENT BOOKING</p><h2><?= $editingLocked ? 'Appointment locked' : ($editing ? 'Edit appointment #' . (int) $editing['id'] : ($queuePrefill ? 'Schedule a waiting guest' : 'Book a guest')) ?></h2></div><?php if ($editing || $editingLocked): ?><a href="admin_dashboard.php?section=frontdesk#booking-form">New booking</a><?php endif; ?></div>
        <p class="muted">Book someone directly, or schedule a guest from the waiting list. The system checks the barber and time before saving.</p>
        <?php if ($editingLocked): ?><p class="notice notice-info">This appointment’s scheduled end has passed. Its status and booking details are locked.</p>
        <?php elseif ($staff === [] || $services === []): ?><p class="notice notice-error">Add at least one barber and service before creating appointments.</p><?php else: ?>
        <form class="appointment-editor" method="post" action="admin_dashboard.php">
            <?= csrf_field() ?><input type="hidden" name="action" value="save_appointment"><input type="hidden" name="appointment_id" value="<?= (int) $bookingValues['appointment_id'] ?>"><input type="hidden" name="queue_id" value="<?= (int) $bookingValues['queue_id'] ?>">
            <label>Customer account (optional)<select name="customer_id"><option value="0">Walk-in / enter contact details</option><?php foreach ($customers as $customer): ?><option value="<?= (int) $customer['id'] ?>" <?= (int) $bookingValues['customer_id'] === (int) $customer['id'] ? 'selected' : '' ?>><?= h($customer['name']) ?> · <?= h($customer['email']) ?></option><?php endforeach; ?></select></label>
            <label>Customer name<input name="customer_name" maxlength="120" required value="<?= h($bookingValues['customer_name']) ?>"></label>
            <label>Email<input name="customer_email" type="email" maxlength="190" value="<?= h($bookingValues['customer_email']) ?>"></label>
            <label>Phone<input name="customer_phone" maxlength="40" value="<?= h($bookingValues['customer_phone']) ?>"></label>
            <label>Service<select name="service_id" required><?php foreach ($services as $service): ?><option value="<?= (int) $service['id'] ?>" <?= (int) $bookingValues['service_id'] === (int) $service['id'] ? 'selected' : '' ?> <?= !$service['is_active'] && (int) $bookingValues['service_id'] !== (int) $service['id'] ? 'disabled' : '' ?>><?= h($service['name']) ?> · <?= (int) $service['duration_minutes'] ?> min<?= $service['is_active'] ? '' : ' · Inactive' ?></option><?php endforeach; ?></select></label>
            <label>Barber<select name="barber_id" required data-availability-focus><?php foreach ($staff as $barber): ?><option value="<?= (int) $barber['id'] ?>" <?= (int) $bookingValues['barber_id'] === (int) $barber['id'] ? 'selected' : '' ?> <?= !$barber['is_active'] && (int) $bookingValues['barber_id'] !== (int) $barber['id'] ? 'disabled' : '' ?>><?= h($barber['name']) ?><?= $barber['is_active'] ? '' : ' · Inactive' ?></option><?php endforeach; ?></select></label>
            <label>Date<input name="date" type="date" required value="<?= h($bookingValues['date']) ?>"></label>
            <label>Start time<input name="time" type="time" step="900" required value="<?= h($bookingValues['time']) ?>"></label>
            <label>Status<select name="status"><?php $bookingStatuses = $editing ? ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'completed' => 'Completed (served)', 'no_show' => 'No-show', 'cancelled' => 'Cancelled'] : ['pending' => 'Pending', 'confirmed' => 'Confirmed']; foreach ($bookingStatuses as $value => $label): ?><option value="<?= h($value) ?>" <?= $bookingValues['status'] === $value ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
            <?php if (!$editing): ?><label>Recurring<select name="repeat_cadence"><option value="" <?= $bookingValues['repeat_cadence'] === '' ? 'selected' : '' ?>>One-time appointment</option><option value="weekly" <?= $bookingValues['repeat_cadence'] === 'weekly' ? 'selected' : '' ?>>Weekly</option><option value="biweekly" <?= $bookingValues['repeat_cadence'] === 'biweekly' ? 'selected' : '' ?>>Every two weeks</option></select></label><label>Repeat through<input name="repeat_until" type="date" min="<?= h($bookingValues['date'] ?: date('Y-m-d')) ?>" max="<?= h(date('Y-m-d', strtotime('+1 year'))) ?>" value="<?= h($bookingValues['repeat_until']) ?>"></label><?php endif; ?>
            <label class="wide-field">Notes<textarea name="notes" maxlength="1000" rows="2"><?= h($bookingValues['notes']) ?></textarea></label>
            <button class="button button-orange" type="submit"><?= $editing ? 'Save appointment changes' : ($queuePrefill || (int) $bookingValues['queue_id'] > 0 ? 'Schedule this guest' : 'Create appointment') ?></button>
        </form><?php endif; ?>
        <p class="frontdesk-calendar-link"><a class="text-button" href="admin_dashboard.php?section=calendar">View or manage existing appointments in Calendar →</a></p>
    </div>
</section>

<?php endif; ?>
<?php if ($section === 'calendar'): ?>
<section class="panel calendar-panel">
    <div class="panel-heading"><div><p class="eyebrow">YOUR BOOKING LIST</p><h2>Appointments <span class="count-label"><?= count($records) ?> shown</span></h2></div></div>
    <p class="muted calendar-intro">Keep an admin tab open: at each scheduled end, appointments are marked served, simulated payment is recorded, and linked walk-ins are updated automatically. Mark No-show before the end if the guest does not arrive. Payments are local demo records, not real charges.</p>
    <div class="calendar-status-guide" aria-label="Appointment status meanings">
        <span><b class="status status-pending">Pending</b> Waiting to be confirmed</span>
        <span><b class="status status-confirmed">Confirmed</b> Booking is set</span>
        <span><b class="status status-completed">Completed</b> Customer was served</span>
        <span><b class="status status-no_show">No-show</b> Customer did not arrive</span>
        <span><b class="status status-cancelled">Cancelled</b> Booking was cancelled</span>
    </div>
    <details class="calendar-filter-details" open><summary>Find appointments</summary>
        <form class="calendar-filters" method="get" action="admin_dashboard.php">
            <input type="hidden" name="section" value="calendar">
            <label>Show<select name="view"><option value="day" <?= $calendarView === 'day' ? 'selected' : '' ?>>One day</option><option value="week" <?= $calendarView === 'week' ? 'selected' : '' ?>>One week</option><option value="list" <?= $calendarView === 'list' ? 'selected' : '' ?>>All dates</option></select></label>
            <?php if ($calendarView !== 'list'): ?><label>Date<input type="date" name="date" value="<?= h($calendarDate) ?>"></label><?php else: ?><span class="calendar-all-dates-hint">Showing bookings from all dates.</span><?php endif; ?>
            <label>Barber<select name="barber_id"><option value="0">All barbers</option><?php foreach ($staff as $barber): ?><option value="<?= (int) $barber['id'] ?>" <?= $calendarBarber === (int) $barber['id'] ? 'selected' : '' ?>><?= h($barber['name']) ?></option><?php endforeach; ?></select></label>
            <label>Status<select name="status"><?php foreach (['all' => 'All statuses', 'pending' => 'Pending', 'confirmed' => 'Confirmed', 'completed' => 'Completed (served)', 'no_show' => 'No-show', 'cancelled' => 'Cancelled'] as $statusValue => $statusLabel): ?><option value="<?= h($statusValue) ?>" <?= $calendarStatus === $statusValue ? 'selected' : '' ?>><?= h($statusLabel) ?></option><?php endforeach; ?></select></label>
            <label>Search<input type="search" name="q" value="<?= h($calendarSearch) ?>" placeholder="Guest, phone, service"></label>
            <button class="button button-dark" type="submit">Apply filters</button>
            <button class="button button-light" type="submit" name="export" value="csv">Download CSV</button>
        </form>
    </details>
    <?php if ($calendarView !== 'list'): ?><nav class="calendar-step-nav" aria-label="Change calendar dates"><a class="text-button" href="admin_dashboard.php?section=calendar&amp;view=<?= h($calendarView) ?>&amp;date=<?= h($rangeStart->modify($calendarView === 'week' ? '-7 days' : '-1 day')->format('Y-m-d')) ?>&amp;barber_id=<?= $calendarBarber ?>&amp;status=<?= h($calendarStatus) ?>&amp;q=<?= rawurlencode($calendarSearch) ?>">← Previous <?= $calendarView === 'week' ? 'week' : 'day' ?></a><strong><?= h($rangeStart->format($calendarView === 'week' ? 'M j' : 'D, M j, Y')) ?><?= $calendarView === 'week' ? ' – ' . h($rangeStart->modify('+6 days')->format('M j, Y')) : '' ?></strong><a class="text-button" href="admin_dashboard.php?section=calendar&amp;view=<?= h($calendarView) ?>&amp;date=<?= h($rangeStart->modify($calendarView === 'week' ? '+7 days' : '+1 day')->format('Y-m-d')) ?>&amp;barber_id=<?= $calendarBarber ?>&amp;status=<?= h($calendarStatus) ?>&amp;q=<?= rawurlencode($calendarSearch) ?>">Next <?= $calendarView === 'week' ? 'week' : 'day' ?> →</a></nav><?php endif; ?>
    <?php if ($records === []): ?><p class="empty-state">No appointments match these filters. Try another date, barber, or status.</p>
    <?php else: ?><div class="calendar-appointments">
        <?php foreach ($records as $record): $statusLocked = $record['status'] === 'completed' || (new DateTimeImmutable($record['ends_at'])) <= (new DateTimeImmutable()); ?><article class="calendar-appointment">
            <div class="calendar-appointment-heading"><div><p class="eyebrow"><?= h(date('D, M j, Y', strtotime($record['starts_at']))) ?> · <?= h(date('g:i A', strtotime($record['starts_at']))) ?>–<?= h(date('g:i A', strtotime($record['ends_at']))) ?></p><h3><?= h($record['customer_name']) ?></h3><p class="muted"><?= h($record['customer_email'] ?: ($record['customer_phone'] ?: 'No contact details')) ?></p></div><div class="calendar-appointment-badges"><span class="status status-<?= h($record['status']) ?>"><?= $record['status'] === 'completed' ? 'Completed · served' : h(ucwords(str_replace('_', '-', $record['status']))) ?></span><?php if ($record['queue_status'] !== null): ?><span class="queue-state">Walk-in · <?= h(ucfirst($record['queue_status'])) ?></span><?php endif; ?><?php if ($record['recurrence_series_id']): ?><span class="queue-state">Recurring</span><?php endif; ?></div></div>
            <div class="calendar-appointment-details"><span><small>Service</small><strong><?= h($record['service_name']) ?></strong></span><span><small>Barber</small><strong><?= h($record['barber_name']) ?></strong></span><span><small>Demo payment</small><strong>$<?= h(number_format((float) $record['paid_total'], 2)) ?> recorded</strong><small><?= $record['status'] === 'completed' ? 'Final total · simulated only' : 'Auto-settled at scheduled end' ?></small><small>Service total $<?= h(number_format((float) ($record['deposit_service_total'] ?? $record['service_price']), 2)) ?> · remaining $<?= h(number_format(max(0, (float) ($record['deposit_service_total'] ?? $record['service_price']) - (float) $record['paid_total']), 2)) ?></small></span></div>
            <div class="calendar-appointment-controls">
<?php if ($statusLocked): ?>
    <div class="calendar-status-locked"><span class="status status-<?= h($record['status']) ?>"><?= $record['status'] === 'completed' ? 'Completed · served' : h(ucwords(str_replace('_', ' ', $record['status']))) ?></span><small><?= $record['status'] === 'completed' ? 'Locked after service and payment.' : 'Locked because the scheduled service end has passed.' ?></small></div>
<?php else: ?><form class="calendar-status-form" method="post" action="admin_dashboard.php"><?= csrf_field() ?><input type="hidden" name="action" value="quick_update_status"><input type="hidden" name="appointment_id" value="<?= (int) $record['id'] ?>"><input type="hidden" name="return_view" value="<?= h($calendarView) ?>"><input type="hidden" name="return_date" value="<?= h($calendarDate) ?>"><input type="hidden" name="return_barber" value="<?= $calendarBarber ?>"><input type="hidden" name="return_status" value="<?= h($calendarStatus) ?>"><input type="hidden" name="return_q" value="<?= h($calendarSearch) ?>"><label>Status<select name="status" aria-label="Status for <?= h($record['customer_name']) ?>"><?php foreach (['pending' => 'Pending', 'confirmed' => 'Confirmed', 'completed' => 'Completed · served', 'no_show' => 'No-show', 'cancelled' => 'Cancelled'] as $statusValue => $statusLabel): ?><option value="<?= h($statusValue) ?>" <?= $record['status'] === $statusValue ? 'selected' : '' ?>><?= h($statusLabel) ?></option><?php endforeach; ?></select></label><button class="button button-dark" type="submit">Save status</button></form><?php endif; ?>
</div>
                <div class="calendar-record-actions"><?php if (!$statusLocked): ?><a class="text-button" href="admin_dashboard.php?section=frontdesk&amp;edit=<?= (int) $record['id'] ?>#booking-form">Edit booking</a><?php endif; ?><?php if (!$statusLocked && in_array($record['status'], ['pending', 'confirmed', 'no_show'], true)): ?><form method="post" action="admin_dashboard.php" data-confirm="This booking will be cancelled. Any demo payments will be marked refunded." data-confirm-title="Cancel this booking?" data-confirm-label="Cancel booking" data-confirm-tone="danger"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_appointment"><input type="hidden" name="appointment_id" value="<?= (int) $record['id'] ?>"><button class="text-button danger-text" type="submit">Cancel booking</button></form><?php endif; ?><?php if ($record['recurrence_series_id'] && $record['status'] !== 'cancelled'): ?><form method="post" action="admin_dashboard.php" data-confirm="All upcoming appointments in this recurring series will be cancelled." data-confirm-title="Cancel future visits?" data-confirm-label="Cancel series" data-confirm-tone="danger"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_series"><input type="hidden" name="series_id" value="<?= (int) $record['recurrence_series_id'] ?>"><button class="text-button danger-text" type="submit">Cancel series</button></form><?php endif; ?></div>
            </div>
        </article><?php endforeach; ?>
    </div><?php endif; ?>
</section>

<?php endif; ?>
<?php if ($section === 'reports'): ?>
<section class="panel report-close-panel">
    <div class="panel-heading"><div><p class="eyebrow">FRONT DESK CLOSE</p><h2>Daily operations report</h2><p class="muted">Review appointment outcomes, queue entries created that day, and payment entries for one date.</p></div></div>
    <form class="calendar-filters report-date-filter" method="get" action="admin_dashboard.php"><input type="hidden" name="section" value="reports"><label>Report date<input type="date" name="close_date" value="<?= h($closeDate) ?>" required></label><button class="button button-dark" type="submit">Show day</button></form>
    <div class="report-kpis">
        <article><span>APPOINTMENTS</span><strong><?= (int) $dailyClose['total'] ?></strong><small><?= (int) $dailyClose['completed'] ?> completed</small></article>
        <article><span>STILL TO SERVE</span><strong><?= (int) $dailyClose['pending'] + (int) $dailyClose['confirmed'] ?></strong><small><?= (int) $dailyClose['pending'] ?> pending · <?= (int) $dailyClose['confirmed'] ?> confirmed</small></article>
        <article><span>CANCELLED / NO-SHOW</span><strong><?= (int) $dailyClose['cancelled'] + (int) $dailyClose['no_show'] ?></strong><small><?= (int) $dailyClose['cancelled'] ?> cancelled · <?= (int) $dailyClose['no_show'] ?> no-show</small></article>
        <article><span>WALK-INS SERVED</span><strong><?= (int) $dailyQueue['served'] ?></strong><small><?= (int) $dailyQueue['waiting'] ?> waiting · <?= (int) $dailyQueue['scheduled'] ?> scheduled</small></article>
    </div>
    <div class="report-payment-strip"><div><span>Deposits</span><strong>$<?= h(number_format((float) $dailyPayments['deposits'], 2)) ?></strong></div><div><span>Balances / full payments</span><strong>$<?= h(number_format((float) $dailyPayments['settlements'], 2)) ?></strong></div><div><span>Refunds issued</span><strong>$<?= h(number_format((float) $dailyPayments['refunds'], 2)) ?></strong></div><div><span>Payments recorded</span><strong>$<?= h(number_format((float) $dailyPayments['paid_total'], 2)) ?></strong></div></div>
    <p class="form-note">Payment entries are local demo records, not real payments or profit. Appointments use their start date and current status; queue entries use their creation date and current status; payments use their recorded date, and refunds use the refund date.</p>
</section>
<section class="admin-grid report-detail-grid">
    <article class="panel"><div class="panel-heading"><div><p class="eyebrow">TEAM CAPACITY · LAST 15 DAYS</p><h2>Barber workload</h2></div><span class="count-label"><?= h($reportStart->format('M j')) ?> – <?= h($reportEnd->modify('-1 day')->format('M j')) ?></span></div>
        <?php if ($barberReport === []): ?><p class="empty-state">Add barber staff to see workload summaries.</p><?php else: ?><div class="table-scroll"><table><thead><tr><th>Barber</th><th>Bookings</th><th>Completed</th><th>Booked</th><th>Shift use</th></tr></thead><tbody>
            <?php foreach ($barberReport as $barberStats): ?><tr><td><?= h($barberStats['name']) ?><?= !$barberStats['is_active'] ? '<small>Inactive</small>' : '' ?></td><td><?= (int) $barberStats['total_bookings'] ?></td><td><?= (int) $barberStats['completed_count'] ?></td><td><?= (int) floor((int) $barberStats['booked_minutes'] / 60) ?>h <?= (int) $barberStats['booked_minutes'] % 60 ?>m</td><td><?= (int) $barberStats['utilization'] ?>%<small><?= (int) floor((int) $barberStats['scheduled_minutes'] / 60) ?>h scheduled</small></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
        <p class="form-note">Shift use compares pending, confirmed, and completed service minutes with scheduled barber hours. Cleanup buffers are not included.</p>
    </article>
    <article class="panel"><div class="panel-heading"><div><p class="eyebrow">CUSTOMER DEMAND · LAST 15 DAYS</p><h2>Popular services</h2></div></div>
        <?php if ($serviceDemand === []): ?><p class="empty-state">No active services to report.</p><?php else: ?><div class="table-scroll"><table><thead><tr><th>Service</th><th>Bookings</th><th>Completed</th></tr></thead><tbody><?php foreach ($serviceDemand as $serviceRow): ?><tr><td><?= h($serviceRow['name']) ?></td><td><?= (int) $serviceRow['bookings'] ?></td><td><?= (int) $serviceRow['completed'] ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        <div class="busy-hours"><p class="eyebrow">BUSIEST START TIMES</p><?php if ($busyHours === []): ?><p class="muted">No bookings in this period.</p><?php else: ?><div class="busy-hour-list"><?php foreach ($busyHours as $busyHour): ?><span><?= h(date('g A', mktime((int) $busyHour['service_hour'], 0))) ?><strong><?= (int) $busyHour['bookings'] ?></strong></span><?php endforeach; ?></div><?php endif; ?></div>
    </article>
</section>
<section class="panel"><div class="panel-heading"><div><p class="eyebrow">CHANGE HISTORY</p><h2>Recent shop activity</h2></div></div>
    <?php if ($activity === []): ?><p class="empty-state">Admin and client changes will appear here.</p><?php else: ?><div class="admin-list"><?php foreach ($activity as $entry): ?><article class="admin-list-row"><div><strong><?= h($entry['actor_name'] ?? 'Former account') ?> <?= h($entry['action']) ?> <?= h($entry['entity_type']) ?><?= $entry['entity_id'] ? ' #' . (int) $entry['entity_id'] : '' ?></strong><small><?= h($entry['details']) ?></small></div><small><?= h(date('M j, g:i A', strtotime($entry['created_at']))) ?></small></article><?php endforeach; ?></div><?php endif; ?>
</section>
<?php endif; ?><script src="public/admin.js" defer></script>
<script src="public/admin_auto.js?v=<?= (int) filemtime(__DIR__ . '/public/admin_auto.js') ?>" data-csrf="<?= h(csrf_token()) ?>" defer></script>
<?php page_end(); ?>
