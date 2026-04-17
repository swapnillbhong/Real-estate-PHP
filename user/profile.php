<?php
// user/profile.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin('buyer');

$uid  = $_SESSION['user_id'];
$user = getCurrentUser($pdo);

$errors  = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = trim($_POST['name']    ?? '');
    $phone   = trim($_POST['phone']   ?? '');
    $password        = $_POST['password']         ?? '';
    $confirm_password= $_POST['confirm_password'] ?? '';

    if (empty($name)) $errors[] = 'Name is required.';
    if ($password && strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
    if ($password && $password !== $confirm_password) $errors[] = 'Passwords do not match.';

    // Avatar
    $avatar = $user['avatar'];
    if (!empty($_FILES['avatar']['tmp_name'])) {
        $result = uploadAvatar($_FILES['avatar']);
        if (is_array($result)) {
            $errors[] = $result['error'];
        } elseif ($result) {
            if ($avatar && file_exists(AVATAR_PATH . $avatar)) @unlink(AVATAR_PATH . $avatar);
            $avatar = $result;
        }
    }

    if (empty($errors)) {
        if ($password) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET name=?, phone=?, avatar=?, password=? WHERE id=?")
                ->execute([$name, $phone, $avatar, $hash, $uid]);
        } else {
            $pdo->prepare("UPDATE users SET name=?, phone=?, avatar=? WHERE id=?")
                ->execute([$name, $phone, $avatar, $uid]);
        }
        $_SESSION['name']   = $name;
        $_SESSION['avatar'] = $avatar;
        $user = getCurrentUser($pdo);
        $success = 'Profile updated successfully.';
    }
}

$layout       = 'dashboard';
$page_title   = 'My Profile';
$current_page = 'profile';
require_once __DIR__ . '/../includes/header.php';
?>
<?php showFlash(); ?>

<div class="container-sm">
    <div class="card">
        <div class="card-header"><h3>My Profile</h3></div>
        <div class="card-body">

            <?php if ($errors): ?>
            <div class="alert alert-danger">
                <?php foreach ($errors as $e): ?><div><?= sanitize($e) ?></div><?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php if ($success): ?>
            <div class="alert alert-success"><?= sanitize($success) ?></div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">

                <div class="avatar-upload-wrap">
                    <div id="avatarPreview">
                        <?= getAvatarHtml($user['name'], $user['avatar'], 80) ?>
                    </div>
                    <div>
                        <label class="btn btn-outline btn-sm" for="avatar">📷 Change Photo</label>
                        <input type="file" id="avatar" name="avatar" accept="image/*" style="display:none"
                            onchange="previewAvatar(this)">
                        <p class="text-xs text-muted mt-1">JPG, PNG or WEBP · max 5MB</p>
                    </div>
                </div>

                <div class="form-row-2">
                    <div class="form-group">
                        <label class="form-label">Full Name *</label>
                        <input type="text" name="name" class="form-control"
                            value="<?= sanitize($user['name']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Phone</label>
                        <input type="tel" name="phone" class="form-control"
                            value="<?= sanitize($user['phone'] ?? '') ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Email</label>
                    <input type="email" class="form-control" value="<?= sanitize($user['email']) ?>" disabled>
                    <p class="text-xs text-muted">Email cannot be changed.</p>
                </div>

                <h4 class="section-subheading mt-3">Change Password <span class="text-muted text-sm">(leave blank to keep current)</span></h4>
                <div class="form-row-2">
                    <div class="form-group">
                        <label class="form-label">New Password</label>
                        <div class="input-icon-wrap">
                            <input type="password" id="password" name="password" class="form-control" placeholder="Min. 6 characters">
                            <button type="button" class="input-eye" onclick="togglePassword('password',this)">👁</button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Confirm Password</label>
                        <div class="input-icon-wrap">
                            <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Repeat password">
                            <button type="button" class="input-eye" onclick="togglePassword('confirm_password',this)">👁</button>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">Save Changes</button>
                <a href="<?= APP_URL ?>/user/dashboard.php" class="btn btn-ghost">Cancel</a>
            </form>
        </div>
    </div>
</div>

<script>
function previewAvatar(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = e => {
            document.getElementById('avatarPreview').innerHTML =
                '<img src="'+e.target.result+'" style="width:80px;height:80px;border-radius:50%;object-fit:cover;">';
        };
        reader.readAsDataURL(input.files[0]);
    }
}
function togglePassword(id, btn) {
    const inp = document.getElementById(id);
    if (inp.type === 'password') { inp.type = 'text'; btn.textContent = '🙈'; }
    else { inp.type = 'password'; btn.textContent = '👁'; }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
