<?php 
// Show full public footer only if not explicitly hidden and not in app dashboard view
$show_full_footer = (!isset($hide_footer) || !$hide_footer) && !isset($active_menu);
if ($show_full_footer): 
?>
<footer class="mt-auto">
    <div class="container">
        <div class="row">
            <div class="col-md-4 mb-4">
                <img src="/jodohtani/assets/images/logo-white.svg" alt="Tani Mart" style="height: 44px;" class="mb-3" loading="lazy" decoding="async">
                <p class="text-light opacity-75">Platform lelang dan matching pertanian terbaik di Indonesia. Menghubungkan petani langsung dengan pembeli untuk harga yang lebih adil.</p>
            </div>
            <div class="col-md-2 mb-4">
                <h6 class="text-white mb-3">Tautan Cepat</h6>
                <ul class="list-unstyled">
                    <li><a href="/jodohtani/index.php">Beranda</a></li>
                    <li><a href="/jodohtani/auctions/index.php">Lelang</a></li>
                    <li><a href="/jodohtani/products/index.php">Produk</a></li>
                    <li><a href="/jodohtani/about.php">Tentang Kami</a></li>
                </ul>
            </div>
            <div class="col-md-3 mb-4">
                <h6 class="text-white mb-3">Bantuan</h6>
                <ul class="list-unstyled">
                    <li><a href="/jodohtani/faq.php">FAQ</a></li>
                    <li><a href="#">Cara Kerja</a></li>
                    <li><a href="#">Syarat & Ketentuan</a></li>
                    <li><a href="#">Kebijakan Privasi</a></li>
                </ul>
            </div>
            <div class="col-md-3 mb-4">
                <h6 class="text-white mb-3">Hubungi Kami</h6>
                <ul class="list-unstyled text-light opacity-75">
                    <li><i class="fas fa-envelope me-2"></i> support@tanimart.com</li>
                    <li><i class="fas fa-phone me-2"></i> +62 812 3456 7890</li>
                    <li><i class="fas fa-map-marker-alt me-2"></i> Jakarta, Indonesia</li>
                </ul>
            </div>
        </div>
        <hr class="border-light opacity-25">
        <div class="row text-center mt-3">
            <div class="col-12">
                <p class="mb-0 text-light opacity-75">&copy; <?= date('Y') ?> Tani Mart (JodohTani). All rights reserved.</p>
            </div>
        </div>
    </div>
</footer>
<?php endif; ?>

<!-- Bootstrap 5 JS Bundle with Popper -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<!-- Custom JS -->
<script src="/jodohtani/assets/js/script.js?v=<?= filemtime(__DIR__ . '/../assets/js/script.js') ?>"></script>
</body>
</html>
