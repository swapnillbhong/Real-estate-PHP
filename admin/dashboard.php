<?php
// admin/dashboard.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin('admin');

// Platform Stats
$total_users    = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role!='admin'")->fetchColumn();
$total_agents   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='agent'")->fetchColumn();
$total_buyers   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='buyer'")->fetchColumn();
$total_props    = (int)$pdo->query("SELECT COUNT(*) FROM properties")->fetchColumn();
$pending_props  = (int)$pdo->query("SELECT COUNT(*) FROM properties WHERE status='pending'")->fetchColumn();
$approved_props = (int)$pdo->query("SELECT COUNT(*) FROM properties WHERE status='approved'")->fetchColumn();
$total_inq      = (int)$pdo->query("SELECT COUNT(*) FROM inquiries")->fetchColumn();
$total_saved    = (int)$pdo->query("SELECT COUNT(*) FROM saved_properties")->fetchColumn();

// Monthly stats (last 6 months)
$months = [];
for ($m = 5; $m >= 0; $m--) {
    $label = date('M', strtotime("-$m months"));
    $ym    = date('Y-m', strtotime("-$m months"));
    $p_cnt = (int)$pdo->query("SELECT COUNT(*) FROM properties WHERE DATE_FORMAT(created_at,'%Y-%m')='$ym'")->fetchColumn();
    $u_cnt = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE DATE_FORMAT(created_at,'%Y-%m')='$ym'")->fetchColumn();
    $i_cnt = (int)$pdo->query("SELECT COUNT(*) FROM inquiries WHERE DATE_FORMAT(created_at,'%Y-%m')='$ym'")->fetchColumn();
    $months[] = ['label'=>$label,'props'=>$p_cnt,'users'=>$u_cnt,'inquiries'=>$i_cnt];
}

// Property type distribution
$type_dist = $pdo->query(
    "SELECT property_type, COUNT(*) as cnt FROM properties WHERE status='approved' GROUP BY property_type"
)->fetchAll();

// Pending properties (latest 5)
$pending = $pdo->query(
    "SELECT p.*, u.name AS agent_name
     FROM properties p JOIN users u ON p.agent_id=u.id
     WHERE p.status='pending' ORDER BY p.created_at ASC LIMIT 5"
)->fetchAll();

// Recent users
$recent_users = $pdo->query(
    "SELECT * FROM users WHERE role!='admin' ORDER BY created_at DESC LIMIT 6"
)->fetchAll();

$layout       = 'dashboard';
$page_title   = 'Admin Dashboard';
$current_page = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<?php showFlash(); ?>

<!-- Stats -->
<div class="stats-cards">
    <div class="stat-card">
        <div class="stat-card-icon" style="background:var(--primary-light);color:var(--primary)">👥</div>
        <div class="stat-card-body"><div class="stat-card-value"><?= $total_users ?></div><div class="stat-card-label">Total Users</div></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-icon" style="background:var(--green-light);color:var(--green)">🏘️</div>
        <div class="stat-card-body"><div class="stat-card-value"><?= $total_props ?></div><div class="stat-card-label">Total Listings</div></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-icon" style="background:var(--gold-light);color:var(--gold)">⏳</div>
        <div class="stat-card-body">
            <div class="stat-card-value"><?= $pending_props ?></div>
            <div class="stat-card-label">Pending Approval</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-card-icon" style="background:#ede9fe;color:var(--purple)">📩</div>
        <div class="stat-card-body"><div class="stat-card-value"><?= $total_inq ?></div><div class="stat-card-label">Total Inquiries</div></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-icon" style="background:#fce7f3;color:#db2777">❤️</div>
        <div class="stat-card-body"><div class="stat-card-value"><?= $total_saved ?></div><div class="stat-card-label">Properties Saved</div></div>
    </div>
</div>

<!-- Charts Row -->
<div class="dash-row">
    <div class="card flex-2">
        <div class="card-header"><h3>Monthly Activity</h3></div>
        <div class="card-body">
            <canvas id="activityChart" height="110"></canvas>
        </div>
    </div>
    <div class="card flex-1">
        <div class="card-header"><h3>By Property Type</h3></div>
        <div class="card-body">
            <canvas id="typeChart" height="200"></canvas>
        </div>
    </div>
</div>

