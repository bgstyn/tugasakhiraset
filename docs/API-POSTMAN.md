# Panduan uji API Inventaris TI

Panduan ini memuat seluruh 10 endpoint `/api`, cara login untuk menguji endpoint web, dan pengujian langsung dari terminal Raspberry Pi. CRUD aset, lokasi, tiket, dan persetujuan melayani formulir web dan tidak memiliki REST API tersendiri.

## Persiapan Postman

1. Buat environment di Postman lalu pilih environment tersebut. Isi `base_url` dengan alamat Laravel tanpa akhiran `/api` atau garis miring di akhir. Untuk aplikasi lokal, contoh alamatnya `http://127.0.0.1:8773`. Sesuaikan dengan port server yang berjalan.
2. Isi `rfid_api_token` dengan nilai `RFID_API_TOKEN` pada server Laravel yang sedang diuji. Simpan nilainya di Postman lokal. Siapkan kode inventaris, UID aktif, dan ID numerik aset demo dari halaman detail.
3. Buat request `GET {{base_url}}/api/rfid/sync`. Tambahkan header `Accept: application/json` dan `X-API-Token: {{rfid_api_token}}`, lalu klik **Send**. Hasil normal adalah `200` dengan daftar pasangan RFID di `data`.
4. Untuk request JSON, pilih **Body → raw → JSON**, lalu isi dengan salah satu contoh di bawah. Untuk query seperti `rfid_uid`, isi melalui tab **Params**. Untuk upload JPEG, pilih **Body → form-data** dan atur field `frame` sebagai **File**.
5. Gunakan aset demo lokal atau staging untuk pairing, sinkronisasi, dan perubahan status. Cek yang berhasil pun menambah riwayat. Heartbeat, frame, dan UID simulasi mengganti data terbaru yang terlihat di dashboard.

## API perangkat Raspberry Pi

Program Pi mengirim `X-API-Token` dan `Accept: application/json`. Di Postman, **Authorization → Bearer Token** dengan nilai `{{rfid_api_token}}` juga bisa digunakan. Gunakan satu cara autentikasi per request. Middleware juga mengenali `api_token` dalam input, tetapi header menghindari token tercatat di URL. Payload JSON memakai `Content-Type: application/json`. Saat upload frame, biarkan Postman menetapkan boundary `multipart/form-data`. Token tidak valid memberi `401`.

| Metode | Endpoint | Input | Respons dan efek |
| --- | --- | --- | --- |
| `GET` | `/api/rfid/sync` | Tidak ada | `200` berisi `success` dan `data[]` seluruh aset yang punya UID, termasuk RFID nonaktif. |
| `GET` | `/api/rfid/asset` | Query `rfid_uid` | `200` berisi metadata aset dan `rfid_status`, termasuk jika tag nonaktif. `400` jika UID kosong, `404` jika belum terdaftar. |
| `POST` | `/api/rfid/validate` | JSON `rfid_uid` | `200` jika tag aktif. `400` jika input tidak valid, `404` jika tag belum terdaftar, `409 RFID_INACTIVE` jika nonaktif. |
| `POST` | `/api/rfid-scan` | JSON `rfid_uid` atau `asset_id`. `code_asset` adalah alias `asset_id`. | `200` berisi `source`, `scan_id`, `data`, `history`, dan `redirect_url`. Cek berhasil dicatat dan tersedia pada hasil terbaru. `400` jika input tidak valid, `404` jika aset tidak ditemukan, `409` untuk RFID nonaktif atau perubahan status aset Write Off yang ditolak. |
| `GET` | `/api/rfid/latest-scan` | Tidak ada | `200`. Hasil cek dari Pi atau pendaftaran terakhir tersimpan sekitar 120 detik. Jika kosong, `{"success":false,"data":null}`. |
| `POST` | `/api/rfid/read` | JSON `rfid_uid` (maks. 100 karakter), `scan_id` (UUID) | `200` dengan `{"success":true}`. Mengirim UID mentah ke form web, termasuk UID yang belum terdaftar. Data berlaku 30 detik. UUID sama tidak memublikasikan ulang dalam 60 detik. Input tidak valid menghasilkan `422`. |
| `POST` | `/api/raspi/heartbeat` | JSON `mode`, `camera`, `rfid`, `pending_count` | `200` dengan `{"success":true}` atau `422` jika input tidak valid. Dashboard membaca data dari `/raspi/status`. |
| `POST` | `/api/raspi/frame` | `form-data` dengan field `frame` bertipe **File**, JPEG maks. 512 KiB | `200` dengan `{"success":true}` atau `422` untuk file tidak valid. Mengganti gambar terakhir di server. |
| `POST` | `/api/rfid/register` | JSON `asset_id` dan `rfid_uid`. Kirim `Idempotency-Key` berupa UUID untuk mengikuti alur Pi. | `200` memasangkan tag dan mengaktifkannya. `400` jika input tidak valid, `404` jika aset tidak ada, `409` jika pasangan bentrok pada alur ber-UUID. Tanpa header tersebut, alur lama bisa mengganti UID pada aset yang sudah memiliki tag. |
| `POST` | `/api/rfid/sync` | JSON `sync_data` berisi array objek dengan `asset_id` dan `rfid_uid` | `200` dengan jumlah aset yang diperbarui di `message`, `400` jika input tidak valid. Aset tidak ditemukan, UID identik, atau UID yang sedang dipakai aset lain dilewati. Dapat mengganti UID aset dan mengaktifkan tag baru. |

