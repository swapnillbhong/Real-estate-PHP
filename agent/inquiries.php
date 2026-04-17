<?php
// agent/inquiries.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin('agent');

$uid = $_SESSION['user_id'];

// ── Mark as read / replied ──────────────────────────────────────────────────
if (isset($_GET['mark'])) {
    $mark_id = (int)$_GET['mark'];
    $new_st  = in_array($_GET['st']??'', ['read','replied']) ? $_GET['st'] : 'read';
    $pdo->prepare(
        "UPDATE inquiries SET status=? WHERE id=? AND property_id IN (SELECT id FROM properties WHERE agent_id=?)"
    )->execute([$new_st, $mark_id, $uid]);
    redirect(APP_URL . '/agent/inquiries.php' . (isset($_GET['prop'])?'?prop='.(int)$_GET['prop']:''));
}

// ── Filters ─────────────────────────────────────────────────────────────────
$filter_status = $_GET['status'] ?? '';
$filter_prop   = (int)($_GET['prop'] ?? 0);
$search        = trim($_GET['search'] ?? '');

$where  = ["p.agent_id=?"];
$params = [$uid];

if ($filter_status) { $where[] = "i.status=?";      $params[] = $filter_status; }
if ($filter_prop)   { $where[] = "i.property_id=?"; $params[] = $filter_prop; }
if ($search)        {
    $where[]  = "(i.sender_name LIKE ? OR i.sender_email LIKE ? OR i.message LIKE ?)";
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
}

$wSQL = 'WHERE ' . implode(' AND ', $where);

$page   = max(1, (int)($_GET['page'] ?? 1));
$per    = 15;
$offset = ($page - 1) * $per;

$cnt = $pdo->prepare("SELECT COUNT(*) FROM inquiries i JOIN properties p ON i.property_id=p.id $wSQL");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$total_pages = max(1, ceil($total / $per));

$stmt = $pdo->prepare(
    "SELECT i.*, p.title AS prop_title, p.id AS prop_id
     FROM inquiries i
     JOIN properties p ON i.property_id = p.id
     $wSQL ORDER BY i.created_at DESC LIMIT $per OFFSET $offset"
);
$stmt->execute($params);
$inquiries = $stmt->fetchAll();

// My properties for filter dropdown
$my_props = $pdo->prepare("SELECT id, title FROM properties WHERE agent_id=? ORDER BY title");
$my_props->execute([$uid]);
$prop_options = $my_props->fetchAll();

$layout       = 'dashboard';
$page_title   = 'Inquiries';
$current_page = 'inquiries';
require_once __DIR__ . '/../includes/header.php';
?>
<?php showFlash(); ?>

<!-- Filter Bar -->
<div class="card mb-4">
    <div class="card-body">
        <form class="filter-row" method="GET" action="">
            <input type="text" name="search" class="form-control" placeholder="Search name, email..."
                value="<?= sanitize($search) ?>">
            <select name="status" class="form-control" onchange="this.form.submit()">
                <option value="">All Statuses</option>
                <?php foreach (['new','read','replied'] as $st): ?>
                <option value="<?= $st ?>" <?= $filter_status===$st?'selected':'' ?>><?= ucfirst($st) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="prop" class="form-control" onchange="this.form.submit()">
                <option value="">All Properties</option>
                <?php foreach ($prop_options as $op): ?>
                <option value="<?= $op['id'] ?>" <?= $filter_prop===$op['id']?'selected':'' ?>>
                    <?= sanitize($op['title']) ?>
                </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= APP_URL ?>/agent/inquiries.php" class="btn btn-ghost">Reset</a>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3>Inquiries <span class="badge badge-secondary"><?= $total ?></span></h3>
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
                    <th>Message</th>
                    <th>Status</th>
                    <th>Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($inquiries as $inq): ?>
                <tr class="<?= $inq['status']==='new'?'row-highlight':'' ?>">
                    <td>
                        <strong><?= sanitize($inq['sender_name']) ?></strong><br>
                        <a href="mailto:<?= sanitize($inq['sender_email']) ?>" class="text-sm text-muted">
                            <?= sanitize($inq['sender_email']) ?>
                        </a>
                        <?php if ($inq['sender_phone']): ?>
                        <br><a href="tel:<?= sanitize($inq['sender_phone']) ?>" class="text-xs text-muted">
                            <?= sanitize($inq['sender_phone']) ?>
                        </a>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="<?= APP_URL ?>/property.php?id=<?= $inq['prop_id'] ?>">
                            <?= sanitize($inq['prop_title']) ?>
                        </a>
                    </td>
                    <td><?= getStatusBadge($inq['inquiry_type']) ?></td>
                    <td>
                        <div class="msg-preview" title="<?= sanitize($inq['message']) ?>">
                            <?= sanitize(substr($inq['message'], 0, 80)) ?><?= strlen($inq['message'])>80?'…':'' ?>
                        </div>
                    </td>
                    <td><?= getStatusBadge($inq['status']) ?></td>
                    <td class="text-muted text-sm"><?= timeAgo($inq['created_at']) ?></td>
                    <td>
                        <div style="display:flex;gap:6px;flex-wrap:wrap;">
                            <?php if ($inq['status'] === 'new'): ?>
                            <a href="?mark=<?= $inq['id'] ?>&st=read&prop=<?= $filter_prop ?>"
                               class="btn btn-ghost btn-sm">Mark Read</a>
                            <?php endif; ?>
                            <a href="mailto:<?= sanitize($inq['sender_email']) ?>?subject=Re: <?= urlencode($inq['prop_title']) ?>"
                               onclick="markReplied(<?= $inq['id'] ?>)"
                               class="btn btn-primary btn-sm">Reply</a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>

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
            <h3>No inquiries found</h3>
            <p>Inquiries from buyers will appear here.</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function markReplied(id) {
    fetch('?mark='+id+'&st=replied', { method:'GET', credentials:'same-origin' });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