<!-- Quick Actions -->
<div class="dash-row mt-4">
    <div class="card flex-1">
        <div class="card-header"><h3>Quick Actions</h3></div>
        <div class="card-body" style="display:flex;flex-direction:column;gap:10px;">
            <a href="<?= APP_URL ?>/admin/approve_properties.php" class="btn btn-gold">
                ✅ Approve Listings <?php if ($pending_props): ?><span class="badge badge-danger"><?= $pending_props ?></span><?php endif; ?>
            </a>
            <a href="<?= APP_URL ?>/admin/users.php"   class="btn btn-outline">👥 Manage Users</a>
            <a href="<?= APP_URL ?>/admin/reports.php" class="btn btn-ghost">📈 Reports</a>
        </div>
    </div>
    <div class="card flex-2">
        <div class="card-header">
            <h3>Pending Approvals</h3>
            <a href="<?= APP_URL ?>/admin/approve_properties.php" class="btn btn-outline btn-sm">View All</a>
        </div>
        <div class="card-body p-0">
            <?php if ($pending): ?>
            <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Property</th><th>Agent</th><th>Price</th><th>Submitted</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($pending as $p): ?>
                    <tr>
                        <td><?= sanitize($p['title']) ?><br><small class="text-muted">📍 <?= sanitize($p['city']) ?></small></td>
                        <td><?= sanitize($p['agent_name']) ?></td>
                        <td><?= formatPrice($p['price'], $p['listing_type'], $p['price_period']) ?></td>
                        <td class="text-muted text-sm"><?= timeAgo($p['created_at']) ?></td>
                        <td><a href="<?= APP_URL ?>/admin/approve_properties.php?id=<?= $p['id'] ?>" class="btn btn-primary btn-sm">Review</a></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php else: ?>
            <div class="empty-state py-3"><p>No pending approvals.</p></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Recent Users -->
<div class="card mt-4">
    <div class="card-header">
        <h3>Recently Joined</h3>
        <a href="<?= APP_URL ?>/admin/users.php" class="btn btn-outline btn-sm">View All</a>
    </div>
    <div class="card-body p-0">
        <div class="table-wrap">
        <table class="table">
            <thead><tr><th>User</th><th>Role</th><th>Status</th><th>Joined</th></tr></thead>
            <tbody>
                <?php foreach ($recent_users as $u): ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:center;gap:8px;">
                            <?= getAvatarHtml($u['name'], $u['avatar'], 32) ?>
                            <div>
                                <strong><?= sanitize($u['name']) ?></strong><br>
                                <small class="text-muted"><?= sanitize($u['email']) ?></small>
                            </div>
                        </div>
                    </td>
                    <td><?= getStatusBadge($u['role']) ?></td>
                    <td><?= getStatusBadge($u['status']) ?></td>
                    <td class="text-muted text-sm"><?= timeAgo($u['created_at']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const months  = <?= json_encode(array_column($months,'label')) ?>;
const propsD  = <?= json_encode(array_column($months,'props')) ?>;
const usersD  = <?= json_encode(array_column($months,'users')) ?>;
const inqD    = <?= json_encode(array_column($months,'inquiries')) ?>;

new Chart(document.getElementById('activityChart'), {
    type: 'line',
    data: {
        labels: months,
        datasets: [
            { label:'Properties', data: propsD, borderColor:'#1e40af', backgroundColor:'rgba(30,64,175,.1)', tension:.4, fill:true },
            { label:'Users',      data: usersD, borderColor:'#10b981', backgroundColor:'rgba(16,185,129,.1)', tension:.4, fill:true },
            { label:'Inquiries',  data: inqD,   borderColor:'#d97706', backgroundColor:'rgba(217,119,6,.08)', tension:.4, fill:true },
        ]
    },
    options: { responsive:true, scales:{ y:{ beginAtZero:true, ticks:{ stepSize:1 } } } }
});

const typeLabels = <?= json_encode(array_column($type_dist,'property_type')) ?>;
const typeCounts = <?= json_encode(array_column($type_dist,'cnt')) ?>;

new Chart(document.getElementById('typeChart'), {
    type: 'doughnut',
    data: {
        labels: typeLabels.map(l => l.charAt(0).toUpperCase()+l.slice(1)),
        datasets: [{
            data: typeCounts,
            backgroundColor: ['#1e40af','#10b981','#d97706','#8b5cf6','#0d9488','#f59e0b','#64748b'],
        }]
    },
    options: { responsive:true, plugins:{ legend:{ position:'bottom' } } }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
