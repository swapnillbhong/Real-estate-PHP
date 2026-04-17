<?php
// index.php — EstateHub Landing / Browse Page
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

// ── Filter params ──────────────────────────────────────────────────────────
$view         = $_GET['view']          ?? 'home';   // 'home' | 'properties'
$search       = trim($_GET['search']   ?? '');
$listing_type = $_GET['listing_type']  ?? '';       // sale | rent
$property_type= $_GET['property_type'] ?? '';
$city         = $_GET['city']          ?? '';
$min_price    = (int)($_GET['min_price'] ?? 0);
$max_price    = (int)($_GET['max_price'] ?? 0);
$bedrooms     = (int)($_GET['bedrooms'] ?? 0);
$sort         = $_GET['sort']          ?? 'newest'; // newest|price_asc|price_desc|popular

// If any filter is set, switch to browse view
if ($search || $listing_type || $property_type || $city || $min_price || $max_price || $bedrooms) {
    $view = 'properties';
}

// ── Stats (for hero / stats bar) ────────────────────────────────────────────
$total_props    = (int)$pdo->query("SELECT COUNT(*) FROM properties WHERE status='approved'")->fetchColumn();
$total_agents   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='agent' AND status='active'")->fetchColumn();
$total_cities   = (int)$pdo->query("SELECT COUNT(DISTINCT city) FROM properties WHERE status='approved'")->fetchColumn();
$total_sold     = (int)$pdo->query("SELECT COUNT(*) FROM properties WHERE status IN('sold','rented')")->fetchColumn();

// ── Featured Properties (home) ───────────────────────────────────────────────
$featured = $pdo->query(
    "SELECT p.*, u.name AS agent_name, ap.agency_name
     FROM properties p
     JOIN users u ON p.agent_id = u.id
     LEFT JOIN agent_profiles ap ON ap.user_id = u.id
     WHERE p.status='approved' AND p.featured=1
     ORDER BY p.created_at DESC LIMIT 6"
)->fetchAll();

// ── Browse / Search Properties ───────────────────────────────────────────────
$properties = [];
$total_count = 0;
$page   = max(1, (int)($_GET['page'] ?? 1));
$per    = 9;
$offset = ($page - 1) * $per;

if ($view === 'properties') {
    $where  = ["p.status='approved'"];
    $params = [];

    if ($search) {
        $where[]  = "(p.title LIKE ? OR p.city LIKE ? OR p.description LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    if ($listing_type) { $where[] = "p.listing_type=?"; $params[] = $listing_type; }
    if ($property_type){ $where[] = "p.property_type=?"; $params[] = $property_type; }
    if ($city)         { $where[] = "p.city=?";          $params[] = $city; }
    if ($min_price)    { $where[] = "p.price>=?";         $params[] = $min_price; }
    if ($max_price)    { $where[] = "p.price<=?";         $params[] = $max_price; }
    if ($bedrooms)     { $where[] = "p.bedrooms>=?";      $params[] = $bedrooms; }

    $wSQL = 'WHERE ' . implode(' AND ', $where);

    $sortSQL = match($sort) {
        'price_asc'  => 'p.price ASC',
        'price_desc' => 'p.price DESC',
        'popular'    => 'p.views DESC',
        default      => 'p.created_at DESC',
    };

    $cnt = $pdo->prepare("SELECT COUNT(*) FROM properties p $wSQL");
    $cnt->execute($params);
    $total_count = (int)$cnt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT p.*, u.name AS agent_name, ap.agency_name
         FROM properties p
         JOIN users u ON p.agent_id = u.id
         LEFT JOIN agent_profiles ap ON ap.user_id = u.id
         $wSQL ORDER BY $sortSQL LIMIT $per OFFSET $offset"
    );
    $stmt->execute($params);
    $properties = $stmt->fetchAll();
}

$total_pages = $total_count > 0 ? ceil($total_count / $per) : 1;

// ── Page categories (for home grid) ─────────────────────────────────────────
$categories = [
    ['type'=>'apartment', 'icon'=>'🏢', 'label'=>'Apartments'],
    ['type'=>'house',     'icon'=>'🏡', 'label'=>'Houses'],
    ['type'=>'villa',     'icon'=>'🏰', 'label'=>'Villas'],
    ['type'=>'land',      'icon'=>'🌿', 'label'=>'Land'],
    ['type'=>'office',    'icon'=>'🏛️', 'label'=>'Offices'],
    ['type'=>'shop',      'icon'=>'🏪', 'label'=>'Shops'],
];
foreach ($categories as &$cat) {
    $s = $pdo->prepare("SELECT COUNT(*) FROM properties WHERE status='approved' AND property_type=?");
    $s->execute([$cat['type']]);
    $cat['count'] = (int)$s->fetchColumn();
}
unset($cat);

