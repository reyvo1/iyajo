# PETA TANDA — Klasifikasi Setiap Perubahan Audit r21

Tanggal: 2026-11-09
Tujuan: membedakan mana yang **BUG MURNI (boleh dipasang ke produksi)** vs
**PERUBAHAN PERILAKU/KEBIJAKAN (butuh keputusan Anda sebelum dipasang)**.
Format: `[AMANKAN]` = perbaikan bug, tidak mengubah alur bisnis.
`[KEBIJAKAN]` = mengubah perilaku operator, tanyakan dulu.
`[SINKRON]` = mengikuti pengaturan yang sudah ada, bukan fitur baru.

## CARA GUNAKAN
- Semua item `[AMANKAN]` bisa langsung masuk staging → produksi, tanpa tanya.
- Semua item `[KEBIJAKAN]` WAJIB dicentang Anda satu per satu dulu; kalau ragu,
  biarkan belum aktif (tidak mengaktifkan item itu) sampai ada keputusan.
- Item `[SINKRON]` mengikuti pengaturan yang memang sudah Anda pakai (centang
  role, jam shift), jadi aman, tapi efeknya terlihat: operator akan merasa
  "sekarang konsisten" bukan "fitur baru".

---

## 1. BUG MURNI — AMAN DIKELASKEKAN PRODUKSI (`[AMANKAN]`)

Ini perbaikan logika yang salah, tidak mengubah kebijakan bisnis:

- `[AMANKAN]` **EML-01** Header email laporan sheet salah (sheet di luar daftar
  preferred memakai header sheet sebelumnya). Akar: variabel `$headers` tidak
  di-reset. Tidak ada perubahan perilaku bisnis.
- `[AMANKAN]` **EML-02** Email laporan ganda saat operation ID yang sama diulang
  (klik dua/retry). Ditolak `duplicate:true`. Murni idempotensi.
- `[AMANKAN]` **EML-03** `canonical-report-email` tidak menangkap exception SMTP,
  jadi fallback `mail()` hampir tidak pernah jalan. Ditambah try/catch.
- `[AMANKAN]` **FIN-01** Void POS charge-ke-kamar terhitung sebagai pembayaran
  tamu (biaya pokok masuk ke pendapatan booking). Di-query-exclude
  `pos_cogs_reversal`. Bug bernilai uang.
- `[AMANKAN]` **FIN-03** (+perbaikan saya) Refund atas penerimaan pajak yang
  belum terselesaikan tercatat seolah pajaknya pasti. Sekarang ikut `unresolved`
  + `baseAmount/taxAmount/taxRate` tidak diklaim. Akuntansi.
- `[AMANKAN]` **TG-01** Grup Telegram tidak pernah menerima notifikasi check-in
  karena filter substring terlalu luas ("Pembayaran:" ikut dianggap keuangan).
  Diklasifikasikan berdasarkan tipe pesan, bukan teks bebas.
- `[AMANKAN]` **TG-02** Notifikasi late check-out (berisi biaya) sampai ke
  housekeeping/keamanan. Dialihkan ke `bookings`.
- `[AMANKAN]` **TG-04** Tanda `*` tidak seimbang di pesan pencairan OTA.
- `[AMANKAN]` **TG-06** Outbox percobaan langsung habis 3x saat gangguan sesaat
  lalu `failed` tanpa pemberitahuan. Ditambah backoff 1 menit/5 menit + notifikasi
  in-app saat gagal permanen.
- `[AMANKAN]` **TG-07** Worker/cron tidak mengatur timezone, sehingga `NOW()` DB
  dan `date()` PHP bisa beda zona. Disamakan lewat `APP_TIMEZONE`.
- `[AMANKAN]` **FIN-04** Transaksi kas Telegram tidak menyimpan `taxRuleName`
  (jalur web menyimpan). Ditambahkan.
- `[AMANKAN]` **FIN-09** Tool audit pajak: aturan yang dinonaktifkan dihitung
  "kritis"; posisi PBJT tidak menghitung pembayaran/refund. Diperbaiki.
- `[AMANKAN]` **FIN-13** Paket wholesale `include_tax=0` dihitung sebagai
  inklusif pajak → pendapatan terlalu rendah. Ditolak saat simpan & kuotasi.
- `[AMANKAN]` **FIN-15** PUT booking menulis totalAmount sebagai integer
  (sen terbuang dari kolom `decimal(15,2)`). Pakai `round(x,2)`.
