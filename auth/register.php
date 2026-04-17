<?php
// auth/register.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (isLoggedIn()) {
    redirect(APP_URL . '/index.php');
}

$errors  = [];
$success = '';
// Pre-select role from query string e.g. ?role=agent
$prefill_role = in_array($_GET['role'] ?? '', ['agent','buyer']) ? $_GET['role'] : 'buyer';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim($_POST['name']     ?? '');
    $email    = trim($_POST['email']    ?? '');
    $phone    = trim($_POST['phone']    ?? '');
    $role     = in_array($_POST['role'] ?? '', ['agent','buyer']) ? $_POST['role'] : 'buyer';
    $password = $_POST['password']         ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    // Validate
    if (empty($name))                         $errors[] = 'Full name is required.';
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL))
                                              $errors[] = 'A valid email address is required.';
    if (strlen($password) < 6)               $errors[] = 'Password must be at least 6 characters.';
    if ($password !== $confirm)              $errors[] = 'Passwords do not match.';

    if (empty($errors)) {
        // Check duplicate email
        $chk = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $chk->execute([$email]);
        if ($chk->fetchColumn()) {
            $errors[] = 'An account with that email already exists.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare(
                "INSERT INTO users (name, email, phone, password, role, status) VALUES (?,?,?,?,?,'active')"
            )->execute([$name, $email, $phone, $hash, $role]);

            $new_id = $pdo->lastInsertId();

            // If agent → create blank agent_profile row
            if ($role === 'agent') {
                $pdo->prepare("INSERT INTO agent_profiles (user_id) VALUES (?)")->execute([$new_id]);
                createNotification($pdo, $new_id, 'Welcome to EstateHub!',
                    'Your agent account is ready. Complete your profile and start listing properties.', 'info',
                    APP_URL . '/agent/profile.php');
            } else {
                createNotification($pdo, $new_id, 'Welcome to EstateHub!',
                    'Start exploring thousands of properties.', 'info',
                    APP_URL . '/index.php');
            }

            // Auto-login
            $_SESSION['user_id'] = $new_id;
            $_SESSION['name']    = $name;
            $_SESSION['role']    = $role;
            $_SESSION['email']   = $email;
            $_SESSION['avatar']  = null;

            setFlash('success', 'Account created! Welcome to ' . APP_NAME . '.');
            redirect($role === 'agent' ? APP_URL . '/agent/dashboard.php' : APP_URL . '/user/dashboard.php');
        }
    }

    // Keep posted values on error
    $prefill_role = $role;
}

$layout     = 'public';
$page_title = 'Create Account';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="auth-section">
    <div class="auth-card auth-card-wide">
        <div class="auth-header">
            <div class="auth-logo">🏠</div>
            <h2>Create Your Account</h2>
            <p class="text-muted">Join <?= APP_NAME ?> — free forever</p>
        </div>

        <?php if ($errors): ?>
        <div class="alert alert-danger">
            <?php foreach ($errors as $e): ?>
            <div><?= sanitize($e) ?></div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <form method="POST" class="auth-form">

            <!-- Role selector -->
            <div class="form-group">
                <label class="form-label">I am a...</label>
                <div class="role-selector">
                    <label class="role-opt <?= $prefill_role==='buyer'?'active':'' ?>" id="role-buyer-lbl">
                        <input type="radio" name="role" value="buyer"
                            <?= $prefill_role==='buyer'?'checked':'' ?>
                            onchange="setRoleLabel(this)">
                        <span class="role-icon">🔑</span>
                        <span class="role-title">Buyer / Renter</span>
                        <span class="role-desc">Browse and inquire about properties</span>
                    </label>
                    <label class="role-opt <?= $prefill_role==='agent'?'active':'' ?>" id="role-agent-lbl">
                        <input type="radio" name="role" value="agent"
                            <?= $prefill_role==='agent'?'checked':'' ?>
                            onchange="setRoleLabel(this)">
                        <span class="role-icon">🏢</span>
                        <span class="role-title">Real Estate Agent</span>
                        <span class="role-desc">List and manage properties</span>
                    </label>
                </div>
            </div>

            <div class="form-row-2">
                <div class="form-group">
                    <label class="form-label" for="name">Full Name</label>
                    <input type="text" id="name" name="name" class="form-control"
                        value="<?= sanitize($_POST['name'] ?? '') ?>"
                        placeholder="John Smith" required autofocus>
                </div>
                <div class="form-group">
                    <label class="form-label" for="phone">Phone <span class="text-muted">(optional)</span></label>
                    <input type="tel" id="phone" name="phone" class="form-control"
                        value="<?= sanitize($_POST['phone'] ?? '') ?>"
                        placeholder="+91 98765 43210">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="email">Email Address</label>
                <input type="email" id="email" name="email" class="form-control"
                    value="<?= sanitize($_POST['email'] ?? '') ?>"
                    placeholder="you@example.com" required>
            </div>

            <div class="form-row-2">
                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <div class="input-icon-wrap">
                        <input type="password" id="password" name="password" class="form-control"
                            placeholder="Min. 6 characters" required>
                        <button type="button" class="input-eye" onclick="togglePassword('password', this)">👁</button>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="confirm_password">Confirm Password</label>
                    <div class="input-icon-wrap">
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control"
                            placeholder="Repeat password" required>
                        <button type="button" class="input-eye" onclick="togglePassword('confirm_password', this)">👁</button>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-block btn-lg">Create Account</button>
        </form>

        <p class="auth-footer-text">
            Already have an account?
            <a href="<?= APP_URL ?>/auth/login.php">Sign in</a>
        </p>
    </div>
</section>

<script>
function setRoleLabel(radio) {
    document.querySelectorAll('.role-opt').forEach(el => el.classList.remove('active'));
    radio.closest('.role-opt').classList.add('active');
}
function togglePassword(id, btn) {
    const inp = document.getElementById(id);
    if (inp.type === 'password') { inp.type = 'text'; btn.textContent = '🙈'; }
    else { inp.type = 'password'; btn.textContent = '👁'; }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
