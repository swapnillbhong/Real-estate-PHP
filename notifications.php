<?php
// notifications.php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
requireLogin();

$uid = $_SESSION['user_id'];

// ── Mark single notification as read (POST from inline button) ──────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_id'])) {
    $mid = (int)$_POST['mark_id'];
    $pdo->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?")
        ->execute([$mid, $uid]);
    // If AJAX, return JSON
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    }
    redirect(APP_URL . '/notifications.php?' . http_build_query(array_diff_key($_GET, ['mark_id'=>''])));
}

// ── Mark all as read ─────────────────────────────────────────────────────────
if (isset($_GET['mark_all'])) {
    $pdo->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")
        ->execute([$uid]);
    setFlash('success', 'All notifications marked as read.');
    redirect(APP_URL . '/notifications.php');
}

// ── Delete a notification ────────────────────────────────────────────────────
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $pdo->prepare("DELETE FROM notifications WHERE id=? AND user_id=?")
        ->execute([(int)$_GET['delete'], $uid]);
    setFlash('success', 'Notification deleted.');
    redirect(APP_URL . '/notifications.php');
}

// ── Filters ──────────────────────────────────────────────────────────────────
$filter  = $_GET['filter'] ?? 'all'; // all | unread | read
$f_type  = $_GET['type']   ?? '';

$where  = ["user_id=?"];
$params = [$uid];

if ($filter === 'unread') { $where[] = "is_read=0"; }
if ($filter === 'read')   { $where[] = "is_read=1"; }
if ($f_type)              { $where[] = "type=?"; $params[] = $f_type; }

$wSQL = 'WHERE ' . implode(' AND ', $where);

// Pagination
$page        = max(1, (int)($_GET['page'] ?? 1));
$per         = 20;
$offset      = ($page - 1) * $per;

$cnt = $pdo->prepare("SELECT COUNT(*) FROM notifications $wSQL");
$cnt->execute($params);
$total       = (int)$cnt->fetchColumn();
$total_pages = max(1, ceil($total / $per));

$stmt = $pdo->prepare("SELECT * FROM notifications $wSQL ORDER BY created_at DESC LIMIT $per OFFSET $offset");
$stmt->execute($params);
$notifications = $stmt->fetchAll();

// Unread counts per type
$type_counts = [];
$tc = $pdo->prepare("SELECT type, COUNT(*) as cnt FROM notifications WHERE user_id=? AND is_read=0 GROUP BY type");
$tc->execute([$uid]);
foreach ($tc->fetchAll() as $r) $type_counts[$r['type']] = $r['cnt'];

$unread_total = array_sum($type_counts);

$layout       = 'dashboard';
$page_title   = 'Notifications';
$current_page = 'notifications';
require_once __DIR__ . '/includes/header.php';
?>
<?php showFlash(); ?>

<!-- Page Header -->
<div class="page-header mb-4">
    <div>
        <h2 class="page-title">Notifications</h2>
        <p class="text-muted">Stay up to date with your account activity.</p>
    </div>
    <?php if ($unread_total > 0): ?>
    <a href="<?= APP_URL ?>/notifications.php?mark_all=1"
       class="btn btn-outline"
       onclick="return confirm('Mark all <?= $unread_total ?> notifications as read?')">
        ✓ Mark All Read
    </a>
    <?php endif; ?>
</div>

<!-- Summary Badges -->
<div class="notif-summary mb-4">
    <?php
    $types = ['info'=>['Info','badge-blue'],'success'=>['Success','badge-green'],'warning'=>['Warning','badge-warning'],'danger'=>['Alert','badge-danger']];
    foreach ($types as $t => [$label, $cls]):
        $count = $type_counts[$t] ?? 0;
        if ($count > 0):
    ?>
    <span class="badge <?= $cls ?>"><?= $label ?>: <?= $count ?> unread</span>
    <?php endif; endforeach; ?>
    <?php if ($unread_total === 0): ?>
    <span class="text-muted text-sm">All caught up — no unread notifications.</span>
    <?php endif; ?>
</div>

