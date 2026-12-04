<?php
declare(strict_types=1);
require_once __DIR__ . '/src/helpers.php';
$user = require_role('user');
require_post();
verify_csrf();

$appointmentId = filter_var($_POST['appointment_id'] ?? null, FILTER_VALIDATE_INT);
if (!$appointmentId || $appointmentId < 1) {
    flash('error', 'That appointment could not be found.');
    redirect('customer_dashboard.php');
}

$pdo = db();
$pdo->beginTransaction();
try {
    $cancel = $pdo->prepare(
        "UPDATE appointments SET status = 'cancelled'
        WHERE id = ? AND customer_id = ? AND status IN ('pending', 'confirmed') AND starts_at > ?"
    );
    $cancel->execute([$appointmentId, $user['id'], date('Y-m-d H:i:s')]);
    $cancelled = $cancel->rowCount() === 1;
    $refunded = $cancelled && refund_demo_deposit($pdo, $appointmentId);
    if ($cancelled) {
        $details = $refunded ? 'Cancelled by client; demo deposit marked refunded.' : 'Cancelled by client; no paid demo deposit was recorded.';
        record_admin_activity($pdo, $user, 'client cancelled', 'appointment', (int) $appointmentId, $details);
    }
    $pdo->commit();
    flash(!$cancelled ? 'error' : 'success', !$cancelled
        ? 'That appointment could not be cancelled. It may have already started or changed.'
        : ($refunded ? 'Your appointment was cancelled and its demo deposit was marked refunded.' : 'Your appointment was cancelled.'));
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}
redirect('customer_dashboard.php');