- `[AMANKAN]` **FIN-17** `/laporan` Telegram menampilkan total kumulatif tanpa
  label periode. Ditambah label "akumulasi sejak awal pencatatan".
- `[AMANKAN]` **FIN-21** `payment-link-transaction` tidak mengecek status intent
  & jenis transaksi, bisa menautkan transaksi yang salah / ke banyak intent.
- `[AMANKAN]` **FIN-22** `ap-payment-create` pengulangan operation ID setelah
  sukses dapat error yang membingungkan (cek duplikat di belakang cek status).
  Urutan dibalik: cek duplikat duluan.
- `[AMANKAN]` **FIN-23** Three-way match per-invoice, bukan kumulatif lintas
  invoice (over-billing lolos). Sekarang menolak total qty > qty PO.
- `[AMANKAN]` **FIN-24** Penebusan voucher: satu diskon booking bisa jadi "bukti"
  beberapa voucher. Sekarang kumulatif nilai voucher lain yang sudah ditebus.
- `[AMANKAN]` **FIN-28** `r_sell_confirm` Telegram mengambil harga nego/sumber
  dari sesi staf tapi kamar/durasi dari tombol, tanpa mencocokkan keduanya.
  Dilempar error bila tidak cocok.
- `[AMANKAN]` **Perbaikan saya — bug query bentrok kamar channel webhook**
  (`110_growth_suite.php`): predikat `NOT EXISTS` tadinya anti-predikat
  (9999-12-31/0000-01-01) sehingga kamar yang sudah terisi selalu dianggap
  tersedia. Dipakai selang setengah-terbuka yang benar. Murni bug.
- `[AMANKAN]` **Perbaikan saya — refund `unresolved` menonaktifkan taxAmount**
  (lanjutan FIN-03 di atas).

## 2. PERUBAHAN PERILAKU — BUTUH KEPUTUSAN ANDA (`[KEBIJAKAN]`)

Ini mengubah cara kerja operator. **Tolong centang satu per satu** sebelum
diaktifkan di produksi. Jangan aktifkan item yang belum Anda setujui.

- `[KEBIJAKAN]` **FIN-02 slip gaji ganda**: sekarang satu slip *aktif* per
  staf+periode. Artinya selama slip lama masih aktif, slip koreksi/pengganti
  baru tidak bisa dibuat — harus batalkan/koreksi slip lama dulu.
  → Tanya: apakah hotel pernah membuat slip terpisah (mis. THR + gaji bulan yang
  sama, atau slip koreksi di periode yang sama)? Kalau YA, jangan aktifkan ini
  sampai alur slipnya disepakati.
- `[KEBIJAKAN]` **FIN-26 simpanan karyawan (pemisahan tugas)**: pengaju,
  penyetuju, dan pembayar tidak boleh orang yang sama; setoran/koreksi ke
  rekening sendiri ditolak. Alur dasar (karyawan mengajukan → admin+keuangan
  setujui) TIDAK diubah, hanya menambah aturan "tidak boleh merestui/menyetujui
  permintaan sendiri".
  → Tanya: apakah ada staf finance/admin yang sering mengelola simpanannya sendiri
  (untuk hotel kecil, mungkin wajar)? Kalau ya, item ini perlu dikesampingkan.
- `[KEBIJAKAN]` **FIN-27 nego harga jual kamar di Telegram**: tidak ada batas
  bawah/persetujuan, hanya dicatat log + diumumkan ke finance. (Nego
  checkout/perpanjangan sudah ketat; yang longgar hanya saat penjualan awal.)
  → Tanya: apakah ingin nego jual kamar Telegram juga diberi batas minimal +
  persetujuan, atau cukup dicatat?
- `[KEBIJAKAN]` **FIN-12 pembatalan booking**: sekarang wajib saldo bersih nol
  (refund 100%). Tidak ada jalur menahan DP/no-show sebagai pendapatan.
  → Perintah Anda: **JADIKAN FLEKSIBEL** — persentase potongan bisa diatur
  (10–100%) sesuai kebijakan perusahaan. Saya akan buat pengaturan ini, bukan
  langsung memaksakan 100%.
- `[KEBIJAKAN]` **HR-01 absensi tidak otomatis late**: batas "terlambat"
  sekarang mengikuti jam shift yang sudah di-centang (pagi/siang/malam), bukan
  global 08:30. Ini sesuai kondisi lapangan Anda (resepsionis = housekeeping,
  shift bisa dibuka terlambat, keuangan juga).
  → Tanya: konfirmasi perilaku baru ini memang yang Anda inginkan (staf shift
  siang/malam tidak lagi otomatis "late" asal masih dalam toleransi shift).
