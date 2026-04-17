<?php
// admin/reports.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin('admin');

// Date range filter
$date_from = $_GET['from'] ?? date('Y-m-d', strtotime('-6 months'));
$date_to   = $_GET['to']   ?? date('Y-m-d');

// ── Monthly stats in range ─────────────────────────────────────────────────
$monthly = [];
$start   = new DateTime($date_from);
$end     = new DateTime($date_to);
$interval= new DateInterval('P1M');
$period  = new DatePeriod($start, $interval, $end->modify('+1 day'));

foreach ($period as $dt) {
    $ym    = $dt->format('Y-m');
    $label = $dt->format('M Y');
    $p_cnt = (int)$pdo->query("SELECT COUNT(*) FROM properties WHERE DATE_FORMAT(created_at,'%Y-%m')='$ym'")->fetchColumn();
    $u_cnt = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE DATE_FORMAT(created_at,'%Y-%m')='$ym' AND role!='admin'")->fetchColumn();
    $i_cnt = (int)$pdo->query("SELECT COUNT(*) FROM inquiries WHERE DATE_FORMAT(created_at,'%Y-%m')='$ym'")->fetchColumn();
    $monthly[] = ['label'=>$label,'props'=>$p_cnt,'users'=>$u_cnt,'inquiries'=>$i_cnt];
}

// ── Summary in range ───────────────────────────────────────────────────────
$summ = function($table, $extra='') use ($pdo, $date_from, $date_to) {
    return (int)$pdo->query(
        "SELECT COUNT(*) FROM $table WHERE created_at BETWEEN '$date_from 00:00:00' AND '$date_to 23:59:59' $extra"
    )->fetchColumn();
};

$rng_props  = $summ('properties');
$rng_users  = $summ('users', "AND role!='admin'");
$rng_inq    = $summ('inquiries');

// ── Top cities ─────────────────────────────────────────────────────────────
$top_cities = $pdo->query(
    "SELECT city, COUNT(*) as cnt FROM properties WHERE status='approved' GROUP BY city ORDER BY cnt DESC LIMIT 8"
)->fetchAll();

// ── Top agents (by approved listings) ─────────────────────────────────────
$top_agents = $pdo->query(
    "SELECT u.name, ap.agency_name, COUNT(p.id) as cnt
     FROM users u
     LEFT JOIN agent_profiles ap ON ap.user_id=u.id
     JOIN properties p ON p.agent_id=u.id AND p.status='approved'
     GROUP BY u.id ORDER BY cnt DESC LIMIT 8"
)->fetchAll();

// ── Listing type split ─────────────────────────────────────────────────────
$type_split = $pdo->query(
    "SELECT listing_type, COUNT(*) as cnt FROM properties WHERE status='approved' GROUP BY listing_type"
)->fetchAll();

// ── Status overview ────────────────────────────────────────────────────────
$status_overview = $pdo->query(
    "SELECT status, COUNT(*) as cnt FROM properties GROUP BY status"
)->fetchAll();

$layout       = 'dashboard';
$page_title   = 'Reports & Analytics';
$current_page = 'reports';
require_once __DIR__ . '/../includes/header.php';
?>
<?php showFlash(); ?>

<!-- Date Range Filter -->
<div class="card mb-4">
    <div class="card-body">
        <form class="filter-row" method="GET">
            <label class="form-label mb-0 me-2">Date Range:</label>
            <input type="date" name="from" class="form-control" value="<?= sanitize($date_from) ?>"
                max="<?= date('Y-m-d') ?>">
            <span class="text-muted">to</span>
            <input type="date" name="to" class="form-control" value="<?= sanitize($date_to) ?>"
                max="<?= date('Y-m-d') ?>">
            <button type="submit" class="btn btn-primary">Apply</button>
            <a href="?" class="btn btn-ghost">Reset</a>
        </form>
    </div>
</div>

<!-- Summary Stats -->
<div class="stats-cards mb-4">
    <div class="stat-card">
        <div class="stat-card-icon" style="background:var(--primary-light);color:var(--primary)">🏘️</div>
        <div class="stat-card-body"><div class="stat-card-value"><?= $rng_props ?></div><div class="stat-card-label">Properties Listed</div></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-icon" style="background:var(--green-light);color:var(--green)">👥</div>
        <div class="stat-card-body"><div class="stat-card-value"><?= $rng_users ?></div><div class="stat-card-label">New Users</div></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-icon" style="background:var(--gold-light);color:var(--gold)">📩</div>
        <div class="stat-card-body"><div class="stat-card-value"><?= $rng_inq ?></div><div class="stat-card-label">Inquiries</div></div>
    </div>
