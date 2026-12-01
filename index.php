<?php
session_start();
require __DIR__ . '/config/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function rupiah($value): string {
    return 'Rp ' . number_format((float)$value, 0, ',', '.');
}

function text_length(string $value): int {
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function first_character(string $value): string {
    return function_exists('mb_substr') ? mb_substr($value, 0, 1, 'UTF-8') : substr($value, 0, 1);
}

function upper_text(string $value): string {
    return function_exists('mb_strtoupper') ? mb_strtoupper($value, 'UTF-8') : strtoupper($value);
}

function redirect_to(string $url): never {
    header('Location: ' . $url);
    exit;
}

function set_flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function verify_csrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(419);
        exit('Sesi formulir tidak valid. Silakan muat ulang halaman.');
    }
}

// Semua aksi menggunakan satu antarmuka kasir; tidak ada akun atau panel admin.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_product') {
        $name = trim($_POST['name'] ?? '');
        $category = trim($_POST['category'] ?? 'Umum');
        $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
        $stock = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT);

        if ($name === '' || text_length($name) > 120 || $price === false || $price <= 0 || $stock === false || $stock < 0 || $stock > 1000000) {
            set_flash('error', 'Nama, harga, atau stok barang belum valid.');
            redirect_to('?page=barang');
        }
        if ($category === '') $category = 'Umum';
        $stmt = $pdo->prepare('INSERT INTO products (name, category, price, stock) VALUES (?, ?, ?, ?)');
        $stmt->execute([$name, $category, $price, $stock]);
        set_flash('success', 'Barang berhasil ditambahkan.');
        redirect_to('?page=barang');
    }

    if ($action === 'update_product') {
        $id = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim($_POST['name'] ?? '');
        $category = trim($_POST['category'] ?? 'Umum');
        $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
        $stock = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $name === '' || text_length($name) > 120 || $price === false || $price <= 0 || $stock === false || $stock < 0 || $stock > 1000000) {
            set_flash('error', 'Data barang tidak valid.');
            redirect_to('?page=barang');
        }
        $stmt = $pdo->prepare('UPDATE products SET name = ?, category = ?, price = ?, stock = ? WHERE id = ?');
        $stmt->execute([$name, $category ?: 'Umum', $price, $stock, $id]);
        set_flash('success', 'Data barang berhasil diperbarui.');
        redirect_to('?page=barang');
    }

    if ($action === 'delete_product') {
        $id = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
        if ($id) {
            $check = $pdo->prepare('SELECT COUNT(*) FROM transaction_items WHERE product_id = ?');
            $check->execute([$id]);
            if ((int)$check->fetchColumn() > 0) {
                set_flash('error', 'Barang tidak dapat dihapus karena sudah tercatat pada transaksi. Anda dapat mengubah stok menjadi 0.');
            } else {
                $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
                $stmt->execute([$id]);
                set_flash('success', 'Barang berhasil dihapus.');
            }
        }
        redirect_to('?page=barang');
    }

    if ($action === 'checkout') {
        $cartJson = $_POST['cart_json'] ?? '';
        $paidInput = filter_var($_POST['paid'] ?? null, FILTER_VALIDATE_FLOAT);
        $cart = json_decode($cartJson, true);

        if (!is_array($cart) || count($cart) === 0 || count($cart) > 100 || $paidInput === false || $paidInput < 0) {
            set_flash('error', 'Keranjang atau jumlah pembayaran tidak valid.');
            redirect_to('?page=kasir');
        }

        try {
            $pdo->beginTransaction();
            $items = [];
            $total = 0;
            $selectProduct = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = ? FOR UPDATE');
            foreach ($cart as $cartRow) {
                $productId = filter_var($cartRow['id'] ?? null, FILTER_VALIDATE_INT);
                $quantity = filter_var($cartRow['qty'] ?? null, FILTER_VALIDATE_INT);
                if (!$productId || !$quantity || $quantity < 1 || $quantity > 10000) {
                    throw new RuntimeException('Isi keranjang tidak valid.');
                }
                $selectProduct->execute([$productId]);
                $product = $selectProduct->fetch();
                if (!$product) throw new RuntimeException('Salah satu barang tidak ditemukan.');
                if ((int)$product['stock'] < $quantity) {
                    throw new RuntimeException('Stok ' . $product['name'] . ' tidak mencukupi. Sisa stok: ' . $product['stock'] . '.');
                }
                $subtotal = (float)$product['price'] * $quantity;
                $total += $subtotal;
                $items[] = [
                    'id' => (int)$product['id'],
                    'name' => $product['name'],
                    'price' => (float)$product['price'],
                    'qty' => $quantity,
                    'subtotal' => $subtotal,
                ];
            }
            if ($paidInput < $total) throw new RuntimeException('Uang pembayaran kurang dari total belanja.');

            $change = $paidInput - $total;
            $invoice = 'BR-' . date('Ymd-His') . '-' . random_int(10, 99);
            $insertTransaction = $pdo->prepare('INSERT INTO transactions (invoice, total, paid, change_amount) VALUES (?, ?, ?, ?)');
            $insertTransaction->execute([$invoice, $total, $paidInput, $change]);
            $transactionId = (int)$pdo->lastInsertId();

            $insertItem = $pdo->prepare('INSERT INTO transaction_items (transaction_id, product_id, product_name, price, quantity, subtotal) VALUES (?, ?, ?, ?, ?, ?)');
            $reduceStock = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?');
            foreach ($items as $item) {
                $insertItem->execute([$transactionId, $item['id'], $item['name'], $item['price'], $item['qty'], $item['subtotal']]);
                $reduceStock->execute([$item['qty'], $item['id']]);
            }
            $pdo->commit();
            redirect_to('?page=struk&id=' . $transactionId);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('error', $error instanceof RuntimeException ? $error->getMessage() : 'Transaksi gagal disimpan. Periksa database dan coba lagi.');
            redirect_to('?page=kasir');
        }
    }
}

