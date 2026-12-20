# Daftar Endpoint API

Alamat endpoint di tabel bersifat relatif terhadap folder aplikasi. Dengan
struktur XAMPP saat ini (`htdocs/UAS_Sewa_Camping/UAS_Sewa_Camping`), URL lengkap
misalnya `http://localhost/UAS_Sewa_Camping/UAS_Sewa_Camping/api/alat.php`.
Jika memakai server PHP bawaan dari folder aplikasi, gunakan
`http://localhost:8000/api/alat.php`.
Permintaan dan jawaban berformat JSON. Permintaan yang mengubah data wajib
memakai header `Content-Type: application/json`. Login memakai cookie sesi.

Bentuk jawaban:

```json
{ "ok": true,  "data": { } }
{ "ok": false, "pesan": "Penjelasan untuk manusia", "detail": { } }
```

Kode status: 200/201 berhasil, 400 JSON rusak, 401 belum masuk, 404 tidak ada,
405 metode salah, 409 bentrok (stok / status), 415 bukan JSON, 422 isian tidak
valid, 429 terlalu banyak percobaan masuk, 500 galat server,
503/502 AI tidak bisa dipakai.

| # | Metode | Alamat | Fungsi | Login |
|---|---|---|---|---|
| 1 | GET | `/api/login.php` | Cek siapa yang sedang masuk | tidak |
| 2 | POST | `/api/login.php` | Masuk | tidak |
| 3 | POST | `/api/logout.php` | Keluar | tidak |
| 4 | GET | `/api/alat.php` | Daftar alat (+ jumlah tersedia jika tanggal diberikan) | ya |
| 5 | POST | `/api/alat.php` | Tambah alat | ya |
| 6 | PUT | `/api/alat.php?id=` | Ubah / nonaktifkan alat | ya |
| 7 | GET | `/api/sewa.php` | Daftar sewa (`?status=`) atau satu sewa (`?id=`) | ya |
| 8 | POST | `/api/sewa.php` | Buat sewa (cek stok) | ya |
| 9 | PATCH | `/api/sewa.php?id=` | Ubah status sewa | ya |
| 10 | GET | `/api/belum_kembali.php` | Daftar harian belum kembali | ya |
| 11 | GET | `/api/penyewa.php?no_hp=` | Riwayat satu penyewa | ya |
| 12 | POST | `/api/ai_saran.php` | Saran paket alat dari AI (tidak menyimpan apa pun) | ya |

---

## 1-2. `/api/login.php`

**GET**: sudah masuk? Jawaban 200:
```json
{ "ok": true, "data": { "id": 1, "nama": "Petugas Toko" } }
```
Belum masuk: 401.

**POST**: masuk.
```json
{ "username": "petugas", "password": "1234" }
```
Jawaban 200: sama seperti di atas. Salah: 401 `Nama pengguna atau kata sandi salah.`
Lima kali salah berturut-turut: 429, tunggu 60 detik.

## 3. `POST /api/logout.php`
Permintaan: `{}`. Jawaban: `{ "ok": true, "data": { "pesan": "Sudah keluar." } }`

## 4. `GET /api/alat.php`
Parameter opsional: `semua=1` (termasuk alat nonaktif), `tanggal_ambil` dan
`tanggal_kembali` (keduanya, format `YYYY-MM-DD`) untuk menghitung `tersedia`.

Contoh: `GET /api/alat.php?tanggal_ambil=2026-12-24&tanggal_kembali=2026-12-26`
```json
{ "ok": true, "data": [
  { "id": 1, "nama": "Tenda Dome 4 Orang", "jenis": "tenda", "jumlah": 5,
    "kapasitas": 4, "satuan": "orang", "aktif": true, "tersedia": 2 }
] }
```

## 5. `POST /api/alat.php`
```json
{ "nama": "Tenda Dome 6 Orang", "jenis": "tenda", "jumlah": 2, "kapasitas": 6 }
```
`jenis`: tenda | tas | kompor | lainnya. `kapasitas` wajib untuk tenda dan tas.
Jawaban 201: objek alat seperti di atas. Isian salah: 422.

## 6. `PUT /api/alat.php?id=1`
Isi sama seperti POST, ditambah `"aktif": true|false`. Menurunkan `jumlah` di
bawah yang sudah dipesan/dibawa penyewa ditolak dengan 409.

