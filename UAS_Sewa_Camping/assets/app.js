'use strict';
/* Frontend petugas. Tidak ada API key di sini: AI dipanggil lewat server (api/ai_saran.php). */

const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];

// Semua teks dari server dimasukkan lewat textContent / esc() agar aman dari XSS.
const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

async function api(path, { method = 'GET', data } = {}) {
  const opt = { method, credentials: 'same-origin', headers: {} };
  if (data !== undefined) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(data); }
  else if (method !== 'GET') { opt.headers['Content-Type'] = 'application/json'; opt.body = '{}'; }
  let res, json;
  try {
    res = await fetch('api/' + path, opt);
    json = await res.json();
  } catch (e) {
    const err = new Error('Tidak bisa menghubungi server.'); err.status = 0; throw err;
  }
  if (!json.ok) {
    const err = new Error(json.pesan || 'Terjadi kesalahan.'); err.status = res.status; err.detail = json.detail; throw err;
  }
  return json.data;
}

function tampilPesan(teks, jenis = 'ok') {
  const el = $('#pesan');
  el.innerHTML = '';
  const d = document.createElement('div');
  d.className = jenis; d.textContent = teks;
  el.appendChild(d);
  if (jenis === 'ok') setTimeout(() => { if (d.parentNode) d.remove(); }, 4000);
}
const galat = (e) => { if (e.status === 401) tampilkanMasuk(); else tampilPesan(e.message, 'err'); };

