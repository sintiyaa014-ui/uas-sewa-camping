# Aplikasi Sewa Alat Camping (PMI 1326, Studi Kasus 4)

PHP 8 + MySQL, tanpa framework. Frontend HTML/JS biasa.

## Menjalankan
1. Buat basis data dan data awal: `mysql -u root -p < database.sql`
2. Salin `config.local.example.php` menjadi `config.local.php`, isi `ai.key` dan
   `ai.model` (dibagikan di Zoom) serta kredensial MySQL jika bukan root tanpa sandi.
   File ini sudah masuk `.gitignore`, **jangan di-commit**.
3. Jalankan dari folder ini: `php -S localhost:8000`
   (atau taruh di `htdocs` XAMPP), lalu buka `http://localhost:8000`.
4. Masuk: pengguna `petugas`, kata sandi `1234`.

Perlu ekstensi PHP `pdo_mysql` dan `curl`.

## Berkas
| Berkas | Isi |
|---|---|
| `KEBUTUHAN.md` | Daftar kebutuhan dari rekaman |
| `ENDPOINT.md` | Daftar endpoint, contoh permintaan dan jawaban |
| `database.sql` | Skema dan data awal |
| `api/` | 12 endpoint |
| `lib/logika.php` | Logika murni: hitung stok, urutan daftar, validasi keluaran AI |
| `lib/ai.php` | Panggilan ke OmniRoute (hanya di sisi server) |
| `tests/test_logika.php` | Tes logika: `php tests/test_logika.php` |

## Keputusan rancangan (untuk tanya jawab)
- **Anti-bentrok**: stok tersedia dihitung per hari pada rentang sewa (pemakaian
  tertinggi, bukan jumlah semua sewa). Cek dan simpan dalam satu transaksi dengan
  `SELECT ... FOR UPDATE` pada baris alat.
- **Batal tidak menghapus**: hanya ganti status, agar riwayat penyewa utuh.
- **AI**: API key hanya di server. Keluaran AI divalidasi (alat harus ada dan
  tersedia, jumlah dibatasi). Tidak menyimpan apa pun; petugas mengubah dulu.
  AI gagal → pesan "AI macet", form manual tetap jalan.
- **Keamanan dasar**: `password_hash`, kueri berparameter (PDO), sesi
  HttpOnly + SameSite, permintaan ubah-data wajib JSON (anti CSRF sederhana),
  batas percobaan login, pesan galat server tidak membocorkan detail, keluaran
  di frontend di-escape.
