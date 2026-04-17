<?php
// user/dashboard.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin('buyer');

$uid = $_SESSION['user_id'];

// Stats
$s = $pdo->prepare("SELECT COUNT(*) FROM saved_properties WHERE user_id=?"); $s->execute([$uid]); $saved_count = (int)$s->fetchColumn();
$s = $pdo->prepare("SELECT COUNT(*) FROM inquiries WHERE user_id=?");        $s->execute([$uid]); $inq_count   = (int)$s->fetchColumn();
$s = $pdo->prepare("SELECT COUNT(*) FROM inquiries WHERE user_id=? AND status='new'"); $s->execute([$uid]); $new_replies = (int)$s->fetchColumn();

// Recent saved properties
$saved = $pdo->prepare(
    "SELECT p.*, u.name AS agent_name, ap.agency_name
     FROM saved_properties sp
     JOIN properties p ON sp.property_id = p.id
     JOIN users u ON p.agent_id = u.id
     LEFT JOIN agent_profiles ap ON ap.user_id = u.id
     WHERE sp.user_id=? AND p.status='approved'
     ORDER BY sp.created_at DESC LIMIT 4"
);
$saved->execute([$uid]);
$saved_props = $saved->fetchAll();

// Recent inquiries
$inq_stmt = $pdo->prepare(
    "SELECT i.*, p.title AS prop_title, p.id AS prop_id
     FROM inquiries i
     JOIN properties p ON i.property_id = p.id
     WHERE i.user_id=?
     ORDER BY i.created_at DESC LIMIT 6"
);
$inq_stmt->execute([$uid]);
$inquiries = $inq_stmt->fetchAll();

// Recommended (same city, latest approved)
$user = getCurrentUser($pdo);

$layout       = 'dashboard';
$page_title   = 'My Dashboard';
$current_page = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<?php showFlash(); ?>

<!-- Stat Cards -->
<div class="stats-cards">
    <div class="stat-card">
        <div class="stat-card-icon" style="background:#fce7f3;color:#db2777">❤️</div>
        <div class="stat-card-body">
            <div class="stat-card-value"><?= $saved_count ?></div>
            <div class="stat-card-label">Saved Properties</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-card-icon" style="background:var(--primary-light);color:var(--primary)">📩</div>
        <div class="stat-card-body">
            <div class="stat-card-value"><?= $inq_count ?></div>
            <div class="stat-card-label">Inquiries Sent</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-card-icon" style="background:var(--green-light);color:var(--green)">✅</div>
        <div class="stat-card-body">
            <div class="stat-card-value"><?= $inq_count - $new_replies ?></div>
            <div class="stat-card-label">Replied / Resolved</div>
        </div>
    </div>
</div>

<!-- Quick Actions -->
<div class="dash-row mb-4">
    <div class="card flex-1">
        <div class="card-header"><h3>Quick Actions</h3></div>
        <div class="card-body" style="display:flex;flex-direction:column;gap:10px;">
            <a href="<?= APP_URL ?>/index.php?view=properties" class="btn btn-primary">🔍 Browse Properties</a>
            <a href="<?= APP_URL ?>/user/saved.php" class="btn btn-outline">❤️ Saved Properties</a>
            <a href="<?= APP_URL ?>/user/inquiries.php" class="btn btn-outline">📩 My Inquiries</a>
            <a href="<?= APP_URL ?>/user/profile.php" class="btn btn-ghost">👤 Edit Profile</a>
        </div>
    </div>
    <div class="card flex-2">
        <div class="card-header"><h3>Recent Inquiries</h3><a href="<?= APP_URL ?>/user/inquiries.php" class="btn btn-outline btn-sm">View All</a></div>
        <div class="card-body p-0">
            <?php if ($inquiries): ?>
            <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Property</th><th>Type</th><th>Status</th><th>When</th></tr></thead>
                <tbody>
                    <?php foreach ($inquiries as $inq): ?>
                    <tr>
                        <td><a href="<?= APP_URL ?>/property.php?id=<?= $inq['prop_id'] ?>"><?= sanitize($inq['prop_title']) ?></a></td>
                        <td><?= getStatusBadge($inq['inquiry_type']) ?></td>
                        <td><?= getStatusBadge($inq['status']) ?></td>
                        <td class="text-muted text-sm"><?= timeAgo($inq['created_at']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php else: ?>
            <div class="empty-state py-3">
                <p>No inquiries yet. Browse properties and reach out to agents.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Saved Properties -->
<?php if ($saved_props): ?>
<div class="card">
    <div class="card-header">
        <h3>Recently Saved</h3>
        <a href="<?= APP_URL ?>/user/saved.php" class="btn btn-outline btn-sm">View All</a>
    </div>
    <div class="card-body">
        <div class="property-grid">
            <?php foreach ($saved_props as $prop): ?>
            <?php $show_save = false; include __DIR__ . '/../includes/property_card.php'; ?>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
