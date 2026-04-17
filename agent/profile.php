<?php
// agent/profile.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin('agent');

$uid = $_SESSION['user_id'];

// Fetch user + agent profile
$user = getCurrentUser($pdo);
$s = $pdo->prepare("SELECT * FROM agent_profiles WHERE user_id=?");
$s->execute([$uid]);
$profile = $s->fetch();
// Create blank profile row if it doesn't exist yet
if (!$profile) {
    $pdo->prepare("INSERT INTO agent_profiles (user_id) VALUES (?)")->execute([$uid]);
    $s->execute([$uid]);
    $profile = $s->fetch();
}

$errors  = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Basic user info
    $name  = trim($_POST['name']  ?? '');
    $phone = trim($_POST['phone'] ?? '');

    // Agent profile fields
    $agency_name      = trim($_POST['agency_name']      ?? '');
    $license_no       = trim($_POST['license_no']       ?? '');
    $bio              = trim($_POST['bio']              ?? '');
    $experience_years = (int)($_POST['experience_years'] ?? 0);
    $specialization   = trim($_POST['specialization']   ?? '');
    $location         = trim($_POST['location']         ?? '');

    if (empty($name)) $errors[] = 'Name is required.';

    // Avatar upload
    $avatar = $user['avatar'];
    if (!empty($_FILES['avatar']['tmp_name'])) {
        $result = uploadAvatar($_FILES['avatar']);
        if (is_array($result)) {
            $errors[] = $result['error'];
        } elseif ($result) {
            // Delete old avatar
            if ($avatar && file_exists(AVATAR_PATH . $avatar)) {
                @unlink(AVATAR_PATH . $avatar);
            }
            $avatar = $result;
        }
    }

    if (empty($errors)) {
        $pdo->prepare("UPDATE users SET name=?, phone=?, avatar=? WHERE id=?")
            ->execute([$name, $phone, $avatar, $uid]);

        $pdo->prepare(
            "UPDATE agent_profiles SET agency_name=?, license_no=?, bio=?, experience_years=?, specialization=?, location=? WHERE user_id=?"
        )->execute([$agency_name, $license_no, $bio, $experience_years, $specialization, $location, $uid]);

        // Refresh session name/avatar
        $_SESSION['name']   = $name;
        $_SESSION['avatar'] = $avatar;

        // Reload data
        $user    = getCurrentUser($pdo);
        $s->execute([$uid]);
        $profile = $s->fetch();

        $success = 'Profile updated successfully.';
    }
}

$layout       = 'dashboard';
$page_title   = 'Agent Profile';
$current_page = 'profile';
require_once __DIR__ . '/../includes/header.php';
?>
<?php showFlash(); ?>

<div class="container-sm">
    <div class="card">
        <div class="card-header">
            <h3>Agent Profile</h3>
            <?php if ($profile['verified']): ?>
            <span class="badge badge-green">✓ Verified Agent</span>
            <?php else: ?>
            <span class="badge badge-warning">Pending Verification</span>
            <?php endif; ?>
        </div>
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

                <!-- Avatar -->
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

                <h4 class="section-subheading">Personal Info</h4>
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

                <h4 class="section-subheading mt-3">Agency Details</h4>
                <div class="form-row-2">
                    <div class="form-group">
                        <label class="form-label">Agency / Company Name</label>
                        <input type="text" name="agency_name" class="form-control"
                            value="<?= sanitize($profile['agency_name'] ?? '') ?>"
                            placeholder="ABC Realty Pvt Ltd">
                    </div>
                    <div class="form-group">
                        <label class="form-label">RERA / License No.</label>
                        <input type="text" name="license_no" class="form-control"
                            value="<?= sanitize($profile['license_no'] ?? '') ?>"
                            placeholder="MH-RERA-12345">
                    </div>
                </div>
                <div class="form-row-2">
                    <div class="form-group">
                        <label class="form-label">Years of Experience</label>
                        <input type="number" name="experience_years" class="form-control" min="0" max="50"
                            value="<?= (int)($profile['experience_years'] ?? 0) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Specialization</label>
                        <input type="text" name="specialization" class="form-control"
                            value="<?= sanitize($profile['specialization'] ?? '') ?>"
                            placeholder="Residential, Commercial, Luxury...">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Operating Location / City</label>
                    <input type="text" name="location" class="form-control"
                        value="<?= sanitize($profile['location'] ?? '') ?>"
                        placeholder="Mumbai, Pune...">
                </div>
                <div class="form-group">
                    <label class="form-label">Bio / About</label>
                    <textarea name="bio" class="form-control" rows="4"
                        placeholder="Tell buyers about your experience, services and achievements..."><?= sanitize($profile['bio'] ?? '') ?></textarea>
                </div>

                <button type="submit" class="btn btn-primary">Save Profile</button>
                <a href="<?= APP_URL ?>/agent/dashboard.php" class="btn btn-ghost">Cancel</a>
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
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
