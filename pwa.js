(function (global) {
    const DB_NAME = 'pos_offline_db';
    const DB_VERSION = 1;
    const STORE_PRODUCTS = 'products';
    const STORE_PENDING = 'pending_sales';
    const STORE_META = 'meta';

    function openDB() {
        return new Promise((resolve, reject) => {
            const req = indexedDB.open(DB_NAME, DB_VERSION);
            req.onupgradeneeded = () => {
                const db = req.result;
                if (!db.objectStoreNames.contains(STORE_PRODUCTS)) {
                    db.createObjectStore(STORE_PRODUCTS, { keyPath: 'id' });
                }
                if (!db.objectStoreNames.contains(STORE_PENDING)) {
                    db.createObjectStore(STORE_PENDING, { keyPath: 'client_tx_id' });
                }
                if (!db.objectStoreNames.contains(STORE_META)) {
                    db.createObjectStore(STORE_META, { keyPath: 'key' });
                }
            };
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error);
        });
    }

    async function saveProducts(products, meta = {}) {
        const db = await openDB();
        return new Promise((resolve, reject) => {
            const tx = db.transaction([STORE_PRODUCTS, STORE_META], 'readwrite');
            const pStore = tx.objectStore(STORE_PRODUCTS);
            pStore.clear();
            for (const p of products) {
                pStore.put({
                    id: Number(p.id),
                    sku: String(p.sku),
                    name: String(p.name),
                    price: Number(p.price),
                    stock: Number(p.stock),
                });
            }
            const mStore = tx.objectStore(STORE_META);
            mStore.put({ key: 'last_catalog_sync', value: meta.updated_at || new Date().toISOString() });
            if (meta.user_name) {
                mStore.put({ key: 'user_name', value: meta.user_name });
            }
            tx.oncomplete = () => resolve(true);
            tx.onerror = () => reject(tx.error);
        });
    }

    async function getProducts() {
        const db = await openDB();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_PRODUCTS, 'readonly');
            const req = tx.objectStore(STORE_PRODUCTS).getAll();
            req.onsuccess = () => {
                const rows = req.result || [];
                rows.sort((a, b) => a.name.localeCompare(b.name));
                resolve(rows);
            };
            req.onerror = () => reject(req.error);
        });
    }

    async function getMeta(key) {
        const db = await openDB();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_META, 'readonly');
            const req = tx.objectStore(STORE_META).get(key);
            req.onsuccess = () => resolve(req.result ? req.result.value : null);
            req.onerror = () => reject(req.error);
        });
    }

    async function addPendingSale(sale) {
        const db = await openDB();
        return new Promise((resolve, reject) => {
            const tx = db.transaction([STORE_PENDING, STORE_PRODUCTS], 'readwrite');
            tx.objectStore(STORE_PENDING).put(sale);

            // Kurangi stok lokal sementara agar kasir tidak menjual melebihi stok cache.
            const pStore = tx.objectStore(STORE_PRODUCTS);
            for (const item of sale.items) {
                const getReq = pStore.get(Number(item.product_id));
                getReq.onsuccess = () => {
                    const p = getReq.result;
                    if (p) {
                        p.stock = Math.max(0, Number(p.stock) - Number(item.qty));
                        pStore.put(p);
                    }
                };
            }

            tx.oncomplete = () => resolve(true);
            tx.onerror = () => reject(tx.error);
        });
    }

    async function getPendingSales() {
        const db = await openDB();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_PENDING, 'readonly');
            const req = tx.objectStore(STORE_PENDING).getAll();
            req.onsuccess = () => {
                const rows = req.result || [];
                rows.sort((a, b) => String(a.created_at).localeCompare(String(b.created_at)));
                resolve(rows);
            };
            req.onerror = () => reject(req.error);
        });
    }

    async function removePendingSale(clientTxId) {
        const db = await openDB();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_PENDING, 'readwrite');
            tx.objectStore(STORE_PENDING).delete(clientTxId);
            tx.oncomplete = () => resolve(true);
            tx.onerror = () => reject(tx.error);
        });
    }

    async function refreshCatalog() {
        const res = await fetch('api_pos.php', { credentials: 'same-origin', cache: 'no-store' });
        if (!res.ok) {
            throw new Error(res.status === 401 ? 'Silakan login terlebih dahulu.' : 'Gagal memuat katalog.');
        }
        const data = await res.json();
        if (Array.isArray(data.products)) {
            await saveProducts(data.products, {
                updated_at: data.updated_at,
                user_name: data.user_name,
            });
        }
        return data;
    }

    async function syncPendingSales() {
        const pending = await getPendingSales();
        if (!pending.length) {
            return { synced: 0, duplicate: 0, failed: 0, results: [], message: 'Tidak ada antrean transaksi.' };
        }

        // Ambil CSRF token terbaru + refresh status auth.
        const catalogData = await refreshCatalog();
        const res = await fetch('sync.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': catalogData.csrf || '',
            },
            body: JSON.stringify({ sales: pending }),
        });

        if (!res.ok) {
            const errText = res.status === 401
                ? 'Sesi login berakhir. Silakan login lalu sinkronkan ulang.'
                : 'Gagal terhubung ke server saat sinkronisasi.';
            throw new Error(errText);
        }

        const payload = await res.json();
        let synced = 0;
        let duplicate = 0;
        let failed = 0;

        for (const r of (payload.results || [])) {
            if (r.status === 'synced') {
                synced++;
                await removePendingSale(r.client_tx_id);
            } else if (r.status === 'duplicate') {
                duplicate++;
                await removePendingSale(r.client_tx_id);
            } else {
                failed++;
            }
        }

        // Refresh stok lokal dari server setelah sinkronisasi.
        try {
            await refreshCatalog();
        } catch (_) {
            // abaikan jika gagal refresh stok
        }

        return {
            synced,
            duplicate,
            failed,
            results: payload.results || [],
        };
    }

    function generateTxId() {
        if (global.crypto && crypto.randomUUID) {
            return 'OFF-' + crypto.randomUUID();
        }
        return 'OFF-' + Date.now() + '-' + Math.random().toString(16).slice(2, 10);
    }

    function registerServiceWorker() {
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('sw.js').catch(() => {});
        }
    }

    global.PosOffline = {
        saveProducts,
        getProducts,
        getMeta,
        addPendingSale,
        getPendingSales,
        removePendingSale,
        refreshCatalog,
        syncPendingSales,
        generateTxId,
        registerServiceWorker,
    };
})(window);
