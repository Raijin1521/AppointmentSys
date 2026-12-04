<?php
declare(strict_types=1);
require_once __DIR__ . '/src/helpers.php';

$loginScreens = [
    'client' => [
        'title' => 'Client sign in', 'eyebrow' => 'CLIENT ACCESS',
        'headline' => 'Your next cut.', 'accent' => 'Your time.',
        'description' => 'Book a service, choose your barber, and keep your appointments in one place.',
        'badge' => 'CLIENT PORTAL', 'button' => 'Enter client portal', 'role' => 'user',
    ],
    'admin' => [
        'title' => 'Admin sign in', 'eyebrow' => 'SHOP OPERATIONS',
        'headline' => 'Keep the shop.', 'accent' => 'In motion.',
        'description' => 'Manage the calendar, client bookings, team schedules, services, and shop activity.',
        'badge' => 'ADMIN CONSOLE', 'button' => 'Open admin console', 'role' => 'admin',
    ],
    'owner' => [
        'title' => 'Owner sign in', 'eyebrow' => 'OWNER PORTAL',
        'headline' => 'See the whole.', 'accent' => 'Business.',
        'description' => 'Review shop performance, revenue summaries, and the health of daily operations.',
        'badge' => 'OWNER VIEW', 'button' => 'Enter owner portal', 'role' => 'owner',
    ],
];
$screen = $loginScreens[APP_WORKSPACE];

if (current_user() !== null) {
    redirect(dashboard_for_role(current_user()['role']));
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $query = db()->prepare('SELECT id, name, email, password_hash, role FROM users WHERE email = ? AND is_active = 1 LIMIT 1');
    $query->execute([$email]);
    $user = $query->fetch();

    if ($user === false || !password_verify($password, $user['password_hash'])) {
        $error = 'The email or password was not recognized.';
    } elseif ($user['role'] !== $screen['role']) {
        $accountType = match ($user['role']) {
            'admin' => 'admin', 'owner' => 'owner', default => 'client',
        };
        $error = 'This is a ' . $accountType . ' account. Use the matching sign-in page.';
    } else {
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => (int) $user['id'], 'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']];
        redirect(dashboard_for_role($user['role']));
    }
}

page_start($screen['title']);
?>
<section class="auth-layout auth-login auth-login-<?= h(APP_WORKSPACE) ?>">
    <div class="auth-intro auth-login-intro">
        <p class="eyebrow"><?= h($screen['eyebrow']) ?></p>
        <h1><?= h($screen['headline']) ?><br><em><?= h($screen['accent']) ?></em></h1>
        <p><?= h($screen['description']) ?></p>
        <div class="auth-role-badge"><span aria-hidden="true"><?= APP_WORKSPACE === 'client' ? 'C' : (APP_WORKSPACE === 'admin' ? 'A' : 'O') ?></span><strong><?= h($screen['badge']) ?></strong></div>
    </div>
    <form class="form-panel auth-login-card" method="post" action="login.php?workspace=<?= h(APP_WORKSPACE) ?>">
        <p class="eyebrow"><?= h($screen['badge']) ?></p>
        <h2><?= h($screen['title']) ?></h2>
        <p class="muted">Sign in with the account created for this area.</p>
        <?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= h($error) ?></p><?php endif; ?>
        <?= csrf_field() ?>
        <label for="email">Email address</label><input id="email" name="email" type="email" maxlength="190" autocomplete="username" required value="<?= h($_POST['email'] ?? '') ?>">
        <label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required>
        <button class="button button-orange" type="submit"><?= h($screen['button']) ?></button>
        <?php if (APP_WORKSPACE !== 'client'): ?>
        <div class="login-switcher" aria-label="Admin and owner sign-in pages">
            <a class="<?= APP_WORKSPACE === 'admin' ? 'is-current' : '' ?>" href="login.php?workspace=admin">Admin</a>
            <a class="<?= APP_WORKSPACE === 'owner' ? 'is-current' : '' ?>" href="login.php?workspace=owner">Owner</a>
        </div>
        <?php endif; ?>
        <?php if (APP_WORKSPACE === 'client'): ?><p class="form-note">New to the shop? <a href="register.php">Create a client account</a></p><?php endif; ?>
    </form>
</section>
<?php page_end(); ?>