const fmtTgl = (t) => new Date(t + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
const ringkasItem = (items) => items.map((i) => `${esc(i.nama)} ×${i.jumlah}`).join(', ');

/* ---------- masuk / keluar ---------- */
function tampilkanMasuk() { $('#layar-app').hidden = true; $('#layar-masuk').hidden = false; }
function tampilkanApp(u) {
  $('#layar-masuk').hidden = true; $('#layar-app').hidden = false;
  $('#nama-petugas').textContent = u.nama;
  bukaTab('harian');
}

$('#form-masuk').addEventListener('submit', async (e) => {
  e.preventDefault();
  const f = e.target; $('#galat-masuk').textContent = '';
  try {
    const u = await api('login.php', { method: 'POST', data: { username: f.username.value, password: f.password.value } });
    f.reset(); tampilkanApp(u);
  } catch (err) { $('#galat-masuk').textContent = err.message; }
});

$('#btn-keluar').addEventListener('click', async () => {
  try { await api('logout.php', { method: 'POST' }); } catch (e) { /* abaikan */ }
  tampilkanMasuk();
});

/* ---------- tab ---------- */
function bukaTab(nama) {
  $$('#tab button').forEach((b) => b.classList.toggle('aktif', b.dataset.tab === nama));
  ['harian', 'baru', 'alat', 'riwayat'].forEach((t) => { $('#tab-' + t).hidden = t !== nama; });
  $('#pesan').innerHTML = '';
  if (nama === 'harian') muatHarian();
  if (nama === 'baru') muatPilihAlat();
  if (nama === 'alat') muatAlat();
}
$('#tab').addEventListener('click', (e) => { if (e.target.dataset.tab) bukaTab(e.target.dataset.tab); });
$('#btn-sewa-baru').addEventListener('click', () => bukaTab('baru'));

/* ---------- daftar belum kembali ---------- */
async function muatHarian() {
  try {
    const d = await api('belum_kembali.php');
    $('#ket-harian').textContent = `${d.daftar.length} sewa · ${d.terlambat} terlambat`;
    const kembaliHariIni = d.daftar.filter((s) => s.tanggal_kembali === d.hari_ini).length;
    $('#stat-aktif').textContent = d.daftar.length;
    $('#stat-kembali').textContent = kembaliHariIni;
    $('#stat-telat').textContent = d.terlambat;
    const pesanHarian = $('#pesan-harian');
    pesanHarian.classList.toggle('perhatian', d.terlambat > 0);
    if (d.terlambat > 0) {
      pesanHarian.textContent = `Ada ${d.terlambat} penyewaan yang terlambat. Prioritaskan menghubungi penyewa untuk memastikan waktu pengembalian.`;
    } else if (kembaliHariIni > 0) {
      pesanHarian.textContent = `Hari ini ada ${kembaliHariIni} penyewaan yang dijadwalkan kembali. Siapkan pemeriksaan kondisi perlengkapan.`;
    } else if (d.daftar.length > 0) {
      pesanHarian.textContent = 'Belum ada pengembalian yang perlu ditangani hari ini. Semua penyewaan aktif tetap tercatat di bawah.';
    } else {
      pesanHarian.textContent = 'Belum ada penyewaan aktif. Buat penyewaan baru dan bantu pelanggan bersiap untuk petualangan berikutnya.';
    }
    const box = $('#daftar-harian'); box.innerHTML = '';
    if (!d.daftar.length) { box.innerHTML = '<p class="muted">Tidak ada yang belum kembali.</p>'; return; }
    d.daftar.forEach((s) => box.appendChild(kartuSewa(s)));
  } catch (e) {
    $('#pesan-harian').textContent = 'Ringkasan belum dapat dimuat. Coba muat ulang halaman atau periksa koneksi server.';
    galat(e);
  }
}

function kartuSewa(s, { aksi = true } = {}) {
  const el = document.createElement('div');
  el.className = 'kartu sewa' + (s.terlambat ? ' telat' : '');
  const lencana = s.terlambat
    ? `<span class="lencana telat">Terlambat ${s.hari_terlambat} hari</span>`
    : `<span class="lencana">${esc(s.status)}</span>`;
  el.innerHTML = `<h3>${esc(s.nama_penyewa)} ${lencana}</h3>
    <div class="muted">${esc(s.no_hp)}</div>
    <div>${fmtTgl(s.tanggal_ambil)} → ${fmtTgl(s.tanggal_kembali)}</div>
    <div>${ringkasItem(s.items)}</div>
    ${s.catatan ? `<div class="muted">${esc(s.catatan)}</div>` : ''}`;
  if (aksi) {
    const a = document.createElement('div'); a.className = 'aksi';
    if (s.status === 'dipesan') {
      a.append(tombol('Sudah diambil', () => ubahStatus(s.id, 'diambil')));
      a.append(tombol('Batalkan', () => { if (confirm('Batalkan sewa ini? Datanya tetap tersimpan sebagai riwayat.')) ubahStatus(s.id, 'batal'); }, 'bahaya'));
    } else if (s.status === 'diambil') {
      a.append(tombol('Sudah kembali', () => ubahStatus(s.id, 'kembali')));
    }
    if (a.children.length) el.appendChild(a);
  }
  return el;
}
function tombol(teks, fn, kelas = '') {
  const b = document.createElement('button'); b.type = 'button'; b.textContent = teks; if (kelas) b.className = kelas;
  b.addEventListener('click', fn); return b;
}
async function ubahStatus(id, status) {
  try { await api('sewa.php?id=' + id, { method: 'PATCH', data: { status } }); tampilPesan('Status diperbarui.'); muatHarian(); }
  catch (e) { galat(e); }
}

/* ---------- sewa baru ---------- */
const fs = $('#form-sewa');
let alatTersedia = [];   // alat + jumlah tersedia pada tanggal yang dipilih

function tanggalLengkap() { return fs.tanggal_ambil.value && fs.tanggal_kembali.value && fs.tanggal_kembali.value >= fs.tanggal_ambil.value; }

function perbaruiRingkasanSewa() {
  const tanggalValid = tanggalLengkap();
  $('#ringkas-tanggal').textContent = tanggalValid
    ? `${fmtTgl(fs.tanggal_ambil.value)} → ${fmtTgl(fs.tanggal_kembali.value)}`
    : 'Belum dipilih';
  if (tanggalValid) {
    const [tahunAmbil, bulanAmbil, hariAmbil] = fs.tanggal_ambil.value.split('-').map(Number);
    const [tahunKembali, bulanKembali, hariKembali] = fs.tanggal_kembali.value.split('-').map(Number);
    const mulai = Date.UTC(tahunAmbil, bulanAmbil - 1, hariAmbil);
    const selesai = Date.UTC(tahunKembali, bulanKembali - 1, hariKembali);
    const hari = Math.round((selesai - mulai) / 86400000) + 1;
    $('#ringkas-durasi').textContent = `${hari} hari sewa`;
  } else {
    $('#ringkas-durasi').textContent = 'Isi tanggal sewa';
  }
  const dipilih = $$('input[data-alat]', fs).filter((i) => Number(i.value) > 0);
  const unit = dipilih.reduce((total, i) => total + Number(i.value), 0);
  $('#ringkas-alat').textContent = unit
    ? `${unit} unit dari ${dipilih.length} jenis alat`
    : 'Belum ada perlengkapan dipilih';
}

async function muatPilihAlat() {
  const box = $('#pilih-alat');
  perbaruiRingkasanSewa();
  if (!tanggalLengkap()) { box.innerHTML = ''; $('#ket-alat').textContent = 'Isi tanggal ambil dan kembali dulu untuk melihat stok yang tersedia.'; return; }
  try {
    const nilai = Object.fromEntries($$('input[data-alat]', box).map((i) => [i.dataset.alat, i.value]));
    alatTersedia = await api(`alat.php?tanggal_ambil=${fs.tanggal_ambil.value}&tanggal_kembali=${fs.tanggal_kembali.value}`);
    $('#ket-alat').textContent = 'Jumlah maksimal = yang masih tersedia pada tanggal itu.';
    box.innerHTML = '';
    alatTersedia.forEach((a) => {
      const row = document.createElement('div');
      row.className = 'item-alat' + (a.tersedia < 1 ? ' habis' : '');
      const kap = a.kapasitas ? ` · ${a.kapasitas} ${a.satuan}` : '';
      row.innerHTML = `<label style="margin:0">${esc(a.nama)}<br><small>${esc(a.jenis)}${kap} · tersedia ${a.tersedia}</small></label>
        <input type="number" min="0" max="${a.tersedia}" value="${nilai[a.id] || 0}" data-alat="${a.id}" ${a.tersedia < 1 ? 'disabled' : ''}>
        <div class="alasan" data-alasan="${a.id}" hidden></div>`;
      box.appendChild(row);
    });
    perbaruiRingkasanSewa();
  } catch (e) { galat(e); }
}
['tanggal_ambil', 'tanggal_kembali'].forEach((n) => fs[n].addEventListener('change', muatPilihAlat));
fs.addEventListener('input', (e) => {
  if (e.target.matches('input[data-alat]')) perbaruiRingkasanSewa();
});

let dariAi = false;
$('#btn-ai').addEventListener('click', async () => {
  const info = $('#info-ai'); info.textContent = '';
  if (!tanggalLengkap()) { info.textContent = 'Isi tanggal ambil dan kembali dulu.'; return; }
  if (fs.cerita.value.trim().length < 10) { info.textContent = 'Ceritanya masih terlalu singkat.'; return; }
  const btn = $('#btn-ai'); btn.disabled = true; btn.textContent = 'AI sedang berpikir...';
  try {
    const d = await api('ai_saran.php', { method: 'POST', data: { cerita: fs.cerita.value, tanggal_ambil: fs.tanggal_ambil.value, tanggal_kembali: fs.tanggal_kembali.value } });
    await muatPilihAlat();
    $$('input[data-alat]').forEach((i) => { i.value = 0; });
    d.saran.forEach((s) => {
      const i = $(`input[data-alat="${s.alat_id}"]`); if (i) i.value = s.jumlah;
      const al = $(`[data-alasan="${s.alat_id}"]`); if (al && s.alasan) { al.textContent = 'Saran AI: ' + s.alasan; al.hidden = false; }
    });
    perbaruiRingkasanSewa();
    dariAi = true;
    info.textContent = d.pesan + (d.catatan.length ? ' ' + d.catatan.join(' ') : '');
  } catch (e) {
    // AI macet: tidak menghalangi sewa. Petugas pilih alat sendiri.
    info.textContent = e.status === 401 ? '' : e.message;
    if (e.status === 401) tampilkanMasuk();
  } finally { btn.disabled = false; btn.textContent = 'Minta saran AI'; }
});

fs.addEventListener('submit', async (e) => {
  e.preventDefault();
  const items = $$('input[data-alat]').map((i) => ({ alat_id: +i.dataset.alat, jumlah: +i.value })).filter((i) => i.jumlah > 0);
  if (!items.length) { tampilPesan('Pilih minimal satu alat (jumlah lebih dari 0).', 'err'); return; }
  const btn = $('button.besar', fs); btn.disabled = true;
  try {
    const s = await api('sewa.php', { method: 'POST', data: {
      nama_penyewa: fs.nama_penyewa.value, no_hp: fs.no_hp.value,
      tanggal_ambil: fs.tanggal_ambil.value, tanggal_kembali: fs.tanggal_kembali.value,
      catatan: fs.catatan.value, items, dari_ai: dariAi,
    } });
    tampilPesan(`Sewa atas nama ${s.nama_penyewa} tersimpan.`);
    fs.reset(); dariAi = false; $('#info-ai').textContent = ''; perbaruiRingkasanSewa(); muatPilihAlat();
  } catch (err) {
    galat(err);
    if (err.status === 409) muatPilihAlat();   // stok berubah: segarkan angka tersedia
  } finally { btn.disabled = false; }
});

/* ---------- alat ---------- */
const fa = $('#form-alat');
let daftarAlat = [];
function aturKapasitas() {
  const perlu = ['tenda', 'tas'].includes(fa.jenis.value);
  $('#lbl-kapasitas').firstChild.textContent = fa.jenis.value === 'tenda' ? 'Kapasitas (orang) ' : fa.jenis.value === 'tas' ? 'Kapasitas (liter) ' : 'Kapasitas (opsional) ';
  fa.kapasitas.required = perlu;
}
fa.jenis.addEventListener('change', aturKapasitas);

async function muatAlat() {
  try {
    daftarAlat = await api('alat.php?semua=1');
    tampilkanDaftarAlat();
  } catch (e) { galat(e); }
}
function tampilkanDaftarAlat() {
  const box = $('#daftar-alat'); box.innerHTML = '';
  const jenis = new Set(daftarAlat.map((a) => a.jenis));
  $('#stat-jenis-alat').textContent = jenis.size;
  $('#stat-aktif-alat').textContent = daftarAlat.filter((a) => a.aktif).length;
  $('#stat-unit-alat').textContent = daftarAlat.reduce((total, a) => total + Number(a.jumlah), 0);
  const kataKunci = $('#cari-alat').value.trim().toLocaleLowerCase('id-ID');
  const filterJenis = $('#filter-jenis-alat').value;
  const filterStatus = $('#filter-status-alat').value;
  const hasil = daftarAlat.filter((a) => {
    const cocokNama = a.nama.toLocaleLowerCase('id-ID').includes(kataKunci);
    const cocokJenis = !filterJenis || a.jenis === filterJenis;
    const cocokStatus = !filterStatus || (filterStatus === 'aktif' ? a.aktif : !a.aktif);
    return cocokNama && cocokJenis && cocokStatus;
  });
  const keterangan = $('#ket-hasil-alat');
  keterangan.textContent = daftarAlat.length
    ? `Menampilkan ${hasil.length} dari ${daftarAlat.length} perlengkapan. Unit terdata mencakup semua status.`
    : 'Belum ada perlengkapan yang tercatat.';
  if (!hasil.length) {
    const kosong = document.createElement('p');
    kosong.className = 'keadaan-kosong';
    kosong.textContent = daftarAlat.length
      ? 'Tidak ada perlengkapan yang cocok. Coba ubah kata kunci atau filter.'
      : 'Tambahkan perlengkapan pertama menggunakan formulir di bawah.';
    box.appendChild(kosong);
    return;
  }
  hasil.forEach((a) => {
    const el = document.createElement('div'); el.className = 'kartu';
    const kap = a.kapasitas ? ` · ${a.kapasitas} ${a.satuan || ''}` : '';
    el.innerHTML = `<strong>${esc(a.nama)}</strong> ${a.aktif ? '' : '<span class="lencana">nonaktif</span>'}<br>
      <span class="muted">${esc(a.jenis)}${kap} · jumlah ${a.jumlah}</span>`;
    const aks = document.createElement('div'); aks.className = 'aksi';
    aks.append(tombol('Ubah', () => isiFormAlat(a), 'sekunder'));
    aks.append(tombol(a.aktif ? 'Nonaktifkan' : 'Aktifkan', () => simpanAlat({ ...a, aktif: !a.aktif }), 'sekunder'));
    el.appendChild(aks); box.appendChild(el);
  });
}
$('#cari-alat').addEventListener('input', tampilkanDaftarAlat);
$('#filter-jenis-alat').addEventListener('change', tampilkanDaftarAlat);
$('#filter-status-alat').addEventListener('change', tampilkanDaftarAlat);
function isiFormAlat(a) {
  fa.id.value = a.id; fa.nama.value = a.nama; fa.jenis.value = a.jenis; fa.jumlah.value = a.jumlah; fa.kapasitas.value = a.kapasitas ?? '';
  fa.dataset.aktif = a.aktif ? '1' : '0';
  $('#judul-form-alat').textContent = 'Ubah alat'; $('#btn-batal-edit').hidden = false; aturKapasitas(); fa.scrollIntoView();
}
function resetFormAlat() { fa.reset(); fa.id.value = ''; delete fa.dataset.aktif; $('#judul-form-alat').textContent = 'Tambah alat'; $('#btn-batal-edit').hidden = true; aturKapasitas(); }
$('#btn-batal-edit').addEventListener('click', resetFormAlat);

async function simpanAlat(a) {
  const data = { nama: a.nama, jenis: a.jenis, jumlah: +a.jumlah, kapasitas: a.kapasitas === '' || a.kapasitas == null ? null : +a.kapasitas, aktif: a.aktif };
  try {
    if (a.id) await api('alat.php?id=' + a.id, { method: 'PUT', data });
    else await api('alat.php', { method: 'POST', data });
    tampilPesan('Alat tersimpan.'); resetFormAlat(); muatAlat();
  } catch (e) { galat(e); }
}
fa.addEventListener('submit', (e) => {
  e.preventDefault();
  simpanAlat({ id: fa.id.value, nama: fa.nama.value, jenis: fa.jenis.value, jumlah: fa.jumlah.value, kapasitas: fa.kapasitas.value, aktif: fa.dataset.aktif !== '0' });
});

/* ---------- riwayat ---------- */
$('#form-riwayat').addEventListener('submit', async (e) => {
  e.preventDefault();
  const box = $('#hasil-riwayat'); box.innerHTML = '';
  try {
    const d = await api('penyewa.php?no_hp=' + encodeURIComponent(e.target.no_hp.value));
    const r = d.ringkasan;
    box.innerHTML = `<h3>${esc(d.penyewa.nama)} <small>${esc(d.penyewa.no_hp)}</small></h3>
      <div class="ringkas"><div><b>${r.total_sewa}</b>sewa</div><div><b>${r.kali_telat}</b>telat</div><div><b>${r.kali_batal}</b>batal</div></div>`;
    const catatanRiwayat = document.createElement('p');
    catatanRiwayat.className = 'catatan-riwayat';
    catatanRiwayat.textContent = r.kali_telat > 0
      ? `Ada ${r.kali_telat} catatan keterlambatan. Periksa detail setiap penyewaan sebelum membuat pesanan baru.`
      : `Terdapat ${r.total_sewa} riwayat penyewaan dan belum ada keterlambatan yang tercatat.`;
    box.appendChild(catatanRiwayat);
    d.riwayat.forEach((s) => {
      const k = kartuSewa(s, { aksi: false });
      if (s.pernah_telat && !s.terlambat) k.querySelector('h3').insertAdjacentHTML('beforeend', '<span class="lencana telat">pernah telat</span>');
      box.appendChild(k);
    });
  } catch (err) {
    if (err.status === 404) {
      const kosong = document.createElement('p');
      kosong.className = 'keadaan-kosong';
      kosong.textContent = err.message;
      box.appendChild(kosong);
      tampilPesan(err.message, 'info');
    } else galat(err);
  }
});

/* ---------- mulai ---------- */
aturKapasitas();
api('login.php').then(tampilkanApp).catch(() => tampilkanMasuk());
