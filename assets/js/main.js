// EstateHub — main.js

// Auto-dismiss flash messages
document.addEventListener('DOMContentLoaded', function () {
    const flash = document.getElementById('flash-msg');
    if (flash) setTimeout(() => flash.style.opacity = '0', 4000);

    // Navbar scroll effect
    const navbar = document.getElementById('navbar');
    if (navbar) {
        window.addEventListener('scroll', () => {
            navbar.classList.toggle('scrolled', window.scrollY > 50);
        });
    }

    // Image gallery
    initGallery();

    // Save/unsave toggle
    document.querySelectorAll('.save-btn').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const propId = this.dataset.id;
            fetch(APP_URL + '/user/saved.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                body: 'property_id=' + propId + '&action=toggle'
            })
            .then(r => r.json())
            .then(data => {
                if (data.saved) {
                    this.classList.add('saved');
                    this.title = 'Unsave';
                    this.innerHTML = '❤️';
                } else {
                    this.classList.remove('saved');
                    this.title = 'Save';
                    this.innerHTML = '🤍';
                }
            })
            .catch(() => {});
        });
    });

    // Price range display
    const priceMin = document.getElementById('price_min');
    const priceMax = document.getElementById('price_max');
    if (priceMin) priceMin.addEventListener('input', updatePriceLabel);
    if (priceMax) priceMax.addEventListener('input', updatePriceLabel);
});

function updatePriceLabel() {
    const min = document.getElementById('price_min');
    const max = document.getElementById('price_max');
    const lbl = document.getElementById('price_label');
    if (!lbl) return;
    const fmt = v => v ? '₹' + Number(v).toLocaleString('en-IN') : '';
    lbl.textContent = [fmt(min?.value), fmt(max?.value)].filter(Boolean).join(' – ');
}

function initGallery() {
    const thumbs = document.querySelectorAll('.gallery-thumb');
    const main   = document.getElementById('gallery-main');
    if (!main || !thumbs.length) return;
    thumbs.forEach(t => {
        t.addEventListener('click', function () {
            main.src = this.src;
            thumbs.forEach(x => x.classList.remove('active'));
            this.classList.add('active');
        });
    });
}

// Mark notification read on click
function markNotifRead(id) {
    fetch(APP_URL + '/includes/mark_notif.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
        body: 'notif_id=' + id
    });
}

// Confirm dialog helper
function confirmDelete(msg) {
    return confirm(msg || 'Are you sure?');
}
