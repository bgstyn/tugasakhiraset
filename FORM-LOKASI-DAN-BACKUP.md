# Form lokasi, ID pendaftaran, dan backup database

## Form aset

- Tambah, edit, serta tambah aset massal menggunakan pilihan ruangan dari tabel `locations`. Nilai yang disimpan tetap `kode_ruangan`; lantai diambil ulang dari master oleh server, termasuk saat JavaScript mati atau lantai kiriman dimanipulasi.
- Ruangan lama yang belum ada di master boleh dipertahankan saat edit. Tidak boleh digunakan untuk aset baru sebelum dimasukkan ke daftar lokasi. Memilih ruangan master saat edit juga menyegarkan lantainya.
- Gedung belum tersedia di master lokasi. Form menawarkan gedung yang sudah digunakan, tetapi tetap menerima gedung baru. Penanggung jawab menawarkan nama pengguna dan nama/tim yang sudah digunakan; tidak wajib punya akun website.
- Kategori tambah/edit/massal memakai pilihan yang sama, termasuk kategori lama. Form master lokasi menyediakan pilihan lantai 1–10 dan tidak lagi menebak lantai dari angka dalam kode ruangan.
- Perubahan status lewat form edit mempertahankan penempatan yang secara eksplisit dipilih. Perubahan status cepat dan API IoT tetap mengikuti perilaku tujuan gudang sebelumnya.
- Relasi `Location::assets()` memakai kolom `assets.room` dan `locations.kode_ruangan`, karena tabel aset tidak mempunyai `location_id`. Lokasi yang dipakai aset tidak dapat dihapus.

## ID aset

`TIPNP-YYYY-NNNN` menggunakan tahun aplikasi ketika aset disimpan sebagai tahun pendaftaran. Kolom `year` tetap tahun pembelian/pengadaan. Contoh: pembelian 2020, didaftarkan 2026 → `TIPNP-2026-0001`.

Generator model, pratinjau massal, penyimpanan massal, dan endpoint pratinjau `/assets/generate-code` memakai aturan yang sama. Pratinjau tidak memesan nomor; nomor final mengikuti kondisi database dan tahun saat disimpan. ID yang sudah ada tidak diganti, termasuk ketika tahun pembelian diedit; QR lama tetap berlaku. Indeks unik database tetap mencegah ID ganda. Pendaftaran bersamaan dapat memerlukan pengiriman ulang jika bertabrakan pada indeks tersebut.

## Backup oleh administrator

Menu **Administrasi → Backup database → Unduh backup database** tersedia hanya untuk administrator. Endpoint unduh memakai POST, CSRF, serta pembatasan 2 permintaan/menit. Teknisi dan pengunjung tidak memperoleh file.

File `.sql.gz` berisi struktur dan isi tabel MySQL, termasuk akun dan riwayat. Foto/lampiran di `storage/app/public`, `.env`, dan antrean SQLite di Pi tidak termasuk; salin terpisah bila diperlukan untuk pemulihan seluruh sistem. File sementara di VPS memakai direktori 0700/file 0600 dan dibersihkan setelah proses/unduhan selesai. Backup InnoDB menggunakan `--single-transaction`, tanpa menghentikan MySQL. Proses CLI dan web berjalan sebagai `www-data` agar izin direktori sama.

Prasyarat VPS: `mysqldump`, ekstensi PHP zlib, koneksi MySQL aplikasi yang valid, serta ruang kosong untuk dump SQL dan gzip sementara. Untuk database besar yang melebihi waktu tunggu HTTP, gunakan workflow/CLI.

## Backup GitHub otomatis

Workflow **Encrypted database backup** berjalan setiap hari **02.00 WIB**, menyimpan artifact selama **30 hari**, dan juga bisa dijalankan lewat **Actions → Run workflow**. Jadwal GitHub dapat terlambat; periksa hasil run, jangan menganggap jadwal selalu tepat waktu.

Workflow mengambil dump melalui SSH dengan host key yang dipin, mengenkripsi stream menggunakan public key di `scripts/backup-recipient.asc`, lalu mengunggah **hanya `.sql.gz.gpg` dan checksum**, bukan SQL terbuka. Tidak ada backup di commit Git. Job tidak berjalan bersamaan dengan deploy. Kegagalan SSH/dump/enkripsi menggagalkan upload.

