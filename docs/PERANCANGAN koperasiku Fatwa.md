<div align="center">

# DOKUMEN PERANCANGAN

## KoperasiKu
### Admin Panel Sistem Informasi Koperasi Simpan Pinjam


</div>

---

## IDENTITAS MAHASISWA

| | | |
|---|:-:|---|
| **Nama** | : | Fatwa Fadhil Ramadhani |
| **NIM** | : | 231011401061 |
| **Kelas** | : | 07 TPLE 017 |
| **Program Studi** | : | Teknik Informatika |
| **Dosen Pengampu** | : | Fajar Agung Nugroho, S.Kom, M.Kom |
| **Topik** | : | Sistem Informasi Koperasi Simpan Pinjam |
| **Tema UI** | : | Material Design |
| **Tools Desain** | : | https://stitch.google.com/projects/13395978401418116302 |
| **Link Repository** | : | https://github.com/fatwafadhil123-web/Pemrogaman-web2 |
| **Link Demo** | : | https://web-koperasiku.page.gd/ |

### Akun Demo (untuk pengujian)

| Role | Username | Password |
|---|---|---|
| Admin | `admin` | `admin123` |
| Ketua | `ketua` | `admin123` |
| Bendahara | `bendahara` | `admin123` |
| Kasir | `kasir` | `admin123` |

> Seluruh akun memakai password yang sama hanya untuk keperluan demonstrasi tugas. Pada sistem sungguhan, setiap akun wajib memakai password yang berbeda dan kuat.

---

## DAFTAR ISI

