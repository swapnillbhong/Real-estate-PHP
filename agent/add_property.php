<?php
// agent/add_property.php — Add / Edit Property
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin('agent');

$uid     = $_SESSION['user_id'];
$edit_id = (int)($_GET['edit'] ?? 0);
$prop    = null;
$is_edit = false;

if ($edit_id) {
    $s = $pdo->prepare("SELECT * FROM properties WHERE id=? AND agent_id=?");
    $s->execute([$edit_id, $uid]);
    $prop = $s->fetch();
    if (!$prop) redirect(APP_URL . '/agent/my_properties.php');
    $is_edit = true;
}

$errors  = [];
$success = '';

// ── Handle Delete Image (AJAX) ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_image') {
    header('Content-Type: application/json');
    $img_name = basename($_POST['img'] ?? '');
    $prop_id  = (int)($_POST['prop_id'] ?? 0);
    $sp = $pdo->prepare("SELECT images FROM properties WHERE id=? AND agent_id=?");
    $sp->execute([$prop_id, $uid]);
    $row = $sp->fetch();
    if ($row) {
        $imgs = getImagesArray($row['images']);
        $imgs = array_values(array_filter($imgs, fn($i) => $i !== $img_name));
        $pdo->prepare("UPDATE properties SET images=? WHERE id=?")->execute([json_encode($imgs), $prop_id]);
        if (file_exists(PROP_IMG_PATH . $img_name)) @unlink(PROP_IMG_PATH . $img_name);
        echo json_encode(['ok' => true]);
    } else {
        echo json_encode(['ok' => false]);
    }
    exit;
}

