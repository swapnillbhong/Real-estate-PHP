<?php
// auth/login.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (isLoggedIn()) {
    $role = $_SESSION['role'];
    if ($role === 'admin')  redirect(APP_URL . '/admin/dashboard.php');
    if ($role === 'agent')  redirect(APP_URL . '/agent/dashboard.php');
    redirect(APP_URL . '/user/dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = 'Please enter your email and password.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['status'] === 'banned') {
                $error = 'Your account has been suspended. Please contact support.';
            } else {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['name']    = $user['name'];
                $_SESSION['role']    = $user['role'];
                $_SESSION['email']   = $user['email'];
                $_SESSION['avatar']  = $user['avatar'];

                // Redirect after login
                $redirect = $_SESSION['redirect_after_login'] ?? '';
                unset($_SESSION['redirect_after_login']);

                if ($redirect) {
                    redirect($redirect);
                } elseif ($user['role'] === 'admin') {
                    redirect(APP_URL . '/admin/dashboard.php');
                } elseif ($user['role'] === 'agent') {
                    redirect(APP_URL . '/agent/dashboard.php');
                } else {
                    redirect(APP_URL . '/user/dashboard.php');
                }
            }
        } else {
            $error = 'Invalid email or password.';
        }
    }
}

$layout     = 'public';
$page_title = 'Login';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="auth-section">
    <div class="auth-card">
        <div class="auth-header">
            <div class="auth-logo">🏠</div>
            <h2>Welcome Back</h2>
            <p class="text-muted">Sign in to your <?= APP_NAME ?> account</p>
        </div>

        <?php if ($error): ?>
        <div class="alert alert-danger">
            <span><?= sanitize($error) ?></span>
        </div>
        <?php endif; ?>

        <form method="POST" class="auth-form">
            <div class="form-group">
                <label class="form-label" for="email">Email Address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    class="form-control"
                    value="<?= sanitize($_POST['email'] ?? '') ?>"
                    placeholder="you@example.com"
                    required
                    autofocus
                >
            </div>
            <div class="form-group">
                <label class="form-label" for="password">Password</label>
                <div class="input-icon-wrap">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-control"
                        placeholder="••••••••"
                        required
                    >
                    <button type="button" class="input-eye" onclick="togglePassword('password', this)">👁</button>
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-block btn-lg">Sign In</button>
        </form>

        <p class="auth-footer-text">
            Don't have an account?
            <a href="<?= APP_URL ?>/auth/register.php">Create one free</a>
        </p>
    </div>

    <!-- Demo Credentials -->
    <div class="demo-cards">
        <p class="demo-title">Demo Accounts — click to fill</p>
        <div class="demo-grid">
            <button type="button" class="demo-card demo-admin"
                onclick="fillCreds('admin@realestate.com','admin123')">
                <span class="demo-icon">🛡️</span>
                <strong>Admin</strong>
                <small>admin@realestate.com</small>
                <small>admin123</small>
            </button>
            <button type="button" class="demo-card demo-agent"
                onclick="fillCreds('agent@realestate.com','agent123')">
                <span class="demo-icon">🏢</span>
                <strong>Agent</strong>
                <small>agent@realestate.com</small>
                <small>agent123</small>
            </button>
            <button type="button" class="demo-card demo-buyer"
                onclick="fillCreds('buyer@realestate.com','buyer123')">
                <span class="demo-icon">🔑</span>
                <strong>Buyer</strong>
                <small>buyer@realestate.com</small>
                <small>buyer123</small>
            </button>
        </div>
    </div>
</section>

<script>
function fillCreds(email, pass) {
    document.getElementById('email').value    = email;
    document.getElementById('password').value = pass;
    document.getElementById('email').focus();
}
function togglePassword(id, btn) {
    const inp = document.getElementById(id);
    if (inp.type === 'password') { inp.type = 'text'; btn.textContent = '🙈'; }
    else { inp.type = 'password'; btn.textContent = '👁'; }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