1. [Pendahuluan](#1-pendahuluan)
2. [Analisis Kebutuhan](#2-analisis-kebutuhan)
3. [Hierarki Menu](#3-hierarki-menu)
4. [Alur Proses dan Use Case](#4-alur-proses-dan-use-case)
5. [Perancangan Basis Data (ERD)](#5-perancangan-basis-data-erd)
6. [Design System (Material Design)](#6-design-system-material-design)
7. [Rancangan Halaman](#7-rancangan-halaman)
8. [Rancangan Interaktivitas JavaScript](#8-rancangan-interaktivitas-javascript)
9. [Contoh Mock Data](#9-contoh-mock-data)
10. [Struktur Folder Proyek](#10-struktur-folder-proyek)
---

## 1. Pendahuluan

### 1.1 Latar belakang

Koperasi simpan pinjam mengelola banyak data yang saling berkaitan: keanggotaan, simpanan, pinjaman, cicilan, dan kas. Bila dicatat manual, data mudah salah hitung, sulit ditelusuri, dan laporan keuangan lambat disusun. **KoperasiKu** dirancang sebagai admin panel (back-office) agar petugas dapat mengelola seluruh proses tersebut dalam satu antarmuka yang rapi, jelas, dan transparan.

### 1.2 Tujuan perancangan

1. Menyusun hierarki menu yang jelas dan sesuai tugas masing-masing petugas.
2. Merancang struktur data (ERD) yang mendukung seluruh proses simpan pinjam.
3. Menetapkan design system berbasis Material Design agar tampilan konsisten.
4. Merancang halaman Dashboard dan Data Master sebagai acuan slicing pada Milestone 2.
5. Merencanakan interaktivitas client-side yang akan dikerjakan pada Milestone 3.

### 1.3 Ruang lingkup dan batasan

| Aspek | Keterangan |
|---|---|
| Fokus | Antarmuka admin panel (arsitektur informasi, navigasi, UI, dan UX) |
| Teknologi | HTML5, CSS3, JavaScript, Chart.js, Material Symbols, font Roboto |
| Data | Mock data (dan/atau database sesuai arahan dosen) |
| Perangkat | Responsif: desktop, tablet, dan ponsel |
| Di luar lingkup | Pembayaran online, aplikasi anggota, notifikasi WhatsApp/email |

### 1.4 Pengguna sistem

| Role | Tanggung jawab utama |
|---|---|
| **Admin** | Mengelola seluruh modul, data master, pengaturan, dan hak akses |
| **Ketua** | Menyetujui atau menolak pengajuan pinjaman, memantau laporan |
| **Bendahara** | Mencatat simpanan dan kas, mencairkan pinjaman, memantau laporan |
| **Kasir** | Mencatat setoran/penarikan simpanan dan pembayaran angsuran |

---

## 2. Analisis Kebutuhan

### 2.1 Kebutuhan fungsional

| Kode | Modul | Kebutuhan |
|---|---|---|
| F-01 | Autentikasi | Petugas dapat masuk dan keluar; akun nonaktif ditolak |
| F-02 | Hak akses | Menu dan halaman tampil sesuai role; akses tanpa izin menampilkan halaman 403 |
| F-03 | Dashboard | Menampilkan ringkasan anggota, simpanan, pinjaman, jatuh tempo, grafik kas, dan transaksi terbaru |
| F-04 | Anggota | Tambah, ubah, hapus, cari, filter status, unggah foto, dan ekspor data anggota |
| F-05 | Data Master | Kelola jenis simpanan dan jenis pinjaman (bunga, tenor, plafon, status aktif) |
| F-06 | Simpanan | Catat setoran dan penarikan; saldo per anggota dan per jenis dihitung otomatis |
| F-07 | Pinjaman | Ajukan, setujui/tolak, cairkan; jadwal angsuran dibuat otomatis |
| F-08 | Angsuran | Bayar cicilan berurutan, hitung denda keterlambatan, lihat tunggakan |
| F-09 | Buku Kas | Daftar kas masuk/keluar, saldo berjalan, tambah kas manual |
| F-10 | Laporan | Laporan simpanan, pinjaman, laba rugi, dan SHU; dapat dicetak dan diekspor |
| F-11 | Pengaturan | Profil koperasi, persen denda, pembagian SHU, dan hak akses role |

### 2.2 Kebutuhan non-fungsional

| Kode | Kebutuhan |
|---|---|
| NF-01 | Responsif pada lebar layar ponsel hingga desktop |
| NF-02 | Konsisten secara visual (satu design system) |
| NF-03 | Penggunaan HTML5 semantik dan struktur class CSS yang rapi |
| NF-04 | Umpan balik jelas untuk setiap aksi (toast, badge status, pesan validasi) |
| NF-05 | Aksi berisiko (hapus) selalu meminta konfirmasi lewat modal |
| NF-06 | Format Indonesia: mata uang Rupiah, tanggal `dd Mmm yyyy` |

---

## 3. Hierarki Menu

### 3.1 Struktur sidebar

```mermaid
flowchart LR
    ROOT([KoperasiKu])
    ROOT --> M1[Dashboard]
    ROOT --> M2[Data Anggota]
    ROOT --> M3[Data Master]
    ROOT --> M4[Simpanan]
    ROOT --> M5[Pinjaman]
    ROOT --> M6[Angsuran]
    ROOT --> M7[Buku Kas]
    ROOT --> M8[Laporan]
    ROOT --> M9[Pengaturan]

    M1 --> M1a["Kartu statistik (4)"]
    M1 --> M1b[Grafik arus kas]
    M1 --> M1c[Komposisi simpanan]
    M1 --> M1d[Transaksi terbaru]
    M1 --> M1e[Angsuran jatuh tempo]

    M2 --> M2a[Daftar, cari, filter, ekspor]
    M2 --> M2b[Tambah / Edit / Hapus]
    M2 --> M2c[Detail anggota]

    M3 --> M3a[Jenis Simpanan]
    M3 --> M3b[Jenis Pinjaman]

    M4 --> M4a[Ringkasan per jenis]
    M4 --> M4b[Catat setoran / penarikan]
    M4 --> M4c[Riwayat transaksi]

    M5 --> M5a[Daftar + filter status]
    M5 --> M5b[Ajukan pinjaman]
    M5 --> M5c[Setujui / Tolak / Cairkan]
    M5 --> M5d[Detail + jadwal angsuran]

    M6 --> M6a[Pembayaran]
    M6 --> M6b[Jadwal]
    M6 --> M6c[Tunggakan]

    M7 --> M7a[Daftar kas + saldo berjalan]
    M7 --> M7b[Tambah kas manual]

    M8 --> M8a[Simpanan]
    M8 --> M8b[Pinjaman]
    M8 --> M8c[Laba Rugi]
    M8 --> M8d[SHU]

    M9 --> M9a[Profil Koperasi]
    M9 --> M9b[Bunga dan Denda]
    M9 --> M9c[Pembagian SHU]
    M9 --> M9d[Hak Akses]
```

### 3.2 Deskripsi menu

| Menu | Ikon (Material Symbols) | Fungsi |
|---|---|---|
| Dashboard | `dashboard` | Ringkasan kondisi koperasi dalam satu layar |
| Data Anggota | `groups` | Pengelolaan data keanggotaan |
| Data Master | `database` | Jenis simpanan dan jenis pinjaman |
| Simpanan | `account_balance_wallet` | Setoran, penarikan, dan saldo simpanan |
| Pinjaman | `credit_score` | Pengajuan hingga pencairan pinjaman |
| Angsuran | `receipt_long` | Pembayaran cicilan dan penagihan tunggakan |
| Buku Kas | `menu_book` | Arus kas masuk dan keluar |
| Laporan | `analytics` | Laporan keuangan dan SHU |
| Pengaturan | `settings` | Profil, denda, SHU, dan hak akses |

### 3.3 Hak akses menu per role

| Menu | Admin | Ketua | Bendahara | Kasir |
|---|:-:|:-:|:-:|:-:|
| Dashboard | v | v | v | v |
| Data Anggota | v | - | - | - |
| Data Master | v | - | - | - |
| Simpanan | v | - | v | v |
| Pinjaman | v | v | - | - |
| Angsuran | v | - | - | v |
| Buku Kas | v | - | v | - |
| Laporan | v | v | v | - |
| Pengaturan | v | - | - | - |

Keterangan: `v` = boleh akses, `-` = tidak boleh (menu disembunyikan dan halaman menampilkan 403).

---

## 4. Alur Proses dan Use Case

### 4.1 Use case per role

```mermaid
flowchart LR
    subgraph Aktor
        A([Admin])
        B([Ketua])
        C([Bendahara])
        D([Kasir])
    end
    subgraph Sistem["Sistem KoperasiKu"]
        U1[Login dan Logout]
        U2[Lihat Dashboard]
        U3[Kelola Anggota]
        U4[Kelola Data Master]
        U5[Catat Simpanan]
        U6[Ajukan Pinjaman]
        U7[Setujui atau Tolak Pinjaman]
        U8[Cairkan Pinjaman]
        U9[Bayar Angsuran]
        U10[Kelola Buku Kas]
        U11[Lihat Laporan dan SHU]
        U12[Atur Sistem dan Hak Akses]
    end
    A --> U1 & U2 & U3 & U4 & U5 & U6 & U7 & U8 & U9 & U10 & U11 & U12
    B --> U1 & U2 & U6 & U7 & U11
    C --> U1 & U2 & U5 & U10 & U11
    D --> U1 & U2 & U5 & U9
```

### 4.2 Alur pengguna (user flow)

```mermaid
flowchart TD
    A([Buka aplikasi]) --> B{Sudah login?}
    B -- Belum --> C[Halaman Login]
    C --> D[Isi username dan password]
    D --> E{Valid dan akun aktif?}
    E -- Tidak --> F[Tampilkan pesan error] --> C
    E -- Ya --> G[Dashboard]
    B -- Sudah --> G
    G --> H{Pilih menu sidebar}
    H --> I{Role punya akses?}
    I -- Tidak --> J[Halaman 403 Akses ditolak]
    I -- Ya --> K[Halaman modul]
    K --> L[Tambah / Edit / Hapus / Cetak]
    L --> M[Notifikasi toast hasil aksi]
    M --> K
    G --> N[Menu pengguna] --> O[Keluar] --> C
```

### 4.3 Status pinjaman

```mermaid
stateDiagram-v2
    [*] --> Menunggu: Anggota mengajukan
    Menunggu --> Disetujui: Ketua / Admin setuju
    Menunggu --> Ditolak: Ketua / Admin tolak
    Disetujui --> Dicairkan: Bendahara / Admin cairkan
    Dicairkan --> Lunas: Semua angsuran lunas
    Ditolak --> [*]
    Lunas --> [*]
```

Saat dicairkan, sistem membuat jadwal angsuran (bunga flat) dan mencatat kas keluar kategori _Pencairan_.

### 4.4 Rumus jadwal angsuran (bunga flat)

```mermaid
flowchart LR
    A["Jumlah pinjaman"] --> B["Pokok per bulan = jumlah / tenor"]
    A --> C["Bunga per bulan = jumlah x bunga tahunan% / 12"]
    B --> D["Angsuran = pokok + bunga"]
    C --> D
    D --> E["Angsuran terakhir menyerap sisa pembulatan pokok"]
```

Contoh: pinjaman Rp12.000.000, tenor 12 bulan, bunga 12% per tahun.

| Komponen | Perhitungan | Nilai |
|---|---|---|
| Pokok per bulan | 12.000.000 / 12 | Rp1.000.000 |
| Bunga per bulan | 12.000.000 x 12% / 12 | Rp120.000 |
| **Angsuran per bulan** | 1.000.000 + 120.000 | **Rp1.120.000** |

Denda keterlambatan = (pokok + bunga) x persen denda per hari x jumlah hari telat. Dengan pengaturan 0,1% per hari, telat 10 hari pada angsuran di atas menjadi 1.120.000 x 0,1% x 10 = **Rp11.200**.

### 4.5 Pembayaran angsuran

```mermaid
sequenceDiagram
    actor K as Kasir
    participant UI as Halaman Angsuran
    participant S as Sistem
    participant DB as Database

    K->>UI: Klik Bayar pada angsuran
    UI->>S: Minta konfirmasi pembayaran
    S->>DB: Ambil angsuran dan cek urutan
    DB-->>S: Data angsuran ke-n
    S->>S: Hitung denda (hari telat x persen denda)
    S-->>UI: Tampilkan pokok + bunga + denda = total
    K->>UI: Konfirmasi bayar
    UI->>S: Kirim aksi bayar
    S->>DB: Ubah angsuran jadi Lunas
    S->>DB: Catat kas masuk kategori Angsuran
    S->>DB: Cek sisa angsuran
    alt Semua angsuran lunas
        S->>DB: Ubah status pinjaman jadi Lunas
    end
    S-->>UI: Toast "Angsuran berhasil dibayar"
```

### 4.6 Transaksi simpanan

```mermaid
flowchart TD
    A[Pilih anggota aktif, jenis, tipe, nominal] --> B{Tipe transaksi}
    B -- Setoran --> C{Nominal >= minimum jenis?}
    C -- Tidak --> X[Tolak: di bawah minimum]
    C -- Ya --> E[Saldo bertambah]
    B -- Penarikan --> D{Jenis bisa ditarik dan saldo cukup?}
    D -- Tidak --> Y[Tolak: tidak bisa ditarik / saldo kurang]
    D -- Ya --> F[Saldo berkurang]
    E --> G[Simpan transaksi]
    F --> G
    G --> H[Posting otomatis ke Buku Kas]
    H --> I[Toast berhasil]
```

### 4.7 Pembagian SHU

```mermaid
flowchart TD
    A[Laba bersih tahun berjalan] --> B[SHU yang dibagikan]
    B --> C["Cadangan 40%"]
    B --> D["Jasa simpanan 25%"]
    B --> E["Jasa pinjaman 15%"]
    B --> F["Pengurus 10%"]
    B --> G["Pendidikan 5%"]
    B --> H["Sosial 5%"]
    D --> I[Dibagi ke anggota proporsional dengan total simpanan]
    E --> J[Dibagi ke anggota proporsional dengan bunga yang dibayar]
```

Persentase di atas adalah nilai bawaan dan dapat diubah di Pengaturan (total harus 100%).

---

## 5. Perancangan Basis Data (ERD)

Struktur mengacu pada database `koperasiku` (MySQL, InnoDB, utf8mb4).

### 5.1 Diagram ERD

```mermaid
erDiagram
    role ||--o{ users : "memiliki"
    role ||--o{ role_akses : "diatur"
    anggota ||--o{ transaksi_simpanan : "melakukan"
    jenis_simpanan ||--o{ transaksi_simpanan : "dikelompokkan"
    users ||--o{ transaksi_simpanan : "mencatat"
    anggota ||--o{ pinjaman : "mengajukan"
    jenis_pinjaman ||--o{ pinjaman : "berjenis"
    pinjaman ||--o{ angsuran : "dicicil"
    users |o--o{ angsuran : "menerima"
    users ||--o{ kas : "mencatat"

    role {
        int id_role PK
        varchar nama_role UK
    }
    users {
        int id_user PK
        int id_role FK
        varchar nama_lengkap
        varchar username UK
        varchar password_hash
        enum status "Aktif, Nonaktif"
        timestamp created_at
    }
    role_akses {
        int id_akses PK
        int id_role FK
        varchar modul "unik per role"
        tinyint boleh_akses
    }
    anggota {
        int id_anggota PK
        varchar no_anggota UK
        varchar nama
        varchar nik UK
        varchar alamat
        varchar no_hp
        date tgl_bergabung
        varchar foto
        enum status "Aktif, Nonaktif"
    }
    jenis_simpanan {
        int id_jenis_simpanan PK
        varchar kode UK
        enum nama "Pokok, Wajib, Sukarela"
        decimal nominal_minimum
        tinyint bisa_ditarik
        tinyint aktif
    }
    transaksi_simpanan {
        int id_simpanan PK
        int id_anggota FK
        int id_jenis_simpanan FK
        int id_user FK
        date tanggal
        enum tipe "Setoran, Penarikan"
        decimal nominal
        decimal saldo
        varchar keterangan
    }
    jenis_pinjaman {
        int id_jenis_pinjaman PK
        varchar nama UK
        decimal bunga_per_tahun
        int tenor_maks_bulan
        decimal plafon_maks
        tinyint aktif
    }
    pinjaman {
        int id_pinjaman PK
        varchar no_pinjaman UK
        int id_anggota FK
        int id_jenis_pinjaman FK
        decimal jumlah
        int tenor_bulan
        date tgl_pengajuan
        date tgl_cair
        enum status "Menunggu, Disetujui, Dicairkan, Ditolak, Lunas"
    }
    angsuran {
        int id_angsuran PK
        int id_pinjaman FK
        int id_user FK
        int angsuran_ke "unik per pinjaman"
        date jatuh_tempo
        date tgl_bayar
        decimal pokok
        decimal bunga
        decimal denda
        decimal total
        enum status "Belum, Lunas, Terlambat"
    }
    kas {
        int id_kas PK
        int id_user FK
        varchar no_bukti UK
        date tanggal
        enum jenis "Masuk, Keluar"
        enum kategori "Simpanan, Angsuran, Pencairan, Gaji, Operasional, Listrik, Lainnya"
        decimal nominal
        varchar keterangan
        varchar sumber_ref
    }
    pengaturan {
        varchar kunci PK
        varchar nilai
        timestamp updated_at
    }
    profil_koperasi {
        int id_profil PK
        varchar nama_koperasi
        varchar alamat
        varchar telepon
        varchar email
        varchar no_badan_hukum
        varchar logo
    }
```

### 5.2 Relasi antar tabel

| Tabel induk | Tabel anak | Kardinalitas | Aturan hapus |
|---|---|---|---|
| `role` | `users` | 1 : N | Ditolak bila masih dipakai |
| `role` | `role_akses` | 1 : N | Ikut terhapus (cascade) |
| `anggota` | `transaksi_simpanan` | 1 : N | Ditolak bila punya riwayat |
| `jenis_simpanan` | `transaksi_simpanan` | 1 : N | Ditolak bila punya transaksi |
| `users` | `transaksi_simpanan` | 1 : N | Ditolak |
| `anggota` | `pinjaman` | 1 : N | Ditolak bila punya riwayat |
| `jenis_pinjaman` | `pinjaman` | 1 : N | Ditolak bila punya pinjaman |
| `pinjaman` | `angsuran` | 1 : N | Ikut terhapus (cascade) |
| `users` | `angsuran` | 1 : N (opsional) | Diisi NULL |
| `users` | `kas` | 1 : N | Ditolak |

### 5.3 Kamus data

**anggota**

| Kolom | Tipe | Keterangan |
|---|---|---|
| id_anggota | int, PK | Identitas internal |
| no_anggota | varchar(20), unik | Nomor anggota, contoh ANG-0001 |
| nama | varchar(100) | Nama lengkap |
| nik | varchar(16), unik | Nomor KTP |
| alamat, no_hp | varchar | Kontak anggota (opsional) |
| tgl_bergabung | date | Tanggal masuk |
| foto | varchar(255) | Nama berkas foto (opsional) |
| status | enum | Aktif / Nonaktif |

**jenis_simpanan**

| Kolom | Tipe | Keterangan |
|---|---|---|
| kode | varchar(10), unik | SP, SW, SS |
| nama | enum | Pokok, Wajib, Sukarela |
| nominal_minimum | decimal(15,2) | Batas minimal setoran |
| bisa_ditarik | tinyint | 1 bila boleh ditarik (Sukarela) |
| aktif | tinyint | Status jenis |

**transaksi_simpanan**

| Kolom | Tipe | Keterangan |
|---|---|---|
| tipe | enum | Setoran / Penarikan |
| nominal | decimal(15,2) | Jumlah transaksi |
| saldo | decimal(15,2) | Saldo anggota pada jenis tersebut setelah transaksi |
| id_user | int, FK | Petugas pencatat |

**jenis_pinjaman**

| Kolom | Tipe | Keterangan |
|---|---|---|
| nama | varchar(80), unik | Konsumtif, Produktif, Darurat |
| bunga_per_tahun | decimal(5,2) | Bunga flat per tahun (%) |
| tenor_maks_bulan | int | Batas tenor |
| plafon_maks | decimal(15,2) | Batas jumlah pinjaman |
| aktif | tinyint | Jenis dapat dipilih atau tidak |

**pinjaman**

| Kolom | Tipe | Keterangan |
|---|---|---|
| no_pinjaman | varchar(25), unik | Nomor pinjaman |
| jumlah | decimal(15,2) | Pokok pinjaman |
| tenor_bulan | int | Lama cicilan |
| tgl_pengajuan, tgl_cair | date | Tanggal proses |
| status | enum | Menunggu, Disetujui, Dicairkan, Ditolak, Lunas |

**angsuran**

| Kolom | Tipe | Keterangan |
|---|---|---|
| angsuran_ke | int | Urutan cicilan (unik per pinjaman) |
| jatuh_tempo, tgl_bayar | date | Jadwal dan realisasi |
| pokok, bunga, denda, total | decimal(15,2) | Rincian pembayaran |
| status | enum | Belum, Lunas, Terlambat |

**kas**

| Kolom | Tipe | Keterangan |
|---|---|---|
| no_bukti | varchar(25), unik | Contoh KM-20260326-001 (masuk) / KK-... (keluar) |
| jenis | enum | Masuk / Keluar |
| kategori | enum | Simpanan, Angsuran, Pencairan, Gaji, Operasional, Listrik, Lainnya |
| sumber_ref | varchar(30) | Rujukan ke transaksi asal (opsional) |

**pengaturan** (kunci - nilai)

| Kunci | Bawaan | Keterangan |
|---|---|---|
| denda_persen_per_hari | 0,1 | Persen denda per hari telat |
| shu_cadangan | 40 | Persen SHU untuk cadangan |
| shu_jasa_simpanan | 25 | Persen SHU jasa simpanan |
| shu_jasa_pinjaman | 15 | Persen SHU jasa pinjaman |
| shu_pengurus | 10 | Persen SHU pengurus |
| shu_pendidikan | 5 | Persen SHU pendidikan |
| shu_sosial | 5 | Persen SHU sosial |

---

## 6. Design System (Material Design)

Design system ini dirancang dan divisualisasikan menggunakan Google Stitch, lalu diterapkan ke dalam `style.css`.

### 6.1 Palet warna

| Token | HEX | Penggunaan |
|---|---|---|
| `--primary` | `#0F766E` | Tombol utama, menu aktif, grafik kas masuk |
| `--primary-dark` | `#134E4A` | Teks pada latar primary-soft, bayangan |
| `--primary-soft` | `#CCFBF1` | Tombol tonal, latar ikon |
| `--secondary` | `#F59E0B` | Aksen, grafik kas keluar |
| `--secondary-soft` | `#FEF3C7` | Badge peringatan |
| `--success` / `--success-soft` | `#16A34A` / `#DCFCE7` | Berhasil, lunas, aktif |
| `--error` / `--error-soft` | `#DC2626` / `#FEE2E2` | Ditolak, terlambat, hapus |
| `--info` / `--info-soft` | `#2563EB` / `#DBEAFE` | Disetujui, dicairkan |
| `--bg` | `#F5F7F6` | Latar halaman |
| `--surface` | `#FFFFFF` | Kartu, tabel, modal |
| `--text` / `--text-2` | `#1F2937` / `#6B7280` | Teks utama dan pendukung |
| `--border` | `#E5E7EB` | Garis pemisah |

Warna grafik: kas masuk `#0F766E`, kas keluar `#F59E0B`, donat `#0F766E`, `#F59E0B`, `#5EEAD4`.

### 6.2 Pemetaan warna badge status

| Status | Badge |
|---|---|
| Aktif, Lunas, Berhasil | success (hijau) |
| Disetujui, Dicairkan | info (biru) |
| Menunggu, Belum | warning (kuning) |
| Ditolak, Terlambat, Nonaktif | error (merah) |

### 6.3 Tipografi

| Elemen | Gaya |
|---|---|
| Font | Roboto (400, 500, 700) |
| Judul halaman (H1) | Tebal 700 |
| Judul kartu (H2) | Medium 500-700 |
| Nilai statistik | 28 px / 36 px, tebal 700 |
| Label huruf kapital kecil | `label-caps`, untuk judul kartu statistik |
| Teks tabel dan keterangan | 12-14 px |
| Ikon | Material Symbols Outlined |

### 6.4 Spacing, bentuk, dan elevasi

| Aspek | Nilai |
|---|---|
| Skala spasi | 8, 16, 24, 32, 40 px |
| Radius kartu | 12 px |
| Radius tombol/chip | Pil (999 px) |
| Elevasi | `shadow-1` (kartu), `shadow-2` (hover), `shadow-3` (modal/dropdown) |
| Lebar sidebar | 260 px (mini 72 px) |
| Tinggi header / footer | 64 px / 48 px |

### 6.5 Komponen reusable

| Komponen | Varian |
|---|---|
| Button | primary, secondary, tonal, outline, text, danger, icon, ukuran kecil |
| Form input | teks, angka, tanggal, select, input berikon, tampil/sembunyi password |
| Card | biasa, statistik, dengan header dan footer |
| Badge | success, error, warning, info, neutral, primary |
| Tabel | responsif, kolom aksi, pagination, baris kosong |
| Chip dan Tab | filter status, tab per modul |
| Overlay | modal konfirmasi, drawer form, toast notifikasi |
| Navigasi | sidebar (drawer di ponsel), header + pencarian + menu pengguna, breadcrumb |
| Alert | pesan error pada form login |

### 6.6 Responsivitas

| Lebar layar | Perilaku |
|---|---|
| >= 1280 px | Sidebar penuh, grid 4 kolom |
| 768-1279 px | Sidebar mini, grid menyesuaikan |
| < 768 px | Sidebar menjadi drawer dengan scrim, konten satu kolom |

---

## 7. Rancangan Halaman

### 7.1 Login

```
+---------------------------+---------------------------+
|  [logo] KoperasiKu        |   Masuk                   |
|                           |   Gunakan akun petugas.   |
|  Kelola simpan pinjam     |   [ Username          ]   |
|  dengan rapi dan          |   [ Password       (o)]   |
|  transparan.              |   [      Masuk        ]   |
+---------------------------+---------------------------+
```

Validasi: username dan password wajib diisi; pesan error tampil dalam alert merah; ikon mata untuk menampilkan password.

### 7.2 Dashboard

```
+-----------+--------------------------------------------------+
|           | Header: [menu] [cari...]           [?][!] [User v] |
| SIDEBAR   +--------------------------------------------------+
|           | Breadcrumb > Dashboard    [Cetak] [Catat Simpanan] |
| Dashboard | +--------+---------+---------+--------+            |
| Anggota   | | Anggota| Simpanan| Pinjaman| Jatuh  | 4 kartu    |
| Master    | |        |         | Aktif   | Tempo  | statistik  |
| Simpanan  | +--------+---------+---------+--------+            |
| Pinjaman  | +------------------------+-----------+            |
| Angsuran  | | Grafik Kas Masuk vs    | Donat     |            |
| Buku Kas  | | Keluar (6 bulan)       | Komposisi |            |
| Laporan   | +------------------------+-----------+            |
| Pengatur. | +------------------------+-----------+            |
|           | | Transaksi terbaru      | Jatuh     |            |
|           | | (tabel 5 baris)        | tempo     |            |
|           | +------------------------+-----------+            |
|           | Footer                                            |
+-----------+--------------------------------------------------+
```

| Komponen | Isi |
|---|---|
| 4 kartu statistik | Total Anggota (+ anggota baru bulan ini), Total Simpanan (+ pertumbuhan), Pinjaman Aktif, Jatuh Tempo |
| Grafik batang (Chart.js) | Kas masuk vs keluar 6 bulan terakhir, plus callout surplus bulan ini |
| Grafik donat (Chart.js) | Komposisi simpanan Pokok, Wajib, Sukarela, dengan legenda persentase |
| Tabel | 5 transaksi terbaru dengan avatar inisial dan badge status |
| Daftar jatuh tempo | Angsuran 7 hari ke depan dan yang telat, dengan label warna |

### 7.3 Data Anggota

| Elemen | Keterangan |
|---|---|
| Toolbar | Kotak cari, chip filter status (Semua / Aktif / Nonaktif), tombol Ekspor, tombol Tambah |
| Tabel | Foto/inisial, no. anggota, nama, NIK, no. HP, tanggal bergabung, status, aksi (detail, edit, hapus) |
| Pagination | Info "Menampilkan x-y dari n anggota" dan tombol halaman |
| Form (drawer) | Nama, NIK, alamat, no. HP, tanggal bergabung, foto, status |
| Validasi form | Nama wajib; NIK tepat 16 digit angka dan unik; no. HP hanya angka (10-15 digit); foto JPG/PNG maksimal 2 MB |
| Hapus | Modal konfirmasi; anggota yang punya riwayat transaksi tidak dapat dihapus (disarankan dinonaktifkan) |

### 7.4 Data Master

Dua tab: **Jenis Simpanan** dan **Jenis Pinjaman**.

| Elemen | Keterangan |
|---|---|
| Tabel jenis simpanan | Kode, nama, nominal minimum, bisa ditarik, status aktif |
| Tabel jenis pinjaman | Nama, bunga per tahun, tenor maksimal, plafon, status aktif |
| Aksi | Tambah (drawer), Edit (form terisi otomatis), aktif/nonaktif (switch), hapus (modal) |
| Validasi | Kode dan nama wajib dan unik; bunga 0-100%; tenor minimal 1 bulan; plafon lebih dari 0 |

### 7.5 Simpanan

| Elemen | Keterangan |
|---|---|
| Kartu ringkasan | Total saldo per jenis (Pokok, Wajib, Sukarela) |
| Tabel riwayat | Tanggal, anggota, jenis, tipe (setoran/penarikan), nominal, saldo, petugas |
| Form transaksi (drawer) | Anggota (hanya aktif), jenis, tipe, tanggal, nominal, keterangan |
| Validasi | Nominal lebih dari 0; setoran minimal sesuai jenis; penarikan hanya untuk jenis yang boleh ditarik dan tidak melebihi saldo; tanggal tidak boleh di masa depan |

### 7.6 Pinjaman

| Elemen | Keterangan |
|---|---|
| Chip status | Semua, Menunggu, Disetujui, Dicairkan, Ditolak, Lunas |
| Tabel | No. pinjaman, anggota, jenis, jumlah, tenor, tanggal pengajuan, status, aksi |
| Form pengajuan | Anggota, jenis pinjaman (hanya aktif), jumlah, tenor, tanggal pengajuan |
| Pratinjau angsuran | Menampilkan pokok, bunga, dan angsuran per bulan secara langsung saat jumlah dan tenor diisi |
| Validasi | Jumlah tidak melebihi plafon jenis; tenor tidak melebihi tenor maksimal jenis |
| Aksi per role | Ketua/Admin: Setujui atau Tolak; Bendahara/Admin: Cairkan |
| Detail | Ringkasan pinjaman dan tabel jadwal angsuran |

### 7.7 Angsuran

Tiga tab: **Pembayaran**, **Jadwal**, **Tunggakan**.

| Elemen | Keterangan |
|---|---|
| Pembayaran | Pilih pinjaman berstatus Dicairkan, tampil rincian pokok + bunga + denda = total, tombol Bayar |
| Jadwal | Seluruh angsuran per pinjaman dengan badge Belum / Lunas / Terlambat |
| Tunggakan | Daftar angsuran lewat jatuh tempo, jumlah hari telat, dan denda berjalan |
| Aturan | Angsuran dibayar berurutan; denda dihitung otomatis dari hari keterlambatan |

### 7.8 Buku Kas

| Elemen | Keterangan |
|---|---|
| Kartu ringkasan | Total masuk, total keluar, saldo kas |
| Filter | Rentang tanggal, jenis (masuk/keluar), kategori |
| Tabel | No. bukti, tanggal, jenis, kategori, nominal, keterangan, saldo berjalan |
| Form kas manual | Tanggal, jenis, kategori, nominal, keterangan |
| Validasi | Nominal lebih dari 0; kas keluar tidak boleh melebihi saldo kas |
| Catatan | Kas otomatis dari simpanan, angsuran, dan pencairan tidak dapat dihapus manual |

### 7.9 Laporan

Empat tab: **Simpanan**, **Pinjaman**, **Laba Rugi**, **SHU**.

| Elemen | Keterangan |
|---|---|
| Filter | Bulan dan tahun (laporan periodik) |
| Grafik garis | Tren dalam periode terpilih |
| Tabel laporan | Sesuai tab; baris total di bagian bawah |
| Aksi | Cetak (gaya khusus cetak, sidebar dan header disembunyikan) dan ekspor CSV |
| Laba rugi | Pendapatan (bunga dan denda) dikurangi biaya operasional |
| SHU | Pembagian per pos dan per anggota sesuai persentase di Pengaturan |

### 7.10 Pengaturan

Empat tab: **Profil Koperasi**, **Bunga dan Denda**, **Pembagian SHU**, **Hak Akses**.

| Tab | Isi | Validasi |
|---|---|---|
| Profil Koperasi | Nama, alamat, telepon, email, no. badan hukum, logo | Nama wajib; format email; logo JPG/PNG |
| Bunga dan Denda | Persen denda per hari | Angka 0 sampai 100 |
| Pembagian SHU | Enam persentase pos SHU | Total harus tepat 100% |
| Hak Akses | Matriks role x modul dengan switch | Admin selalu penuh dan tidak dapat diubah |

---

## 8. Rancangan Interaktivitas JavaScript

| Fitur | Pemicu | Perilaku |
|---|---|---|
| Toggle sidebar | Tombol menu (ponsel) | Sidebar tampil sebagai drawer, scrim menutupnya |
| Dropdown pengguna | Klik avatar | Menu Profil dan Keluar; tutup saat klik di luar |
| Tab | Klik tab | Ganti panel; hash URL diperbarui agar tab bisa dibagikan |
| Chip filter | Klik chip | Satu chip aktif, daftar tersaring |
| Modal / drawer | Atribut `data-modal-open`, `data-drawer-open` | Buka, fokus ke input pertama, tutup dengan tombol, klik latar, atau tombol Esc |
| Isi form otomatis | Tombol Edit | Form terisi dari atribut `data-fill` |
| Validasi form | Saat kirim | Pesan kesalahan per kolom; form tidak terkirim bila tidak valid |
| Konfirmasi hapus | Tombol Hapus | Modal "Yakin hapus?" sebelum aksi dijalankan |
| Filter tabel | Ketik di kotak cari | Baris disaring langsung; tampil baris "tidak ada data" bila kosong |
| Switch status | Geser switch | Toast "X diaktifkan/dinonaktifkan" |
| Grafik | Saat halaman dimuat | Chart.js menggambar batang, donat, atau garis dari data |
| Tampil password | Klik ikon mata | Ganti tipe input |
| Cetak | Tombol Cetak | `window.print()` dengan gaya cetak khusus |
| Toast | Setelah aksi | Pesan sukses/gagal, hilang otomatis dalam beberapa detik |
| Pratinjau angsuran | Isi jumlah dan tenor | Hitung pokok, bunga, dan angsuran per bulan secara langsung |

---

## 9. Contoh Mock Data

Data berikut dipakai pada tampilan Milestone 2 dan 3 (bila berjalan tanpa database).

```json
{
  "users": [
    { "username": "admin", "password": "admin123",     "nama": "Administrator", "role": "Admin" },
    { "username": "ketua", "password": "admin123",     "nama": "Fatwa",         "role": "Ketua" },
    { "username": "bendahara", "password": "admin123", "nama": "Fadhil",        "role": "Bendahara" },
    { "username": "kasir", "password": "admin123",     "nama": "Ramadhani",     "role": "Kasir" }
  ],
  "jenis_simpanan": [
    { "kode": "SP", "nama": "Pokok",    "minimum": 100000, "bisa_ditarik": false },
    { "kode": "SW", "nama": "Wajib",    "minimum": 50000,  "bisa_ditarik": false },
    { "kode": "SS", "nama": "Sukarela", "minimum": 10000,  "bisa_ditarik": true }
  ],
  "jenis_pinjaman": [
    { "nama": "Pinjaman Konsumtif", "bunga": 12, "tenor_maks": 24, "plafon": 20000000, "aktif": true },
    { "nama": "Pinjaman Produktif", "bunga": 10, "tenor_maks": 36, "plafon": 50000000, "aktif": true },
    { "nama": "Pinjaman Darurat",   "bunga": 6,  "tenor_maks": 6,  "plafon": 5000000,  "aktif": false }
  ],
  "pengaturan": {
    "denda_persen_per_hari": 0.1,
    "shu": { "cadangan": 40, "jasa_simpanan": 25, "jasa_pinjaman": 15, "pengurus": 10, "pendidikan": 5, "sosial": 5 }
  }
}
```

---

## 10. Struktur Folder Proyek

```
koperasiku/
├── docs/
│   ├── perancangan.md          <-- Milestone 1 (dokumen ini)
│   └── img/                    <-- screenshot rancangan Stitch
├── assets/
│   ├── css/
│   │   └── style.css
│   ├── js/
│   │   └── app.js
│   └── img/
├── partials/                   <-- head, sidebar, header, footer
├── pages/ atau berkas halaman
│   ├── dashboard
│   ├── anggota
│   ├── data-master
│   ├── simpanan
│   ├── pinjaman
│   ├── angsuran
│   ├── buku-kas
│   ├── laporan
│   └── pengaturan
├── database/
│   └── koperasiku.sql
├── layout.html                 <-- Milestone 2
└── index                       <-- halaman utama / login
```
