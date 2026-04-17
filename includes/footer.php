<?php
// includes/footer.php
$layout = $layout ?? 'public';
?>

<?php if ($layout === 'public'): ?>
<footer class="footer">
    <div class="container">
        <div class="footer-grid">
            <div class="footer-brand">
                <a href="<?= APP_URL ?>/index.php" class="brand">
                    <span class="brand-icon">🏠</span>
                    <span class="brand-name"><?= APP_NAME ?></span>
                </a>
                <p class="footer-tagline"><?= APP_TAGLINE ?> — connecting buyers, renters & agents.</p>
            </div>
            <div class="footer-col">
                <h4>Buy / Rent</h4>
                <ul>
                    <li><a href="<?= APP_URL ?>/index.php?listing_type=sale">Properties for Sale</a></li>
                    <li><a href="<?= APP_URL ?>/index.php?listing_type=rent">Properties for Rent</a></li>
                    <li><a href="<?= APP_URL ?>/index.php?property_type=apartment">Apartments</a></li>
                    <li><a href="<?= APP_URL ?>/index.php?property_type=villa">Villas</a></li>
                </ul>
            </div>
            <div class="footer-col">
                <h4>For Agents</h4>
                <ul>
                    <li><a href="<?= APP_URL ?>/auth/register.php?role=agent">List a Property</a></li>
                    <li><a href="<?= APP_URL ?>/auth/login.php">Agent Login</a></li>
                    <li><a href="<?= APP_URL ?>/auth/register.php?role=agent">Create Account</a></li>
                </ul>
            </div>
            <div class="footer-col">
                <h4>Company</h4>
                <ul>
                    <li><a href="#">About Us</a></li>
                    <li><a href="#">Contact</a></li>
                    <li><a href="#">Privacy Policy</a></li>
                    <li><a href="#">Terms of Service</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <p>&copy; <?= date('Y') ?> <?= APP_NAME ?>. All rights reserved.</p>
        </div>
    </div>
</footer>

<?php else: ?>
    </main>
</div><!-- /.dashboard-main -->
</div><!-- /.dashboard-wrap -->
<?php endif; ?>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
</body>
</html>