Secrets yang dipakai: `EC2_HOST`, `EC2_USERNAME`, `EC2_SSH_KEY`, `EC2_APP_PATH`, dan `EC2_KNOWN_HOSTS`. Jika IP/host key VPS berubah, verifikasi identitas VPS lalu perbarui host dan known-hosts bersama. Key SSH harus dapat menjalankan `sudo -n -u www-data php artisan database:backup --stdout`.

Public recipient fingerprint: `C7134FC65D97A6491CB2419A1852B960BD70D056`.

Private key **tidak dikirim ke GitHub/VPS**. Salinan lokal yang diabaikan Git:

`storage/app/private/backup-keys/database-backup-private.asc`

Private key dilindungi passphrase acak. Passphrase disimpan terenkripsi Windows DPAPI di `storage/app/private/backup-keys/passphrase.dpapi`, hanya dapat dibuka oleh profil Windows pembuatnya. **Simpan private key dan passphrase di tempat cadangan pribadi sebelum pindah/menghapus komputer/profil Windows.** Kehilangan keduanya membuat artifact terenkripsi tidak dapat dipulihkan.

Untuk menyalin passphrase ke clipboard tanpa menampilkannya dalam log/chat, jalankan sendiri pada Windows dengan profil yang sama, dari folder proyek:

```powershell
Add-Type -AssemblyName System.Security
$protected = [IO.File]::ReadAllBytes((Resolve-Path 'storage/app/private/backup-keys/passphrase.dpapi'))
$clear = [Security.Cryptography.ProtectedData]::Unprotect($protected, $null, [Security.Cryptography.DataProtectionScope]::CurrentUser)
[Text.Encoding]::UTF8.GetString($clear) | Set-Clipboard
[Array]::Clear($clear, 0, $clear.Length)
```

Tempel ke password manager pribadi lalu kosongkan clipboard. Jangan simpan passphrase atau private key dalam repo publik.

## Memulihkan backup

1. Unduh artifact dari run backup GitHub yang sukses, ekstrak ZIP artifact, lalu cocokkan `sha256sum -c SHA256SUMS`.
2. Impor private key memakai GPG dan dekripsi dengan passphrase yang disimpan pribadi:

   ```bash
   gpg --import database-backup-private.asc
   gpg --output restored.sql.gz --decrypt inventaris-ti-TIMESTAMP.sql.gz.gpg
   gzip -t restored.sql.gz
   ```

3. Uji dahulu pada database MySQL terpisah yang kosong. Dump tidak menyertakan `CREATE DATABASE`/`USE`, sehingga database tujuan harus dipilih secara eksplisit:

   ```bash
   gunzip -c restored.sql.gz | mysql -u USER_PEMULIHAN -p DATABASE_UJI_KOSONG
   ```

4. Bandingkan tabel, jumlah data, dan akses aplikasi uji. Penggantian database produksi adalah tindakan terpisah: hentikan penulisan, backup kondisi terbaru, serta pilih target dengan teliti sebelum impor. Jangan menjalankan perintah impor ke produksi hanya untuk menguji backup.

## Instalasi, pengujian, rollback

Tidak ada migrasi database atau perubahan GPIO/API Raspberry Pi untuk perubahan ini. Jalankan Composer dependencies yang terkunci, `npm ci && npm run build`, lalu deploy seperti biasa. Workflow baru aktif setelah masuk main; secrets SSH dipakai ulang ditambah host key terverifikasi.

Validasi otomatis: seluruh PHPUnit, termasuk lantai palsu/tanpa JS, ruangan invalid/legacy, tahun pembelian berbeda, pergantian tahun massal, kategori lama, larangan hapus lokasi terpakai, hak unduh backup, pembersihan file, serta kegagalan dump. Build Vite harus berhasil. Pemeriksaan browser: pilih ruangan pada tambah/edit/massal, pastikan lantai berubah dan readonly; coba kategori lama; buka menu backup sebagai admin dan teknisi.

Rollback: revert commit aplikasi dan deploy ulang; tidak ada migrasi mundur atau penghapusan aset yang diperlukan. Jika hanya ingin mematikan jadwal backup, nonaktifkan workflow tersebut dari GitHub Actions. Artifact yang sudah dibuat tetap dapat dipulihkan dengan private key lama sampai habis retensi. Pertahankan private key lama jika suatu saat mengganti recipient.