<!-- Filter Bar -->
<div class="card mb-4">
    <div class="card-body">
        <form class="filter-row" method="GET">
            <select name="filter" class="form-control" onchange="this.form.submit()">
                <option value="all"    <?= $filter==='all'   ?'selected':'' ?>>All</option>
                <option value="unread" <?= $filter==='unread'?'selected':'' ?>>Unread Only</option>
                <option value="read"   <?= $filter==='read'  ?'selected':'' ?>>Read Only</option>
            </select>
            <select name="type" class="form-control" onchange="this.form.submit()">
                <option value="">All Types</option>
                <?php foreach (['info','success','warning','danger'] as $t): ?>
                <option value="<?= $t ?>" <?= $f_type===$t?'selected':'' ?>><?= ucfirst($t) ?></option>
                <?php endforeach; ?>
            </select>
            <a href="<?= APP_URL ?>/notifications.php" class="btn btn-ghost">Reset</a>
        </form>
    </div>
</div>

<!-- Notifications List -->
<div class="card">
    <div class="card-header">
        <h3>
            <?php if ($filter === 'unread'): ?>Unread
            <?php elseif ($filter === 'read'): ?>Read
            <?php else: ?>All
            <?php endif; ?> Notifications
            <span class="badge badge-secondary"><?= $total ?></span>
        </h3>
    </div>
    <div class="card-body p-0" id="notif-list">

    <?php if ($notifications): ?>
    <?php foreach ($notifications as $n): ?>
    <?php
        $icon_map = ['info'=>'ℹ️','success'=>'✅','warning'=>'⚠️','danger'=>'🚨'];
        $icon = $icon_map[$n['type']] ?? 'ℹ️';
        $is_unread = !$n['is_read'];
    ?>
    <div class="notif-item <?= $is_unread ? 'notif-unread' : '' ?>" id="notif-<?= $n['id'] ?>">
        <div class="notif-icon notif-icon-<?= $n['type'] ?>"><?= $icon ?></div>
        <div class="notif-content">
            <div class="notif-header-row">
                <strong class="notif-title"><?= sanitize($n['title']) ?></strong>
                <span class="notif-time text-xs text-muted"><?= timeAgo($n['created_at']) ?></span>
            </div>
            <p class="notif-message text-sm"><?= sanitize($n['message']) ?></p>
            <div class="notif-actions">
                <?php if (!empty($n['link'])): ?>
                <a href="<?= sanitize($n['link']) ?>" class="btn btn-outline btn-xs">View</a>
                <?php endif; ?>
                <?php if ($is_unread): ?>
                <button class="btn btn-ghost btn-xs mark-read-btn"
                        data-id="<?= $n['id'] ?>">Mark Read</button>
                <?php endif; ?>
                <a href="<?= APP_URL ?>/notifications.php?delete=<?= $n['id'] ?>"
                   class="btn btn-ghost btn-xs text-danger"
                   onclick="return confirm('Delete this notification?')">Delete</a>
            </div>
        </div>
        <?php if ($is_unread): ?>
        <div class="notif-dot-indicator"></div>
        <?php endif; ?>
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
        <div class="empty-icon">🔔</div>
        <h3>No notifications</h3>
        <?php if ($filter !== 'all'): ?>
        <p>No <?= $filter ?> notifications found.</p>
        <a href="<?= APP_URL ?>/notifications.php" class="btn btn-outline">View All</a>
        <?php else: ?>
        <p>You're all caught up! Notifications will appear here when there's activity on your account.</p>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    </div><!-- /.card-body -->
</div><!-- /.card -->

<script>
// AJAX mark-as-read for individual notifications
document.addEventListener('click', function(e) {
    const btn = e.target.closest('.mark-read-btn');
    if (!btn) return;
    e.preventDefault();
    const id   = btn.dataset.id;
    const item = document.getElementById('notif-' + id);

    const fd = new FormData();
    fd.append('mark_id', id);

    fetch(window.APP_URL + '/includes/mark_notif.php', {
        method: 'POST',
        headers: {'X-Requested-With': 'XMLHttpRequest'},
        body: fd
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            if (item) {
                item.classList.remove('notif-unread');
                const dot = item.querySelector('.notif-dot-indicator');
                if (dot) dot.remove();
                btn.remove();
            }
            // Update topbar bell count
            const bells = document.querySelectorAll('.notif-dot, .notif-dot-top');
            bells.forEach(b => {
                const cur = parseInt(b.textContent, 10);
                if (cur > 1) b.textContent = cur - 1;
                else b.remove();
            });
        }
    })
    .catch(() => {
        // Fallback: full page reload
        location.reload();
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
