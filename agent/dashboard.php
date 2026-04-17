<?php
// agent/dashboard.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin('agent');

$uid = $_SESSION['user_id'];

// Stats
$total_props    = (int)$pdo->prepare("SELECT COUNT(*) FROM properties WHERE agent_id=?")->execute([$uid]) ? (int)$pdo->prepare("SELECT COUNT(*) FROM properties WHERE agent_id=?")->execute([$uid]) : 0;
$s = $pdo->prepare("SELECT COUNT(*) FROM properties WHERE agent_id=? AND status='approved'"); $s->execute([$uid]); $approved = (int)$s->fetchColumn();
$s = $pdo->prepare("SELECT COUNT(*) FROM properties WHERE agent_id=? AND status='pending'"); $s->execute([$uid]); $pending  = (int)$s->fetchColumn();
$s = $pdo->prepare("SELECT COUNT(*) FROM properties WHERE agent_id=?"); $s->execute([$uid]); $total_props = (int)$s->fetchColumn();
$s = $pdo->prepare("SELECT COUNT(*) FROM inquiries i JOIN properties p ON i.property_id=p.id WHERE p.agent_id=?"); $s->execute([$uid]); $total_inq = (int)$s->fetchColumn();
$s = $pdo->prepare("SELECT COUNT(*) FROM inquiries i JOIN properties p ON i.property_id=p.id WHERE p.agent_id=? AND i.status='new'"); $s->execute([$uid]); $new_inq = (int)$s->fetchColumn();
$s = $pdo->prepare("SELECT SUM(p.views) FROM properties p WHERE p.agent_id=?"); $s->execute([$uid]); $total_views = (int)$s->fetchColumn();

// Recent inquiries
$recent_inq = $pdo->prepare(
    "SELECT i.*, p.title AS prop_title, p.id AS prop_id
     FROM inquiries i
     JOIN properties p ON i.property_id = p.id
     WHERE p.agent_id = ?
     ORDER BY i.created_at DESC LIMIT 8"
);
$recent_inq->execute([$uid]);
$inquiries = $recent_inq->fetchAll();

// Monthly listing chart data (last 6 months)
$chart_data = [];
for ($m = 5; $m >= 0; $m--) {
    $label = date('M', strtotime("-$m months"));
    $ym    = date('Y-m', strtotime("-$m months"));
    $s = $pdo->prepare("SELECT COUNT(*) FROM properties WHERE agent_id=? AND DATE_FORMAT(created_at,'%Y-%m')=?");
    $s->execute([$uid, $ym]);
    $chart_data[] = ['label'=>$label, 'count'=>(int)$s->fetchColumn()];
}

// My properties (last 5)
$my_props = $pdo->prepare(
    "SELECT * FROM properties WHERE agent_id=? ORDER BY created_at DESC LIMIT 5"
);
$my_props->execute([$uid]);
$props = $my_props->fetchAll();

$layout       = 'dashboard';
$page_title   = 'Agent Dashboard';
$current_page = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<?php showFlash(); ?>

<!-- Stat Cards -->
<div class="stats-cards">
    <div class="stat-card">
        <div class="stat-card-icon" style="background:var(--primary-light);color:var(--primary)">🏘️</div>
        <div class="stat-card-body">
            <div class="stat-card-value"><?= $total_props ?></div>
            <div class="stat-card-label">Total Listings</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-card-icon" style="background:var(--green-light);color:var(--green)">✅</div>
        <div class="stat-card-body">
            <div class="stat-card-value"><?= $approved ?></div>
            <div class="stat-card-label">Approved</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-card-icon" style="background:var(--gold-light);color:var(--gold)">⏳</div>
        <div class="stat-card-body">
            <div class="stat-card-value"><?= $pending ?></div>
            <div class="stat-card-label">Pending Review</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-card-icon" style="background:#ede9fe;color:var(--purple)">📩</div>
        <div class="stat-card-body">
            <div class="stat-card-value"><?= $total_inq ?> <?php if ($new_inq): ?><span class="badge badge-danger" style="font-size:.7rem"><?= $new_inq ?> new</span><?php endif; ?></div>
            <div class="stat-card-label">Total Inquiries</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-card-icon" style="background:#fce7f3;color:#db2777">👁</div>
        <div class="stat-card-body">
            <div class="stat-card-value"><?= number_format($total_views) ?></div>
            <div class="stat-card-label">Total Property Views</div>
        </div>
    </div>
