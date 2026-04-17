<?php
// property.php — Single Property Detail
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) redirect(APP_URL . '/index.php');

// Fetch property
$stmt = $pdo->prepare(
    "SELECT p.*, u.name AS agent_name, u.email AS agent_email, u.phone AS agent_phone,
            u.avatar AS agent_avatar,
            ap.agency_name, ap.license_no, ap.bio AS agent_bio,
            ap.experience_years, ap.specialization, ap.location AS agent_location, ap.verified
     FROM properties p
     JOIN users u ON p.agent_id = u.id
     LEFT JOIN agent_profiles ap ON ap.user_id = u.id
     WHERE p.id = ? AND (p.status='approved' OR p.agent_id = ?)"
);
$stmt->execute([$id, isLoggedIn() ? $_SESSION['user_id'] : 0]);
$prop = $stmt->fetch();

if (!$prop) {
    http_response_code(404);
    redirect(APP_URL . '/index.php');
}

// Increment views (avoid self-counts from agent)
if (!isLoggedIn() || $_SESSION['user_id'] != $prop['agent_id']) {
    incrementPropertyViews($pdo, $id);
}

// Images / amenities
$extra_images = getImagesArray($prop['images']);
$amenities    = getAmenitiesArray($prop['amenities']);
$all_images   = array_merge(
    $prop['main_image'] ? [$prop['main_image']] : [],
    $extra_images
);

// Saved state
$is_saved = isLoggedIn() && isset($_SESSION['role']) && $_SESSION['role']==='buyer'
    ? hasSaved($pdo, $id, $_SESSION['user_id'])
    : false;

// ── Handle AJAX save/unsave ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_save') {
    header('Content-Type: application/json');
    if (!isLoggedIn() || $_SESSION['role'] !== 'buyer') {
        echo json_encode(['ok'=>false,'message'=>'Login required']);
        exit;
    }
    $uid = $_SESSION['user_id'];
    $check = $pdo->prepare("SELECT id FROM saved_properties WHERE property_id=? AND user_id=?");
    $check->execute([$id, $uid]);
    if ($check->fetchColumn()) {
        $pdo->prepare("DELETE FROM saved_properties WHERE property_id=? AND user_id=?")->execute([$id,$uid]);
        echo json_encode(['ok'=>true,'saved'=>false]);
    } else {
        $pdo->prepare("INSERT INTO saved_properties (property_id,user_id) VALUES (?,?)")->execute([$id,$uid]);
        echo json_encode(['ok'=>true,'saved'=>true]);
    }
    exit;
}

// ── Handle Inquiry Form ──────────────────────────────────────────────────────
$inq_errors  = [];
$inq_success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'inquiry') {
    $sender_name  = trim($_POST['sender_name']  ?? '');
    $sender_email = trim($_POST['sender_email'] ?? '');
    $sender_phone = trim($_POST['sender_phone'] ?? '');
    $message      = trim($_POST['message']      ?? '');
    $inq_type     = in_array($_POST['inquiry_type']??'', ['info','viewing','offer'])
                    ? $_POST['inquiry_type'] : 'info';

    if (empty($sender_name))  $inq_errors[] = 'Name is required.';
    if (empty($sender_email) || !filter_var($sender_email, FILTER_VALIDATE_EMAIL))
                               $inq_errors[] = 'Valid email is required.';
    if (empty($message))      $inq_errors[] = 'Message is required.';

    if (empty($inq_errors)) {
        $user_id_inq = isLoggedIn() ? $_SESSION['user_id'] : null;
        $pdo->prepare(
            "INSERT INTO inquiries (property_id, agent_id, user_id, sender_name, sender_email, sender_phone, message, inquiry_type)
             VALUES (?,?,?,?,?,?,?,?)"
        )->execute([$id, $prop['agent_id'], $user_id_inq, $sender_name, $sender_email, $sender_phone, $message, $inq_type]);

        // Notify agent
        createNotification($pdo, $prop['agent_id'],
            'New Inquiry',
            "$sender_name sent a new $inq_type inquiry on \"{$prop['title']}\".",
            'inquiry',
            APP_URL . '/agent/inquiries.php'
        );

        $inq_success = 'Your inquiry has been sent! The agent will contact you soon.';
    }
}

