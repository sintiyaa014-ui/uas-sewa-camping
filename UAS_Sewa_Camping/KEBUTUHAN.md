# Daftar Kebutuhan: Aplikasi Sewa Alat Camping

Disusun dari rekaman percakapan developer dengan pemilik toko (Studi Kasus 4).
Keputusan **akhir** pemilik yang dipakai; hal yang sempat disebut lalu dibatalkan
dicatat di bagian "Tidak dibuat".

## Masalah utama
Bentrok pesanan: tenda hanya 5, tetapi pernah menerima pesanan 7, dan pelanggan
datang ternyata tenda sudah dibawa orang lain. Jadi sistem harus menunjukkan
jumlah alat, siapa yang meminjam, dan kapan kembali.

## Kebutuhan yang dibuat

### Data alat
- K1. Alat dicatat dengan nama, jenis (tenda / tas / kompor / lainnya), dan jumlah.
- K2. Tenda dan tas wajib punya kapasitas (tenda dalam orang, tas dalam liter).
  Contoh: tenda 4 orang, tas 60 liter.

### Penyewaan
- K3. Sewa mencatat nama penyewa, nomor HP, tanggal ambil, tanggal kembali, dan
  alat beserta jumlah yang diambil.
- K4. Jumlah alat yang disewa **tidak boleh melebihi jumlah yang tersedia pada
  tanggal itu** (ini kebutuhan terpenting).
- K5. Status sewa: dipesan, diambil, kembali, batal.
- K6. Sewa yang batal **tidak dihapus**, hanya diberi status batal, agar
  kebiasaan penyewa tetap terlihat (ada yang 3 kali pesan, 3 kali tidak datang).
- K7. Alat dari sewa yang batal bisa disewa orang lain lagi.

### Daftar harian
- K8. Ada daftar sewa yang belum kembali.
- K9. Urutan: yang terlambat paling atas; sisanya urut tanggal kembali terdekat.
  (Usul awal "urut nama penyewa" ditolak pemilik.)
- K10. Sewa berstatus kembali atau batal tidak muncul di daftar ini.

### Riwayat penyewa
- K11. Pencarian lewat nomor HP menampilkan pernah sewa apa saja, serta pernah
  telat atau batal.

### Fitur AI
- K12. Petugas bisa menempelkan cerita calon penyewa (misalnya "bertiga, 2 malam,
  sering hujan"). AI menyarankan paket alat.
- K13. Saran AI hanya berisi alat milik toko yang masih tersedia pada tanggalnya.
- K14. Saran AI harus bisa diubah petugas **sebelum disimpan** (mis. penyewa
  sudah punya kompor sendiri).
- K15. AI tidak boleh menyatakan jalur aman atau tidak (urusan pemandu).
- K16. Jika AI tidak bisa dipakai, sewa tetap berjalan: tampil pesan bahwa AI macet
  dan alat dipilih manual.

### Pengguna dan keamanan
- K17. Hanya petugas toko yang memakai aplikasi, wajib masuk dengan nama pengguna
  dan kata sandi. Penyewa tidak ikut memakai.
- K18. Kata sandi boleh pendek (HP kecil, jempol besar); tampilan dibuat ramah HP
  dengan tombol besar.

## Tidak dibuat (sempat disebut, lalu diputuskan tidak)
| Usulan | Keputusan pemilik |
|---|---|
| Hapus data sewa yang batal | Ditolak, cukup ditandai batal |
| Urut daftar berdasarkan nama penyewa | Ditolak, terlambat di atas lalu tanggal kembali |
| DP / pembayaran online | Tidak usah, DP tetap tunai di toko |
| Laporan (report) | Jangan dulu |
| Peta jalur pendakian | Tidak usah, itu tugas pemandu |
| Penyewa login | Tidak, hanya petugas |
| AI menilai keamanan jalur | Dilarang |

## Asumsi yang saya ambil
- Tanggal ambil **dan** tanggal kembali sama-sama dihitung sebagai hari alat
  terpakai (lebih aman dari bentrok daripada menganggap alat bisa diambil di hari
  alat yang sama dikembalikan).
- Alat yang statusnya "diambil" dan sudah lewat tanggal kembali tetap dianggap
  dibawa penyewa, jadi tidak ikut dihitung tersedia.
- "Belum kembali" mencakup status dipesan dan diambil. Label **terlambat** hanya
  untuk yang sudah diambil dan lewat tanggal kembali.
- Alat tidak dihapus, hanya dinonaktifkan, supaya riwayat sewa lama tetap utuh.