</div>

<!-- Chart + Quick Actions -->
<div class="dash-row">
    <div class="card flex-2">
        <div class="card-header">
            <h3>Listings per Month</h3>
        </div>
        <div class="card-body">
            <canvas id="listingsChart" height="100"></canvas>
        </div>
    </div>
    <div class="card flex-1">
        <div class="card-header"><h3>Quick Actions</h3></div>
        <div class="card-body" style="display:flex;flex-direction:column;gap:10px;">
            <a href="<?= APP_URL ?>/agent/add_property.php" class="btn btn-primary">➕ Add New Property</a>
            <a href="<?= APP_URL ?>/agent/my_properties.php" class="btn btn-outline">🏘️ My Properties</a>
            <a href="<?= APP_URL ?>/agent/inquiries.php" class="btn btn-outline">
                📩 Inquiries
                <?php if ($new_inq): ?><span class="badge badge-danger"><?= $new_inq ?></span><?php endif; ?>
            </a>
            <a href="<?= APP_URL ?>/agent/profile.php" class="btn btn-ghost">🏢 Edit Profile</a>
        </div>
    </div>
</div>

<!-- Recent Inquiries -->
<div class="card mt-4">
    <div class="card-header">
        <h3>Recent Inquiries</h3>
        <a href="<?= APP_URL ?>/agent/inquiries.php" class="btn btn-outline btn-sm">View All</a>
    </div>
    <div class="card-body p-0">
        <?php if ($inquiries): ?>
        <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>From</th>
                    <th>Property</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th>When</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($inquiries as $inq): ?>
                <tr>
                    <td>
                        <strong><?= sanitize($inq['sender_name']) ?></strong><br>
                        <small class="text-muted"><?= sanitize($inq['sender_email']) ?></small>
                    </td>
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
        <div class="empty-state py-4">
            <div class="empty-icon">📩</div>
            <p>No inquiries yet. Your inquiries will appear here once buyers reach out.</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Recent Listings -->
<div class="card mt-4">
    <div class="card-header">
        <h3>My Recent Listings</h3>
        <a href="<?= APP_URL ?>/agent/my_properties.php" class="btn btn-outline btn-sm">View All</a>
    </div>
    <div class="card-body p-0">
        <?php if ($props): ?>
        <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Property</th><th>Type</th><th>Price</th><th>Status</th><th>Views</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($props as $p): ?>
                <tr>
                    <td>
                        <a href="<?= APP_URL ?>/property.php?id=<?= $p['id'] ?>"><?= sanitize($p['title']) ?></a><br>
                        <small class="text-muted">📍 <?= sanitize($p['city']) ?></small>
                    </td>
                    <td><?= getPropertyTypeBadge($p['property_type']) ?></td>
                    <td><?= formatPrice($p['price'], $p['listing_type'], $p['price_period']) ?></td>
                    <td><?= getStatusBadge($p['status']) ?></td>
                    <td><?= number_format($p['views']) ?></td>
                    <td>
                        <a href="<?= APP_URL ?>/agent/add_property.php?edit=<?= $p['id'] ?>" class="btn btn-ghost btn-sm">Edit</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php else: ?>
        <div class="empty-state py-4">
            <div class="empty-icon">🏘️</div>
            <p>You haven't listed any properties yet.</p>
            <a href="<?= APP_URL ?>/agent/add_property.php" class="btn btn-primary">Add Your First Listing</a>
        </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
new Chart(document.getElementById('listingsChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode(array_column($chart_data, 'label')) ?>,
        datasets: [{
            label: 'Properties Listed',
            data:  <?= json_encode(array_column($chart_data, 'count')) ?>,
            backgroundColor: '#1e40af',
            borderRadius: 6,
        }]
    },
    options: {
        responsive: true,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
