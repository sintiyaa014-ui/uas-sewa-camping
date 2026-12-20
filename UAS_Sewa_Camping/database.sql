-- Aplikasi Sewa Alat Camping (PMI 1326, Studi Kasus 4)
-- Impor: mysql -u root -p < database.sql

CREATE DATABASE IF NOT EXISTS sewa_camping
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sewa_camping;

DROP TABLE IF EXISTS sewa_item;
DROP TABLE IF EXISTS sewa;
DROP TABLE IF EXISTS penyewa;
DROP TABLE IF EXISTS alat;
DROP TABLE IF EXISTS pengguna;

-- Petugas toko (penyewa TIDAK login).
CREATE TABLE pengguna (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(30)  NOT NULL UNIQUE,
  nama          VARCHAR(60)  NOT NULL,
  password_hash VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

-- Alat: nama, jenis, jumlah, dan kapasitas (tenda = orang, tas = liter).
CREATE TABLE alat (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nama      VARCHAR(80)  NOT NULL,
  jenis     ENUM('tenda','tas','kompor','lainnya') NOT NULL,
  jumlah    INT UNSIGNED NOT NULL,
  kapasitas INT UNSIGNED NULL,
  aktif     TINYINT(1)   NOT NULL DEFAULT 1,   -- alat tidak dihapus, hanya dinonaktifkan
  CONSTRAINT chk_alat_kapasitas CHECK (jenis NOT IN ('tenda','tas') OR kapasitas IS NOT NULL)
) ENGINE=InnoDB;

CREATE TABLE penyewa (
  id    INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nama  VARCHAR(80) NOT NULL,
  no_hp VARCHAR(20) NOT NULL UNIQUE            -- sudah dinormalisasi: 0812...
) ENGINE=InnoDB;

-- Status: dipesan -> diambil -> kembali, atau dipesan -> batal.
-- Pembatalan TIDAK menghapus baris, supaya riwayat penyewa tetap ada.
CREATE TABLE sewa (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  penyewa_id        INT UNSIGNED NOT NULL,
  tanggal_ambil     DATE NOT NULL,
  tanggal_kembali   DATE NOT NULL,
  status            ENUM('dipesan','diambil','kembali','batal') NOT NULL DEFAULT 'dipesan',
  catatan           VARCHAR(255) NULL,
  dari_ai           TINYINT(1) NOT NULL DEFAULT 0,
  dibuat_oleh       INT UNSIGNED NULL,
  dibuat_pada       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  dikembalikan_pada DATETIME NULL,
  CONSTRAINT fk_sewa_penyewa FOREIGN KEY (penyewa_id) REFERENCES penyewa(id),
  CONSTRAINT fk_sewa_petugas FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id),
  CONSTRAINT chk_sewa_tanggal CHECK (tanggal_kembali >= tanggal_ambil),
  INDEX idx_sewa_status (status, tanggal_kembali),
  INDEX idx_sewa_penyewa (penyewa_id)
) ENGINE=InnoDB;

CREATE TABLE sewa_item (
  id      INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sewa_id INT UNSIGNED NOT NULL,
  alat_id INT UNSIGNED NOT NULL,
  jumlah  INT UNSIGNED NOT NULL,
  UNIQUE KEY uq_sewa_alat (sewa_id, alat_id),
  CONSTRAINT fk_item_sewa FOREIGN KEY (sewa_id) REFERENCES sewa(id),
  CONSTRAINT fk_item_alat FOREIGN KEY (alat_id) REFERENCES alat(id),
  CONSTRAINT chk_item_jumlah CHECK (jumlah >= 1)
) ENGINE=InnoDB;

-- Data awal.
-- Petugas: username "petugas", kata sandi "1234" (sengaja pendek, jempol besar).
INSERT INTO pengguna (username, nama, password_hash) VALUES
  ('petugas', 'Petugas Toko', '$2y$10$oCnll6db1dnvVJPtkdTuDeBiCdEq09H6uyYbdELGAKa/xeAPJt3Te');

INSERT INTO alat (nama, jenis, jumlah, kapasitas) VALUES
  ('Tenda Dome 4 Orang', 'tenda',  5, 4),
  ('Tenda Dome 2 Orang', 'tenda',  3, 2),
  ('Tas Carrier 60 L',   'tas',    6, 60),
  ('Tas Daypack 30 L',   'tas',    4, 30),
  ('Kompor Portable',    'kompor', 5, NULL),
  ('Sleeping Bag',       'lainnya', 8, NULL),
  ('Matras Gulung',      'lainnya', 8, NULL),
  ('Jas Hujan Ponco',    'lainnya', 6, NULL);
