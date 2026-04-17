<?php
// admin/users.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin('admin');

// ── Actions ────────────────────────────────────────────────────────────────
if (isset($_GET['action']) && isset($_GET['uid'])) {
    $target_id = (int)$_GET['uid'];
    $action    = $_GET['action'];

    // Prevent self-modification
    if ($target_id === (int)$_SESSION['user_id']) {
        setFlash('danger', 'You cannot modify your own account from here.');
        redirect(APP_URL . '/admin/users.php');
    }

    $status_map = ['ban'=>'banned','activate'=>'active','deactivate'=>'inactive'];
    if (isset($status_map[$action])) {
        $pdo->prepare("UPDATE users SET status=? WHERE id=?")->execute([$status_map[$action], $target_id]);
        setFlash('success', 'User status updated to ' . $status_map[$action] . '.');
    } elseif ($action === 'verify_agent') {
        $pdo->prepare("UPDATE agent_profiles SET verified=1 WHERE user_id=?")->execute([$target_id]);
        createNotification($pdo, $target_id, 'Agent Verified',
            'Congratulations! Your agent profile has been verified.', 'success',
            APP_URL . '/agent/profile.php');
        setFlash('success', 'Agent verified.');
    } elseif ($action === 'delete') {
        // Soft-delete by banning (keep data integrity)
        $pdo->prepare("UPDATE users SET status='banned' WHERE id=? AND role!='admin'")->execute([$target_id]);
        setFlash('success', 'User banned.');
    }
    redirect(APP_URL . '/admin/users.php');
}

// ── Filters ────────────────────────────────────────────────────────────────
$filter_role   = $_GET['role']   ?? '';
$filter_status = $_GET['status'] ?? '';
$search        = trim($_GET['search'] ?? '');

$where  = ["role != 'admin'"];
$params = [];

if ($filter_role)   { $where[] = "role=?";   $params[] = $filter_role; }
if ($filter_status) { $where[] = "status=?"; $params[] = $filter_status; }
if ($search) {
    $where[]  = "(name LIKE ? OR email LIKE ?)";
    $params[] = "%$search%"; $params[] = "%$search%";
}

$wSQL = 'WHERE ' . implode(' AND ', $where);

$page   = max(1, (int)($_GET['page'] ?? 1));
$per    = 20;
$offset = ($page - 1) * $per;

$cnt = $pdo->prepare("SELECT COUNT(*) FROM users $wSQL");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$total_pages = max(1, ceil($total / $per));

$stmt = $pdo->prepare(
    "SELECT u.*, ap.agency_name, ap.verified
     FROM users u
     LEFT JOIN agent_profiles ap ON ap.user_id = u.id
     $wSQL ORDER BY u.created_at DESC LIMIT $per OFFSET $offset"
);
$stmt->execute($params);
$users = $stmt->fetchAll();

$layout       = 'dashboard';
$page_title   = 'Manage Users';
$current_page = 'users';
require_once __DIR__ . '/../includes/header.php';
?>
<?php showFlash(); ?>

<!-- Filter -->
<div class="card mb-4">
    <div class="card-body">
        <form class="filter-row" method="GET">
            <input type="text" name="search" class="form-control"
                placeholder="Search name or email..." value="<?= sanitize($search) ?>">
            <select name="role" class="form-control" onchange="this.form.submit()">
                <option value="">All Roles</option>
                <option value="buyer" <?= $filter_role==='buyer'?'selected':'' ?>>Buyers</option>
                <option value="agent" <?= $filter_role==='agent'?'selected':'' ?>>Agents</option>
            </select>
            <select name="status" class="form-control" onchange="this.form.submit()">
                <option value="">All Statuses</option>
                <option value="active"   <?= $filter_status==='active'  ?'selected':'' ?>>Active</option>
                <option value="inactive" <?= $filter_status==='inactive'?'selected':'' ?>>Inactive</option>
                <option value="banned"   <?= $filter_status==='banned'  ?'selected':'' ?>>Banned</option>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="?" class="btn btn-ghost">Reset</a>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3>Users <span class="badge badge-secondary"><?= $total ?></span></h3>
    </div>
    <div class="card-body p-0">
        <?php if ($users): ?>
        <div class="table-wrap">
        <table class="table">
            <thead>
                <tr><th>User</th><th>Role</th><th>Agency / Extra</th><th>Status</th><th>Joined</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <?= getAvatarHtml($u['name'], $u['avatar'], 36) ?>
                            <div>
                                <strong><?= sanitize($u['name']) ?></strong><br>
                                <a href="mailto:<?= sanitize($u['email']) ?>" class="text-muted text-sm">
                                    <?= sanitize($u['email']) ?>
                                </a>
                                <?php if ($u['phone']): ?>
                                <br><small class="text-muted"><?= sanitize($u['phone']) ?></small>
                                <?php endif; ?>
                            </div>
                        </div>
                    </td>
                    <td><?= getStatusBadge($u['role']) ?></td>
                    <td>
                        <?php if ($u['role'] === 'agent'): ?>
                            <?= sanitize($u['agency_name'] ?: '—') ?><br>
                            <?php if ($u['verified']): ?>
                            <span class="badge badge-green text-xs">✓ Verified</span>
                            <?php else: ?>
                            <a href="?action=verify_agent&uid=<?= $u['id'] ?>"
                               onclick="return confirm('Verify this agent?')"
                               class="btn btn-ghost btn-sm">Verify</a>
                            <?php endif; ?>
                        <?php else: ?>
                        —
                        <?php endif; ?>
                    </td>
                    <td><?= getStatusBadge($u['status']) ?></td>
                    <td class="text-muted text-sm"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                    <td>
                        <div style="display:flex;gap:6px;flex-wrap:wrap;">
                            <?php if ($u['status'] !== 'active'): ?>
                            <a href="?action=activate&uid=<?= $u['id'] ?>"
                               onclick="return confirm('Activate this user?')"
                               class="btn btn-success btn-sm">Activate</a>
                            <?php else: ?>
                            <a href="?action=deactivate&uid=<?= $u['id'] ?>"
                               onclick="return confirm('Deactivate?')"
                               class="btn btn-ghost btn-sm">Deactivate</a>
                            <?php endif; ?>
                            <?php if ($u['status'] !== 'banned'): ?>
                            <a href="?action=ban&uid=<?= $u['id'] ?>"
                               onclick="return confirm('Ban this user?')"
                               class="btn btn-danger btn-sm">Ban</a>
                            <?php endif; ?>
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
            <div class="empty-icon">👥</div>
            <h3>No users found</h3>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