- `[KEBIJAKAN]` **FIN-08 batas tengah malam shift non-sesi**: masih memakai
  aturan lama. (Sudah ada pengaturan aktif/nonaktif shift malam; item ini
  tentang definisi "tanggal operasional" shift malam yang lewat tengah malam,
  belum diubah.) → Biarkan untuk sekarang.
- `[KEBIJAKAN]` **FIN-16 gaji**: slip hanya untuk staf aktif + beban dicatat
  sebesar gaji bersih (potongan tidak jadi kewajiban). Belum diubah; butuh
  keputusan akuntansi.

## 3. MENGIKUTI PENGATURAN YANG SUDAH ADA — AMAN TAPI TERLIHAT (`[SINKRON]`)

- `[SINKRON]` **TG-03 RBAC Telegram**: perintah keuangan Telegram (kas, tutup
  shift, laporan, tombol menu) sekarang **mengikuti centang role yang sama
  seperti di web**. Artinya kalau staff dicabut `finance` di web, dia otomatis
  juga tidak bisa lagi perintah keuangan di Telegram. Bukan fitur baru, hanya
  sinkronisasi.
  → Efek: operator yang bergantung role kustom di grup akses finance akan
  merasakan perubahan. Pastikan centang role sudah sesuai sebelum aktif.
- `[SINKRON]` **FIN-11** POS kini menandai transaksi yang jatuh di periode
  sudah ditutup/dilaporkan (kolom yang sama dengan jalur manual), tidak
  diam-diam mengubah laporan lama.
- `[SINKRON]` **FIN-10 PPh21 kategori TER** (K/0→B, K/2→C): mengikuti
  ingatan PMK 168/2023 — **WAJIB diverifikasi ke peraturan** sebelum rilis.

## 4. YANG TIDAK BOLEH DIUTAK-ATIK (placeholder disengaja)

- `[BEBAS]` **FIN-32 tenant billing** (`119_tenant_billing.php`): ini memang
  **placeholder dummy** — belum ada provider pembayaran sungguhan. Sengaja
  "dummy" supaya tidak dianggap jalan padahal belum. **Jangan** diaktifkan
  sebagai billing nyata. Menunggu P2-1 (provider + invoice + suspend yang
  benar). Saya tandai: jangan disentuh sampai desain billing disepakati.
- `[BEBAS]` **FIN-06 multi-mata uang di laporan**: fitur kurs belum selesai di
  sisi laporan; hanya lewat API langsung. Biarkan, selesaikan bareng P2.
- `[BEBAS]` **FIN-07 `shiftExempt` vs historis**: dua arti satu tanda,
  memisahkannya berisiko. Tunda sampai ada desain eksplisit.
- `[BEBAS]` **FIN-25 PPN masukan supplier / GRN kumulatif**: keputusan pajak,
  tunda.

---

## RINGKASAN UNTUK ANDA (pilih dulu, saya eksekusi sesuai pilihan)

1. Pasang semua `[AMANKAN]` ke staging → produksi sekarang. **(disarankan)**
2. `[KEBIJAKAN]`: centang yang mana yang Anda setujui; yang belum dicentang
   TIDAK saya aktifkan.
3. FIN-12 (pembatalan booking) saya ubah jadi **pengaturan persentase potong**
   (10–100%), defaultnya 100% (kebijakan lama), supaya bisa disesuaikan.
4. `[BEBAS]` (termasuk tenant billing) tidak saya sentuh sampai Anda beri
   instruksi spesifik.

## CARA SAYA EKSEKUSI
- Saya buat satu commit untuk `[AMANKAN]` → push → UAT hijau → merge ke `main`
  (bukan branch audit).
- `[KEBIJAKAN]` yang Anda centang: commit terpisah + test UATnya sendiri, baru
  di-merge setelah Anda konfirmasi perilaku barunya sesuai harapan di staging.
- Yang belum dicentang: saya pisahkan di branch terpisah (tidak di-merge),
  supaya tidak ikut ke produksi.

Tunggu centang Anda untuk bagian `[KEBIJAKAN]` (khususnya FIN-02, FIN-26,
FIN-27, HR-01, TG-03) sebelum saya lanjut.
