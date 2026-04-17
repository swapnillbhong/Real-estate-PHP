<?php
// includes/property_card.php
// Expects: $prop (array from properties JOIN users/agent_profiles)
// Optional: $show_save (bool) — show save/heart button
$show_save = $show_save ?? true;
$is_saved  = ($show_save && isLoggedIn() && isset($_SESSION['role']) && $_SESSION['role']==='buyer')
    ? hasSaved($pdo, $prop['id'], $_SESSION['user_id'])
    : false;
?>
<div class="property-card">
    <a href="<?= APP_URL ?>/property.php?id=<?= $prop['id'] ?>" class="prop-img-wrap">
        <img src="<?= sanitize(getPropertyImageUrl($prop['main_image'])) ?>"
             alt="<?= sanitize($prop['title']) ?>"
             loading="lazy"
             class="prop-img">
        <div class="prop-badges">
            <?= getListingBadge($prop['listing_type']) ?>
            <?= getPropertyTypeBadge($prop['property_type']) ?>
        </div>
        <?php if ($prop['featured']): ?>
        <span class="prop-featured-tag">⭐ Featured</span>
        <?php endif; ?>
        <?php if ($show_save && isLoggedIn() && $_SESSION['role']==='buyer'): ?>
        <button class="save-btn <?= $is_saved?'saved':'' ?>"
            onclick="event.preventDefault(); toggleSave(this, <?= $prop['id'] ?>)"
            title="<?= $is_saved?'Remove from saved':'Save property' ?>">
            <?= $is_saved?'❤️':'🤍' ?>
        </button>
        <?php endif; ?>
    </a>
    <div class="prop-body">
        <div class="prop-price"><?= formatPrice($prop['price'], $prop['listing_type'], $prop['price_period']) ?></div>
        <h3 class="prop-title">
            <a href="<?= APP_URL ?>/property.php?id=<?= $prop['id'] ?>"><?= sanitize($prop['title']) ?></a>
        </h3>
        <p class="prop-location">📍 <?= sanitize($prop['city']) ?></p>
        <div class="prop-meta">
            <?php if ($prop['bedrooms']): ?>
            <span>🛏 <?= $prop['bedrooms'] ?> Bed</span>
            <?php endif; ?>
            <?php if ($prop['bathrooms']): ?>
            <span>🚿 <?= $prop['bathrooms'] ?> Bath</span>
            <?php endif; ?>
            <?php if ($prop['area_sqft']): ?>
            <span>📐 <?= number_format($prop['area_sqft']) ?> sqft</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="prop-footer">
        <div class="prop-agent">
            <?= getAvatarHtml($prop['agent_name'], null, 28) ?>
            <span class="prop-agent-name"><?= sanitize($prop['agency_name'] ?: $prop['agent_name']) ?></span>
        </div>
        <a href="<?= APP_URL ?>/property.php?id=<?= $prop['id'] ?>" class="btn btn-outline btn-sm">View</a>
    </div>
</div>
