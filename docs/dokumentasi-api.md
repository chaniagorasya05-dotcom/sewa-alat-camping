# Dokumentasi REST API

Semua endpoint berada di bawah `/api` (contoh lokal: `http://localhost/sewa-camping/api`). Request/response menggunakan JSON kecuali parameter query. Semua endpoint selain `GET /auth/csrf` dan `POST /auth/login` memerlukan session login pegawai. Endpoint `POST`, `PUT`, `PATCH`, dan `DELETE` juga memerlukan header `X-CSRF-Token`.

## Format respons

Sukses:

```json
{"success":true,"data":{"message":"Contoh"}}
```

Gagal:

```json
{"success":false,"error":{"code":"VALIDATION_ERROR","message":"Tanggal sewa tidak valid."}}
```

Kesalahan stok dapat menyertakan `error.details` untuk menunjukkan item yang kurang. Password, API key, dan detail internal tidak pernah dikirim dalam response.

## Login dan session

### `GET /auth/csrf`

Membuat/mengambil token CSRF untuk session saat ini. Panggil sebelum login.

Contoh respons `200`:

```json
{"success":true,"data":{"csrf_token":"token-session"}}
```

### `POST /auth/login`

Login pegawai; password diperiksa dengan `password_verify`.

Request:

```http
POST /api/auth/login
Content-Type: application/json
X-CSRF-Token: token-session
```

```json
{"username":"USERNAME_PEGAWAI","password":"PASSWORD_PEGAWAI_LOKAL"}
```

Respons `200`:

```json
{"success":true,"data":{"employee":{"id":1,"username":"pegawai","full_name":"Pegawai Camping"},"csrf_token":"token-baru"}}
```

Respons gagal `401`:

```json
{"success":false,"error":{"code":"LOGIN_FAILED","message":"Username atau password salah."}}
```

### `GET /auth/me`

Mengambil identitas pegawai aktif dan token CSRF terbaru.

Respons `200`:

```json
{"success":true,"data":{"employee":{"id":1,"username":"pegawai","full_name":"Pegawai Camping"},"csrf_token":"token-session"}}
```

### `POST /auth/logout`

Mengakhiri session pegawai. Header `X-CSRF-Token` wajib.

Request body: `{}`. Respons `200`: `{"success":true,"data":{"message":"Anda telah keluar."}}`.

## Inventaris

### `GET /equipment`

Melihat seluruh inventaris.

Respons `200`:

```json
{"success":true,"data":{"items":[{"id":1,"name":"Tenda 4 Orang","type":"Tenda","stock":3,"capacity":"4 orang"}]}}
```

### `POST /equipment`

Menambahkan peralatan. `name` dan `type` wajib; `stock` bilangan bulat 0–1.000.000; `capacity` opsional.

Request:

```json
{"name":"Matras Camping","type":"Alas tidur","stock":6,"capacity":"Single"}
```

Respons `201`: `{"success":true,"data":{"id":4}}`.

### `PUT /equipment/{id}`

Mengubah nama, jenis, stok, dan kapasitas. Bentuk body sama dengan `POST`. Stok tidak boleh diturunkan di bawah jumlah pesanan aktif terbanyak yang bersamaan.

Contoh respons `200`: `{"success":true,"data":{"id":4}}`.

### `DELETE /equipment/{id}`

Menghapus peralatan yang belum pernah direferensikan oleh item penyewaan. Peralatan dengan riwayat menghasilkan `409 EQUIPMENT_HAS_HISTORY`.

Contoh respons `200`: `{"success":true,"data":{"id":4}}`.

## Ketersediaan dan penyewaan

### `GET /availability?start_date=YYYY-MM-DD&due_date=YYYY-MM-DD`

Menghitung stok yang tersedia untuk keseluruhan rentang tanggal inklusif. Pesanan `ordered` dan `taken` diperhitungkan. Status `taken` tetap menahan stok sesudah tanggal rencana pengembalian sampai barang ditandai `returned`; pesanan `cancelled` dan `returned` tidak menahan stok.

Respons `200`:

```json
{"success":true,"data":{"start_date":"2027-01-10","due_date":"2027-01-12","items":[{"id":1,"name":"Tenda 4 Orang","type":"Tenda","stock":3,"capacity":"4 orang","reserved":1,"available":2}]}}
```

Tanggal masa lalu, tanggal tidak valid, atau tanggal pengembalian sebelum tanggal sewa menghasilkan `422 VALIDATION_ERROR`.

### `POST /rentals`

Membuat penyewaan berstatus `ordered`. Nama, telepon, tanggal, dan sedikitnya satu item wajib. Telepon menerima 8–15 digit dengan spasi/tanda baca umum; server menyimpan bentuk ternormalisasi. Server mengunci baris inventaris, menghitung ulang stok pada rentang tanggal, lalu menyimpan penyewaan dan item dalam transaksi.

Request:

```json
{
  "renter_name":"Ayu Lestari",
  "phone":"0812-3456-7890",
  "start_date":"2027-01-10",
  "due_date":"2027-01-12",
  "items":[{"equipment_id":1,"quantity":1},{"equipment_id":2,"quantity":2}]
}
```