## 7. `GET /api/sewa.php`
`?id=12` untuk satu sewa, atau `?status=dipesan` untuk menyaring (maksimal 100 terbaru).
```json
{ "ok": true, "data": {
  "id": 12, "penyewa_id": 3, "nama_penyewa": "Budi", "no_hp": "081234567890",
  "tanggal_ambil": "2026-12-24", "tanggal_kembali": "2026-12-26",
  "status": "dipesan", "catatan": null, "dikembalikan_pada": null, "terlambat": false,
  "items": [ { "alat_id": 1, "nama": "Tenda Dome 4 Orang", "jenis": "tenda", "jumlah": 2 } ]
} }
```

## 8. `POST /api/sewa.php`
```json
{
  "nama_penyewa": "Budi", "no_hp": "0812-3456-7890",
  "tanggal_ambil": "2026-12-24", "tanggal_kembali": "2026-12-26",
  "catatan": "Ambil sore", "dari_ai": false,
  "items": [ { "alat_id": 1, "jumlah": 2 }, { "alat_id": 5, "jumlah": 1 } ]
}
```
Jawaban 201: objek sewa (status awal `dipesan`).
Stok kurang: 409
```json
{ "ok": false,
  "pesan": "Stok tidak cukup pada tanggal tersebut (Tenda Dome 4 Orang: diminta 7, tersedia 5).",
  "detail": { "bentrok": [ { "alat_id": 1, "nama": "Tenda Dome 4 Orang", "diminta": 7, "tersedia": 5 } ] } }
```
Cek stok dan penyimpanan terjadi dalam satu transaksi dengan penguncian baris alat,
sehingga dua petugas tidak bisa sama-sama berhasil memesan sisa terakhir.

## 9. `PATCH /api/sewa.php?id=12`
```json
{ "status": "diambil" }
```
Perpindahan yang diizinkan: dipesan → diambil, dipesan → batal, diambil → kembali.
Selain itu 409. Status `batal` tidak menghapus data.

## 10. `GET /api/belum_kembali.php`
Sewa berstatus dipesan atau diambil. Terlambat paling atas (yang paling lama telat
di atas), sisanya urut tanggal kembali terdekat.
```json
{ "ok": true, "data": { "hari_ini": "2026-12-20", "terlambat": 1, "daftar": [
  { "id": 7, "nama_penyewa": "Sari", "status": "diambil", "terlambat": true,
    "hari_terlambat": 2, "tanggal_kembali": "2026-12-18", "items": [ ] }
] } }
```

## 11. `GET /api/penyewa.php?no_hp=081234567890`
Format nomor bebas (`+62...`, `0812-...`), dinormalisasi otomatis.
```json
{ "ok": true, "data": {
  "penyewa": { "id": 3, "nama": "Budi", "no_hp": "081234567890" },
  "ringkasan": { "total_sewa": 4, "kali_telat": 1, "kali_batal": 3 },
  "riwayat": [ { "id": 12, "status": "batal", "pernah_telat": false, "items": [ ] } ]
} }
```
Nomor belum ada: 404.

## 12. `POST /api/ai_saran.php`
```json
{ "cerita": "Mau ke gunung bertiga, 2 malam, katanya sering hujan",
  "tanggal_ambil": "2026-12-24", "tanggal_kembali": "2026-12-26" }
```
Jawaban 200:
```json
{ "ok": true, "data": {
  "saran": [ { "alat_id": 1, "nama": "Tenda Dome 4 Orang", "jumlah": 1, "alasan": "Muat untuk 3 orang" },
             { "alat_id": 8, "nama": "Jas Hujan Ponco", "jumlah": 3, "alasan": "Antisipasi hujan" } ],
  "catatan": [],
  "pesan": "Ini hanya saran. Ubah dulu jika perlu, lalu simpan."
} }
```
Tidak ada yang disimpan; petugas mengubah saran lalu menyimpannya lewat endpoint 8.

Keluaran AI diperiksa sebelum dikirim: alat harus ada di katalog dan masih tersedia,
jumlah dibatasi sesuai stok, alasan yang menilai keamanan jalur dikosongkan.

AI gagal / lambat (timeout 25 detik) / keluaran tidak bisa dipakai:
```json
{ "ok": false, "pesan": "AI sedang macet. Alat dipilih manual saja, sewa tetap bisa dilanjutkan.",
  "detail": { "manual": true } }
```
Status 503 (AI tidak terjangkau) atau 502 (keluaran tidak lolos pemeriksaan).
Form sewa tetap bisa diisi manual.