// ── Build query string helper ────────────────────────────────────────────────
function buildQuery(array $extra = [], array $remove = []) {
    $params = $_GET;
    foreach ($remove as $k) unset($params[$k]);
    foreach ($extra  as $k => $v) $params[$k] = $v;
    unset($params['page']); // always reset page unless explicitly set
    return '?' . http_build_query($params);
}

$layout     = 'public';
$page_title = $view === 'properties' ? 'Browse Properties' : 'Home';
$current_page = $view === 'properties' ? 'browse' : 'home';
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($view === 'home'): ?>

<!-- ===== HERO ===== -->
<section class="hero">
    <div class="container hero-content">
        <h1><?= APP_TAGLINE ?></h1>
        <p>Search from thousands of verified properties — buy, sell, or rent across India's top cities.</p>

        <form class="hero-search" method="GET" action="<?= APP_URL ?>/index.php">
            <input type="hidden" name="view" value="properties">
            <div class="hero-search-tabs">
                <button type="button" class="hs-tab active" onclick="setListingType('', this)">All</button>
                <button type="button" class="hs-tab" onclick="setListingType('sale', this)">Buy</button>
                <button type="button" class="hs-tab" onclick="setListingType('rent', this)">Rent</button>
            </div>
            <input type="hidden" name="listing_type" id="hs_listing_type" value="">
            <div class="hero-search-bar">
                <input type="text" name="search" class="hs-input"
                    placeholder="Search by city, locality or property name..."
                    value="<?= sanitize($search) ?>">
                <select name="property_type" class="hs-select">
                    <option value="">All Types</option>
                    <?php foreach (getPropertyTypes() as $pt): ?>
                    <option value="<?= $pt ?>"><?= ucfirst($pt) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="city" class="hs-select">
                    <option value="">All Cities</option>
                    <?php foreach (getCities() as $c): ?>
                    <option value="<?= $c ?>"><?= $c ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-gold">Search</button>
            </div>
        </form>
    </div>
</section>

<!-- ===== STATS BAR ===== -->
<section class="stats-bar">
    <div class="container stats-grid">
        <div class="stat-item"><strong><?= number_format($total_props) ?>+</strong><span>Properties Listed</span></div>
        <div class="stat-item"><strong><?= number_format($total_agents) ?>+</strong><span>Verified Agents</span></div>
        <div class="stat-item"><strong><?= number_format($total_cities) ?>+</strong><span>Cities Covered</span></div>
        <div class="stat-item"><strong><?= number_format($total_sold) ?>+</strong><span>Deals Closed</span></div>
    </div>
</section>

<!-- ===== CATEGORIES ===== -->
<section class="section">
    <div class="container">
        <div class="section-header">
            <h2>Browse by Type</h2>
            <a href="<?= APP_URL ?>/index.php?view=properties" class="btn btn-outline btn-sm">View All</a>
        </div>
        <div class="category-grid">
            <?php foreach ($categories as $cat): ?>
            <a href="<?= APP_URL ?>/index.php?view=properties&property_type=<?= $cat['type'] ?>" class="category-card">
                <span class="cat-icon"><?= $cat['icon'] ?></span>
                <span class="cat-label"><?= $cat['label'] ?></span>
                <span class="cat-count"><?= $cat['count'] ?> listings</span>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ===== FEATURED PROPERTIES ===== -->
<section class="section section-alt">
    <div class="container">
        <div class="section-header">
            <h2>Featured Properties</h2>
            <a href="<?= APP_URL ?>/index.php?view=properties" class="btn btn-outline btn-sm">Browse All</a>
        </div>
        <?php if ($featured): ?>
        <div class="property-grid">
            <?php foreach ($featured as $prop): ?>
            <?php include __DIR__ . '/includes/property_card.php'; ?>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="empty-state">
            <div class="empty-icon">🏘️</div>
            <h3>No featured listings yet</h3>
            <p>Check back soon — new properties are added daily.</p>
            <?php if (!isLoggedIn()): ?>
            <a href="<?= APP_URL ?>/auth/register.php?role=agent" class="btn btn-primary">List a Property</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</section>

<!-- ===== CTA BANNER ===== -->
<?php if (!isLoggedIn()): ?>
<section class="cta-banner">
    <div class="container cta-inner">
        <div>
            <h2>Are you a Real Estate Agent?</h2>
            <p>List your properties for free and reach thousands of buyers and renters.</p>
        </div>
        <div class="cta-btns">
            <a href="<?= APP_URL ?>/auth/register.php?role=agent" class="btn btn-gold btn-lg">Start Listing Free</a>
            <a href="<?= APP_URL ?>/auth/login.php" class="btn btn-outline text-white btn-lg">Sign In</a>
        </div>
    </div>