$page = $_GET['page'] ?? 'kasir';
$allowedPages = ['kasir', 'barang', 'riwayat', 'struk'];
if (!in_array($page, $allowedPages, true)) $page = 'kasir';
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$products = [];
if ($page === 'kasir' || $page === 'barang') {
    $products = $pdo->query('SELECT * FROM products ORDER BY name')->fetchAll();
}

$transaction = null;
$transactionItems = [];
if ($page === 'struk') {
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if ($id) {
        $stmt = $pdo->prepare('SELECT * FROM transactions WHERE id = ?');
        $stmt->execute([$id]);
        $transaction = $stmt->fetch();
        if ($transaction) {
            $stmt = $pdo->prepare('SELECT * FROM transaction_items WHERE transaction_id = ? ORDER BY id');
            $stmt->execute([$id]);
            $transactionItems = $stmt->fetchAll();
        }
    }
}

$recentTransactions = [];
$transactionCount = 0;
$todayRevenue = 0;
if ($page === 'riwayat') {
    $recentTransactions = $pdo->query('SELECT * FROM transactions ORDER BY created_at DESC LIMIT 100')->fetchAll();
    $transactionCount = (int)$pdo->query('SELECT COUNT(*) FROM transactions')->fetchColumn();
    $todayRevenue = (float)$pdo->query('SELECT COALESCE(SUM(total), 0) FROM transactions WHERE DATE(created_at) = CURDATE()')->fetchColumn();
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kasir Bu Rina</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="app-shell">
    <header class="topbar">
        <a class="brand" href="?page=kasir" aria-label="Kasir Bu Rina - halaman kasir">
            <span class="brand-mark">BR</span>
            <span><strong>Kasir Bu Rina</strong><small>Aplikasi kasir sederhana</small></span>
        </a>
        <nav class="nav-tabs" aria-label="Navigasi utama">
            <a class="<?= $page === 'kasir' || $page === 'struk' ? 'active' : '' ?>" href="?page=kasir">Kasir</a>
            <a class="<?= $page === 'barang' ? 'active' : '' ?>" href="?page=barang">Barang</a>
            <a class="<?= $page === 'riwayat' ? 'active' : '' ?>" href="?page=riwayat">Riwayat</a>
        </nav>
        <div class="topbar-note"><span class="status-dot"></span> Sistem siap digunakan</div>
    </header>

    <main class="main-content">
        <?php if ($flash): ?>
            <div class="alert <?= e($flash['type']) ?>" role="alert">
                <span><?= e($flash['message']) ?></span><button type="button" class="alert-close" aria-label="Tutup" onclick="this.parentElement.remove()">×</button>
            </div>
        <?php endif; ?>

        <?php if ($page === 'kasir'): ?>
            <div class="page-heading">
                <div><p class="eyebrow">HALAMAN KASIR</p><h1>Mulai transaksi</h1><p class="subheading">Pilih barang, masukkan ke keranjang, lalu selesaikan pembayaran.</p></div>
                <div class="date-chip"><span class="date-icon">▦</span><?= e(date('d/m/Y')) ?></div>
            </div>

            <div class="cashier-layout">
                <section class="panel product-panel">
                    <div class="panel-heading"><div><h2>Daftar barang</h2><p>Pilih barang untuk ditambahkan</p></div><span class="count-chip"><?= count($products) ?> barang</span></div>
                    <div class="search-wrap"><span class="search-icon">⌕</span><input type="search" id="productSearch" placeholder="Cari nama atau kategori barang..." autocomplete="off"></div>
                    <div class="product-grid" id="productGrid">
                        <?php foreach ($products as $product): ?>
                            <button type="button" class="product-card" data-id="<?= (int)$product['id'] ?>" data-name="<?= e($product['name']) ?>" data-category="<?= e($product['category']) ?>" data-price="<?= e($product['price']) ?>" data-stock="<?= (int)$product['stock'] ?>" <?= (int)$product['stock'] < 1 ? 'disabled' : '' ?>>
                                <span class="product-symbol"><?= e(upper_text(first_character($product['name']))) ?></span>
                                <span class="product-info"><strong><?= e($product['name']) ?></strong><small><?= e($product['category']) ?></small><b><?= rupiah($product['price']) ?></b></span>
                                <span class="stock-label <?= (int)$product['stock'] < 5 ? 'low-stock' : '' ?>">Stok <?= (int)$product['stock'] ?></span>
                            </button>
                        <?php endforeach; ?>
                        <?php if (!$products): ?><div class="empty-state">Belum ada barang. Tambahkan barang terlebih dahulu melalui menu Barang.</div><?php endif; ?>
                    </div>
                    <p class="no-result" id="noProductResult" hidden>Barang tidak ditemukan.</p>
                </section>

                <section class="panel cart-panel">
                    <div class="panel-heading"><div><h2>Keranjang belanja</h2><p>Daftar barang yang dibeli</p></div><button class="text-button" type="button" id="clearCart">Kosongkan</button></div>
                    <div class="cart-items" id="cartItems"><div class="cart-empty"><span class="cart-empty-icon">🛒</span><strong>Keranjang masih kosong</strong><small>Pilih barang di sebelah kiri.</small></div></div>
                    <div class="cart-summary">
                        <div class="summary-line"><span>Jumlah item</span><strong id="itemCount">0</strong></div>
                        <div class="summary-line total-line"><span>Total belanja</span><strong id="grandTotal">Rp 0</strong></div>
                    </div>
                    <form method="post" id="checkoutForm" class="payment-form">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="checkout">
                        <input type="hidden" name="cart_json" id="cartJson" value="">
                        <label for="paidInput">Uang diterima</label>
                        <div class="money-input"><span>Rp</span><input id="paidInput" name="paid" type="number" min="0" step="1" placeholder="0" required></div>
                        <div class="change-preview"><span>Kembalian</span><strong id="changePreview">Rp 0</strong></div>
                        <button class="primary-button checkout-button" type="submit" id="checkoutButton" disabled><span>✓</span> Proses pembayaran</button>
                        <p class="secure-note">Pastikan barang dan pembayaran sudah benar.</p>
                    </form>
                </section>
            </div>

        <?php elseif ($page === 'barang'): ?>
            <div class="page-heading"><div><p class="eyebrow">DATA TOKO</p><h1>Daftar barang</h1><p class="subheading">Tambah dan perbarui barang yang dijual di warung Bu Rina.</p></div><div class="date-chip"><span class="date-icon">▤</span><?= count($products) ?> barang terdaftar</div></div>
            <div class="management-layout">
                <section class="panel add-panel">
                    <div class="panel-heading"><div><h2>Tambah barang baru</h2><p>Isi data barang di bawah ini</p></div></div>
                    <form method="post" class="stack-form">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="save_product">
                        <label>Nama barang<input type="text" name="name" maxlength="120" placeholder="Contoh: Roti cokelat" required></label>
                        <label>Kategori<input type="text" name="category" maxlength="80" placeholder="Contoh: Makanan" value="Umum"></label>
                        <div class="form-two-columns"><label>Harga jual (Rp)<input type="number" name="price" min="1" step="1" placeholder="10000" required></label><label>Stok awal<input type="number" name="stock" min="0" step="1" placeholder="20" required></label></div>
                        <button class="primary-button" type="submit">+ Simpan barang</button>
                    </form>
                </section>
                <section class="panel inventory-panel">
                    <div class="panel-heading"><div><h2>Inventaris barang</h2><p>Perbarui harga atau stok barang</p></div><span class="count-chip"><?= count($products) ?> barang</span></div>
                    <?php if (!$products): ?><div class="empty-state">Belum ada barang terdaftar.</div><?php else: ?>
                    <div class="table-scroll"><table class="data-table"><thead><tr><th>Nama barang</th><th>Harga</th><th>Stok</th><th>Aksi</th></tr></thead><tbody>
                        <?php foreach ($products as $product): ?>
                            <tr>
                                <td><strong><?= e($product['name']) ?></strong><small class="table-subtext"><?= e($product['category']) ?></small></td>
                                <td><?= rupiah($product['price']) ?></td>
                                <td><span class="stock-pill <?= (int)$product['stock'] < 5 ? 'low-stock' : '' ?>"><?= (int)$product['stock'] ?></span></td>
                                <td class="action-cell">
                                    <button type="button" class="small-button edit-product" data-id="<?= (int)$product['id'] ?>" data-name="<?= e($product['name']) ?>" data-category="<?= e($product['category']) ?>" data-price="<?= e($product['price']) ?>" data-stock="<?= (int)$product['stock'] ?>">Edit</button>
                                    <form method="post" class="inline-form" onsubmit="return confirm('Hapus barang ini?')"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="delete_product"><input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>"><button class="small-button danger-button" type="submit">Hapus</button></form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody></table></div>
                    <?php endif; ?>
                </section>
            </div>
            <div class="modal-backdrop" id="editModal" hidden>
                <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="editModalTitle">
                    <div class="panel-heading"><div><h2 id="editModalTitle">Edit barang</h2><p>Ubah nama, kategori, harga, atau stok.</p></div><button type="button" class="modal-close" id="closeEditModal">×</button></div>
                    <form method="post" class="stack-form">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="update_product"><input type="hidden" name="product_id" id="editProductId">
                        <label>Nama barang<input type="text" name="name" id="editProductName" maxlength="120" required></label>
                        <label>Kategori<input type="text" name="category" id="editProductCategory" maxlength="80"></label>
                        <div class="form-two-columns"><label>Harga jual (Rp)<input type="number" name="price" id="editProductPrice" min="1" step="1" required></label><label>Stok<input type="number" name="stock" id="editProductStock" min="0" step="1" required></label></div>
                        <div class="modal-actions"><button type="button" class="secondary-button" id="cancelEdit">Batal</button><button type="submit" class="primary-button">Simpan perubahan</button></div>
                    </form>
                </div>
            </div>

        <?php elseif ($page === 'riwayat'): ?>
            <div class="page-heading"><div><p class="eyebrow">CATATAN PENJUALAN</p><h1>Riwayat transaksi</h1><p class="subheading">Lihat transaksi yang sudah berhasil disimpan.</p></div><a class="primary-button heading-button" href="?page=kasir">+ Transaksi baru</a></div>
            <div class="stats-grid"><div class="stat-card"><span>Total transaksi</span><strong><?= number_format($transactionCount, 0, ',', '.') ?></strong><small>Semua transaksi tersimpan</small></div><div class="stat-card"><span>Penjualan hari ini</span><strong><?= rupiah($todayRevenue) ?></strong><small>Total nilai transaksi hari ini</small></div></div>
            <section class="panel history-panel"><div class="panel-heading"><div><h2>Transaksi terbaru</h2><p>Maksimal 100 transaksi terakhir</p></div></div>
                <?php if (!$recentTransactions): ?><div class="empty-state">Belum ada transaksi. Transaksi yang selesai akan muncul di sini.</div><?php else: ?>
                <div class="table-scroll"><table class="data-table"><thead><tr><th>No. invoice</th><th>Tanggal</th><th>Total</th><th>Dibayar</th><th>Kembalian</th><th></th></tr></thead><tbody>
                    <?php foreach ($recentTransactions as $row): ?><tr><td><strong><?= e($row['invoice']) ?></strong></td><td><?= e(date('d/m/Y H:i', strtotime($row['created_at']))) ?></td><td><strong><?= rupiah($row['total']) ?></strong></td><td><?= rupiah($row['paid']) ?></td><td><?= rupiah($row['change_amount']) ?></td><td><a class="small-button link-button" href="?page=struk&id=<?= (int)$row['id'] ?>">Lihat struk</a></td></tr><?php endforeach; ?>
                </tbody></table></div><?php endif; ?>
            </section>

        <?php elseif ($page === 'struk'): ?>
            <?php if (!$transaction): ?>
                <section class="panel empty-receipt"><div class="empty-state">Transaksi tidak ditemukan. <a href="?page=kasir">Kembali ke kasir</a>.</div></section>
            <?php else: ?>
                <div class="receipt-actions"><a class="secondary-button" href="?page=riwayat">← Kembali ke riwayat</a><button type="button" class="primary-button" onclick="window.print()">Cetak struk</button></div>
                <section class="receipt-card">
                    <div class="receipt-brand"><span class="brand-mark">BR</span><h1>Warung Bu Rina</h1><p>Terima kasih sudah berbelanja</p></div>
                    <div class="receipt-meta"><span>No. Invoice</span><strong><?= e($transaction['invoice']) ?></strong><span>Tanggal</span><strong><?= e(date('d/m/Y H:i:s', strtotime($transaction['created_at']))) ?></strong></div>
                    <div class="receipt-divider"></div>
                    <table class="receipt-table"><thead><tr><th>Barang</th><th>Qty</th><th>Subtotal</th></tr></thead><tbody>
                    <?php foreach ($transactionItems as $item): ?><tr><td><?= e($item['product_name']) ?><small><?= rupiah($item['price']) ?> / item</small></td><td><?= (int)$item['quantity'] ?></td><td><?= rupiah($item['subtotal']) ?></td></tr><?php endforeach; ?>
                    </tbody></table>
                    <div class="receipt-divider"></div>
                    <div class="receipt-total"><span>Total</span><strong><?= rupiah($transaction['total']) ?></strong></div>
                    <div class="receipt-total"><span>Bayar</span><strong><?= rupiah($transaction['paid']) ?></strong></div>
                    <div class="receipt-total change-total"><span>Kembalian</span><strong><?= rupiah($transaction['change_amount']) ?></strong></div>
                    <p class="receipt-thanks">Simpan struk ini sebagai bukti pembayaran.<br>Semoga hari Anda menyenangkan!</p>
                </section>
                <div class="receipt-bottom"><a class="primary-button" href="?page=kasir">Transaksi baru</a></div>
            <?php endif; ?>
        <?php endif; ?>
    </main>
    <footer class="footer">Kasir Bu Rina <span>•</span> Aplikasi kasir sederhana untuk warung</footer>
</div>
<script src="assets/app.js"></script>
</body>
</html>
