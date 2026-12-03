# LTAid Wiki

Aplikasi internal untuk mencatat kasus dan pola penyalahgunaan jangka panjang yang telah ditinjau. Login memakai Wikimedia OAuth; hanya nama pengguna yang disetujui admin yang dapat mengakses aplikasi. Jangan masukkan data pribadi atau tuduhan yang belum didukung bukti publik.

## Requirement

Berlaku untuk Windows, Linux, dan macOS:

- PHP **8.2+** dengan ekstensi `curl`, `PDO`, dan `pdo_mysql`
- Composer **2**
- MySQL **8.0+** atau MariaDB yang kompatibel
- Akses internet dan consumer Wikimedia OAuth 1.0a untuk menguji proses login

Toolforge menggunakan PHP **8.4**. Pastikan perintah `php`, `composer`, dan `mysql` tersedia di terminal. Cek instalasi dengan `php -v`, `php -m`, `composer --version`, dan `mysql --version`.

## Uji sintaksis

Dari direktori utama proyek, pasang dependency dan validasi Composer:

```sh
composer install
composer validate --strict
composer check-platform-reqs
```

Lint semua file PHP tanpa menjalankan aplikasi:

**Linux / macOS (Terminal):**

```sh
find app public_html -type f -name '*.php' -print0 | xargs -0 -n1 php -l
```

**Windows (PowerShell):**

```powershell
Get-ChildItem app,public_html -Filter *.php -Recurse | ForEach-Object {
    php -l $_.FullName
    if ($LASTEXITCODE -ne 0) { exit 1 }
}
```

Setiap file harus menampilkan `No syntax errors detected`. Proyek ini belum menyediakan automated test suite; lint hanya memeriksa sintaksis PHP, bukan alur aplikasi.

## Uji coba lokal (sandbox)

Gunakan database lokal khusus pengujian—jangan memakai database produksi.

1. Buat database dan impor skema. Buka MySQL client dari direktori proyek:

   ```sh
   mysql -u root -p
   ```

   Jalankan perintah berikut di prompt MySQL:

   ```sql
   CREATE DATABASE ltaidwiki CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   USE ltaidwiki;
   SOURCE database/schema.sql;
   ```

2. Salin `.env.example` menjadi `.env` (`cp .env.example .env` di Linux/macOS, atau `Copy-Item .env.example .env` di PowerShell). Isi kredensial database lokal dan consumer key/secret Wikimedia. Atur callback berikut, persis sama dengan yang didaftarkan pada consumer:

   ```dotenv
   APP_ENV=local
   APP_URL=http://localhost:8000
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=ltaidwiki
   DB_USER=...
   DB_PASSWORD=...
   WIKIMEDIA_CALLBACK_URL=http://localhost:8000/oauth.php?callback=1
   ```

   Daftarkan callback tersebut pada consumer OAuth Wikimedia dan aktifkan grant identitas (`identify`). Jangan bagikan atau commit `.env`.

3. Tambahkan akun Wikimedia penguji sebagai admin awal. Ganti nilainya dengan nama pengguna persis seperti di Wikimedia:

   ```sql
   INSERT INTO authorized_users (username, role)
   VALUES ('NamaPenggunaPenguji', 'admin');
   ```

4. Jalankan server dari direktori utama proyek:

   ```sh
   php -S 127.0.0.1:8000 -t public_html
   ```

5. Buka <http://localhost:8000>, login, lalu coba alur yang diperlukan. Hentikan server dengan `Ctrl+C`.

Jika ekstensi `pdo_mysql` tidak aktif, aktifkan pada konfigurasi `php.ini` yang dipakai CLI, lalu cek kembali dengan `php -m`. Pastikan document root tetap `public_html`.

## Rilis atau pemeliharaan di Toolforge

Uji sintaksis dan alur penting di sandbox terlebih dahulu. Untuk deploy atau pembaruan:

1. Cadangkan berkas aplikasi dan ToolsDB sebelum perubahan.
2. Tempatkan root proyek langsung di `$HOME`, sehingga document root-nya `$HOME/public_html`. Pastikan direktori itu berisi konten dari `public_html/` proyek, sedangkan `app/`, `vendor/`, `.env`, dan berkas proyek lain tetap di `$HOME` (di luar document root). Dari `$HOME`, pasang dependency produksi:

   ```sh
   composer install --no-dev --optimize-autoloader
   ```

3. Gunakan ToolsDB untuk data aplikasi, bukan Wiki Replica yang read-only. Nama database berbentuk `<credential-user>__<database-name>`; set `DB_HOST=tools.db.svc.wikimedia.cloud` dan `DB_NAME` ke nama lengkap tersebut. Untuk autentikasi, isi `DB_USER`/`DB_PASSWORD` di lingkungan Toolforge atau biarkan kosong agar aplikasi memakai `$HOME/replica.my.cnf`.
4. Untuk instalasi baru, pilih database yang benar lalu jalankan `database/schema.sql`. Untuk database lama dengan enum `pending/user/admin`, jalankan migrasi `database/migrations/20261128_authorized_user_allowlist.sql` **satu kali**; jangan jalankan migrasi itu pada instalasi baru.
5. Atur `APP_ENV=production`, `APP_URL=https://<tool-name>.toolforge.org`, rahasia OAuth, dan callback yang sama persis pada consumer Wikimedia:

   ```text
   https://<tool-name>.toolforge.org/oauth.php?callback=1
   ```

   Simpan rahasia di lingkungan runtime atau `.env` privat di luar document root. Pastikan nama admin awal sudah ada di `authorized_users`.
6. Mulai layanan pertama kali dengan `toolforge webservice php8.4 start`; setelah pembaruan, gunakan `toolforge webservice php8.4 restart`. Jika gagal, periksa log webservice Toolforge dan `$HOME/error.log`, lalu validasi kembali konfigurasi serta koneksi database.

Gunakan HTTPS di produksi, batasi akses kredensial database pada database aplikasi, dan tinjau kebijakan akses serta retensi data sebelum memasukkan catatan nyata.