`/api/rfid-scan` juga menerima opsi untuk memperbarui `status`, `building` (maks. 100 karakter), `floor` (50), `room` (100), dan `current_user` (100; `null` bisa mengosongkannya). Jika `rfid_uid` dan `asset_id` diisi, UID diprioritaskan. Nilai status yang diterima adalah `standby`, `digunakan`, `maintenance`, `rusak`, `fraud`, dan `write_off`. Untuk cek biasa, kirim pengenal saja. `asset_id` menerima kode inventaris atau URL QR seperti `https://contoh.invalid/a/TIPNP-2026-0001`.

### Contoh request yang bisa disalin

Ganti `ASET-DEMO-01`, `ASET-DEMO-02`, dan UID contoh dengan nilai pada lingkungan uji. Kirim UID sebagai string agar nol di depan tetap terbaca.

**Lookup dan validasi RFID.** Kirim `GET {{base_url}}/api/rfid/asset?rfid_uid=00112233` untuk melihat aset dan status tag. Untuk `POST /api/rfid/validate`, kirim:

```json
{"rfid_uid":"00112233"}
```

**Scan QR.** Kirim `POST /api/rfid-scan` dengan body berikut. Untuk scan RFID, gunakan body yang sama seperti contoh validasi RFID. Coba `GET /api/rfid/latest-scan` segera setelah scan sukses.

```json
{"asset_id":"ASET-DEMO-01"}
```

**Kirim UID mentah.** Kirim `POST /api/rfid/read`. Gunakan UUID baru setiap kali ingin menyimulasikan pembacaan baru. Di Postman, `{{$guid}}` menghasilkan UUID saat request dikirim.

```json
{"rfid_uid":"00112233","scan_id":"{{$guid}}"}
```

**Heartbeat.** Kirim `POST /api/raspi/heartbeat` dengan body:

```json
{
  "mode": "check",
  "camera": "ready",
  "rfid": "ready",
  "pending_count": 0
}
```

Pilihan `mode` adalah `check`, `register`, dan `invalid`. Pilihan `camera` dan `rfid` adalah `ready`, `error`, dan `disabled`. Field `pending_count` wajib ada dan boleh berupa `null` atau bilangan bulat dari 0 sampai 1.000.000.

**Upload frame.** Kirim `POST /api/raspi/frame` dengan `form-data`. Pilih file JPEG lokal maksimal 512 KiB pada field `frame`. Untuk melihat hasil upload, gunakan sesi web dan panggil `GET /assets/scan/live-frame` dalam 15 detik.

**Pairing RFID pada aset demo.** Kirim `POST /api/rfid/register` dengan header `Idempotency-Key: {{$guid}}` dan body:

```json
{"asset_id":"ASET-DEMO-01","rfid_uid":"00445566"}
```

**Sinkronisasi RFID pada aset demo.** Kirim `POST /api/rfid/sync` dengan body:

```json
{
  "sync_data": [
    {"asset_id":"ASET-DEMO-02","rfid_uid":"00778899"}
  ]
}
```

**Cek pengiriman ulang.** Pada `POST /api/rfid-scan` dan `POST /api/rfid/register`, UUID yang sama untuk endpoint dan payload yang sama mengembalikan respons tersimpan. UUID sama dengan payload atau endpoint lain memberi `409`. UUID yang tidak valid memberi `400`. Isi `Idempotency-Key` dengan satu UUID tetap, kirim request dua kali, lalu bandingkan respons. Untuk cek yang berhasil, `scan_id` dan `history.id` juga harus sama. Gunakan UUID baru untuk setiap peristiwa berikutnya.

