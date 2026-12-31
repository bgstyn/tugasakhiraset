# Status aset, catatan perbaikan, dan unggahan — 1 Desember 2026

## Temuan dari kode

- Model menolak perubahan dari Write Off dengan exception umum, tetapi form edit menawarkan status lain. Akibatnya pembaruan menghasilkan 500; foto bahkan diproses sebelum penolakan.
- Status sensitif melalui tombol cepat meminta persetujuan, sedangkan edit lengkap belum mengikuti aturan tersebut.
- Foto aset, foto logbook, dan lampiran persetujuan memakai beberapa lokasi tulis berbeda. Folder public tidak disiapkan sebagai tempat unggahan oleh deployment. Profil aktor yang jabatan/lokasinya null juga dapat menggagalkan audit.
- Logbook sudah mempunyai tabel `maintenance_logs`, tetapi detail aset/tiket belum menampilkan catatan lengkap. Komentar opsional penyelesaian tiket diakses sebagai key wajib.

## Alur dan hak akses

Role akun sebenarnya hanya `administrator` dan `teknisi`. Staf adalah sebutan untuk akun teknisi; kolom jabatan/lokasi bukan penentu izin. Pengunjung publik tidak mempunyai role akun.

| Kegiatan | Administrator | Teknisi/staf | Pengunjung |
| --- | --- | --- | --- |
| Lihat inventaris, tambah/edit aset, cek QR/RFID, hubungkan/ganti/nonaktifkan RFID | Ya | Ya | Hanya informasi publik dari QR |
| Hapus aset biasa | Ya | Ya | Tidak |
| Hapus aset yang masih berstatus Write Off | Tidak | Tidak | Tidak |
| Hapus UID RFID | Ya | Tidak | Tidak |
| Ubah status biasa | Langsung | Langsung | Tidak |
| Ubah status dari Write Off atau menuju Fraud/Write Off | Langsung, tercatat di audit | Ajukan alasan; administrator menyetujui/menolak | Tidak |
| Persetujuan aset/penggantian, kelola akun teknisi, tambah massal | Ya | Tidak | Tidak |
| Buat laporan kerusakan dengan foto | Ya | Ya | Ya, dari halaman laporan aset |
| Klaim tiket terbuka | Ya | Ya | Tidak |
| Tugaskan tiket ke teknisi | Ya | Tidak | Tidak |
| Ubah progres/selesaikan tiket | Semua tiket | Tiket yang ditugaskan kepadanya | Tidak |
| Catat dan lihat perbaikan | Ya | Ya | Tidak |

Untuk koreksi Write Off: buka detail → Edit aset atau Perbarui status → pilih tujuan dan isi alasan → kirim. Metadata edit disimpan, tetapi status tetap Write Off sampai persetujuan. Administrator membuka **Persetujuan aset**, memeriksa tujuan dan menyetujui/menolak. Permintaan pending ganda dan pemrosesan ulang ditolak; perubahan status dan audit memakai transaksi/lock. Jika status sudah berubah setelah pengajuan, persetujuan tidak menimpa kondisi baru.

Pembuatan aset baru mempertahankan perilaku sebelumnya. Aturan baru di atas mengatur perubahan status aset yang sudah ada. Penyelesaian perbaikan Write Off oleh staf menyimpan logbook/tiket terlebih dahulu dan mengajukan status Standby; pengajuan yang sudah pending tidak ditimpa.

## Menemukan catatan perbaikan

1. **Daftar aset → detail aset → Catatan perbaikan** menampilkan semua log manual dan log dari penyelesaian tiket.
2. **Tiket perbaikan → detail tiket → Catatan perbaikan** menampilkan log yang terkait tiket tersebut.
3. Buka “Lihat catatan” untuk diagnosis, penyebab, tindakan, suku cadang, catatan tambahan, teknisi, tanggal dan foto sebelum/sesudah. Tersedia 10 catatan per halaman, termasuk data lama yang memang sudah tersimpan.
4. Pencatatan juga masuk riwayat aset. Logbook tetap tidak dapat diedit/dihapus melalui model. Catatan yang tidak pernah tersimpan akibat kegagalan lama tidak dibuat ulang secara otomatis.

## Seluruh form berkas

Semua delapan input berkas manusia sudah diperiksa: foto tambah/edit aset; foto laporan tiket publik; foto sebelum/sesudah logbook manual; foto sebelum/sesudah penyelesaian tiket; lampiran persetujuan.

- Foto JPEG/PNG/WebP dipotong dan dikompresi di browser menjadi JPEG maksimal 1 MB per foto. Laravel tetap memvalidasi batas 1 MB. Lampiran persetujuan juga menerima PDF maksimal 5 MB.
- `PublicUploads` menyimpan nama acak pada disk public Laravel: `assets`, `tickets`, `maintenance`, `approvals`. URL `storage/...`; lampiran persetujuan tetap menggunakan path relatif disk sesuai format lama.
- Foto, data utama dan audit menjadi satu operasi: kegagalan mengembalikan transaksi DB dan membersihkan berkas baru. Foto lama tidak dihapus saat edit gagal/berhasil sehingga backup/audit tetap aman. File lama `public/uploads/...` tetap dilayani; tidak dipindahkan massal.
- Gagal menulis berkas menghasilkan error kolom. Form modal yang gagal validasi dibuka kembali dengan teks semula; berkas harus dipilih ulang sesuai perilaku browser. Validasi menolak ekstensi/isi yang salah.
- Batas Nginx/PHP sebelumnya dipertahankan: request minimal 16 MB dan 5 MB per file, cukup untuk dua foto 1 MB atau satu PDF 5 MB. `scripts/configure-upload-limits.py` tetap membackup dan hanya mengubah konfigurasi situs yang cocok.