// ── Similar properties ────────────────────────────────────────────────────────
$similar = $pdo->prepare(
    "SELECT p.*, u.name AS agent_name, ap.agency_name
     FROM properties p
     JOIN users u ON p.agent_id = u.id
     LEFT JOIN agent_profiles ap ON ap.user_id = u.id
     WHERE p.status='approved' AND p.id != ? AND p.property_type=? AND p.city=?
     ORDER BY RAND() LIMIT 3"
);
$similar->execute([$id, $prop['property_type'], $prop['city']]);
$similar_props = $similar->fetchAll();

// Agent other listings
$agent_others = $pdo->prepare(
    "SELECT * FROM properties WHERE agent_id=? AND status='approved' AND id != ? ORDER BY created_at DESC LIMIT 3"
);
$agent_others->execute([$prop['agent_id'], $id]);
$agent_other_list = $agent_others->fetchAll();

$layout     = 'public';
$page_title = $prop['title'];
$current_page = 'browse';
require_once __DIR__ . '/includes/header.php';
?>

<div class="container property-detail-wrap">

    <!-- ── Breadcrumb ── -->
    <nav class="breadcrumb" aria-label="breadcrumb">
        <a href="<?= APP_URL ?>/index.php">Home</a>
        <span>›</span>
        <a href="<?= APP_URL ?>/index.php?view=properties">Browse</a>
        <span>›</span>
        <a href="<?= APP_URL ?>/index.php?view=properties&city=<?= urlencode($prop['city']) ?>"><?= sanitize($prop['city']) ?></a>
        <span>›</span>
        <span><?= sanitize($prop['title']) ?></span>
    </nav>

    <div class="prop-detail-grid">

        <!-- ── LEFT: Images + Info ── -->
        <div class="prop-detail-main">

            <!-- Gallery -->
            <div class="gallery">
                <div class="gallery-main" id="galleryMain">
                    <img id="mainImg"
                         src="<?= sanitize(getPropertyImageUrl($prop['main_image'])) ?>"
                         alt="<?= sanitize($prop['title']) ?>">
                    <div class="gallery-badges">
                        <?= getListingBadge($prop['listing_type']) ?>
                        <?= getPropertyTypeBadge($prop['property_type']) ?>
                        <?php if ($prop['status'] === 'sold'): ?>
                        <span class="badge badge-navy">Sold</span>
                        <?php elseif ($prop['status'] === 'rented'): ?>
                        <span class="badge badge-purple">Rented</span>
                        <?php endif; ?>
                    </div>
                    <?php if (count($all_images) > 1): ?>
                    <div class="gallery-nav">
                        <button onclick="prevImg()" class="gal-btn">‹</button>
                        <span id="galCount">1 / <?= count($all_images) ?></span>
                        <button onclick="nextImg()" class="gal-btn">›</button>
                    </div>
                    <?php endif; ?>
                </div>
                <?php if (count($all_images) > 1): ?>
                <div class="gallery-thumbs">
                    <?php foreach ($all_images as $i => $img): ?>
                    <img src="<?= sanitize(getPropertyImageUrl($img)) ?>"
                         alt="Photo <?= $i+1 ?>"
                         class="thumb <?= $i===0?'active':'' ?>"
                         onclick="setImg(<?= $i ?>)"
                         loading="lazy">
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Title + Price -->
            <div class="prop-detail-header">
                <div>
                    <h1 class="prop-detail-title"><?= sanitize($prop['title']) ?></h1>
                    <p class="prop-detail-location">📍 <?= sanitize($prop['city']) ?><?= $prop['agent_location'] ? ', '.sanitize($prop['agent_location']) : '' ?></p>
                </div>
                <div class="prop-detail-price-wrap">
                    <div class="prop-detail-price"><?= formatPrice($prop['price'], $prop['listing_type'], $prop['price_period']) ?></div>
                    <?php if ($prop['listing_type']==='rent' && $prop['price_period']): ?>
                    <div class="text-muted text-sm"><?= ucfirst($prop['price_period']) ?></div>
                    <?php endif; ?>
                    <?php if (isLoggedIn() && $_SESSION['role']==='buyer'): ?>
                    <button class="save-btn-lg <?= $is_saved?'saved':'' ?>" id="saveBtnMain"
                        onclick="toggleSavePage(<?= $id ?>)">
                        <?= $is_saved ? '❤️ Saved' : '🤍 Save' ?>
                    </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Key Facts -->
            <div class="prop-facts">
                <?php if ($prop['bedrooms']): ?>
                <div class="fact-item"><span class="fact-icon">🛏</span><strong><?= $prop['bedrooms'] ?></strong><span>Bedrooms</span></div>
                <?php endif; ?>
                <?php if ($prop['bathrooms']): ?>
                <div class="fact-item"><span class="fact-icon">🚿</span><strong><?= $prop['bathrooms'] ?></strong><span>Bathrooms</span></div>
                <?php endif; ?>
                <?php if ($prop['area_sqft']): ?>
                <div class="fact-item"><span class="fact-icon">📐</span><strong><?= number_format($prop['area_sqft']) ?></strong><span>Sq Ft</span></div>
                <?php endif; ?>
                <?php if ($prop['furnishing']): ?>
                <div class="fact-item"><span class="fact-icon">🛋️</span><strong><?= ucfirst($prop['furnishing']) ?></strong><span>Furnished</span></div>
                <?php endif; ?>
                <div class="fact-item"><span class="fact-icon">👁</span><strong><?= number_format($prop['views']) ?></strong><span>Views</span></div>
                <div class="fact-item"><span class="fact-icon">📅</span><strong><?= date('d M Y', strtotime($prop['created_at'])) ?></strong><span>Listed</span></div>
            </div>

            <!-- Description -->
            <div class="prop-section">
                <h3>Description</h3>
                <div class="prop-description"><?= nl2br(sanitize($prop['description'])) ?></div>
            </div>

            <!-- Amenities -->
            <?php if ($amenities): ?>
            <div class="prop-section">
                <h3>Amenities</h3>
                <div class="amenities-grid">
                    <?php foreach ($amenities as $am): ?>
                    <div class="amenity-item">✓ <?= sanitize($am) ?></div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Agent Manage Bar (own property) -->
            <?php if (isLoggedIn() && $_SESSION['user_id'] == $prop['agent_id']): ?>
            <div class="prop-section">
                <div class="alert alert-info" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                    <span>This is your listing — Status: <?= getStatusBadge($prop['status']) ?></span>
                    <a href="<?= APP_URL ?>/agent/add_property.php?edit=<?= $id ?>" class="btn btn-outline btn-sm">✏️ Edit</a>
                    <a href="<?= APP_URL ?>/agent/my_properties.php" class="btn btn-ghost btn-sm">← My Properties</a>
                </div>
            </div>
            <?php endif; ?>

            <!-- Similar Properties -->
            <?php if ($similar_props): ?>
            <div class="prop-section">
                <h3>Similar Properties in <?= sanitize($prop['city']) ?></h3>
                <div class="property-grid property-grid-sm">
                    <?php foreach ($similar_props as $prop_s): ?>
                    <?php $prop_t = $prop_s; // alias for card partial ?>
                    <div class="property-card">
                        <a href="<?= APP_URL ?>/property.php?id=<?= $prop_t['id'] ?>" class="prop-img-wrap">
                            <img src="<?= sanitize(getPropertyImageUrl($prop_t['main_image'])) ?>"
                                 alt="<?= sanitize($prop_t['title']) ?>" loading="lazy" class="prop-img">
                            <div class="prop-badges"><?= getListingBadge($prop_t['listing_type']) ?></div>
                        </a>
                        <div class="prop-body">
                            <div class="prop-price"><?= formatPrice($prop_t['price'], $prop_t['listing_type'], $prop_t['price_period']) ?></div>
                            <h3 class="prop-title"><a href="<?= APP_URL ?>/property.php?id=<?= $prop_t['id'] ?>"><?= sanitize($prop_t['title']) ?></a></h3>
                            <p class="prop-location">📍 <?= sanitize($prop_t['city']) ?></p>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

        </div><!-- /.prop-detail-main -->

        <!-- ── RIGHT: Agent Card + Inquiry Form ── -->
        <aside class="prop-detail-sidebar">

            <!-- Agent Card -->
            <div class="card agent-card">
                <div class="agent-card-header">
                    <?= getAvatarHtml($prop['agent_name'], $prop['agent_avatar'], 64) ?>
                    <div>
                        <h4><?= sanitize($prop['agent_name']) ?></h4>
                        <?php if ($prop['agency_name']): ?>
                        <p class="text-muted text-sm"><?= sanitize($prop['agency_name']) ?></p>
                        <?php endif; ?>
                        <?php if ($prop['verified']): ?>
                        <span class="badge badge-green text-xs">✓ Verified</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($prop['agent_bio']): ?>
                <p class="text-sm text-muted mt-2"><?= sanitize($prop['agent_bio']) ?></p>
                <?php endif; ?>
                <div class="agent-meta mt-2">
                    <?php if ($prop['experience_years']): ?>
                    <span>⏱ <?= $prop['experience_years'] ?> yrs experience</span>
                    <?php endif; ?>
                    <?php if ($prop['specialization']): ?>
                    <span>🏷 <?= sanitize($prop['specialization']) ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($prop['agent_phone']): ?>
                <a href="tel:<?= sanitize($prop['agent_phone']) ?>" class="btn btn-success btn-block mt-3">
                    📞 <?= sanitize($prop['agent_phone']) ?>
                </a>
                <?php endif; ?>
                <a href="mailto:<?= sanitize($prop['agent_email']) ?>" class="btn btn-outline btn-block mt-2">
                    ✉️ Email Agent
                </a>

                <?php if ($agent_other_list): ?>
                <div class="mt-3">
                    <p class="text-sm fw-600 mb-1">Other listings by this agent</p>
                    <?php foreach ($agent_other_list as $ao): ?>
                    <a href="<?= APP_URL ?>/property.php?id=<?= $ao['id'] ?>" class="agent-other-listing">
                        <img src="<?= sanitize(getPropertyImageUrl($ao['main_image'])) ?>" alt="">
                        <div>
                            <div class="text-sm fw-600"><?= sanitize($ao['title']) ?></div>
                            <div class="text-xs text-muted"><?= formatPrice($ao['price'], $ao['listing_type'], $ao['price_period']) ?></div>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Inquiry Form -->
            <?php if ($prop['status'] === 'approved'): ?>
            <div class="card inquiry-card mt-3">
                <h4>Send Inquiry</h4>

                <?php if ($inq_success): ?>
                <div class="alert alert-success"><?= sanitize($inq_success) ?></div>
                <?php endif; ?>

                <?php if ($inq_errors): ?>
                <div class="alert alert-danger">
                    <?php foreach ($inq_errors as $e): ?><div><?= sanitize($e) ?></div><?php endforeach; ?>
                </div>
                <?php endif; ?>

                <form method="POST">
                    <input type="hidden" name="action" value="inquiry">

                    <div class="form-group">
                        <label class="form-label">Inquiry Type</label>
                        <select name="inquiry_type" class="form-control">
                            <option value="info">General Information</option>
                            <option value="viewing">Schedule Viewing</option>
                            <option value="offer">Make an Offer</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Your Name *</label>
                        <input type="text" name="sender_name" class="form-control"
                            value="<?= sanitize(isLoggedIn() ? $_SESSION['name'] : ($_POST['sender_name']??'')) ?>"
                            required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email *</label>
                        <input type="email" name="sender_email" class="form-control"
                            value="<?= sanitize(isLoggedIn() ? $_SESSION['email'] : ($_POST['sender_email']??'')) ?>"
                            required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Phone</label>
                        <input type="tel" name="sender_phone" class="form-control"
                            value="<?= sanitize($_POST['sender_phone']??'') ?>"
                            placeholder="+91 98765 43210">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Message *</label>
                        <textarea name="message" class="form-control" rows="4"
                            placeholder="I'm interested in this property. Please contact me."
                            required><?= sanitize($_POST['message'] ?? "I'm interested in this property. Please contact me with details.") ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Send Inquiry</button>
                </form>
            </div>
            <?php endif; ?>

        </aside>
    </div><!-- /.prop-detail-grid -->
</div>

<script>
// Gallery
const images = <?= json_encode(array_map(fn($img) => APP_URL.'/assets/uploads/properties/'.$img, $all_images)) ?>;
let current = 0;
function setImg(i) {
    current = i;
    document.getElementById('mainImg').src = images[i] || '<?= APP_URL ?>/assets/img/no-property.svg';
    document.querySelectorAll('.thumb').forEach((t,idx) => t.classList.toggle('active', idx===i));
    const cnt = document.getElementById('galCount');
    if (cnt) cnt.textContent = (i+1) + ' / ' + images.length;
}
function nextImg() { setImg((current + 1) % images.length); }
function prevImg() { setImg((current - 1 + images.length) % images.length); }

// Save toggle
function toggleSavePage(propId) {
    const btn = document.getElementById('saveBtnMain');
    fetch('', {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: 'action=toggle_save&property_id=' + propId
    })
    .then(r => r.json())
    .then(d => {
        if (d.ok) {
            if (d.saved) {
                btn.textContent = '❤️ Saved';
                btn.classList.add('saved');
            } else {
                btn.textContent = '🤍 Save';
                btn.classList.remove('saved');
            }
        }
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
