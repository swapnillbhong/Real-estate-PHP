<?php
// agent/my_properties.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin('agent');

$uid = $_SESSION['user_id'];

// ── Handle delete ─────────────────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $del_id = (int)$_GET['delete'];
    $s = $pdo->prepare("SELECT main_image, images FROM properties WHERE id=? AND agent_id=?");
    $s->execute([$del_id, $uid]);
    $del = $s->fetch();
    if ($del) {
        // Delete images
        if ($del['main_image'] && file_exists(PROP_IMG_PATH . $del['main_image']))
            @unlink(PROP_IMG_PATH . $del['main_image']);
        foreach (getImagesArray($del['images']) as $img)
            if (file_exists(PROP_IMG_PATH . $img)) @unlink(PROP_IMG_PATH . $img);

        $pdo->prepare("DELETE FROM properties WHERE id=? AND agent_id=?")->execute([$del_id, $uid]);
        setFlash('success', 'Property deleted.');
    }
    redirect(APP_URL . '/agent/my_properties.php');
}

// ── Handle status change ───────────────────────────────────────────────────
if (isset($_GET['mark_sold']) || isset($_GET['mark_rented'])) {
    $mark_id  = (int)($_GET['mark_sold'] ?? $_GET['mark_rented'] ?? 0);
    $new_status = isset($_GET['mark_sold']) ? 'sold' : 'rented';
    $pdo->prepare("UPDATE properties SET status=? WHERE id=? AND agent_id=?")->execute([$new_status, $mark_id, $uid]);
    setFlash('success', 'Property marked as ' . $new_status . '.');
    redirect(APP_URL . '/agent/my_properties.php');
}

// ── Filters ────────────────────────────────────────────────────────────────
$filter_status = $_GET['status'] ?? '';
$filter_type   = $_GET['property_type'] ?? '';
$search        = trim($_GET['search'] ?? '');

$where  = ["agent_id=?"];
$params = [$uid];

if ($filter_status) { $where[] = "status=?";        $params[] = $filter_status; }
if ($filter_type)   { $where[] = "property_type=?"; $params[] = $filter_type; }
if ($search)        { $where[] = "(title LIKE ? OR city LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }

$wSQL = 'WHERE ' . implode(' AND ', $where);

$page    = max(1, (int)($_GET['page'] ?? 1));
$per     = 12;
$offset  = ($page - 1) * $per;

$cnt = $pdo->prepare("SELECT COUNT(*) FROM properties $wSQL");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$total_pages = max(1, ceil($total / $per));

$stmt = $pdo->prepare("SELECT * FROM properties $wSQL ORDER BY created_at DESC LIMIT $per OFFSET $offset");
$stmt->execute($params);
$properties = $stmt->fetchAll();

$layout       = 'dashboard';
$page_title   = 'My Properties';
$current_page = 'my_properties';
require_once __DIR__ . '/../includes/header.php';
?>
<?php showFlash(); ?>

<!-- Filter Bar -->
<div class="card mb-4">
    <div class="card-body">
        <form class="filter-row" method="GET" action="">
            <input type="text" name="search" class="form-control" placeholder="Search..."
                value="<?= sanitize($search) ?>">
            <select name="status" class="form-control" onchange="this.form.submit()">
                <option value="">All Statuses</option>
                <?php foreach (['pending','approved','rejected','draft','sold','rented'] as $st): ?>
                <option value="<?= $st ?>" <?= $filter_status===$st?'selected':'' ?>><?= ucfirst($st) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="property_type" class="form-control" onchange="this.form.submit()">
                <option value="">All Types</option>
                <?php foreach (getPropertyTypes() as $pt): ?>
                <option value="<?= $pt ?>" <?= $filter_type===$pt?'selected':'' ?>><?= ucfirst($pt) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= APP_URL ?>/agent/my_properties.php" class="btn btn-ghost">Reset</a>
            <a href="<?= APP_URL ?>/agent/add_property.php" class="btn btn-gold">➕ Add New</a>
        </form>
    </div>
</div>

<!-- Results -->
<div class="card">
    <div class="card-header">
        <h3>My Properties <span class="badge badge-secondary"><?= $total ?></span></h3>
    </div>
    <div class="card-body p-0">
        <?php if ($properties): ?>
        <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Property</th>
                    <th>Type / Listing</th>
                    <th>Price</th>
                    <th>Status</th>
                    <th>Views</th>
                    <th>Listed</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($properties as $p): ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <img src="<?= sanitize(getPropertyImageUrl($p['main_image'])) ?>"
                                 alt="" style="width:52px;height:40px;object-fit:cover;border-radius:6px;flex-shrink:0;">
                            <div>
                                <a href="<?= APP_URL ?>/property.php?id=<?= $p['id'] ?>" target="_blank">
                                    <?= sanitize($p['title']) ?>
                                </a><br>
                                <small class="text-muted">📍 <?= sanitize($p['city']) ?></small>
                            </div>
                        </div>
                    </td>
                    <td>
                        <?= getPropertyTypeBadge($p['property_type']) ?>
                        <?= getListingBadge($p['listing_type']) ?>
                    </td>
                    <td><?= formatPrice($p['price'], $p['listing_type'], $p['price_period']) ?></td>
                    <td><?= getStatusBadge($p['status']) ?></td>
                    <td><?= number_format($p['views']) ?></td>
                    <td class="text-muted text-sm"><?= date('d M Y', strtotime($p['created_at'])) ?></td>
                    <td>
                        <div style="display:flex;gap:6px;flex-wrap:wrap;">
                            <a href="<?= APP_URL ?>/agent/add_property.php?edit=<?= $p['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                            <?php if ($p['status'] === 'approved'): ?>
                            <a href="?mark_sold=<?= $p['id'] ?>" class="btn btn-ghost btn-sm"
                                onclick="return confirm('Mark as Sold?')">Sold</a>
                            <a href="?mark_rented=<?= $p['id'] ?>" class="btn btn-ghost btn-sm"
                                onclick="return confirm('Mark as Rented?')">Rented</a>
                            <?php endif; ?>
                            <a href="?delete=<?= $p['id'] ?>" class="btn btn-danger btn-sm"
                                onclick="return confirm('Delete this property? This cannot be undone.')">Delete</a>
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
            <div class="empty-icon">🏘️</div>
            <h3>No properties found</h3>
            <p>Try adjusting your filters, or add your first listing.</p>
            <a href="<?= APP_URL ?>/agent/add_property.php" class="btn btn-primary">Add New Property</a>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