Respons `201` (ringkas):

```json
{"success":true,"data":{"rental":{"id":18,"start_date":"2027-01-10","due_date":"2027-01-12","status":"ordered","renter_name":"Ayu Lestari","renter_phone":"081234567890","items":[{"equipment_id":1,"name":"Tenda 4 Orang","type":"Tenda","capacity":"4 orang","quantity":1}],"overdue":false}}}
```

Jika stok pada periode itu tidak cukup, respons `409`:

```json
{"success":false,"error":{"code":"INSUFFICIENT_STOCK","message":"Stok tidak mencukupi pada rentang tanggal yang dipilih.","details":[{"equipment_id":1,"name":"Tenda 4 Orang","requested":3,"available":2}]}}
```

### `GET /rentals/returns`

Daftar penyewaan berstatus `ordered`/`taken`, dengan penyewaan `taken` terlambat diurutkan paling atas kemudian tanggal pengembalian terdekat. Penyewaan `returned` dan `cancelled` tidak disertakan.

Respons `200`:

```json
{"success":true,"data":{"items":[{"id":18,"start_date":"2027-01-10","due_date":"2027-01-12","status":"taken","renter_name":"Ayu Lestari","renter_phone":"081234567890","overdue":false,"items":[{"equipment_id":1,"name":"Tenda 4 Orang","type":"Tenda","capacity":"4 orang","quantity":1}]}]}}
```

### `GET /rentals/{id}`

Mengambil detail satu penyewaan dan itemnya. Respons `200` menggunakan bentuk objek `rental` yang sama seperti respons pembuatan. ID yang tidak ditemukan menghasilkan `404 RENTAL_NOT_FOUND`.

### `PATCH /rentals/{id}/status`

Mengubah status sesuai alur: `ordered` → `taken` atau `cancelled`; `taken` → `returned`. Perubahan lain ditolak. Tidak ada endpoint untuk menghapus penyewaan.

Request untuk mengembalikan:

```json
{"status":"returned"}
```

Respons `200`:

```json
{"success":true,"data":{"rental":{"id":18,"status":"returned","returned_at":"2027-01-12 15:10:00","items":[{"equipment_id":1,"name":"Tenda 4 Orang","type":"Tenda","capacity":"4 orang","quantity":1}]}}}
```

Transisi status yang tidak diizinkan menghasilkan `409 INVALID_STATUS_TRANSITION`.

## Riwayat penyewa

### `GET /renters/history?phone=081234567890`

Mencari penyewa berdasarkan nomor telepon ternormalisasi. Menampilkan seluruh status, item/jumlah, dan `late_days` untuk penyewaan `taken` atau `returned`.

Respons `200`:

```json
{"success":true,"data":{"renter":{"id":5,"full_name":"Ayu Lestari","phone":"081234567890"},"rentals":[{"id":18,"start_date":"2027-01-10","due_date":"2027-01-12","status":"returned","late_days":1,"items":[{"equipment_id":1,"name":"Tenda 4 Orang","type":"Tenda","capacity":"4 orang","quantity":1}]}]}}
```

Nomor yang belum terdaftar menghasilkan `200` dengan `"renter":null` dan `"rentals":[]`.

## Rekomendasi OmniRoute

### `POST /ai/recommendations`

Server mengambil katalog/stok yang tersedia untuk tanggal pilihan, mengirim cerita dan katalog ke endpoint OmniRoute yang dikonfigurasi, lalu memvalidasi format, ID, jumlah, dan ketersediaan ulang. Jawaban AI tidak disimpan ke database; pegawai dapat mengubah draf dan hanya penyewaan terkonfirmasi yang disimpan.

Request:

```json
{"story":"Camping tiga hari dua malam untuk dua orang, kemungkinan hujan.","start_date":"2027-01-10","due_date":"2027-01-12"}
```

Respons `200`:

```json
{"success":true,"data":{"start_date":"2027-01-10","due_date":"2027-01-12","items":[{"equipment_id":1,"name":"Tenda 4 Orang","type":"Tenda","capacity":"4 orang","quantity":1,"available":2,"reason":"Kapasitas sesuai untuk dua orang."}]}}
```

Jika belum dikonfigurasi, respons `503 AI_NOT_CONFIGURED`; timeout menghasilkan `504 AI_TIMEOUT`; kegagalan koneksi/provider/format menghasilkan `502` dengan pesan yang meminta pemilihan manual. Respons valid tanpa rekomendasi (`{"items":[]}`) menghasilkan sukses dengan daftar kosong, sehingga pegawai dapat melanjutkan secara manual. AI tidak menilai keamanan atau memberi navigasi rute.

## Status HTTP umum

- `200` berhasil.
- `201` data baru berhasil dibuat.
- `400` JSON tidak valid.
- `401` belum login atau kredensial salah.
- `403` token CSRF tidak valid.
- `404` resource/endpoint tidak ditemukan.
- `409` stok tidak cukup, stok di bawah reservasi, atau transisi status tidak valid.
- `413` body terlalu besar.
- `422` validasi input gagal.
- `500` kesalahan server umum tanpa detail sensitif.
- `502`/`503`/`504` kegagalan layanan rekomendasi AI.
