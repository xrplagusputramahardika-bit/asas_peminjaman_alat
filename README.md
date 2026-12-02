# Sistem Peminjaman Alat

## Menjalankan aplikasi dengan XAMPP

1. Pastikan folder proyek ada di dalam document root Apache, misalnya `C:\Andzzvg\htdocs\sistem_peminjaman_asas`.
2. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
3. Buka `http://localhost/phpmyadmin`, buat database `db_peminjaman_alat`, lalu impor file `db_peminjaman_alat.sql`.
4. Buat backup database sebelum migrasi, lalu dari PowerShell jalankan migrasi di folder proyek:

   ```powershell
   C:\xampp\php\php.exe migrations\20261130_unit_inventory.php
   C:\xampp\php\php.exe migrations\20261202_alat_images.php
   C:\xampp\php\php.exe migrations\20261202_max_active_units.php
   C:\xampp\php\php.exe migrations\20261202_archived_tools.php
   ```

   Migrasi pertama mempertahankan data, mengubah stok lama menjadi unit aset, dan mengaitkan peminjaman aktif. Migrasi kedua menambahkan gambar pada data alat. Migrasi ketiga membatasi peminjaman aktif hingga 3 unit per peminjam. Migrasi keempat menambahkan arsip alat; alat yang diarsipkan disembunyikan dari katalog, tetapi data peminjaman, unit, dan fotonya tetap dipertahankan dan dapat dipulihkan oleh petugas/admin. Perintah ini hanya dapat dijalankan melalui CLI.
5. Jika konfigurasi MySQL berbeda dari bawaan XAMPP (`127.0.0.1`, user `root`, tanpa password), atur environment `DB_HOST`, `DB_NAME`, `DB_USER`, dan `DB_PASSWORD` sebelum menjalankan migrasi atau aplikasi.
6. Buka `http://localhost/sistem_peminjaman_asas/` dan gunakan salah satu akun demo:

   | Peran | Username | Password |
   | --- | --- | --- |
   | Admin | `admin` | `admin123` |
   | Petugas | `petugas1` | `petugas123` |

Akun dengan peran **Peminjam** dapat masuk melalui halaman yang sama. Admin dapat membuat akun peminjam dari menu **Data User** dengan memilih peran Peminjam. Portal peminjam menampilkan katalog barang beserta stok tersedia, menerima pengajuan peminjaman, dan menampilkan riwayat peminjaman milik akun tersebut. Petugas mengelola persetujuan pengajuan, inventaris, dan pengembalian melalui panel petugas; petugas/admin dapat mencetak struk peminjaman dan pengembalian dari riwayat masing-masing. Menu data pengguna dan laporan hanya tersedia untuk admin.

Foto alat disimpan di `uploads/alat/` dan kolom `alat.gambar` menyimpan nama file saja, misalnya `1.jpg`.

## Backup dan pemulihan data

Admin dapat membuka menu **Backup & Restore** untuk mengunduh file SQL database (termasuk tabel, view, routine, trigger, dan event) atau ZIP berisi data beserta foto di `uploads/alat/`. Simpan backup di lokasi aman di luar folder proyek dan buat backup secara berkala. File `.sql` tidak mencakup foto; gunakan ZIP untuk menyimpan file foto. Backup SQL memerlukan executable `mysqldump.exe`/`mariadb-dump.exe`; jika tidak berada di lokasi standar XAMPP, atur environment `MYSQLDUMP_PATH`.

Menu pemulihan admin menerima ZIP buatan aplikasi maupun file `.sql` hasil `mysqldump` untuk nama database yang sama. Restore mengembalikan snapshot: data yang ada di file backup akan muncul kembali, jadi ini bukan fitur untuk mengosongkan database. ZIP memulihkan data dan foto alat; SQL memulihkan database saja. Unduh backup terbaru sebelum memulihkan. Impor SQL tidak transaksional dan dapat meninggalkan perubahan sebagian jika proses gagal. Pemulihan melalui aplikasi memerlukan database yang dapat diakses dan sesi admin aktif; jika database tidak dapat diakses, gunakan klien MySQL/MariaDB atau phpMyAdmin untuk mengimpor SQL. Restore SQL memerlukan executable `mysql.exe`/`mariadb.exe`; jika tidak berada di lokasi standar XAMPP, atur `MYSQL_CLIENT_PATH`.

Admin juga dapat memilih **Backup lalu Kosongkan Data**. Aplikasi membuat dan mengunduh ZIP sebelum menghapus data tabel operasional serta foto alat; akun admin dan catatan migrasi dipertahankan agar admin tetap dapat masuk. Unggah ZIP tersebut di formulir Restore untuk mengembalikan data dan foto.

## Scanner dan barcode

- Setiap unit beridentitas unik dengan kode seperti `PC-0007`; nomor urut kode tidak digunakan ulang. Nomor seri, tahun perolehan, lokasi, kelompok/meja, kondisi, dan foto dicatat pada halaman **Kelola Unit**.
- Barcode pabrik (EAN/UPC) hanya mengenali model dan boleh sama untuk beberapa alat. Peminjaman, pengembalian, dan pencetakan label menggunakan kode aset unit.
- Halaman **Cetak QR Unit** mencetak QR per unit. Isi QR hanya kode aset; scanner kamera dan input manual mencari unit berdasarkan kode tersebut.
- Kamera browser memerlukan izin dan `localhost` atau HTTPS. Pemindaian dan pembuatan QR memakai pustaka JavaScript dari CDN, sehingga memerlukan koneksi internet.
