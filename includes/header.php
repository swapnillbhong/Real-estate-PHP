<?php
// includes/header.php
// $layout: 'public' | 'dashboard'
$layout       = $layout ?? 'public';
$page_title   = $page_title ?? APP_NAME;
$current_page = $current_page ?? '';
$user_role    = $_SESSION['role'] ?? 'guest';
$unread_count = isLoggedIn() ? getUnreadCount($pdo, $_SESSION['user_id']) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= sanitize($page_title) ?> — <?= APP_NAME ?></title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🏠</text></svg>">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
<script>window.APP_URL = '<?= APP_URL ?>';</script>
</head>
<body class="layout-<?= $layout ?>">

<?php if ($layout === 'public'): ?>
<!-- ===== PUBLIC NAVBAR ===== -->
<nav class="navbar" id="navbar">
    <div class="container nav-inner">
        <a href="<?= APP_URL ?>/index.php" class="brand">
            <span class="brand-icon">🏠</span>
            <span class="brand-name"><?= APP_NAME ?></span>
        </a>
        <ul class="nav-links" id="navMenu">
            <li><a href="<?= APP_URL ?>/index.php" class="nav-link <?= $current_page==='home'?'active':'' ?>">Home</a></li>
            <li><a href="<?= APP_URL ?>/index.php?view=properties" class="nav-link <?= $current_page==='browse'?'active':'' ?>">Browse</a></li>
            <?php if (isLoggedIn()): ?>
                <?php if ($user_role === 'buyer'): ?>
                <li><a href="<?= APP_URL ?>/user/dashboard.php" class="nav-link">Dashboard</a></li>
                <?php elseif ($user_role === 'agent'): ?>
                <li><a href="<?= APP_URL ?>/agent/dashboard.php" class="nav-link">Dashboard</a></li>
                <?php elseif ($user_role === 'admin'): ?>
                <li><a href="<?= APP_URL ?>/admin/dashboard.php" class="nav-link">Admin</a></li>
                <?php endif; ?>
                <li><a href="<?= APP_URL ?>/notifications.php" class="nav-link notif-link">
                    🔔<?php if ($unread_count > 0): ?><span class="notif-dot"><?= $unread_count ?></span><?php endif; ?>
                </a></li>
                <li><a href="<?= APP_URL ?>/auth/logout.php" class="nav-link">Logout</a></li>
            <?php else: ?>
                <li><a href="<?= APP_URL ?>/auth/login.php" class="nav-link">Login</a></li>
                <li><a href="<?= APP_URL ?>/auth/register.php" class="btn btn-primary btn-sm">List Property</a></li>
            <?php endif; ?>
        </ul>
        <button class="nav-toggle" onclick="document.getElementById('navMenu').classList.toggle('open')">☰</button>
    </div>
</nav>

<?php else: ?>
<!-- ===== DASHBOARD LAYOUT ===== -->
<div class="dashboard-wrap">

