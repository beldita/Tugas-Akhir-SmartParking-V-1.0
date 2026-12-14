# Rencana Induk Smart Parking

Bangun sistem parkir dua lantai yang menerima data LDR dan ultrasonik, memilih slot dengan A*, menghitung rute dengan Dijkstra, dan menampilkan panduan indoor lewat web. Buktikan alur dari simulator MQTT sampai API navigasi sebelum mulai mengembangkan web pengemudi.

## Baseline

Dua tes routing dan validasi Compose lulus. Enam layanan Docker berjalan. FastAPI, PostgreSQL, Redis, dan EMQX berstatus sehat. FastAPI merespons pada `/health`. Pemeriksaan sebelumnya membuktikan publish/subscribe MQTT QoS 1 dan pemilihan slot alternatif ketika ramp diblokir atau slot tujuan terisi.

Pada SP-00, Laravel mengembalikan HTTP 500, `APP_KEY` kosong, dan tabel migrasi belum tersedia. SP-02 mengisi kunci, menjalankan migrasi dan seed demo, serta memverifikasi HTTP 200 dan panggilan dari Laravel ke FastAPI. [Baseline SP-00](../agent-memory/LOG.md#2026-12-12--sp-00-dokumentasi-dan-baseline) · [Verifikasi SP-02](../agent-memory/LOG.md#2026-12-13--sp-02-fondasi-laravel-dan-postgresql)

## Tahapan dan status

| ID | Tahap | Dependensi | Status | Kriteria selesai |
| --- | --- | --- | --- | --- |
| [SP-00](plans/SP-00-dokumentasi-dan-baseline.md) | Dokumentasi dan baseline | — | Selesai | Dokumen induk dan tujuh dokumen anak tersimpan, tertaut, dan memiliki baseline. |
| [SP-01](plans/SP-01-perapian-folder-algoritma.md) | Perapian folder algoritma | SP-00 | Selesai | Keluaran prototipe masuk ke `algorithm/runtime/single_floor/`. Prototipe tetap dapat dijalankan dan image FastAPI berjalan dengan source aktif. |
| [SP-02](plans/SP-02-fondasi-laravel-postgresql.md) | Fondasi Laravel dan PostgreSQL | SP-00 | Selesai | `APP_KEY` tersedia, migrasi dan seed berhasil, dan Laravel dapat memanggil FastAPI. |
| [SP-03](plans/SP-03-penyelarasan-algoritma.md) | Penyelarasan algoritma | SP-01 | Selesai | Preview Laravel memakai logika prototipe. Skenario satu lantai membuktikan skor, slot, dan hasil Dijkstra yang sama. |
| [SP-04](plans/SP-04-sesi-mqtt-dan-reroute.md) | Sesi, MQTT, dan reroute | SP-02, SP-03 | Selesai | Event simulator tersimpan di PostgreSQL dan rute atau revisinya terbaca lewat API navigasi. |
| [SP-05](plans/SP-05-web-pengemudi.md) | Web pengemudi | SP-04 | Dikerjakan | Pengemudi dapat mengikuti rute dua lantai, melihat transisi ramp dan slot tujuan, serta menerima pembaruan rute. |
| [SP-06](plans/SP-06-operasional-dan-validasi-fasilitas.md) | Operasional dan validasi fasilitas | SP-05 | Menunggu SP-05 | Dashboard operator dan ringkasan baca saja terhubung. Denah aktual serta pemetaan sensor tervalidasi sebelum uji perangkat fisik. |

## Keputusan dan asumsi demo

- FastAPI ada di `algorithm/parking_planner/`, subscriber MQTT di `algorithm/worker/`, dan tes di `algorithm/tests/`. Source, simulator, dan dokumentasi prototipe tetap menjadi referensi. Log, PID, dan lima snapshot keluarannya diarahkan ke `algorithm/runtime/single_floor/`.
- Laravel mengklasifikasikan panjang di bawah 5 m sebagai `SMALL` dan mulai 5 m sebagai `LARGE`. Lebar 2 m dan 3 m adalah asumsi demo. FastAPI memakai prioritas kelas, rumus skor slot, dan inti Dijkstra dari prototipe. Biaya akses dihitung pada graf yang dikirim Laravel. Pakai heuristik pencarian A* nol jika skala koordinat melebihi jarak ruas.
- EMQX mengirim telemetri ke Laravel melalui subscriber. LDR memberi okupansi slot. Ultrasonik gerbang memberi panjang kendaraan. Ultrasonik jalur memberi kondisi `CLEAR` atau `BLOCKED`. Reroute berangkat dari simpang terakhir yang dikonfirmasi dan mencoba slot semula sebelum memilih alternatif.
- Gunakan satu kendaraan menunggu pengukuran per gerbang demo. Web awal memakai polling, denah dua lantai, dan bobot jarak. Validasi denah aktual, kalibrasi perangkat fisik, dan estimasi waktu tempuh dilakukan setelah alur demo terbukti.

## Pelacakan

Gunakan **Belum mulai** ketika dependensi selesai, **Menunggu** untuk dependensi tahap yang belum selesai, **Dikerjakan** ketika pekerjaan sudah berjalan, dan **Terblokir** untuk hambatan konkret. Tandai **Selesai** setelah kriteria penerimaan terbukti. Tambahkan bukti ke log dengan format **ID tahap · tanggal · perintah atau skenario · hasil · batas pengujian** dan tautkan commit atau PR jika tersedia.

SP-01 dan SP-02 dapat berjalan paralel di checkout dan proyek Compose terpisah. Gunakan [backlog eksekusi](BACKLOG.md) untuk konteks teknis dan [indeks peran](../agent-memory/README.md) untuk menentukan memo yang harus dibaca. Sebelum SP-05, buktikan alur dari pengukuran gerbang hingga revisi rute dibaca melalui API, termasuk kasus sensor duplikat, event terlambat, dan FastAPI tidak tersedia.
