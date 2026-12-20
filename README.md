# Sewa Alat Camping

Aplikasi operasional penyewaan alat camping untuk pegawai: inventaris, pemeriksaan stok berdasarkan periode, pencatatan pesanan/pengembalian, pencarian riwayat penyewa, dan rekomendasi perlengkapan opsional melalui OmniRoute. Penyewa tidak login.

## Persyaratan

- Windows dengan XAMPP (Apache, MySQL/MariaDB), PHP 8.0+ (proyek ini diperiksa dengan PHP 8.2).
- Ekstensi PHP `PDO`, `pdo_mysql`, `curl`, `mbstring`, dan `session` aktif.
- Browser modern.
- Koneksi internet dan kredensial OmniRoute hanya jika ingin menggunakan rekomendasi AI.

Tidak ada framework atau Composer package yang diperlukan.

## Instalasi di XAMPP

1. Letakkan folder proyek di `C:\xampp\htdocs\sewa-camping`.
2. Jalankan Apache dan MySQL dari XAMPP Control Panel.
3. Salin `.env.example` sebagai `.env` di root proyek. Nilai DB contoh cocok untuk instalasi XAMPP lokal standar; ubah jika username, password, host, port, atau database berbeda.
4. Buka phpMyAdmin (`http://localhost/phpmyadmin`), pilih **Import**, lalu impor `database/sewa_camping.sql`. File SQL membuat database `sewa_camping`, tabel, dan 15 barang dengan stok simulasi untuk pengujian. Data seed memakai pemeriksaan nama+jenis sehingga aman dijalankan ulang dan tidak menimpa inventaris yang sudah ada. Stok simulasi dapat diedit dari halaman Inventaris sebelum pengujian/operasional.
5. Buat akun pegawai dengan password pilihan Anda. Di PowerShell, jalankan perintah berikut, lalu salin hash yang dihasilkan ke phpMyAdmin:

   ```powershell
   Read-Host 'Password baru' | php -r 'echo password_hash(trim(fgets(STDIN)), PASSWORD_DEFAULT), PHP_EOL;'
   ```

   ```sql
   INSERT INTO employees (username, full_name, password_hash)
   VALUES ('pegawai', 'Nama Pegawai', 'HASH_HASIL_PERINTAH_PHP');
   ```

6. Buka `http://localhost/sewa-camping/`. Root mengarahkan ke halaman `public/`; endpoint memakai rewrite di `api/.htaccess`. Jika Apache tidak memproses `.htaccess`, aktifkan `mod_rewrite` dan `AllowOverride All` untuk `htdocs`, lalu restart Apache.

### Login pegawai

Repository tidak menyertakan akun atau password bawaan. Tombol **Isi username pegawai** hanya mengisi username `pegawai`; masukkan password lokal yang Anda buat sendiri.

## Konfigurasi `.env`

`.env` tidak dilacak Git. Contoh:

```dotenv
APP_TIMEZONE=Asia/Jakarta
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=sewa_camping
DB_USER=root
DB_PASS=
OMNIROUTE_API_URL=https://omni.ib-center.com/v1/chat/completions
OMNIROUTE_API_KEY=
OMNIROUTE_MODEL=
```

Masukkan API key dan nama model yang disediakan akun OmniRoute pada `.env` lokal. URL, model, dan API key dibaca server PHP dari `.env`; nama model dan API key tidak ditaruh di browser. Jangan masukkan kredensial ke file `.env.example`, JavaScript, dokumentasi publik, atau repository. Fitur lain tetap dapat digunakan tanpa konfigurasi AI; halaman menampilkan kegagalan AI dan alur pemilihan manual.

## Database dan aturan stok

Schema lengkap ada di `database/sewa_camping.sql`. Tabel:

- `employees`: akun pegawai dan password hash.
- `equipment`: nama, jenis, stok, kapasitas opsional.
- `renters`: identitas dan nomor telepon ternormalisasi.
- `rentals`: tanggal, status, dan waktu transisi.
- `rental_items`: peralatan/jumlah setiap penyewaan.

Tanggal sewa dan kembali inklusif. Pesanan `ordered` dan `taken` yang tumpang tindih mengurangi stok; status `taken` yang belum dikembalikan tetap menahan stok sesudah tanggal rencana kembali. Status `returned` dan `cancelled` melepaskan stok tanpa menghapus riwayat.

## API dan pengujian

Dokumentasi route, payload, response, dan error ada di [docs/dokumentasi-api.md](docs/dokumentasi-api.md). Daftar kebutuhan final ada di [docs/daftar-kebutuhan.md](docs/daftar-kebutuhan.md).

Contoh menguji token dan login dengan `curl`:

```sh
curl -c cookies.txt http://localhost/sewa-camping/api/auth/csrf
```

Gunakan token `csrf_token` dari response pada header `X-CSRF-Token`:

```sh
curl -b cookies.txt -c cookies.txt -H "Content-Type: application/json" \
  -H "X-CSRF-Token: TOKEN_DARI_LANGKAH_SEBELUMNYA" \
  -d "{\"username\":\"USERNAME_PEGAWAI\",\"password\":\"PASSWORD_PEGAWAI_LOKAL\"}" \
  http://localhost/sewa-camping/api/auth/login
```

Uji alur API lokal (login, validasi input, stok bertumpang tindih, pembatalan, pengembalian, riwayat, dan mode AI belum dikonfigurasi). Isi kredensial akun lokal pada environment sebelum menjalankan:

```powershell
$env:TEST_LOGIN_USERNAME = 'pegawai'
$env:TEST_LOGIN_PASSWORD = Read-Host 'Password pegawai'
php tests\api_smoke.php
Remove-Item Env:\TEST_LOGIN_USERNAME, Env:\TEST_LOGIN_PASSWORD
```

Uji perhitungan ketersediaan tanpa menyentuh database operasional:

```powershell
php tests\availability_test.php
```

Smoke test API membuat beberapa data berawalan `TEST-` dan tidak menghapus riwayat pesanan. Jika `.env` berisi kredensial OmniRoute, tes tersebut juga mengirim permintaan rekomendasi ke layanan AI. Jalankan hanya pada database pengujian/demo dan jika pemakaian API AI diizinkan.

## Alur demo

1. Login sebagai pegawai.
2. Buka Inventaris untuk melihat/menambah/mengubah peralatan.
3. Di Penyewaan, pilih tanggal dan jumlah yang tersedia, lalu isi nama dan telepon penyewa.
4. Opsional: minta rekomendasi di halaman AI, edit jumlah, pindahkan draf ke penyewaan, lalu lengkapi data penyewa. Jika AI gagal, pilih peralatan manual.
5. Di Pengembalian, ubah status pesanan menjadi diambil, dikembalikan, atau batalkan pesanan yang belum diambil.
6. Di Riwayat penyewa, cari berdasarkan nomor telepon. Pembatalan tetap terlihat.

Tidak ada pembayaran online, peta/navigasi rute, atau penghapusan riwayat penyewaan.

## Catatan keamanan

- PDO prepared statements dan transaksi untuk penyewaan; peralatan dikunci saat stok divalidasi agar request bersamaan tidak menjual stok yang sama.
- Session pegawai, password hashing/verification, token CSRF, validasi server-side, dan escape output pada UI.
- Respons error internal tidak mengirimkan kredensial atau detail database. API key OmniRoute hanya digunakan oleh PHP server melalui HTTPS.
- Gunakan HTTPS dan kredensial database non-default pada server selain XAMPP lokal.
