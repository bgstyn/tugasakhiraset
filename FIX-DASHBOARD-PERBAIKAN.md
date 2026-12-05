# Status perbaikan dashboard

## Penyebab

Grafik kondisi aset menghitung `assets.status = maintenance`. Sebelumnya tiket yang beralih ke `in_progress` atau `waiting_sparepart` hanya memperbarui tiket, sehingga aset dapat tetap berstatus `digunakan` atau `rusak`. Dashboard menampilkan nol meskipun pekerjaan perbaikan berjalan.

## Perubahan

- `MaintenanceAssetStatus` menyelaraskan aset normal saat progres tiket mulai dikerjakan atau menunggu suku cadang. Aset dihitung satu kali walaupun memiliki beberapa tiket.
- Status arsip, investigasi, serta aset dengan persetujuan tertunda tidak ditimpa. Prosedur persetujuan Write Off tetap berlaku.
- Saat satu tiket selesai, aset tetap dalam perbaikan jika tiket lain masih dikerjakan/menunggu suku cadang. Penyelesaian tiket terakhir mengikuti alur sebelumnya, termasuk logbook dan pengembalian ke Standby.
- Tiket baru atau baru ditugaskan belum dianggap pekerjaan perbaikan. Status Maintenance yang ditetapkan manual tetap dihitung berdasarkan status aset, termasuk apabila tiket dibatalkan dan petugas belum menetapkan kondisi akhir aset.
- Perubahan status dicatat oleh audit model aset, dalam transaksi yang mengunci aset.

## Menyesuaikan data lama

Tidak ada migrasi skema. Jalankan backup database terlebih dahulu, lalu dari folder Laravel di VPS:

```bash
sudo -u www-data php artisan assets:sync-maintenance
sudo -u www-data php artisan assets:sync-maintenance --apply
```

Perintah pertama hanya menampilkan pratinjau. Perintah kedua mengubah aset normal yang memiliki tiket perbaikan aktif; setiap perubahan tercatat dalam riwayat. Dapat dijalankan ulang tanpa membuat duplikasi perubahan. Refresh dashboard setelah selesai.

## Verifikasi dan rollback

Tes mencakup progres tiket dan angka dashboard, tidak ada audit ganda, dua tiket untuk satu aset, penyelesaian terakhir, pratinjau tanpa perubahan data, pengulangan sinkronisasi, dan perlindungan status arsip.

Rollback kode melalui revert commit dan deploy ulang. Jika perlu mengembalikan status hasil sinkronisasi, periksa riwayat tiap aset dan tiket terkini terlebih dahulu, lalu gunakan form status aset sesuai wewenang. Jangan memulihkan seluruh database produksi hanya untuk membatalkan dua perubahan status.

## Favicon dan tanda baca

Favicon SVG serta ICO 16/32/48 piksel menggunakan bagian simbol logo TI yang sudah ada. Ikon Apple tersedia 180 piksel. Semua layout menggunakan partial favicon yang sama dan versi URL untuk pembaruan cache browser. Penggantian karakter em dash dilakukan pada teks antarmuka Blade/JavaScript, tanpa mengubah nilai status atau kontrak API Pi.
