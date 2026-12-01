<?php
// Sesuaikan konfigurasi ini dengan MySQL di komputer Anda.
$host = 'localhost';
$dbname = 'aplikasi_kasir_bu_rina';
$username = 'root';
$password = '';

$dsn = "mysql:host={$host};dbname={$dbname};charset=utf8mb4";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $pdo = new PDO($dsn, $username, $password, $options);
} catch (PDOException $e) {
    http_response_code(500);
    echo '<!doctype html><html lang="id"><meta charset="utf-8"><title>Koneksi Database</title>';
    echo '<body style="font-family:Arial,sans-serif;padding:32px;max-width:720px;margin:auto">';
    echo '<h2>Database belum terhubung</h2>';
    echo '<p>Pastikan MySQL sudah aktif, database <b>aplikasi_kasir_bu_rina</b> sudah dibuat, dan pengaturan di <code>config/database.php</code> sudah benar.</p>';
    echo '<p>Impor file <code>database.sql</code> melalui phpMyAdmin, lalu muat ulang halaman ini.</p>';
    echo '</body></html>';
    exit;
}
