<?php
/**
 * includes/kop_helpers.php
 * Helper khusus halaman Anggota, Simpanan, Pinjaman, Angsuran, Laporan, dan Pengaturan.
 * Semua fungsi diberi awalan kp_ supaya tidak bentrok dengan functions.php.
 */

/** Cek string tanggal format Y-m-d yang benar-benar valid. */
function kp_valid_date($d): bool
{
    if (!is_string($d) || $d === '') return false;
    $x = DateTime::createFromFormat('Y-m-d', $d);
    return $x && $x->format('Y-m-d') === $d;
}

/** URL halaman saat ini + query GET, dengan sebagian parameter diganti (null/'' = dihapus). */
function kp_url(array $ganti = []): string
{
    $q = array_merge($_GET, $ganti);
    $q = array_filter($q, fn($v) => $v !== '' && $v !== null);
    return basename($_SERVER['SCRIPT_NAME']) . ($q ? '?' . http_build_query($q) : '');
}

/** Hitung halaman aktif dan offset. Return [page, offset, jumlah_halaman]. */
function kp_paginate(int $total, int $per): array
{
    $pages  = max(1, (int) ceil($total / $per));
    $page   = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
    return [$page, ($page - 1) * $per, $pages];
}

/** HTML pagination: info jumlah data + tombol halaman. */
function kp_pagination(int $total, int $page, int $per, string $satuan = 'data'): string
{
    $pages  = max(1, (int) ceil($total / $per));
    $dari   = $total ? ($page - 1) * $per + 1 : 0;
    $sampai = min($total, $page * $per);

    $h = '<div class="pagination"><span>Menampilkan ' . $dari . '&ndash;' . $sampai . ' dari '
       . number_format($total, 0, ',', '.') . ' ' . e($satuan) . '</span>';

    if ($pages > 1) {
        $h .= '<div class="flex items-center gap-1">';
        $h .= $page > 1
            ? '<a class="btn btn--icon" href="' . e(kp_url(['page' => $page - 1])) . '" aria-label="Halaman sebelumnya"><span class="material-symbols-outlined">chevron_left</span></a>'
            : '<button class="btn btn--icon" type="button" disabled aria-label="Halaman sebelumnya"><span class="material-symbols-outlined">chevron_left</span></button>';

        for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++) {
            $h .= '<a class="btn ' . ($i === $page ? 'btn--primary' : 'btn--text') . '" href="' . e(kp_url(['page' => $i])) . '"'
                . ($i === $page ? ' aria-current="page"' : '') . '>' . $i . '</a>';
        }

        $h .= $page < $pages
            ? '<a class="btn btn--icon" href="' . e(kp_url(['page' => $page + 1])) . '" aria-label="Halaman berikutnya"><span class="material-symbols-outlined">chevron_right</span></a>'
            : '<button class="btn btn--icon" type="button" disabled aria-label="Halaman berikutnya"><span class="material-symbols-outlined">chevron_right</span></button>';
        $h .= '</div>';
    }
    return $h . '</div>';
}

/**
 * Nomor urut berikutnya, mengikuti pola nomor terakhir di tabel.
 * Contoh: ANG-0142 -> ANG-0143. Kalau tabel kosong: $prefix_default + 0001.
 * Parameter $tabel dan $kolom hanya boleh diisi nilai tetap dari kode (bukan input user).
 */
function kp_nomor_berikut(PDO $pdo, string $tabel, string $kolom, string $prefix_default, int $lebar = 4): string
{
    $last = $pdo->query("SELECT `$kolom` FROM `$tabel` ORDER BY LENGTH(`$kolom`) DESC, `$kolom` DESC LIMIT 1")->fetchColumn();
    if ($last && preg_match('/^(.*?)(\d+)$/', (string) $last, $m)) {
        return $m[1] . str_pad((string) ((int) $m[2] + 1), strlen($m[2]), '0', STR_PAD_LEFT);
    }
    return $prefix_default . str_pad('1', $lebar, '0', STR_PAD_LEFT);
}

/** Nomor bukti kas: KM-20260326-001 (masuk) atau KK-20260326-001 (keluar). */
function kp_no_bukti(PDO $pdo, string $jenis, string $tanggal): string
{
    $pfx = ($jenis === 'Masuk' ? 'KM' : 'KK') . '-' . date('Ymd', strtotime($tanggal)) . '-';
    $st  = $pdo->prepare('SELECT COUNT(*) FROM kas WHERE no_bukti LIKE ?');
    $st->execute([$pfx . '%']);
    $n   = (int) $st->fetchColumn() + 1;

    $cek = $pdo->prepare('SELECT 1 FROM kas WHERE no_bukti = ?');
    do {
        $no = $pfx . str_pad((string) $n++, 3, '0', STR_PAD_LEFT);
        $cek->execute([$no]);
    } while ($cek->fetchColumn());
    return $no;
}

