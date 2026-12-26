# Basis data, ERD, dan DDL

Sumber skema adalah [migrasi Smart Parking](../../backend/laravel/database/migrations/2026_11_08_000003_create_smart_parking_tables.php). Jalankan migration Laravel untuk mengelola skema. DDL di halaman ini adalah representasi SQL untuk dokumentasi inti domain. Migration default Laravel untuk user, cache, dan jobs berada di [folder migrations](../../backend/laravel/database/migrations).

## Relasi fisik PostgreSQL

~~~mermaid
erDiagram
    PARKING_TOPOLOGY_REVISIONS ||--o{ PARKING_FLOORS : contains
    PARKING_TOPOLOGY_REVISIONS ||--o{ PARKING_NODES : contains
    PARKING_TOPOLOGY_REVISIONS ||--o{ PARKING_EDGES : contains
    PARKING_TOPOLOGY_REVISIONS ||--o{ PARKING_SLOTS : contains
    PARKING_TOPOLOGY_REVISIONS ||--o{ PARKING_SENSORS : contains
    PARKING_TOPOLOGY_REVISIONS ||--o{ ROUTE_SESSIONS : supports
    ROUTE_SESSIONS ||--o{ ROUTE_REVISIONS : records
    SENSOR_EVENTS {
        bigint id PK
        uuid event_id UK
        string sensor_code
        timestamptz observed_at
    }
    SENSOR_STATE_PERIODS {
        bigint id PK
        string sensor_code
        string status
        timestamptz ended_at
    }
~~~

Edge menuju node, slot menuju lantai/anchor, dan sensor menuju node/slot memakai kolom string. Event dan periode memakai `sensor_code`. Migrasi ini tidak mendeklarasikan FK untuk relasi berbasis kode tersebut. Kaitkan kode dalam lingkup revisi sesuai query aplikasi, dan jangan mengasumsikan basis data menolak referensi kode yang salah.

## Kamus data inti

| Tabel | Isi dan aturan penting |
| --- | --- |
| `parking_topology_revisions` | Kode revisi unik dan flag aktif. Flag aktif tidak memiliki constraint untuk membatasi tepat satu baris. |
| `parking_floors`, `parking_nodes` | Lantai dan koordinat node dalam revisi. Node menyebut `floor_code`. |
| `parking_edges` | Edge berarah, `source_code`, `target_code`, jarak, dan flag aktif. Arah balik disimpan sebagai edge tersendiri. |
| `parking_slots` | Lantai, anchor, dimensi, tipe kendaraan, dan status inventaris/booking. Status default `AVAILABLE`. |
| `parking_sensors` | Definisi tipe sensor serta pemetaan kode node atau slot. Seeder demo saat ini belum mengisinya. |
| `sensor_events` | Histori observasi. UUID `event_id` unik untuk deduplikasi. `observed_at` berasal dari sensor dan `received_at` dari server. |
| `sensor_state_periods` | Periode status sensor. Baris dengan `ended_at` null digunakan sebagai keadaan terbuka. Controller menutup periode lama saat observasi yang lebih baru diterapkan. |
| `route_sessions` | Token akses unik, dimensi kendaraan, origin, slot terpilih, dan status sesi. Sesi menunjuk revisi topologi. |
| `route_revisions` | Jalur historis per sesi, daftar node dan edge, biaya, status, serta edge yang diblokir. Nomor revisi unik dalam satu sesi. |

Hapus revisi topologi hanya melalui proses yang mempertimbangkan sesi historis. FK lima tabel topologi menggunakan cascade, sementara FK sesi ke topologi tidak memakai cascade. Penghapusan sesi memicu cascade pada revisi rute.

## DDL dokumentasi PostgreSQL

Representasi ini mengikuti tipe, nullability, default, FK dan batas unik pada migration inti. Nama constraint dan detail yang dihasilkan Laravel dapat berbeda. Nilai tipe `unsigned` pada Blueprint direpresentasikan sebagai tipe integer PostgreSQL biasa.

~~~sql
CREATE TABLE parking_topology_revisions (
    id bigserial PRIMARY KEY,
    code varchar(255) NOT NULL UNIQUE,
    is_active boolean NOT NULL DEFAULT false,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE TABLE parking_floors (
    id bigserial PRIMARY KEY,
    topology_revision_id bigint NOT NULL REFERENCES parking_topology_revisions(id) ON DELETE CASCADE,
    code varchar(255) NOT NULL,
    name varchar(255) NOT NULL,
    level smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE TABLE parking_nodes (
    id bigserial PRIMARY KEY,
    topology_revision_id bigint NOT NULL REFERENCES parking_topology_revisions(id) ON DELETE CASCADE,
    code varchar(255) NOT NULL,
    floor_code varchar(255) NOT NULL,
    x numeric(8,2) NOT NULL,
    y numeric(8,2) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE TABLE parking_edges (
    id bigserial PRIMARY KEY,
    topology_revision_id bigint NOT NULL REFERENCES parking_topology_revisions(id) ON DELETE CASCADE,
    code varchar(255) NOT NULL,
    source_code varchar(255) NOT NULL,
    target_code varchar(255) NOT NULL,
    distance_m numeric(8,2) NOT NULL,
    is_active boolean NOT NULL DEFAULT true,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE TABLE parking_slots (
    id bigserial PRIMARY KEY,
    topology_revision_id bigint NOT NULL REFERENCES parking_topology_revisions(id) ON DELETE CASCADE,
    code varchar(255) NOT NULL,
    floor_code varchar(255) NOT NULL,
    anchor_node_code varchar(255) NOT NULL,
    status varchar(255) NOT NULL DEFAULT 'AVAILABLE',
    vehicle_types json,
    length_m numeric(5,2) NOT NULL,
    width_m numeric(5,2) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE TABLE parking_sensors (
    id bigserial PRIMARY KEY,
    topology_revision_id bigint NOT NULL REFERENCES parking_topology_revisions(id) ON DELETE CASCADE,
    code varchar(255) NOT NULL,
    sensor_type varchar(255) NOT NULL,
    node_code varchar(255),
    slot_code varchar(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE TABLE sensor_events (
    id bigserial PRIMARY KEY,
    event_id uuid NOT NULL UNIQUE,
    sensor_code varchar(255) NOT NULL,
    status varchar(255) NOT NULL,
    blocked_edge_codes json,
    observed_at timestamp(0) with time zone NOT NULL,
    received_at timestamp(0) with time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE TABLE sensor_state_periods (
    id bigserial PRIMARY KEY,
    sensor_code varchar(255) NOT NULL,
    status varchar(255) NOT NULL,
    blocked_edge_codes json,
    observed_at timestamp(0) with time zone NOT NULL,
    ended_at timestamp(0) with time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE TABLE route_sessions (
    id bigserial PRIMARY KEY,
    public_token uuid NOT NULL UNIQUE,
    topology_revision_id bigint NOT NULL REFERENCES parking_topology_revisions(id),
    vehicle_type varchar(255) NOT NULL,
    vehicle_length_m numeric(5,2) NOT NULL,
    vehicle_width_m numeric(5,2) NOT NULL,
    origin_node_code varchar(255) NOT NULL,
    selected_slot_code varchar(255),
    status varchar(255) NOT NULL DEFAULT 'ACTIVE',
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE TABLE route_revisions (
    id bigserial PRIMARY KEY,
    route_session_id bigint NOT NULL REFERENCES route_sessions(id) ON DELETE CASCADE,
    revision_number integer NOT NULL,
    selected_slot_code varchar(255),
    route_nodes json,
    route_edge_codes json,
    total_cost_m numeric(10,2),
    blocked_edge_codes json,
    status varchar(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    UNIQUE (route_session_id, revision_number)
);
~~~

Perubahan yang dibutuhkan untuk 16 slot fisik bersifat data topologi, pemetaan sensor, dan perilaku ingest. Perubahan itu belum diterapkan dalam DDL dokumentasi ini. Lihat [topologi](topologi.md) dan [kontrak MQTT](mqtt-dan-api.md).