## Endpoint web dengan sesi login

1. Aktifkan penyimpanan cookie Postman untuk host aplikasi. Kirim `GET {{base_url}}/login` dengan `Accept: text/html`. Di HTML respons, cari nilai input tersembunyi `name="_token"`.
2. Kirim `POST {{base_url}}/login`. Di **Body → x-www-form-urlencoded**, isi `username`, `password`, dan `_token` dengan nilai dari form. Pakai `Accept: text/html`. Untuk melihat respons `302`, matikan **Follow redirects** pada request ini. Periksa header `Location`. Login sukses umumnya mengarah ke `/dashboard`.
3. Kirim `GET {{base_url}}/dashboard` menggunakan cookie dari login. Dari HTML, salin nilai `content` tag `<meta name="csrf-token">`. Pakai nilai ini pada header `X-CSRF-TOKEN` untuk POST dan PATCH web berikutnya. Gunakan host yang konsisten supaya cookie sesi dikirim.
4. Coba `GET {{base_url}}/raspi/status` dengan `Accept: application/json`. Untuk uji cek QR dari web, gunakan `POST /assets/scan/lookup` dengan body `{"code":"ASET-DEMO-01"}` dan header CSRF. Akhiri sesi melalui `POST /logout` jika diperlukan.

Untuk JSON, kirim `Accept: application/json`. Sesi tidak berlaku biasanya memberi `401` pada request JSON atau redirect pada request HTML. POST dengan CSRF yang hilang atau kedaluwarsa memberi `419` sehingga perlu mengambil token dari sesi aktif.

| Metode | Endpoint | Input | Respons yang diharapkan |
| --- | --- | --- | --- |
| `GET` | `/raspi/status` | Tidak ada | `200` dengan `success`, `online`, dan `data`. `online` menjadi `false` ketika heartbeat terakhir berumur lebih dari 35 detik. |
| `POST` | `/assets/scan/lookup` | JSON `code`. Alias `asset_id`, `code_asset`, `rfid_uid` | `200` berisi aset dan `history`. Mencari kode aset, UID, nomor seri, nomor inventaris, atau URL QR yang didukung. `400` tanpa kode, `404` jika tidak ditemukan. Cek berhasil masuk riwayat. |
| `GET` | `/assets/scan/latest` | Tidak ada | `200`, cache dan respons sama dengan `/api/rfid/latest-scan`. |
| `GET` | `/assets/scan/latest-rfid` | Tidak ada | `200` dengan `success: true` dan `data` berisi `rfid_uid`, `scan_id`, dan `received_at`, atau `null`. |
| `GET` | `/assets/scan/history` | Query opsional `after_id`, bilangan bulat ≥ 0 | `200` dengan `success`, `data[]`, `latest_id` dan `limit: 100`. Data terbaru tampil dahulu. Set `after_id` ke `latest_id` sebelumnya untuk mengambil entri baru. Input tidak valid memberi `422`. |
| `GET` | `/assets/rfid/validate` | Query `rfid_uid`, maks. 255 karakter | `200` dengan data aset jika tag aktif, `404` jika belum terdaftar, `409 RFID_INACTIVE` jika nonaktif, `422` jika input tidak valid. Tanpa permintaan JSON atau AJAX, route mengarahkan ke halaman Cek Aset. |
| `POST` | `/assets/generate-code` | Tidak ada | `200` dengan `asset_id` untuk pratinjau kode berikutnya. Kode belum dipesan atau disimpan. |
| `GET` | `/assets/scan/live-frame` | Opsional `If-None-Match` dengan `ETag` dari respons sebelumnya | `200 image/jpeg` jika ada frame berumur kurang dari 15 detik, `304` jika ETag cocok, atau `200` JSON berstatus `offline` jika tidak ada frame terbaru. Header `X-Raspi-Status` menunjukkan `online` atau `offline`. |
| `GET` | `/assets/scan/live-stream` | Tidak ada | `200` berupa aliran MJPEG (`multipart/x-mixed-replace`) atau `503` ketika tidak ada frame terbaru. Postman dapat menunggu sampai alirannya berakhir. |
| `GET` | `/assets/scan/proxy-stream` | Tidak ada | Alias `/assets/scan/live-stream`. |
| `GET` | `/assets/{asset}/qr/{format}` | ID numerik aset, `png` atau `svg` | `200` gambar QR, `404` jika aset atau format tidak ditemukan. |
| `GET` | `/assets/export` | Opsional `search`, `status`, `location_id`, `quick_filter`, `sort_by` | `200` unduhan Excel `.xlsx`. `quick_filter`: `terbaru`, `hari_ini`, `7_hari`, `30_hari`, `no_rfid`, `pending_approval`, `pending_fraud`, `pending_write_off`. `sort_by`: `terbaru`, `terlama`, `nama_asc`, `nama_desc`, `inv_code`, `status`. |
| `POST` | `/admin/backups/download` | Sesi administrator dan CSRF | `200` unduhan `.sql.gz`, `403` jika bukan administrator, `429` jika melewati batas dua request per menit. Jika pembuatan backup gagal, handler mengarahkan kembali dengan pesan. |