/** Catat satu baris ke Buku Kas. Panggil di dalam transaksi database. */
function kp_posting_kas(PDO $pdo, int $id_user, string $tanggal, string $jenis, string $kategori, float $nominal, string $keterangan, string $ref): void
{
    $pdo->prepare(
        'INSERT INTO kas (id_user, no_bukti, tanggal, jenis, kategori, nominal, keterangan, sumber_ref)
         VALUES (?,?,?,?,?,?,?,?)'
    )->execute([$id_user, kp_no_bukti($pdo, $jenis, $tanggal), $tanggal, $jenis, $kategori, $nominal, $keterangan, $ref]);
}

/** Tambah bulan tanpa meloncat (31 Jan + 1 bulan = 28/29 Feb, bukan 3 Mar). */
function kp_tambah_bulan(string $tanggal, int $n): string
{
    $d    = new DateTimeImmutable($tanggal);
    $hari = (int) $d->format('j');
    $d    = $d->modify('first day of +' . $n . ' month');
    return $d->setDate((int) $d->format('Y'), (int) $d->format('n'), min($hari, (int) $d->format('t')))->format('Y-m-d');
}

/**
 * Jadwal angsuran bunga flat.
 * Pokok = jumlah / tenor (dibulatkan ke bawah, sisa masuk angsuran terakhir).
 * Bunga per bulan = jumlah x bunga tahunan% / 12 (dibulatkan ke rupiah).
 * Return array: [ke, jatuh_tempo, pokok, bunga, total].
 */
function kp_jadwal(float $jumlah, int $tenor, float $bunga_tahun, string $tgl_mulai): array
{
    $tenor = max(1, $tenor);
    $pokok = floor($jumlah / $tenor);
    $bunga = round($jumlah * $bunga_tahun / 100 / 12);
    $rows  = [];
    for ($k = 1; $k <= $tenor; $k++) {
        $p = $k === $tenor ? $jumlah - $pokok * ($tenor - 1) : $pokok;
        $rows[] = [
            'ke'          => $k,
            'jatuh_tempo' => kp_tambah_bulan($tgl_mulai, $k),
            'pokok'       => $p,
            'bunga'       => $bunga,
            'total'       => $p + $bunga,
        ];
    }
    return $rows;
}

/** Nama role user yang sedang login (Admin, Ketua, Bendahara, Kasir). */
function kp_role(): string
{
    return (string) (user()['nama_role'] ?? '');
}

/* =====================================================================
   TAMBAHAN: Angsuran, Laporan, dan Pengaturan
   Butuh tabel `pengaturan` (jalankan database/pengaturan.sql).
   ===================================================================== */

/**
 * Hitung denda keterlambatan.
 * Denda = (pokok + bunga) x persen per hari x jumlah hari terlambat, dibulatkan ke rupiah.
 * Hari terlambat = selisih jatuh tempo ke hari ini; 0 bila belum lewat.
 * Return [hari_terlambat, denda].
 */
function kp_hitung_denda(float $dasar, string $jatuh_tempo, string $hari_ini, float $persen_per_hari): array
{
    if (!kp_valid_date($jatuh_tempo) || !kp_valid_date($hari_ini) || $hari_ini <= $jatuh_tempo) {
        return [0, 0.0];
    }
    $hari = (int) (new DateTimeImmutable($jatuh_tempo))->diff(new DateTimeImmutable($hari_ini))->days;
    return [$hari, (float) round($dasar * $persen_per_hari / 100 * $hari)];
}

/** Nama bulan Indonesia (1-12). Di luar rentang dikembalikan string kosong. */
function kp_nama_bulan(int $bulan): string
{
    static $nama = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    return $nama[$bulan] ?? '';
}

/** Persentase pembagian SHU bawaan (total harus 100). */
function kp_shu_default(): array
{
    return [
        'shu_cadangan'      => 40,
        'shu_jasa_simpanan' => 25,
        'shu_jasa_pinjaman' => 15,
        'shu_pengurus'      => 10,
        'shu_pendidikan'    => 5,
        'shu_sosial'        => 5,
    ];
}

/** Semua pengaturan sebagai array kunci => nilai (string). Kosong bila tabel belum ada. */
function kp_pengaturan(PDO $pdo, bool $segar = false): array
{
    static $cache = null;
    if ($cache === null || $segar) {
        try {
            $cache = $pdo->query('SELECT kunci, nilai FROM pengaturan')->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (PDOException $e) {
            $cache = [];
        }
    }
    return $cache;
}

/** Satu pengaturan; kembalikan $default bila belum ada. */
function kp_setting(PDO $pdo, string $kunci, $default = null)
{
    $semua = kp_pengaturan($pdo);
    return array_key_exists($kunci, $semua) ? $semua[$kunci] : $default;
}

/** Simpan (insert atau update) satu pengaturan. */
function kp_simpan_pengaturan(PDO $pdo, string $kunci, $nilai): void
{
    $pdo->prepare(
        'INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)'
    )->execute([$kunci, (string) $nilai]);
    kp_pengaturan($pdo, true);
}