</section>
<?php endif; ?>

<script>
function setListingType(val, btn) {
    document.getElementById('hs_listing_type').value = val;
    document.querySelectorAll('.hs-tab').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
}
</script>

<?php else: /* ===== BROWSE / SEARCH VIEW ===== */ ?>

<section class="section">
    <div class="container">

        <!-- Filter Bar -->
        <form class="filter-bar" method="GET" action="<?= APP_URL ?>/index.php">
            <input type="hidden" name="view" value="properties">
            <div class="filter-row">
                <input type="text" name="search" class="form-control" placeholder="Search..." value="<?= sanitize($search) ?>">
                <select name="listing_type" class="form-control">
                    <option value="">All Types</option>
                    <option value="sale" <?= $listing_type==='sale'?'selected':'' ?>>For Sale</option>
                    <option value="rent" <?= $listing_type==='rent'?'selected':'' ?>>For Rent</option>
                </select>
                <select name="property_type" class="form-control">
                    <option value="">All Categories</option>
                    <?php foreach (getPropertyTypes() as $pt): ?>
                    <option value="<?= $pt ?>" <?= $property_type===$pt?'selected':'' ?>><?= ucfirst($pt) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="city" class="form-control">
                    <option value="">All Cities</option>
                    <?php foreach (getCities() as $c): ?>
                    <option value="<?= $c ?>" <?= $city===$c?'selected':'' ?>><?= $c ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="bedrooms" class="form-control">
                    <option value="">Bedrooms</option>
                    <?php foreach ([1,2,3,4,5] as $b): ?>
                    <option value="<?= $b ?>" <?= $bedrooms===$b?'selected':'' ?>><?= $b ?>+ BHK</option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="<?= APP_URL ?>/index.php?view=properties" class="btn btn-ghost">Reset</a>
            </div>
            <div class="filter-row filter-row-2">
                <div class="filter-price">
                    <input type="number" name="min_price" class="form-control" placeholder="Min Price ₹"
                        value="<?= $min_price ?: '' ?>">
                    <span class="text-muted">—</span>
                    <input type="number" name="max_price" class="form-control" placeholder="Max Price ₹"
                        value="<?= $max_price ?: '' ?>">
                </div>
                <div class="filter-sort">
                    <label class="form-label mb-0 me-2">Sort:</label>
                    <select name="sort" class="form-control" onchange="this.form.submit()">
                        <option value="newest"     <?= $sort==='newest'?'selected':'' ?>>Newest</option>
                        <option value="price_asc"  <?= $sort==='price_asc'?'selected':'' ?>>Price: Low to High</option>
                        <option value="price_desc" <?= $sort==='price_desc'?'selected':'' ?>>Price: High to Low</option>
                        <option value="popular"    <?= $sort==='popular'?'selected':'' ?>>Most Viewed</option>
                    </select>
                </div>
            </div>
        </form>

        <!-- Results Header -->
        <div class="results-header">
            <p class="text-muted">
                <?= number_format($total_count) ?> propert<?= $total_count===1?'y':'ies'?> found
                <?php if ($search): ?> for "<strong><?= sanitize($search) ?></strong>"<?php endif; ?>
            </p>
        </div>

        <!-- Property Grid -->
        <?php if ($properties): ?>
        <div class="property-grid">
            <?php foreach ($properties as $prop): ?>
            <?php include __DIR__ . '/includes/property_card.php'; ?>
            <?php endforeach; ?>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?>
            <a href="<?= buildQuery(['page' => $page-1]) ?>" class="page-btn">← Prev</a>
            <?php endif; ?>
            <?php for ($p = max(1,$page-2); $p <= min($total_pages, $page+2); $p++): ?>
            <a href="<?= buildQuery(['page' => $p]) ?>" class="page-btn <?= $p===$page?'active':'' ?>"><?= $p ?></a>
            <?php endfor; ?>
            <?php if ($page < $total_pages): ?>
            <a href="<?= buildQuery(['page' => $page+1]) ?>" class="page-btn">Next →</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php else: ?>
        <div class="empty-state">
            <div class="empty-icon">🔍</div>
            <h3>No properties found</h3>
            <p>Try adjusting your search filters.</p>
            <a href="<?= APP_URL ?>/index.php?view=properties" class="btn btn-primary">Clear Filters</a>
        </div>
        <?php endif; ?>

    </div>
</section>

<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
