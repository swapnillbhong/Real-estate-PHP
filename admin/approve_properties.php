<?php
// admin/approve_properties.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin('admin');

// ── Handle approve / reject ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $prop_id = (int)($_POST['prop_id'] ?? 0);
    $action  = $_POST['action'];
    $notes   = trim($_POST['admin_notes'] ?? '');

    if ($prop_id && in_array($action, ['approve','reject'])) {
        $new_status = $action === 'approve' ? 'approved' : 'rejected';
        $pdo->prepare("UPDATE properties SET status=? WHERE id=?")->execute([$new_status, $prop_id]);

        // Fetch property for notification
        $s = $pdo->prepare("SELECT agent_id, title FROM properties WHERE id=?");
        $s->execute([$prop_id]);
        $pp = $s->fetch();

        if ($pp) {
            $msg = $action === 'approve'
                ? "Your property \"{$pp['title']}\" has been approved and is now live."
                : "Your property \"{$pp['title']}\" was rejected. " . ($notes ? "Reason: $notes" : '');
            createNotification($pdo, $pp['agent_id'],
                $action === 'approve' ? 'Property Approved' : 'Property Rejected',
                $msg,
                $action === 'approve' ? 'success' : 'danger',
                APP_URL . '/agent/my_properties.php'
            );
        }

        setFlash('success', 'Property ' . $new_status . '.');
    }
    redirect(APP_URL . '/admin/approve_properties.php');
}

// ── Single property detail mode ────────────────────────────────────────────
$view_id = (int)($_GET['id'] ?? 0);
$detail  = null;
if ($view_id) {
    $s = $pdo->prepare(
        "SELECT p.*, u.name AS agent_name, u.email AS agent_email,
                ap.agency_name, ap.license_no, ap.verified
         FROM properties p JOIN users u ON p.agent_id=u.id
         LEFT JOIN agent_profiles ap ON ap.user_id=u.id
         WHERE p.id=?"
    );
    $s->execute([$view_id]);
    $detail = $s->fetch();
}

// ── List mode ──────────────────────────────────────────────────────────────
$filter_status = $_GET['status'] ?? 'pending';
$search        = trim($_GET['search'] ?? '');

$where  = ['1=1'];
$params = [];

if ($filter_status) { $where[] = "p.status=?"; $params[] = $filter_status; }
if ($search) {
    $where[] = "(p.title LIKE ? OR u.name LIKE ? OR p.city LIKE ?)";
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
}

$wSQL = 'WHERE ' . implode(' AND ', $where);

$page   = max(1, (int)($_GET['page'] ?? 1));
$per    = 15;
$offset = ($page - 1) * $per;

$cnt = $pdo->prepare("SELECT COUNT(*) FROM properties p JOIN users u ON p.agent_id=u.id $wSQL");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$total_pages = max(1, ceil($total / $per));

$stmt = $pdo->prepare(
    "SELECT p.*, u.name AS agent_name
     FROM properties p JOIN users u ON p.agent_id=u.id
     $wSQL ORDER BY p.created_at ASC LIMIT $per OFFSET $offset"
);
$stmt->execute($params);
$properties = $stmt->fetchAll();

$pending_count = (int)$pdo->query("SELECT COUNT(*) FROM properties WHERE status='pending'")->fetchColumn();

$layout       = 'dashboard';
$page_title   = $detail ? 'Review: '.sanitize($detail['title']) : 'Approve Listings';
$current_page = 'approve';
require_once __DIR__ . '/../includes/header.php';
?>
<?php showFlash(); ?>

