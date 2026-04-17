<?php
// user/inquiries.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin('buyer');

$uid = $_SESSION['user_id'];

$filter_status = $_GET['status'] ?? '';
$search        = trim($_GET['search'] ?? '');

$where  = ["i.user_id=?"];
$params = [$uid];

if ($filter_status) { $where[] = "i.status=?";  $params[] = $filter_status; }
if ($search) {
    $where[]  = "(p.title LIKE ? OR i.message LIKE ?)";
    $params[] = "%$search%"; $params[] = "%$search%";
}

$wSQL = 'WHERE ' . implode(' AND ', $where);

$page   = max(1, (int)($_GET['page'] ?? 1));
$per    = 12;
$offset = ($page - 1) * $per;

$cnt = $pdo->prepare("SELECT COUNT(*) FROM inquiries i JOIN properties p ON i.property_id=p.id $wSQL");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$total_pages = max(1, ceil($total / $per));

$stmt = $pdo->prepare(
    "SELECT i.*, p.title AS prop_title, p.id AS prop_id, p.main_image AS prop_img,
            u.name AS agent_name, ap.agency_name, u.email AS agent_email
     FROM inquiries i
     JOIN properties p ON i.property_id = p.id
     JOIN users u ON p.agent_id = u.id
     LEFT JOIN agent_profiles ap ON ap.user_id = u.id
     $wSQL ORDER BY i.created_at DESC LIMIT $per OFFSET $offset"
);
$stmt->execute($params);
$inquiries = $stmt->fetchAll();

$layout       = 'dashboard';
$page_title   = 'My Inquiries';
$current_page = 'inquiries';
require_once __DIR__ . '/../includes/header.php';
?>
<?php showFlash(); ?>

<!-- Filter -->
<div class="card mb-4">
    <div class="card-body">
        <form class="filter-row" method="GET">
            <input type="text" name="search" class="form-control"
                placeholder="Search property..." value="<?= sanitize($search) ?>">
            <select name="status" class="form-control" onchange="this.form.submit()">
                <option value="">All</option>
                <?php foreach (['new','read','replied'] as $st): ?>
                <option value="<?= $st ?>" <?= $filter_status===$st?'selected':'' ?>><?= ucfirst($st) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= APP_URL ?>/user/inquiries.php" class="btn btn-ghost">Reset</a>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3>My Inquiries <span class="badge badge-secondary"><?= $total ?></span></h3>
    </div>
    <div class="card-body p-0">
        <?php if ($inquiries): ?>
        <?php foreach ($inquiries as $inq): ?>
        <div class="inq-row">
            <a href="<?= APP_URL ?>/property.php?id=<?= $inq['prop_id'] ?>" class="inq-prop-img">
                <img src="<?= sanitize(getPropertyImageUrl($inq['prop_img'])) ?>" alt="">
            </a>
            <div class="inq-body">
                <div class="inq-meta">
                    <a href="<?= APP_URL ?>/property.php?id=<?= $inq['prop_id'] ?>">
                        <strong><?= sanitize($inq['prop_title']) ?></strong>
                    </a>
                    <?= getStatusBadge($inq['inquiry_type']) ?>
                    <?= getStatusBadge($inq['status']) ?>
                </div>
                <p class="inq-message text-muted"><?= sanitize($inq['message']) ?></p>
                <div class="inq-footer">
                    <span class="text-xs text-muted">Agent: <?= sanitize($inq['agency_name'] ?: $inq['agent_name']) ?></span>
                    <span class="text-xs text-muted"><?= timeAgo($inq['created_at']) ?></span>
                    <a href="mailto:<?= sanitize($inq['agent_email']) ?>?subject=Re: <?= urlencode($inq['prop_title']) ?>"
                       class="btn btn-outline btn-sm">Follow Up</a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>

        <?php if ($total_pages > 1): ?>
        <div class="pagination p-3">
            <?php if ($page > 1): ?>
            <a href="?<?= http_build_query(array_merge($_GET,['page'=>$page-1])) ?>" class="page-btn">← Prev</a>
            <?php endif; ?>
            <?php for ($pg = max(1,$page-2); $pg <= min($total_pages,$page+2); $pg++): ?>
            <a href="?<?= http_build_query(array_merge($_GET,['page'=>$pg])) ?>"
               class="page-btn <?= $pg===$page?'active':'' ?>"><?= $pg ?></a>
            <?php endfor; ?>
            <?php if ($page < $total_pages): ?>
            <a href="?<?= http_build_query(array_merge($_GET,['page'=>$page+1])) ?>" class="page-btn">Next →</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php else: ?>
        <div class="empty-state py-5">
            <div class="empty-icon">📩</div>
            <h3>No inquiries yet</h3>
            <p>When you contact agents about properties, your inquiries appear here.</p>
            <a href="<?= APP_URL ?>/index.php?view=properties" class="btn btn-primary">Browse Properties</a>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
