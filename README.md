# Aplikasi Kasir Bu Rina

Aplikasi kasir sederhana berbasis **PHP, MySQL, HTML, CSS, dan JavaScript**. Aplikasi dibuat sebagai implementasi studi kasus "Aplikasi Kasir Bu Rina" pada materi Bab I – Entrepreneurship in Action.

## Fitur

- Halaman kasir tanpa login dan tanpa dashboard/admin.
- Pencarian barang berdasarkan nama atau kategori.
- Keranjang belanja dengan tombol tambah/kurangi jumlah.
- Perhitungan total, uang diterima, dan kembalian.
- Penyimpanan transaksi dan detail transaksi ke MySQL.
- Stok barang otomatis berkurang setelah transaksi berhasil.
- Cetak struk transaksi.
- Daftar barang untuk tambah, edit harga/stok, dan hapus barang.
- Riwayat maksimal 100 transaksi terakhir, jumlah transaksi, serta total penjualan hari ini.
- Validasi pembayaran dan stok dilakukan kembali di sisi PHP/database.

## Kebutuhan

- XAMPP (Apache dan MySQL)
- PHP 8.0 atau lebih baru
- MySQL/MariaDB
- Browser modern

## Cara menjalankan dengan XAMPP

1. Ekstrak folder `aplikasi_kasir_bu_rina` ke `C:\xampp\htdocs\`.
2. Buka XAMPP Control Panel, lalu jalankan **Apache** dan **MySQL**.
3. Buka `http://localhost/phpmyadmin`.
4. Pilih menu **Import**, pilih file `database.sql` dari folder aplikasi, lalu tekan **Import/Kirim**. File SQL akan membuat database `aplikasi_kasir_bu_rina`, tabel, dan beberapa barang contoh.
5. Periksa `config/database.php`. Konfigurasi standar XAMPP adalah host `localhost`, user `root`, dan password kosong. Sesuaikan bila MySQL Anda memakai password.
6. Buka `http://localhost/aplikasi_kasir_bu_rina/`.

## Cara menggunakan

1. Buka menu **Barang** untuk menambah barang, mengubah harga/stok, atau menghapus barang yang belum pernah masuk transaksi.
2. Buka menu **Kasir**, cari barang lalu klik kartu barang untuk memasukkannya ke keranjang.
3. Atur jumlah barang menggunakan tombol `+` dan `−`.
4. Isi **Uang diterima**. Tombol proses pembayaran aktif setelah jumlah uang mencukupi total belanja.
5. Konfirmasi transaksi. Aplikasi menyimpan transaksi, detail barang, dan mengurangi stok secara otomatis.
6. Pada halaman struk, tekan **Cetak struk** untuk mencetak atau menyimpan sebagai PDF dari browser.
7. Menu **Riwayat** menampilkan transaksi sebelumnya.

## Struktur folder

```text
aplikasi_kasir_bu_rina/
├── assets/
│   ├── app.js
│   └── style.css
├── config/
│   └── database.php
├── database.sql
├── index.php
└── README.md
```

## Catatan

- Tidak ada akun admin, level pengguna, atau halaman dashboard admin. Aplikasi langsung membuka halaman kasir.
- Menu **Barang** disediakan agar kasir dapat mengelola daftar barang tanpa login admin.
- Aplikasi ini cocok untuk latihan/proyek sekolah dan penggunaan lokal sederhana. Karena tidak memakai autentikasi, jangan mempublikasikannya langsung ke internet atau jaringan umum tanpa menambahkan pengamanan login, HTTPS, backup, dan pembatasan akses.
- Mata uang yang digunakan adalah Rupiah (Rp).