<?php if ($detail): ?>
<!-- ── DETAIL VIEW ── -->
<div class="card mb-4">
    <div class="card-header">
        <div>
            <h3><?= sanitize($detail['title']) ?></h3>
            <p class="text-muted text-sm">📍 <?= sanitize($detail['city']) ?> &nbsp;·&nbsp;
                Submitted by <strong><?= sanitize($detail['agent_name']) ?></strong>
                <?php if ($detail['agency_name']): ?>(<?= sanitize($detail['agency_name']) ?>)<?php endif; ?>
            </p>
        </div>
        <a href="<?= APP_URL ?>/admin/approve_properties.php" class="btn btn-ghost btn-sm">← Back to List</a>
    </div>
    <div class="card-body">
        <div class="prop-detail-grid">
            <div>
                <!-- Main image -->
                <img src="<?= sanitize(getPropertyImageUrl($detail['main_image'])) ?>"
                     alt="" style="width:100%;border-radius:var(--radius);margin-bottom:12px;max-height:320px;object-fit:cover;">

                <!-- Extra images -->
                <?php $extras = getImagesArray($detail['images']); ?>
                <?php if ($extras): ?>
                <div class="img-preview-row mb-3">
                    <?php foreach ($extras as $ex): ?>
                    <img src="<?= sanitize(getPropertyImageUrl($ex)) ?>" class="img-thumb" alt="">
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- Description -->
                <h4>Description</h4>
                <p class="text-muted"><?= nl2br(sanitize($detail['description'])) ?></p>

                <!-- Amenities -->
                <?php $ams = getAmenitiesArray($detail['amenities']); ?>
                <?php if ($ams): ?>
                <div class="amenities-grid mt-2">
                    <?php foreach ($ams as $am): ?><div class="amenity-item">✓ <?= sanitize($am) ?></div><?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <div>
                <!-- Fact sheet -->
                <div class="card p-3 mb-3">
                    <table class="table table-compact">
                        <tr><th>Price</th><td><?= formatPrice($detail['price'], $detail['listing_type'], $detail['price_period']) ?></td></tr>
                        <tr><th>Type</th><td><?= ucfirst($detail['property_type']) ?></td></tr>
                        <tr><th>Listing</th><td><?= ucfirst($detail['listing_type']) ?></td></tr>
                        <tr><th>City</th><td><?= sanitize($detail['city']) ?></td></tr>
                        <tr><th>Bedrooms</th><td><?= $detail['bedrooms'] ?: '—' ?></td></tr>
                        <tr><th>Bathrooms</th><td><?= $detail['bathrooms'] ?: '—' ?></td></tr>
                        <tr><th>Area</th><td><?= $detail['area_sqft'] ? number_format($detail['area_sqft']).' sqft' : '—' ?></td></tr>
                        <tr><th>Furnishing</th><td><?= ucwords($detail['furnishing'] ?? '') ?></td></tr>
                        <tr><th>Status</th><td><?= getStatusBadge($detail['status']) ?></td></tr>
                        <tr><th>Agent Email</th><td><a href="mailto:<?= sanitize($detail['agent_email']) ?>"><?= sanitize($detail['agent_email']) ?></a></td></tr>
                        <tr><th>License</th><td><?= sanitize($detail['license_no'] ?: '—') ?></td></tr>
                        <tr><th>Verified</th><td><?= $detail['verified'] ? '<span class="badge badge-green">Yes</span>' : '<span class="badge badge-warning">No</span>' ?></td></tr>
                    </table>
                </div>

                <?php if ($detail['status'] === 'pending'): ?>
                <!-- Approve / Reject -->
                <div class="card p-3">
                    <h4 class="mb-2">Decision</h4>
                    <form method="POST">
                        <input type="hidden" name="prop_id" value="<?= $detail['id'] ?>">
                        <div class="form-group">
                            <label class="form-label">Admin Notes <span class="text-muted">(optional — sent to agent on rejection)</span></label>
                            <textarea name="admin_notes" class="form-control" rows="3"
                                placeholder="Reason for rejection, missing info, etc."></textarea>
                        </div>
                        <div style="display:flex;gap:10px;">
                            <button type="submit" name="action" value="approve" class="btn btn-success flex-1"
                                onclick="return confirm('Approve this listing?')">✅ Approve</button>
                            <button type="submit" name="action" value="reject"  class="btn btn-danger flex-1"
                                onclick="return confirm('Reject this listing?')">✗ Reject</button>
                        </div>
                    </form>
                </div>
                <?php else: ?>
                <div class="alert alert-<?= $detail['status']==='approved'?'success':'danger' ?>">
                    This property is already <strong><?= $detail['status'] ?></strong>.
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="prop_id" value="<?= $detail['id'] ?>">
                        <?php if ($detail['status'] === 'rejected'): ?>
                        <button type="submit" name="action" value="approve" class="btn btn-success btn-sm ms-2">Re-Approve</button>
                        <?php endif; ?>
                        <?php if ($detail['status'] === 'approved'): ?>
                        <button type="submit" name="action" value="reject"  class="btn btn-danger  btn-sm ms-2">Revoke</button>
                        <?php endif; ?>
                    </form>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php else: ?>
<!-- ── LIST VIEW ── -->
<div class="card mb-4">
    <div class="card-body">
        <form class="filter-row" method="GET">
            <input type="text" name="search" class="form-control" placeholder="Search..."
                value="<?= sanitize($search) ?>">
            <select name="status" class="form-control" onchange="this.form.submit()">
                <option value="pending"  <?= $filter_status==='pending' ?'selected':'' ?>>Pending (<?= $pending_count ?>)</option>
                <option value="approved" <?= $filter_status==='approved'?'selected':'' ?>>Approved</option>
                <option value="rejected" <?= $filter_status==='rejected'?'selected':'' ?>>Rejected</option>
                <option value=""         <?= $filter_status===''        ?'selected':'' ?>>All</option>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="?" class="btn btn-ghost">Reset</a>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3>Properties <span class="badge badge-secondary"><?= $total ?></span></h3>
    </div>
    <div class="card-body p-0">
        <?php if ($properties): ?>
        <div class="table-wrap">
        <table class="table">
            <thead>
                <tr><th>Property</th><th>Agent</th><th>Type</th><th>Price</th><th>Status</th><th>Submitted</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php foreach ($properties as $p): ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <img src="<?= sanitize(getPropertyImageUrl($p['main_image'])) ?>"
                                 style="width:48px;height:38px;object-fit:cover;border-radius:6px;flex-shrink:0;" alt="">
                            <div>
                                <?= sanitize($p['title']) ?><br>
                                <small class="text-muted">📍 <?= sanitize($p['city']) ?></small>
                            </div>
                        </div>
                    </td>
                    <td><?= sanitize($p['agent_name']) ?></td>
                    <td><?= getPropertyTypeBadge($p['property_type']) ?> <?= getListingBadge($p['listing_type']) ?></td>
                    <td><?= formatPrice($p['price'], $p['listing_type'], $p['price_period']) ?></td>
                    <td><?= getStatusBadge($p['status']) ?></td>
                    <td class="text-muted text-sm"><?= timeAgo($p['created_at']) ?></td>
                    <td>
                        <div style="display:flex;gap:6px;flex-wrap:wrap;">
                            <a href="?id=<?= $p['id'] ?>" class="btn btn-outline btn-sm">Review</a>
                            <?php if ($p['status'] === 'pending'): ?>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="prop_id" value="<?= $p['id'] ?>">
                                <button type="submit" name="action" value="approve" class="btn btn-success btn-sm"
                                    onclick="return confirm('Approve?')">✅</button>
                                <button type="submit" name="action" value="reject"  class="btn btn-danger btn-sm"
                                    onclick="return confirm('Reject?')">✗</button>
                            </form>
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
            <div class="empty-icon">✅</div>
            <h3>No properties to review</h3>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
