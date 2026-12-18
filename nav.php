<?php
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$navItems = [
    'dashboard.php'  => 'Dashboard',
    'pos.php'        => 'Produk',
    'categories.php' => 'Kategori',
    'sales.php'      => 'Kasir',
    'stock.php'      => 'Riwayat Stok',
    'reports.php'    => 'Laporan',
    'offline.html'   => 'Kasir Offline',
];
?>
<nav style="background:#1e3a8a;color:#fff;padding:12px 20px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
    <div style="display:flex;align-items:center;flex-wrap:wrap;gap:16px;">
        <a href="dashboard.php" style="color:#fff;text-decoration:none;font-weight:700;margin-right:8px;">POS App</a>
        <?php foreach ($navItems as $href => $label): ?>
            <?php $isActive = ($currentPage === $href) || ($href === 'sales.php' && $currentPage === 'sale-detail.php'); ?>
            <a
                href="<?= e($href) ?>"
                style="color:<?= $isActive ? '#fde68a' : '#e0e7ff' ?>;text-decoration:none;font-weight:<?= $isActive ? '700' : '500' ?>;"
            ><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <span id="navConnStatus" style="font-size:12px;font-weight:700;padding:4px 10px;border-radius:999px;background:#dcfce7;color:#166534;">Online</span>
        <button
            type="button"
            id="navSyncBtn"
            style="display:none;background:#16a34a;color:#fff;border:0;padding:6px 12px;border-radius:6px;cursor:pointer;font-size:13px;font-weight:600;"
        >Sinkron (0)</button>
        <form method="post" action="logout.php" style="display:inline;margin:0;">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <button type="submit" style="background:#ef4444;color:#fff;border:0;padding:8px 14px;border-radius:6px;cursor:pointer;font:inherit;">Logout</button>
        </form>
    </div>
</nav>
<script src="pwa.js"></script>
<script>
(function () {
    PosOffline.registerServiceWorker();

    const statusEl = document.getElementById('navConnStatus');
    const syncBtn = document.getElementById('navSyncBtn');

    function paintStatus() {
        if (!statusEl) return;
        if (navigator.onLine) {
            statusEl.textContent = 'Online';
            statusEl.style.background = '#dcfce7';
            statusEl.style.color = '#166534';
        } else {
            statusEl.textContent = 'Offline';
            statusEl.style.background = '#fef3c7';
            statusEl.style.color = '#92400e';
        }
    }

    async function updatePendingBadge() {
        if (!syncBtn) return;
        try {
            const pending = await PosOffline.getPendingSales();
            if (pending.length > 0) {
                syncBtn.textContent = `Sinkron (${pending.length})`;
                syncBtn.style.display = 'inline-block';
            } else {
                syncBtn.style.display = 'none';
            }
        } catch (_) {}
    }

    async function trySync() {
        if (!navigator.onLine) return;
        try {
            const pending = await PosOffline.getPendingSales();
            if (pending.length > 0) {
                await PosOffline.syncPendingSales();
            }
            await PosOffline.refreshCatalog();
        } catch (_) {}
        updatePendingBadge();
    }

    if (syncBtn) {
        syncBtn.addEventListener('click', trySync);
    }
    window.addEventListener('online', () => {
        paintStatus();
        trySync();
    });
    window.addEventListener('offline', paintStatus);

    paintStatus();
    updatePendingBadge();
    if (navigator.onLine) {
        PosOffline.refreshCatalog().catch(() => {});
    }
})();
</script>