</div>

<!-- Line Chart -->
<div class="card mb-4">
    <div class="card-header"><h3>Monthly Trend</h3></div>
    <div class="card-body">
        <canvas id="trendChart" height="90"></canvas>
    </div>
</div>

<!-- Lower charts row -->
<div class="dash-row mb-4">
    <div class="card flex-1">
        <div class="card-header"><h3>Listing Type Split</h3></div>
        <div class="card-body">
            <canvas id="splitChart" height="220"></canvas>
        </div>
    </div>
    <div class="card flex-1">
        <div class="card-header"><h3>Property Status</h3></div>
        <div class="card-body">
            <canvas id="statusChart" height="220"></canvas>
        </div>
    </div>
    <div class="card flex-2">
        <div class="card-header"><h3>Top Cities (Approved)</h3></div>
        <div class="card-body">
            <canvas id="cityChart" height="220"></canvas>
        </div>
    </div>
</div>

<!-- Top Agents Table -->
<div class="card">
    <div class="card-header"><h3>Top Agents by Listings</h3></div>
    <div class="card-body p-0">
        <?php if ($top_agents): ?>
        <div class="table-wrap">
        <table class="table">
            <thead><tr><th>#</th><th>Agent</th><th>Agency</th><th>Approved Listings</th></tr></thead>
            <tbody>
                <?php foreach ($top_agents as $i => $ag): ?>
                <tr>
                    <td><?= $i+1 ?></td>
                    <td><?= sanitize($ag['name']) ?></td>
                    <td><?= sanitize($ag['agency_name'] ?: '—') ?></td>
                    <td>
                        <div style="display:flex;align-items:center;gap:8px;">
                            <div class="bar-fill" style="width:<?= min(100, $ag['cnt']*10) ?>px;height:8px;background:var(--primary);border-radius:4px;"></div>
                            <strong><?= $ag['cnt'] ?></strong>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php else: ?>
        <div class="empty-state py-3"><p>No agent data yet.</p></div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const labels = <?= json_encode(array_column($monthly,'label')) ?>;
const props  = <?= json_encode(array_column($monthly,'props')) ?>;
const users  = <?= json_encode(array_column($monthly,'users')) ?>;
const inqs   = <?= json_encode(array_column($monthly,'inquiries')) ?>;

new Chart(document.getElementById('trendChart'), {
    type: 'line',
    data: { labels,
        datasets: [
            { label:'Properties', data: props, borderColor:'#1e40af', backgroundColor:'rgba(30,64,175,.1)', tension:.4, fill:true },
            { label:'New Users',  data: users, borderColor:'#10b981', backgroundColor:'rgba(16,185,129,.08)', tension:.4, fill:true },
            { label:'Inquiries',  data: inqs,  borderColor:'#d97706', backgroundColor:'rgba(217,119,6,.08)', tension:.4, fill:true },
        ]
    },
    options: { responsive:true, scales:{ y:{ beginAtZero:true } } }
});

new Chart(document.getElementById('splitChart'), {
    type: 'pie',
    data: {
        labels: <?= json_encode(array_column($type_split,'listing_type')) ?>.map(l=>l==='sale'?'For Sale':'For Rent'),
        datasets: [{ data: <?= json_encode(array_column($type_split,'cnt')) ?>,
            backgroundColor: ['#1e40af','#d97706'] }]
    },
    options: { responsive:true, plugins:{ legend:{ position:'bottom' } } }
});

new Chart(document.getElementById('statusChart'), {
    type: 'doughnut',
    data: {
        labels: <?= json_encode(array_column($status_overview,'status')) ?>.map(s=>s.charAt(0).toUpperCase()+s.slice(1)),
        datasets: [{ data: <?= json_encode(array_column($status_overview,'cnt')) ?>,
            backgroundColor: ['#f59e0b','#10b981','#ef4444','#1e40af','#8b5cf6','#64748b'] }]
    },
    options: { responsive:true, plugins:{ legend:{ position:'bottom' } } }
});

new Chart(document.getElementById('cityChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode(array_column($top_cities,'city')) ?>,
        datasets: [{ label:'Listings', data: <?= json_encode(array_column($top_cities,'cnt')) ?>,
            backgroundColor: '#1e40af', borderRadius: 5 }]
    },
    options: { responsive:true, plugins:{ legend:{ display:false } }, scales:{ y:{ beginAtZero:true, ticks:{ stepSize:1 } } } }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