// ── Handle Form Submit ─────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'delete_image') {
    $title         = trim($_POST['title']         ?? '');
    $description   = trim($_POST['description']   ?? '');
    $listing_type  = in_array($_POST['listing_type']??'', ['sale','rent']) ? $_POST['listing_type'] : 'sale';
    $property_type = in_array($_POST['property_type']??'', getPropertyTypes()) ? $_POST['property_type'] : 'apartment';
    $price         = (float)str_replace(',','',$_POST['price'] ?? 0);
    $price_period  = in_array($_POST['price_period']??'',['total','monthly','yearly']) ? $_POST['price_period'] : 'total';
    $bedrooms      = (int)($_POST['bedrooms']   ?? 0);
    $bathrooms     = (int)($_POST['bathrooms']  ?? 0);
    $area_sqft     = (float)($_POST['area_sqft'] ?? 0);
    $furnishing    = in_array($_POST['furnishing']??'',['unfurnished','semi-furnished','furnished']) ? $_POST['furnishing'] : 'unfurnished';
    $city          = trim($_POST['city']          ?? '');
    $status        = in_array($_POST['status']??'',['pending','draft']) ? $_POST['status'] : 'pending';
    $featured      = isset($_POST['featured']) ? 1 : 0;
    $amenities_sel = is_array($_POST['amenities'] ?? null) ? $_POST['amenities'] : [];

    // Validate
    if (empty($title))       $errors[] = 'Title is required.';
    if (empty($description)) $errors[] = 'Description is required.';
    if ($price <= 0)         $errors[] = 'Price must be greater than 0.';
    if (empty($city))        $errors[] = 'City is required.';

    // Main image upload
    $main_image = $prop['main_image'] ?? '';
    if (!empty($_FILES['main_image']['tmp_name'])) {
        $result = uploadPropertyImage($_FILES['main_image']);
        if (is_array($result)) {
            $errors[] = 'Main image: ' . $result['error'];
        } elseif ($result) {
            if ($main_image && file_exists(PROP_IMG_PATH . $main_image)) @unlink(PROP_IMG_PATH . $main_image);
            $main_image = $result;
        }
    } elseif (!$is_edit && empty($main_image)) {
        // New listing — main image not mandatory, just warn
    }

    // Additional images
    $existing_images = $is_edit ? getImagesArray($prop['images']) : [];
    if (!empty($_FILES['extra_images']['tmp_name'][0])) {
        foreach ($_FILES['extra_images']['tmp_name'] as $idx => $tmp) {
            if (empty($tmp)) continue;
            $file = [
                'tmp_name' => $tmp,
                'name'     => $_FILES['extra_images']['name'][$idx],
                'size'     => $_FILES['extra_images']['size'][$idx],
                'error'    => $_FILES['extra_images']['error'][$idx],
            ];
            $result = uploadPropertyImage($file);
            if (is_array($result)) {
                $errors[] = 'Extra image: ' . $result['error'];
            } elseif ($result) {
                $existing_images[] = $result;
            }
        }
    }

    if (empty($errors)) {
        $amenities_json = json_encode($amenities_sel);
        $images_json    = json_encode($existing_images);

        if ($is_edit) {
            $pdo->prepare(
                "UPDATE properties SET title=?,description=?,listing_type=?,property_type=?,price=?,price_period=?,
                 bedrooms=?,bathrooms=?,area_sqft=?,furnishing=?,city=?,amenities=?,main_image=?,images=?,
                 status=?,featured=? WHERE id=? AND agent_id=?"
            )->execute([
                $title,$description,$listing_type,$property_type,$price,$price_period,
                $bedrooms,$bathrooms,$area_sqft,$furnishing,$city,$amenities_json,$main_image,$images_json,
                $status,$featured,$edit_id,$uid
            ]);
            $success = 'Property updated successfully.';
            // Reload
            $s->execute([$edit_id, $uid]);
            $prop = $s->fetch();
        } else {
            $pdo->prepare(
                "INSERT INTO properties (agent_id,title,description,listing_type,property_type,price,price_period,
                 bedrooms,bathrooms,area_sqft,furnishing,city,amenities,main_image,images,status,featured)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
            )->execute([
                $uid,$title,$description,$listing_type,$property_type,$price,$price_period,
                $bedrooms,$bathrooms,$area_sqft,$furnishing,$city,$amenities_json,$main_image,$images_json,
                $status,$featured
            ]);
            $new_id = $pdo->lastInsertId();

            // Notify admins
            $admins = $pdo->query("SELECT id FROM users WHERE role='admin'")->fetchAll();
            foreach ($admins as $admin) {
                createNotification($pdo, $admin['id'], 'New Property Submitted',
                    "{$_SESSION['name']} submitted \"$title\" for approval.",
                    'property', APP_URL . '/admin/approve_properties.php');
            }
            setFlash('success', 'Property submitted for approval!');
            redirect(APP_URL . '/agent/my_properties.php');
        }
    }

    // Rebuild $prop for re-display on error
    if (!$is_edit) {
        $prop = [
            'title'=>$title,'description'=>$description,'listing_type'=>$listing_type,
            'property_type'=>$property_type,'price'=>$price,'price_period'=>$price_period,
            'bedrooms'=>$bedrooms,'bathrooms'=>$bathrooms,'area_sqft'=>$area_sqft,
            'furnishing'=>$furnishing,'city'=>$city,'status'=>$status,'featured'=>$featured,
            'amenities'=>json_encode($amenities_sel),'main_image'=>$main_image,'images'=>json_encode($existing_images),
        ];
    }
}

$amenity_opts  = amenitiesOptions();
$sel_amenities = getAmenitiesArray($prop['amenities'] ?? '');
$extra_images  = $is_edit ? getImagesArray($prop['images'] ?? '') : [];

$layout       = 'dashboard';
$page_title   = $is_edit ? 'Edit Property' : 'Add Property';
$current_page = 'add_property';
require_once __DIR__ . '/../includes/header.php';
?>
<?php showFlash(); ?>