`GET /up` memeriksa apakah Laravel merespons. `GET /a/{inventory_code}` membuka tujuan QR publik sebagai HTML dan mengarahkan staf ke detail aset jika sudah login. `GET /assets/{asset}/report` membuka form laporan kerusakan publik dengan ID numerik aset. Route pengiriman laporan adalah `POST /assets/{asset}/report` melalui form web.

## Urutan pengujian

1. **Koneksi dan token.** Jalankan `GET /up`, lalu `GET /api/rfid/sync`. Token yang salah seharusnya menghasilkan `401`. Gunakan request tanpa cookie web saat memeriksa autentikasi token.
2. **Cek aset.** Uji `/api/rfid/asset` dan `/api/rfid/validate` untuk satu UID aktif dan satu UID yang tidak terdaftar. Kirim satu scan dengan kode atau UID, lalu buka `/api/rfid/latest-scan` dan `/assets/scan/history`.
3. **Pairing dan replay.** Kirim penautan UID baru pada aset demo. Ulangi dengan UUID yang sama dan body yang sama, lalu ubah salah satu field dengan UUID yang sama untuk memastikan respons `409`. Cek UID baru dengan `/api/rfid/asset`.
4. **UID, heartbeat, dan kamera.** Setelah login web, kirim UID dan periksa `latest-rfid` dalam 30 detik. Kirim heartbeat dan periksa `online` dalam 35 detik. Setelah unggah JPEG, buka `live-frame` dalam 15 detik. Pi yang aktif bisa langsung memperbarui data yang sama.

Rujukan implementasi ada di [routes/api.php](../routes/api.php), [routes/web.php](../routes/web.php), [RfidController](../app/Http/Controllers/RfidController.php), [RaspiStatusController](../app/Http/Controllers/RaspiStatusController.php), [middleware idempotensi](../app/Http/Middleware/RecordRfidEvent.php), dan [program API Raspberry Pi](../raspi_asset_iot/api.py).

## Pengujian dari terminal Raspberry Pi

### 1. Siapkan konfigurasi dan cek service

Masuk sebagai akun pemilik service scanner. Contoh berikut mengasumsikan proyek berada di `~/raspi_asset_iot`. `API_BASE_URL` di konfigurasi Pi memakai alamat Laravel **dengan** akhiran `/api`. `API_TOKEN` pada Pi harus sama dengan `RFID_API_TOKEN` pada Laravel. Skrip berikut memakai konfigurasi proyek tanpa menampilkan token.

```bash
cd ~/raspi_asset_iot
PI_PY=/usr/bin/python3
if [ -x .venv/bin/python ]; then PI_PY=.venv/bin/python; fi
systemctl is-active "asset-iot@$(id -un).service"
```

Hasil `active` berarti service berjalan. Jika scanner baru saja diperbarui, aktifkan kode baru dengan `sudo systemctl restart "asset-iot@$(id -un).service"`. Jalankan pengujian berikut dari folder aplikasi agar `config.py` dan dependensinya tersedia.

### 2. Uji koneksi dan token, lalu coba replay scan demo

Salin blok ini ke shell Pi yang sama. Nilai `ASET_UJI` kosong hanya menjalankan dua GET. Jika ingin menguji pengiriman scan dari terminal, isi `ASET_UJI` dengan kode inventaris aset demo yang benar-benar ada. Cek yang berhasil akan tercatat sebagai satu riwayat.

