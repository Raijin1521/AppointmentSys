<?php
declare(strict_types=1);
require_once __DIR__ . '/src/helpers.php';

$userCount = (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($userCount > 0) {
    flash('error', 'Initial setup is already complete. Please log in.');
    redirect('login.php?workspace=admin');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $ownerName = trim((string) ($_POST['owner_name'] ?? ''));
    $ownerEmail = strtolower(trim((string) ($_POST['owner_email'] ?? '')));
    $ownerPassword = (string) ($_POST['owner_password'] ?? '');
    $adminName = trim((string) ($_POST['admin_name'] ?? ''));
    $adminEmail = strtolower(trim((string) ($_POST['admin_email'] ?? '')));
    $adminPassword = (string) ($_POST['admin_password'] ?? '');

    $validOwner = $ownerName !== '' && mb_strlen($ownerName) <= 120
        && filter_var($ownerEmail, FILTER_VALIDATE_EMAIL) && mb_strlen($ownerEmail) <= 190
        && strlen($ownerPassword) >= 12;
    $validAdmin = $adminName !== '' && mb_strlen($adminName) <= 120
        && filter_var($adminEmail, FILTER_VALIDATE_EMAIL) && mb_strlen($adminEmail) <= 190
        && strlen($adminPassword) >= 12;

    if (!$validOwner || !$validAdmin || $ownerEmail === $adminEmail) {
        $error = 'Enter separate valid owner and admin emails, and passwords with at least 12 characters.';
    } else {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $insert = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
            $insert->execute([$ownerName, $ownerEmail, password_hash($ownerPassword, PASSWORD_DEFAULT), 'owner']);
            $insert->execute([$adminName, $adminEmail, password_hash($adminPassword, PASSWORD_DEFAULT), 'admin']);
            $pdo->commit();
            flash('success', 'Owner and admin accounts created. Log in with either account.');
            redirect('login.php?workspace=admin');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (($exception->errorInfo[0] ?? '') === '23000') {
                $error = 'Those email addresses must be different and not already in use.';
            } else {
                throw $exception;
            }
        }
    }
}

page_start('Set up the shop');
?>
<section class="auth-layout"><div class="auth-intro"><p class="eyebrow">ONE-TIME SETUP</p><h1>Set up the<br><em>shop.</em></h1><p>Create separate owner and admin logins. The owner sees the store overview; the admin runs daily operations.</p></div>
    <form class="form-panel" method="post" action="setup_admin.php">
        <h2>Owner account</h2>
        <?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= h($error) ?></p><?php endif; ?>
        <?= csrf_field() ?>
        <label for="owner-name">Owner name</label><input id="owner-name" name="owner_name" type="text" maxlength="120" autocomplete="name" required value="<?= h($_POST['owner_name'] ?? '') ?>">
        <label for="owner-email">Owner email</label><input id="owner-email" name="owner_email" type="email" maxlength="190" autocomplete="email" required value="<?= h($_POST['owner_email'] ?? '') ?>">
        <label for="owner-password">Owner password (12+ characters)</label><input id="owner-password" name="owner_password" type="password" minlength="12" autocomplete="new-password" required>
        <h2>Admin account</h2>
        <label for="admin-name">Admin name</label><input id="admin-name" name="admin_name" type="text" maxlength="120" required value="<?= h($_POST['admin_name'] ?? '') ?>">
        <label for="admin-email">Admin email</label><input id="admin-email" name="admin_email" type="email" maxlength="190" required value="<?= h($_POST['admin_email'] ?? '') ?>">
        <label for="admin-password">Admin password (12+ characters)</label><input id="admin-password" name="admin_password" type="password" minlength="12" autocomplete="new-password" required>
        <button class="button button-orange" type="submit">Create both accounts</button>
    </form>
</section>
<?php page_end(); ?>
