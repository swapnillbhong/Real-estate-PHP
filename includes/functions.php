<?php
// =============================================
// EstateHub — Helper Functions
// =============================================

function sanitize($d) { return htmlspecialchars(strip_tags(trim($d ?? ''))); }

function redirect($url) { header("Location: $url"); exit(); }

function isLoggedIn() { return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']); }

function requireLogin($role = null) {
    if (!isLoggedIn()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
        redirect(APP_URL . '/auth/login.php');
    }
    if ($role !== null) {
        $roles = is_array($role) ? $role : [$role];
        if (!in_array($_SESSION['role'], $roles)) {
            redirect(APP_URL . '/?error=unauthorized');
        }
    }
}

function getCurrentUser($pdo) {
    if (!isLoggedIn()) return null;
    $s = $pdo->prepare("SELECT * FROM users WHERE id=?");
    $s->execute([$_SESSION['user_id']]);
    return $s->fetch();
}

function setFlash($type, $msg) { $_SESSION['flash'] = ['type'=>$type,'message'=>$msg]; }

function getFlash() {
    if (isset($_SESSION['flash'])) { $f=$_SESSION['flash']; unset($_SESSION['flash']); return $f; }
    return null;
}

function showFlash() {
    $f = getFlash();
    if ($f) {
        echo '<div class="alert alert-'.$f['type'].'" id="flash-msg">';
        echo '<span>'.htmlspecialchars($f['message']).'</span>';
        echo '<button onclick="this.parentElement.remove()" class="alert-close">&times;</button>';
        echo '</div>';
    }
}

function getUnreadCount($pdo, $user_id) {
    $s = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
    $s->execute([$user_id]);
    return (int)$s->fetchColumn();
}

function createNotification($pdo, $user_id, $title, $message, $type='info', $link='') {
    $pdo->prepare("INSERT INTO notifications (user_id,title,message,type,link) VALUES (?,?,?,?,?)")
        ->execute([$user_id, $title, $message, $type, $link]);
}

function timeAgo($dt) {
    $diff = time() - strtotime($dt);
    if ($diff < 60)     return 'Just now';
    if ($diff < 3600)   return floor($diff/60).' min ago';
    if ($diff < 86400)  return floor($diff/3600).' hr ago';
    if ($diff < 604800) return floor($diff/86400).' days ago';
    return date('d M Y', strtotime($dt));
}

function formatPrice($price, $listing_type = 'sale', $period = 'total') {
    $sym = '₹';
    $fmt = $sym . number_format($price);
    if ($listing_type === 'rent') {
        $suffix = ['monthly'=>'/mo','yearly'=>'/yr','total'=>''][$period] ?? '/mo';
        return $fmt . $suffix;
    }
    return $fmt;
}

function getListingBadge($type) {
    return $type === 'rent'
        ? '<span class="badge badge-gold">For Rent</span>'
        : '<span class="badge badge-navy">For Sale</span>';
}

function getPropertyTypeBadge($type) {
    $map = [
        'apartment' => ['Apartment',  'badge-blue'],
        'house'     => ['House',      'badge-green'],
        'villa'     => ['Villa',      'badge-purple'],
        'land'      => ['Land',       'badge-orange'],
        'office'    => ['Office',     'badge-teal'],
        'shop'      => ['Shop',       'badge-warning'],
        'warehouse' => ['Warehouse',  'badge-secondary'],
    ];
    $label = $map[$type][0] ?? ucfirst($type);
    $cls   = $map[$type][1] ?? 'badge-secondary';
    return '<span class="badge '.$cls.'">'.$label.'</span>';
}

function getStatusBadge($status) {
    $map = [
        'pending'   => ['Pending',   'badge-warning'],
        'approved'  => ['Approved',  'badge-green'],
        'rejected'  => ['Rejected',  'badge-danger'],
        'sold'      => ['Sold',      'badge-navy'],
        'rented'    => ['Rented',    'badge-purple'],
        'draft'     => ['Draft',     'badge-secondary'],
        'active'    => ['Active',    'badge-green'],
        'inactive'  => ['Inactive',  'badge-secondary'],
        'banned'    => ['Banned',    'badge-danger'],
        'new'       => ['New',       'badge-blue'],
        'read'      => ['Read',      'badge-secondary'],
        'replied'   => ['Replied',   'badge-green'],
    ];
    $s     = strtolower($status);
    $label = $map[$s][0] ?? ucfirst($s);
    $cls   = $map[$s][1] ?? 'badge-secondary';
    return '<span class="badge '.$cls.'">'.$label.'</span>';
}

function uploadPropertyImage($file) {
    if (empty($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) return false;
    if ($file['size'] > MAX_IMG_SIZE) return ['error' => 'Image too large (max 8MB)'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','webp'])) return ['error' => 'Only JPG, PNG, WEBP allowed'];
    $filename = 'prop_' . uniqid() . '.' . $ext;
    $dest = PROP_IMG_PATH . $filename;
    if (!is_dir(PROP_IMG_PATH)) mkdir(PROP_IMG_PATH, 0755, true);
    if (move_uploaded_file($file['tmp_name'], $dest)) return $filename;
    return false;
}

function uploadAvatar($file) {
    if (empty($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) return false;
    if ($file['size'] > MAX_FILE_SIZE) return ['error' => 'File too large (max 5MB)'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','webp'])) return ['error' => 'Only JPG, PNG, WEBP allowed'];
    $filename = 'avatar_' . uniqid() . '.' . $ext;
    $dest = AVATAR_PATH . $filename;
    if (!is_dir(AVATAR_PATH)) mkdir(AVATAR_PATH, 0755, true);
    if (move_uploaded_file($file['tmp_name'], $dest)) return $filename;
    return false;
}

function hasSaved($pdo, $property_id, $user_id) {
    $s = $pdo->prepare("SELECT id FROM saved_properties WHERE property_id=? AND user_id=?");
    $s->execute([$property_id, $user_id]);
    return $s->fetchColumn();
}

function incrementPropertyViews($pdo, $property_id) {
    $pdo->prepare("UPDATE properties SET views=views+1 WHERE id=?")->execute([$property_id]);
}

function getImagesArray($json) {
    if (empty($json)) return [];
    $arr = json_decode($json, true);
    return is_array($arr) ? $arr : [];
}

function getAmenitiesArray($json) {
    if (empty($json)) return [];
    $arr = json_decode($json, true);
    return is_array($arr) ? $arr : [];
}

function getPropertyImageUrl($filename) {
    if ($filename && file_exists(PROP_IMG_PATH . $filename)) {
        return UPLOAD_URL . 'properties/' . $filename;
    }
    return APP_URL . '/assets/img/no-property.svg';
}

function getAvatarUrl($filename) {
    if ($filename && file_exists(AVATAR_PATH . $filename)) {
        return UPLOAD_URL . 'avatars/' . $filename;
    }
    return null;
}

function getAvatarHtml($name, $avatar, $size = 40) {
    $url = getAvatarUrl($avatar);
    if ($url) {
        return '<img src="'.$url.'" style="width:'.$size.'px;height:'.$size.'px;border-radius:50%;object-fit:cover;" alt="'.sanitize($name).'">';
    }
    $initials = strtoupper(substr($name, 0, 1));
    $fs = round($size / 2.5);
    return '<div style="width:'.$size.'px;height:'.$size.'px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-size:'.$fs.'px;font-weight:700;">'.$initials.'</div>';
}

function amenitiesOptions() {
    return [
        'Swimming Pool','Parking','Gym / Fitness Center','24/7 Security',
        'Garden / Lawn','Air Conditioning','Fully Furnished','Balcony / Terrace',
        'Elevator / Lift','Pet Friendly','Power Backup','CCTV',
        'Club House','Children Play Area','Jogging Track','Wifi / Internet',
        'Modular Kitchen','Intercom','Rainwater Harvesting','Solar Power',
    ];
}

function getPropertyTypes() {
    return ['apartment','house','villa','land','office','shop','warehouse'];
}

function getCities() {
    return [
        'Mumbai','Delhi','Bangalore','Hyderabad','Chennai',
        'Pune','Kolkata','Ahmedabad','Jaipur','Surat',
        'Lucknow','Nagpur','Indore','Bhopal','Chandigarh','Other'
    ];
}