```bash
ASET_UJI='' "$PI_PY" - <<'PY'
import os
import uuid
import requests
from config import Config

cfg = Config()
base = cfg.api_base_url
if not base.endswith('/api') or not cfg.api_token:
    raise SystemExit('Periksa API_BASE_URL dan API_TOKEN di .env Pi.')

with requests.Session() as api:
    api.headers.update({
        'Accept': 'application/json',
        'X-API-Token': cfg.api_token,
    })

    def kirim(method, path, **kwargs):
        try:
            res = api.request(method, base + path, timeout=8,
                              allow_redirects=False, **kwargs)
        except requests.RequestException as exc:
            raise SystemExit('Koneksi gagal: ' + type(exc).__name__)
        print(method, path, 'HTTP', res.status_code)
        if res.status_code != 200:
            raise SystemExit('Lihat tabel diagnosis di bawah.')
        try:
            return res.json()
        except ValueError:
            raise SystemExit('Respons bukan JSON. Periksa alamat API.')

    mapping = kirim('GET', '/rfid/sync')
    print('Jumlah pasangan RFID:', len(mapping['data']))
    latest = kirim('GET', '/rfid/latest-scan')
    print('Hasil scan terbaru tersedia:', bool(latest['data']))

    kode = os.environ.get('ASET_UJI', '').strip()
    if kode:
        args = {'json': {'asset_id': kode},
                'headers': {'Idempotency-Key': str(uuid.uuid4())}}
        awal = kirim('POST', '/rfid-scan', **args)
        ulang = kirim('POST', '/rfid-scan', **args)
        replay_ok = (
            awal.get('success') is True and awal == ulang
            and bool((awal.get('history') or {}).get('id'))
        )
        print('Replay memakai hasil dan riwayat yang sama:', replay_ok)
        if not replay_ok:
            raise SystemExit('Periksa respons idempotensi server.')
PY
```

Hasil normal pada dua GET adalah `HTTP 200`. Nilai `False` pada “Hasil scan terbaru tersedia” wajar jika cache scan kosong. Untuk uji replay demo, kedua POST harus `HTTP 200` dan baris terakhir harus `True`. Kedua POST memakai satu UUID yang sama. Skrip membuat UUID baru setiap kali seluruh blok dijalankan.

### 3. Uji alur fisik dari kamera atau RC522 sampai Laravel

```bash
sudo journalctl -u "asset-iot@$(id -un).service" -f -n 20
```

1. Pilih mode **Cek**. Arahkan QR aset yang terdaftar ke webcam. Lalu uji tag RFID yang aktif dengan menempelkannya ke RC522.
2. Cari `MEMERIKSA ASET`, lalu `status=confirmed` atau `ASET TERDAFTAR` di log. Untuk QR, nilai yang ditampilkan saat memeriksa biasanya kode inventaris. Untuk RFID, nilai awalnya adalah UID.
3. Buka **Cek aset** di website dan cocokkan kode aset serta waktu di riwayat. Hasil terakhir juga bisa dibaca lewat `GET /api/rfid/latest-scan` dalam sekitar 120 detik. Tekan Ctrl+C untuk berhenti mengikuti log.
4. Untuk menguji **Daftar** pada aset demo, buat aset di web terlebih dahulu. Siapkan QR aset tanpa tag dan UID yang belum terdaftar. Pindah ke mode Daftar, pindai QR dan tempel tag, lalu cocokkan pasangan UID lewat `GET /api/rfid/asset`. Mode ini mengubah pasangan RFID aset.

### Diagnosis berdasarkan hasil

| Gejala | Interpretasi dan langkah berikutnya |
| --- | --- |
| `HTTP 401` dari API perangkat | Cocokkan `API_TOKEN` di Pi dengan `RFID_API_TOKEN` di Laravel. |
| `HTTP 404` saat cek atau lookup | Periksa kode aset atau UID di database. Jika body berupa HTML, periksa host dan akhiran `/api`. |
| `HTTP 400` atau `422` | Periksa nama field, jenis data, header JSON, dan UUID yang diwajibkan. |
| `HTTP 409` | Baca kode konflik di respons. Periksa RFID nonaktif, pasangan yang bentrok, atau UUID yang sudah dipakai dengan payload berbeda. |
| `QR TIDAK TERBACA` | Kamera belum membaca isi QR, sehingga scan belum dikirim ke API. Coba QR bersih dan tanpa pantulan. Setelah update scanner, cari `Decoder QR: ZBar + OpenCV` di log startup. |
| `GAGAL POST DATA` atau `ANTREAN` | Scan sudah diterima scanner. Periksa koneksi, token, dan log pengiriman. Antrean SQLite menangani pengiriman ulang. |
| `HTTP 200` pada GET, tetapi tidak ada hasil scan di web | Jalur API dan token berfungsi. Ulangi uji fisik di mode Cek dan cocokkan log dengan waktu riwayat web. |

Pada uji perangkat 18 Desember 2026, kedua GET dari terminal Pi merespons `HTTP 200`. Uji dengan QR fisik juga menghasilkan `ASET TERDAFTAR` setelah service scanner memuat perbaikan decoder.
