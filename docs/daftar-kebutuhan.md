# Daftar Kebutuhan — Sewa Alat Camping

## Dasar analisis

Dokumen ini mengikuti transkrip dan ringkasan kebutuhan final kasus 4 yang telah diverifikasi dan diberikan pengguna. Keputusan final tersebut menjadi sumber ruang lingkup; tidak ada fitur lain yang diasumsikan sebagai kebutuhan pengguna.

## Aktor

- **Pegawai:** satu-satunya pengguna aplikasi; login untuk mengelola inventaris, penyewaan, pengembalian, riwayat penyewa, dan rekomendasi peralatan.
- **Penyewa:** tidak login; identitas dan nomor teleponnya dicatat oleh pegawai pada penyewaan.
- **OmniRoute AI:** layanan server-ke-server untuk menghasilkan rekomendasi peralatan dari cerita perjalanan dan stok yang tersedia.

## Kebutuhan fungsional

1. **Login pegawai**
   - Pegawai masuk menggunakan username dan password.
   - Penyewa tidak memerlukan akun atau login.
2. **Inventaris**
   - Pegawai dapat melihat, menambah, mengubah, dan menghapus data peralatan yang belum pernah dipakai dalam penyewaan.
   - Data mencakup nama, jenis, jumlah stok, dan kapasitas opsional.
3. **Penyewaan**
   - Pegawai mencatat nama penyewa, nomor telepon, tanggal sewa, tanggal pengembalian, peralatan, dan jumlahnya.
   - Aplikasi menolak tanggal yang tidak valid, tanggal sewa lampau, tanggal pengembalian sebelum tanggal sewa, dan jumlah yang melebihi stok tersedia pada rentang tanggal tersebut.
   - Pengecekan stok dilakukan terhadap pesanan berstatus `ordered` dan `taken` yang tumpang tindih. Penyewaan `taken` yang belum dikembalikan tetap menahan stok sesudah tanggal rencana pengembaliannya. Status `returned` dan `cancelled` tidak menahan stok.
4. **Status penyewaan**
   - Status yang digunakan: `ordered`, `taken`, `returned`, `cancelled`.
   - Alur yang diizinkan: `ordered` → `taken` atau `cancelled`; `taken` → `returned`.
   - Penyewaan yang dibatalkan tetap disimpan; tidak ada endpoint penghapusan riwayat penyewaan.
5. **Daftar pengembalian**
   - Menampilkan penyewaan yang belum dikembalikan dan belum dibatalkan.
   - Penyewaan berstatus `taken` yang melewati tanggal pengembalian tampil paling atas, kemudian tanggal pengembalian terdekat.
6. **Riwayat penyewa**
   - Pegawai mencari berdasarkan nomor telepon.
   - Riwayat menampilkan peralatan/jumlah, status, pembatalan, serta jumlah hari terlambat untuk penyewaan yang terlambat.
7. **Rekomendasi AI**
   - Pegawai memasukkan cerita/kebutuhan perjalanan dan tanggal sewa/pengembalian.
   - Server mengirim kebutuhan tersebut beserta katalog dan stok tersedia ke OmniRoute.
   - Rekomendasi hanya boleh berisi peralatan yang tersedia untuk rentang tanggal yang dipilih, lalu divalidasi ulang di server.
   - Pegawai dapat mengubah pilihan/jumlah sebelum menggunakannya sebagai draf penyewaan.
   - Rekomendasi tidak disimpan sebagai data terpisah; hanya penyewaan yang disimpan setelah pegawai mengisi identitas penyewa dan mengonfirmasi draf.
   - AI tidak diminta atau digunakan untuk menilai keamanan rute.
   - Jika AI gagal/tidak dikonfigurasi, aplikasi menampilkan pesan dan tetap menyediakan alur pemilihan manual.

## Kebutuhan nonfungsional

- PHP native yang kompatibel dengan PHP 8.2/XAMPP, MySQL/InnoDB, PDO, HTML, CSS, dan JavaScript tanpa framework berat.
- REST API mengirim dan menerima JSON serta memakai HTTP status yang sesuai.
- Query database menggunakan prepared statements.
- Password pegawai disimpan dengan `password_hash` dan diverifikasi dengan `password_verify`.
- API key OmniRoute hanya dibaca di server dari `.env`; `.env` diabaikan Git.
- Input divalidasi di server; keluaran browser di-escape.
- Session cookie memakai HttpOnly, SameSite Strict, dan Secure bila HTTPS; endpoint perubahan data dilindungi token CSRF.
- Transaksi dan penguncian baris inventaris mencegah dua pesanan serentak mengambil stok yang sama.
- Aplikasi responsif dan memberi pesan keberhasilan/kegagalan yang dapat dipahami pegawai.

## Alur utama

1. Pegawai login.
2. Pegawai melihat atau memperbarui inventaris.
3. Untuk membuat penyewaan, pegawai memilih tanggal; sistem menampilkan stok tersedia pada rentang itu.
4. Pegawai dapat memasukkan cerita perjalanan untuk memperoleh rekomendasi, mengeditnya, atau memilih peralatan secara manual.
5. Pegawai mengisi nama dan telepon penyewa, mengonfirmasi item/jumlah, lalu menyimpan. Server memvalidasi ulang stok dalam transaksi.
6. Ketika barang diserahkan, pegawai mengubah status ke `taken`; pembatalan pesanan `ordered` mengubah status ke `cancelled` tanpa menghapus riwayat.
7. Pegawai memantau daftar pengembalian dan menandai barang yang kembali sebagai `returned`.
8. Pegawai dapat mencari riwayat dengan nomor telepon.

## Aturan bisnis dan pengecualian ruang lingkup

- Rentang tanggal bersifat inklusif. Dua penyewaan aktif yang berbagi satu tanggal dianggap bertumpang tindih.
- Pembatalan dan pengembalian mengembalikan ketersediaan stok, tetapi catatan penyewaan dan itemnya tetap tersimpan.
- Stok inventaris tidak boleh dikurangi di bawah jumlah maksimum yang telah dipesan bersamaan untuk suatu rentang.
- Peralatan yang sudah direferensikan riwayat penyewaan tidak dapat dihapus agar riwayat tetap utuh.
- Tidak dibuat pembayaran online, peta/navigasi rute, atau penghapusan riwayat pesanan yang dibatalkan.