Scrollbar seluruh halaman, tabel, textarea dan modal memakai warna tema, thumb tanpa radius, 6 px di Chromium; sidebar 3 px. Firefox menggunakan ukuran `thin` karena tidak mendukung ukuran piksel WebKit. Panel status juga mengikuti warna tema.

## Berkas perubahan

| Berkas | Tanggung jawab |
| --- | --- |
| `app/Services/AssetStatusApproval.php`, `Asset`/`AssetApproval` dan kedua controller aset | Pengajuan, lock, persetujuan, feedback dan status tujuan |
| `app/Services/PublicUploads.php`, controller aset/tiket/persetujuan | Penyimpanan berkas dan cleanup transaksi |
| `MaintenanceLog`, `MaintenanceTicket`, `AssetHistory`, `TicketController` | Logbook, relasi, aktor audit, komentar opsional |
| `resources/views/maintenance/notes.blade.php`, detail/edit/create aset, detail tiket, daftar persetujuan | Catatan, foto, form error, target persetujuan |
| `resources/css/app.css` | Scrollbar global, catatan responsif |
| Migrasi `2026_12_01_000001...`, `scripts/backup-approval-schema.php`, `scripts/deploy.sh` | Kolom tambahan dan backup sebelum migrasi |
| `tests/Feature/{WriteOffStatus,WriteOffApproval,AllPhotoForms,ApprovalSchemaBackup,RfidEventReceipt}Test.php` | Regresi, rollback, gambar nyata, API dan backup |

## Instalasi dan migrasi

Pipeline GitHub Actions menjalankan tes/build lalu deploy seperti sebelumnya. `.env`, database produksi, file lama dan kode Pi tidak ditimpa.

Migrasi hanya menambahkan nullable string `asset_approvals.requested_status`. Enum/type/status lama tidak diubah dan pengajuan lama tetap terbaca. Sebelum migrasi pertama, deployment membackup seluruh baris tabel `asset_approvals` dalam transaksi ke:

`storage/app/private/schema-backups/status-correction/<batch>/asset_approvals.jsonl`

Manifest mencatat jumlah, kolom dan SHA-256. Direktori 700 dan berkas 600, di luar web root. Kegagalan tulis menghentikan deployment sebelum migrasi. Backup ini khusus tabel terdampak, **bukan dump seluruh MySQL**. Setelah migrasi terdaftar, langkah backup ini dilewati pada deploy berikutnya.

Pemasangan manual (dari folder Laravel, setelah backup database sesuai prosedur operator):

```bash
php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $backup = require "scripts/backup-approval-schema.php"; $backup($app);'
php artisan migrate --force
php artisan storage:link
php artisan optimize:clear
php artisan config:cache
php artisan view:cache
```

Pastikan worker web dapat menulis `storage/app/public` dan `public/storage` menunjuk ke sana. Jangan menimpa tautan yang mengarah ke tempat lain; periksa/backup dahulu. Pada EC2 gunakan workflow supaya ownership, batas unggahan dan frontend sesuai versi kode.

## Rollback

Rollback kode sebaiknya tetap mempertahankan kolom nullable, backup, dan semua foto baru. **Jangan menjalankan prosesor persetujuan versi lama pada pengajuan koreksi baru**: versi lama menganggap semua type `write_off` bertujuan Write Off. Selesaikan/tolak pengajuan koreksi melalui versi ini atau nonaktifkan sementara pemrosesan persetujuan selama rollback.

`migrate:rollback` untuk migrasi ini menolak menghapus kolom jika ada baris `requested_status` terisi, termasuk yang sudah diproses. Arsipkan data dan rencanakan pemulihan sebelum menurunkan skema. Tidak perlu menurunkan skema untuk rollback tampilan saja. Snapshot JSONL tidak diimpor otomatis; restore harus terencana, diverifikasi dan tidak menimpa pengajuan baru.

## Pengujian

```bash
php artisan test --env=testing
npm run build
bash -n scripts/deploy.sh
python3 -m unittest discover -s scripts/tests -v
```

Tes memakai SQLite terisolasi, gambar JPEG/PNG nyata dan disk palsu. Mencakup status Write Off, izin admin/staf, approve/reject/duplikat, pending yang sudah usang, metadata, semua jenis form, catatan dan URL gambar pada view, komentar opsional, kegagalan foto kedua/audit/riwayat, cleanup dan snapshot backup.

QA browser lokal memakai database/storage terpisah: foto aset, logbook manual dua foto, penyelesaian tiket dua foto, koreksi staf → persetujuan administrator, error unggahan, tema gelap dan viewport 390 px. Tidak membuat tiket percobaan atau mengubah aset produksi.

API Pi tetap memakai URL/payload yang sama. Upaya Pi mengubah status arsip kini mendapat 409 `ASSET_WRITE_OFF`, bukan 500 yang membuat antrean retry terus; pencarian/scan tanpa perubahan status tetap berhasil. Verifikasi fisik opsional setelah deploy: mode Cek, tap tag aset biasa, pastikan UID/hasil masuk; lalu arsip Write Off tetap bisa dikenali tanpa perubahan status. Tidak ada perubahan GPIO/service/berkas Pi pada pembaruan ini.
