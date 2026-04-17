<?php
// user/saved.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin('buyer');

$uid = $_SESSION['user_id'];

// ── AJAX toggle save (remove) ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'unsave') {
    header('Content-Type: application/json');
    $pid = (int)($_POST['property_id'] ?? 0);
    $pdo->prepare("DELETE FROM saved_properties WHERE user_id=? AND property_id=?")->execute([$uid, $pid]);
    echo json_encode(['ok' => true]);
    exit;
}

// ── Pagination ─────────────────────────────────────────────────────────────
$page   = max(1, (int)($_GET['page'] ?? 1));
$per    = 9;
$offset = ($page - 1) * $per;

$cnt = $pdo->prepare("SELECT COUNT(*) FROM saved_properties WHERE user_id=?");
$cnt->execute([$uid]);
$total = (int)$cnt->fetchColumn();
$total_pages = max(1, ceil($total / $per));

$stmt = $pdo->prepare(
    "SELECT p.*, u.name AS agent_name, ap.agency_name
     FROM saved_properties sp
     JOIN properties p ON sp.property_id = p.id
     JOIN users u ON p.agent_id = u.id
     LEFT JOIN agent_profiles ap ON ap.user_id = u.id
     WHERE sp.user_id=?
     ORDER BY sp.created_at DESC
     LIMIT $per OFFSET $offset"
);
$stmt->execute([$uid]);
$properties = $stmt->fetchAll();

$layout       = 'dashboard';
$page_title   = 'Saved Properties';
$current_page = 'saved';
require_once __DIR__ . '/../includes/header.php';
?>
<?php showFlash(); ?>

<div class="card-header mb-4" style="background:none;border:none;padding:0;">
    <h3>Saved Properties <span class="badge badge-secondary"><?= $total ?></span></h3>
    <a href="<?= APP_URL ?>/index.php?view=properties" class="btn btn-outline btn-sm">Browse More</a>
</div>

<?php if ($properties): ?>
<div class="property-grid" id="savedGrid">
    <?php foreach ($properties as $prop): ?>
    <div class="property-card" id="saved_card_<?= $prop['id'] ?>">
        <a href="<?= APP_URL ?>/property.php?id=<?= $prop['id'] ?>" class="prop-img-wrap">
            <img src="<?= sanitize(getPropertyImageUrl($prop['main_image'])) ?>"
                 alt="<?= sanitize($prop['title']) ?>" loading="lazy" class="prop-img">
            <div class="prop-badges">
                <?= getListingBadge($prop['listing_type']) ?>
                <?= getPropertyTypeBadge($prop['property_type']) ?>
            </div>
            <button class="save-btn saved"
                onclick="event.preventDefault(); unsaveProperty(<?= $prop['id'] ?>)"
                title="Remove from saved">❤️</button>
        </a>
        <div class="prop-body">
            <div class="prop-price"><?= formatPrice($prop['price'], $prop['listing_type'], $prop['price_period']) ?></div>
            <h3 class="prop-title">
                <a href="<?= APP_URL ?>/property.php?id=<?= $prop['id'] ?>"><?= sanitize($prop['title']) ?></a>
            </h3>
            <p class="prop-location">📍 <?= sanitize($prop['city']) ?></p>
            <div class="prop-meta">
                <?php if ($prop['bedrooms']): ?><span>🛏 <?= $prop['bedrooms'] ?></span><?php endif; ?>
                <?php if ($prop['bathrooms']): ?><span>🚿 <?= $prop['bathrooms'] ?></span><?php endif; ?>
                <?php if ($prop['area_sqft']): ?><span>📐 <?= number_format($prop['area_sqft']) ?> sqft</span><?php endif; ?>
            </div>
            <?php if ($prop['status'] !== 'approved'): ?>
            <div class="mt-1"><?= getStatusBadge($prop['status']) ?> <small class="text-muted">— no longer available</small></div>
            <?php endif; ?>
        </div>
        <div class="prop-footer">
            <div class="prop-agent">
                <?= getAvatarHtml($prop['agent_name'], null, 28) ?>
                <span class="prop-agent-name"><?= sanitize($prop['agency_name'] ?: $prop['agent_name']) ?></span>
            </div>
            <a href="<?= APP_URL ?>/property.php?id=<?= $prop['id'] ?>" class="btn btn-outline btn-sm">View</a>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<?php if ($total_pages > 1): ?>
<div class="pagination mt-4">
    <?php if ($page > 1): ?>
    <a href="?page=<?= $page-1 ?>" class="page-btn">← Prev</a>
    <?php endif; ?>
    <?php for ($p = max(1,$page-2); $p <= min($total_pages,$page+2); $p++): ?>
    <a href="?page=<?= $p ?>" class="page-btn <?= $p===$page?'active':'' ?>"><?= $p ?></a>
    <?php endfor; ?>
    <?php if ($page < $total_pages): ?>
    <a href="?page=<?= $page+1 ?>" class="page-btn">Next →</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php else: ?>
<div class="empty-state py-5">
    <div class="empty-icon">❤️</div>
    <h3>No saved properties yet</h3>
    <p>Heart a property while browsing to save it here.</p>
    <a href="<?= APP_URL ?>/index.php?view=properties" class="btn btn-primary">Browse Properties</a>
</div>
<?php endif; ?>

<script>
function unsaveProperty(propId) {
    if (!confirm('Remove from saved?')) return;
    const fd = new FormData();
    fd.append('action', 'unsave');
    fd.append('property_id', propId);
    fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                const card = document.getElementById('saved_card_' + propId);
                if (card) {
                    card.style.opacity = '0';
                    card.style.transform = 'scale(.95)';
                    card.style.transition = '.3s';
                    setTimeout(() => card.remove(), 300);
                }
            }
        });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