<!-- Sidebar -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <a href="<?= APP_URL ?>/index.php" class="brand">
            <span class="brand-icon">🏠</span>
            <span class="brand-name"><?= APP_NAME ?></span>
        </a>
    </div>
    <nav class="sidebar-nav">

    <?php if ($user_role === 'buyer'): ?>
        <a href="<?= APP_URL ?>/user/dashboard.php"    class="nav-item <?= $current_page==='dashboard'?'active':'' ?>"><span class="ni">📊</span> Dashboard</a>
        <a href="<?= APP_URL ?>/index.php?view=properties" class="nav-item <?= $current_page==='browse'?'active':'' ?>"><span class="ni">🔍</span> Browse Properties</a>
        <a href="<?= APP_URL ?>/user/saved.php"        class="nav-item <?= $current_page==='saved'?'active':'' ?>"><span class="ni">❤️</span> Saved Properties</a>
        <a href="<?= APP_URL ?>/user/inquiries.php"    class="nav-item <?= $current_page==='inquiries'?'active':'' ?>"><span class="ni">💬</span> My Inquiries</a>
        <a href="<?= APP_URL ?>/user/profile.php"      class="nav-item <?= $current_page==='profile'?'active':'' ?>"><span class="ni">👤</span> My Profile</a>

    <?php elseif ($user_role === 'agent'): ?>
        <a href="<?= APP_URL ?>/agent/dashboard.php"      class="nav-item <?= $current_page==='dashboard'?'active':'' ?>"><span class="ni">📊</span> Dashboard</a>
        <a href="<?= APP_URL ?>/agent/add_property.php"   class="nav-item <?= $current_page==='add_property'?'active':'' ?>"><span class="ni">➕</span> Add Property</a>
        <a href="<?= APP_URL ?>/agent/my_properties.php"  class="nav-item <?= $current_page==='my_properties'?'active':'' ?>"><span class="ni">🏘️</span> My Properties</a>
        <a href="<?= APP_URL ?>/agent/inquiries.php" class="nav-item <?= $current_page==='inquiries'?'active':'' ?>">
            <span class="ni">📩</span> Inquiries
            <?php
            $iq = $pdo->prepare("SELECT COUNT(*) FROM inquiries i JOIN properties p ON i.property_id=p.id WHERE p.agent_id=? AND i.status='new'");
            $iq->execute([$_SESSION['user_id']]);
            $iqc = (int)$iq->fetchColumn();
            if ($iqc > 0) echo '<span class="nav-badge">'.$iqc.'</span>';
            ?>
        </a>
        <a href="<?= APP_URL ?>/agent/profile.php"        class="nav-item <?= $current_page==='profile'?'active':'' ?>"><span class="ni">🏢</span> Agent Profile</a>

    <?php elseif ($user_role === 'admin'): ?>
        <a href="<?= APP_URL ?>/admin/dashboard.php"           class="nav-item <?= $current_page==='dashboard'?'active':'' ?>"><span class="ni">📊</span> Dashboard</a>
        <a href="<?= APP_URL ?>/admin/approve_properties.php"  class="nav-item <?= $current_page==='approve'?'active':'' ?>">
            <span class="ni">✅</span> Approve Listings
            <?php
            $pc = (int)$pdo->query("SELECT COUNT(*) FROM properties WHERE status='pending'")->fetchColumn();
            if ($pc > 0) echo '<span class="nav-badge">'.$pc.'</span>';
            ?>
        </a>
        <a href="<?= APP_URL ?>/admin/users.php"               class="nav-item <?= $current_page==='users'?'active':'' ?>"><span class="ni">👥</span> Users</a>
        <a href="<?= APP_URL ?>/admin/reports.php"             class="nav-item <?= $current_page==='reports'?'active':'' ?>"><span class="ni">📈</span> Reports</a>
    <?php endif; ?>

        <div class="sidebar-divider"></div>
        <a href="<?= APP_URL ?>/notifications.php" class="nav-item <?= $current_page==='notifications'?'active':'' ?>">
            <span class="ni">🔔</span> Notifications
            <?php if ($unread_count > 0): ?><span class="nav-badge"><?= $unread_count ?></span><?php endif; ?>
        </a>
        <a href="<?= APP_URL ?>/auth/logout.php" class="nav-item nav-item-danger"><span class="ni">🚪</span> Logout</a>
    </nav>
</aside>

<!-- Main -->
<div class="dashboard-main">
    <header class="topbar">
        <button class="sidebar-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
        <div class="topbar-title"><?= sanitize($page_title) ?></div>
        <div class="topbar-right">
            <a href="<?= APP_URL ?>/notifications.php" class="notif-bell" title="Notifications">
                🔔 <?php if ($unread_count > 0): ?><span class="notif-dot-top"><?= $unread_count ?></span><?php endif; ?>
            </a>
            <div class="topbar-user">
                <span class="avatar-sm"><?= strtoupper(substr($_SESSION['name'],0,1)) ?></span>
                <span><?= sanitize($_SESSION['name']) ?></span>
                <span class="role-tag"><?= ucfirst($user_role) ?></span>
            </div>
        </div>
    </header>
    <main class="page-content">
<?php endif; ?>