<div class="card">
    <div class="card-header">
        <h3><?= $is_edit ? 'Edit Property' : 'Add New Property' ?></h3>
        <a href="<?= APP_URL ?>/agent/my_properties.php" class="btn btn-ghost btn-sm">← Back</a>
    </div>
    <div class="card-body">

        <?php if ($errors): ?>
        <div class="alert alert-danger">
            <?php foreach ($errors as $e): ?><div><?= sanitize($e) ?></div><?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if ($success): ?>
        <div class="alert alert-success"><?= sanitize($success) ?></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">

            <h4 class="section-subheading">Basic Details</h4>
            <div class="form-group">
                <label class="form-label">Property Title *</label>
                <input type="text" name="title" class="form-control"
                    value="<?= sanitize($prop['title'] ?? '') ?>"
                    placeholder="3 BHK Apartment in Bandra West" required>
            </div>
            <div class="form-group">
                <label class="form-label">Description *</label>
                <textarea name="description" class="form-control" rows="5"
                    placeholder="Describe the property — layout, surroundings, nearby facilities..."
                    required><?= sanitize($prop['description'] ?? '') ?></textarea>
            </div>

            <div class="form-row-3">
                <div class="form-group">
                    <label class="form-label">Listing Type</label>
                    <select name="listing_type" class="form-control" id="listingTypeSelect" onchange="togglePricePeriod()">
                        <option value="sale" <?= ($prop['listing_type']??'sale')==='sale'?'selected':'' ?>>For Sale</option>
                        <option value="rent" <?= ($prop['listing_type']??'')==='rent'?'selected':'' ?>>For Rent</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Property Type</label>
                    <select name="property_type" class="form-control">
                        <?php foreach (getPropertyTypes() as $pt): ?>
                        <option value="<?= $pt ?>" <?= ($prop['property_type']??'')===$pt?'selected':'' ?>><?= ucfirst($pt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">City *</label>
                    <select name="city" class="form-control">
                        <option value="">Select City</option>
                        <?php foreach (getCities() as $c): ?>
                        <option value="<?= $c ?>" <?= ($prop['city']??'')===$c?'selected':'' ?>><?= $c ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <h4 class="section-subheading">Pricing</h4>
            <div class="form-row-3">
                <div class="form-group">
                    <label class="form-label">Price (₹) *</label>
                    <input type="number" name="price" class="form-control" min="0" step="1"
                        value="<?= (int)($prop['price'] ?? 0) ?>" required>
                </div>
                <div class="form-group" id="pricePeriodWrap" style="<?= ($prop['listing_type']??'sale')==='sale'?'display:none':'' ?>">
                    <label class="form-label">Price Period</label>
                    <select name="price_period" class="form-control">
                        <option value="monthly" <?= ($prop['price_period']??'')==='monthly'?'selected':'' ?>>Per Month</option>
                        <option value="yearly"  <?= ($prop['price_period']??'')==='yearly' ?'selected':'' ?>>Per Year</option>
                        <option value="total"   <?= ($prop['price_period']??'total')==='total'?'selected':'' ?>>One Time</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Furnishing</label>
                    <select name="furnishing" class="form-control">
                        <?php foreach (['unfurnished','semi-furnished','furnished'] as $f): ?>
                        <option value="<?= $f ?>" <?= ($prop['furnishing']??'')===$f?'selected':'' ?>><?= ucwords($f) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <h4 class="section-subheading">Property Specs</h4>
            <div class="form-row-3">
                <div class="form-group">
                    <label class="form-label">Bedrooms</label>
                    <input type="number" name="bedrooms" class="form-control" min="0" max="20"
                        value="<?= (int)($prop['bedrooms'] ?? 0) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Bathrooms</label>
                    <input type="number" name="bathrooms" class="form-control" min="0" max="20"
                        value="<?= (int)($prop['bathrooms'] ?? 0) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Area (sqft)</label>
                    <input type="number" name="area_sqft" class="form-control" min="0"
                        value="<?= (int)($prop['area_sqft'] ?? 0) ?>">
                </div>
            </div>

            <h4 class="section-subheading">Amenities</h4>
            <div class="amenities-check-grid">
                <?php foreach ($amenity_opts as $am): ?>
                <label class="check-item">
                    <input type="checkbox" name="amenities[]" value="<?= sanitize($am) ?>"
                        <?= in_array($am, $sel_amenities)?'checked':'' ?>>
                    <span><?= sanitize($am) ?></span>
                </label>
                <?php endforeach; ?>
            </div>

            <h4 class="section-subheading">Images</h4>
            <div class="form-group">
                <label class="form-label">Main / Cover Image</label>
                <?php if (!empty($prop['main_image'])): ?>
                <div class="img-preview-row mb-2">
                    <img src="<?= sanitize(getPropertyImageUrl($prop['main_image'])) ?>" class="img-thumb" alt="Main">
                    <span class="badge badge-green text-xs">Current</span>
                </div>
                <?php endif; ?>
                <input type="file" name="main_image" class="form-control" accept="image/*"
                    onchange="previewMain(this)">
                <div id="mainImgPreview"></div>
                <p class="text-xs text-muted">JPG, PNG, WEBP · max 8MB</p>
            </div>

            <div class="form-group">
                <label class="form-label">Additional Images <span class="text-muted">(up to 8)</span></label>

                <?php if ($extra_images): ?>
                <div class="img-preview-row mb-2" id="existingImages">
                    <?php foreach ($extra_images as $img): ?>
                    <div class="img-thumb-wrap" id="wrap_<?= sanitize($img) ?>">
                        <img src="<?= sanitize(getPropertyImageUrl($img)) ?>" class="img-thumb" alt="">
                        <button type="button" class="img-del-btn"
                            onclick="deleteImage('<?= sanitize($img) ?>', <?= $edit_id ?>)">×</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <input type="file" name="extra_images[]" class="form-control" accept="image/*" multiple
                    onchange="previewExtras(this)">
                <div id="extraImgPreview" class="img-preview-row mt-2"></div>
                <p class="text-xs text-muted">Select multiple. JPG, PNG, WEBP · max 8MB each</p>
            </div>

            <h4 class="section-subheading">Publishing</h4>
            <div class="form-row-2">
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-control">
                        <option value="pending" <?= ($prop['status']??'pending')==='pending'?'selected':'' ?>>Submit for Approval</option>
                        <option value="draft"   <?= ($prop['status']??'')==='draft'?'selected':'' ?>>Save as Draft</option>
                    </select>
                </div>
                <div class="form-group" style="display:flex;align-items:flex-end;padding-bottom:8px;">
                    <label class="check-item">
                        <input type="checkbox" name="featured" value="1" <?= ($prop['featured']??0)?'checked':'' ?>>
                        <span>Mark as Featured</span>
                    </label>
                </div>
            </div>

            <div class="form-actions mt-3">
                <button type="submit" class="btn btn-primary">
                    <?= $is_edit ? 'Update Property' : 'Submit Property' ?>
                </button>
                <a href="<?= APP_URL ?>/agent/my_properties.php" class="btn btn-ghost">Cancel</a>
                <?php if ($is_edit): ?>
                <a href="<?= APP_URL ?>/property.php?id=<?= $edit_id ?>" target="_blank" class="btn btn-outline btn-sm">View Live</a>
                <?php endif; ?>
            </div>

        </form>
    </div>
</div>

<script>
function togglePricePeriod() {
    const lt  = document.getElementById('listingTypeSelect').value;
    const wrap = document.getElementById('pricePeriodWrap');
    wrap.style.display = lt === 'rent' ? '' : 'none';
}

function previewMain(input) {
    const wrap = document.getElementById('mainImgPreview');
    wrap.innerHTML = '';
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = e => {
            wrap.innerHTML = '<img src="'+e.target.result+'" class="img-thumb mt-2">';
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function previewExtras(input) {
    const wrap = document.getElementById('extraImgPreview');
    wrap.innerHTML = '';
    Array.from(input.files).forEach(file => {
        const reader = new FileReader();
        reader.onload = e => {
            const div = document.createElement('div');
            div.className = 'img-thumb-wrap';
            div.innerHTML = '<img src="'+e.target.result+'" class="img-thumb">';
            wrap.appendChild(div);
        };
        reader.readAsDataURL(file);
    });
}

function deleteImage(imgName, propId) {
    if (!confirm('Remove this image?')) return;
    const fd = new FormData();
    fd.append('action', 'delete_image');
    fd.append('img', imgName);
    fd.append('prop_id', propId);
    fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                const el = document.getElementById('wrap_'+imgName);
                if (el) el.remove();
            }
        });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
