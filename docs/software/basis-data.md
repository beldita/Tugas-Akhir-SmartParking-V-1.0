# Basis data dan ERD

[Indeks dokumentasi](../README.md)

PostgreSQL menyimpan denah, telemetri, sesi anonim dan revisi rute. Diagram berikut
menampilkan foreign key pada domain parkir. Tabel bawaan Laravel untuk akun,
cache dan antrean serta `system_settings` tidak bergantung pada relasi di bawah.

~~~mermaid
erDiagram
    parking_floors ||--o{ parking_nodes : floor_id
    parking_nodes ||--o{ parking_edges : from_node_id
    parking_nodes ||--o{ parking_edges : to_node_id
    parking_nodes ||--o{ parking_slots : anchor_node_id
    parking_nodes o|--o{ sensors : node_id
    parking_slots o|--o{ sensors : slot_id
    sensors ||--o{ sensor_events : sensor_id
    sensors ||--o{ sensor_state_periods : sensor_id
    sensor_events o|--o{ sensor_state_periods : event_id
    topology_revisions ||--o{ route_sessions : topology_revision_id
    topology_revisions ||--o{ route_revisions : topology_revision_id
    parking_nodes o|--o{ route_sessions : gate_node_id
    parking_nodes o|--o{ route_sessions : current_node_id
    parking_slots o|--o{ route_sessions : selected_slot_id
    route_sessions ||--o{ route_revisions : route_session_id
~~~

## Kamus data

| Tabel | Isi dan batasan utama |
| --- | --- |
| topology_revisions | UUID, versi unik, metadata dan waktu aktivasi. |
| parking_floors / parking_nodes | Kode unik, level lantai dan koordinat simpang. Node menunjuk lantai. |
| parking_edges | Ruas berarah dengan node asal, tujuan, jarak dan flag aktif. |
| parking_slots | Anchor node, kelas slot, dimensi dan status. |
| sensors | Kode dan tipe sensor, node/slot opsional, serta daftar edge terpetakan. |
| sensor_events | UUID baris dan event_id unik, status, payload, sumber, serta waktu observasi dan penerimaan. |
| sensor_state_periods | Sensor dan event opsional. Periode terbuka memakai valid_until NULL. |
| route_sessions | Token publik unik, revisi topologi, gerbang, posisi, slot, dimensi kendaraan, masa berlaku dan status perencanaan. |
| route_revisions | Nomor revisi unik per sesi, status, alasan, snapshot sensor, daftar node/edge, biaya dan kode slot. |
| system_settings | Pengaturan aplikasi dengan key sebagai primary key. |

## DDL dan constraint

Jalankan `make migrate` setelah stack terpasang. Sumber DDL adalah
[migrasi inti](../../backend/laravel/database/migrations/2026_10_17_000003_create_smart_parking_memory_tables.php),
[migrasi kelas slot](../../backend/laravel/database/migrations/2026_12_13_000004_add_slot_type_to_parking_slots.php),
[migrasi navigasi](../../backend/laravel/database/migrations/2026_12_13_000005_add_driver_navigation_state.php)
dan [migrasi pengaturan](../../backend/laravel/database/migrations/2026_12_13_000006_create_system_settings_table.php).

Migrasi navigasi menambah dua indeks parsial PostgreSQL untuk menjaga satu
sesi tertunda per gerbang dan satu reservasi aktif per slot.

~~~sql
CREATE UNIQUE INDEX route_sessions_pending_gate_unique
    ON route_sessions (gate_node_id)
    WHERE ended_at IS NULL AND vehicle_length_m IS NULL;

CREATE UNIQUE INDEX route_sessions_active_slot_unique
    ON route_sessions (selected_slot_id)
    WHERE ended_at IS NULL;
~~~

Indeks tersebut sudah dibuat oleh migrasi. ERD mengikuti foreign key migrasi,
termasuk bahwa versi topologi ditautkan ke sesi dan revisi rute, sementara
tabel denah memakai relasi node dan lantai.
