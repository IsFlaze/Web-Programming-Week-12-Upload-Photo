# CRUD Data Siswa dengan Upload Foto

Aplikasi latihan PHP dan MySQL untuk menambah, melihat, mengubah, dan menghapus data siswa beserta pas foto 3 × 4.

## Menjalankan di XAMPP

1. Salin folder proyek ke `/opt/lampp/htdocs/crud_upload`, misalnya dengan:

   ```bash
   sudo cp -r /path/ke/Web-Programming-Week-12-Upload-Photo /opt/lampp/htdocs/crud_upload
   ```

   Jika XAMPP terpasang di lokasi lain, gunakan direktori `htdocs` milik instalasi XAMPP tersebut.
2. Jalankan Apache dan MySQL melalui XAMPP.
3. Buka phpMyAdmin (`http://localhost/phpmyadmin`) dan jalankan SQL berikut:

   ```sql
   CREATE DATABASE db_siswa
     CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

   USE db_siswa;

   CREATE TABLE siswa (
     id INT AUTO_INCREMENT PRIMARY KEY,
     nis VARCHAR(11) NOT NULL UNIQUE,
     nama VARCHAR(50) NOT NULL,
     jenis_kelamin VARCHAR(10) NOT NULL,
     telp VARCHAR(15) NOT NULL,
     alamat TEXT NOT NULL,
     foto VARCHAR(200) NOT NULL
   );
   ```

4. Pastikan pengaturan database di `config.php` sesuai. Nilai awalnya mengikuti XAMPP: user `root`, tanpa password.
5. Buka `http://localhost/crud_upload/`.

Foto JPG, PNG, atau WEBP hingga 3 MB disimpan di folder `images/`. Folder tersebut harus dapat ditulisi oleh Apache.
