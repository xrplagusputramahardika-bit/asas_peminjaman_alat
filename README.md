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
   ```

   Migrasi pertama mempertahankan data, mengubah stok lama menjadi unit aset, dan mengaitkan peminjaman aktif. Migrasi kedua menambahkan gambar pada data alat. Migrasi ketiga membatasi peminjaman aktif hingga 3 unit per peminjam. Perintah ini hanya dapat dijalankan melalui CLI.
5. Jika konfigurasi MySQL berbeda dari bawaan XAMPP (`127.0.0.1`, user `root`, tanpa password), atur environment `DB_HOST`, `DB_NAME`, `DB_USER`, dan `DB_PASSWORD` sebelum menjalankan migrasi atau aplikasi.
6. Buka `http://localhost/sistem_peminjaman_asas/` dan gunakan salah satu akun demo:

   | Peran | Username | Password |
   | --- | --- | --- |
   | Admin | `admin` | `admin123` |
   | Petugas | `petugas1` | `petugas123` |

Akun dengan peran **Peminjam** dapat masuk melalui halaman yang sama. Admin dapat membuat akun peminjam dari menu **Data User** dengan memilih peran Peminjam. Portal peminjam menampilkan katalog barang beserta stok tersedia, menerima pengajuan peminjaman, dan menampilkan riwayat peminjaman milik akun tersebut. Petugas mengelola persetujuan pengajuan, inventaris, dan pengembalian melalui panel petugas; petugas/admin dapat mencetak struk peminjaman dan pengembalian dari riwayat masing-masing. Menu data pengguna dan laporan hanya tersedia untuk admin.

Foto alat disimpan di `uploads/alat/` dan kolom `alat.gambar` menyimpan nama file saja, misalnya `1.jpg`.

## Scanner dan barcode

- Setiap unit beridentitas unik dengan kode seperti `PC-0007`; nomor urut kode tidak digunakan ulang. Nomor seri, tahun perolehan, lokasi, kelompok/meja, kondisi, dan foto dicatat pada halaman **Kelola Unit**.
- Barcode pabrik (EAN/UPC) hanya mengenali model dan boleh sama untuk beberapa alat. Peminjaman, pengembalian, dan pencetakan label menggunakan kode aset unit.
- Halaman **Cetak QR Unit** mencetak QR per unit. Isi QR hanya kode aset; scanner kamera dan input manual mencari unit berdasarkan kode tersebut.
- Kamera browser memerlukan izin dan `localhost` atau HTTPS. Pemindaian dan pembuatan QR memakai pustaka JavaScript dari CDN, sehingga memerlukan koneksi internet.
