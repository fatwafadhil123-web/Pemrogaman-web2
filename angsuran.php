<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/kop_helpers.php';
wajib_akses('angsuran');

$pdo     = db();
$halaman = 'angsuran';
$judul   = 'Angsuran';
$per_hal = 10;
$id_user = (int) (user()['id_user'] ?? 0);
$hari_ini = date('Y-m-d');

$persen_denda = (float) kp_setting($pdo, 'denda_persen_per_hari', 0.1);

/* Angsuran yang lewat jatuh tempo otomatis berstatus Terlambat */
$pdo->exec("UPDATE angsuran SET status = 'Terlambat' WHERE status = 'Belum' AND jatuh_tempo < CURDATE()");

/* ---------- Proses pembayaran (POST lalu redirect) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        set_flash('Sesi form tidak valid, coba lagi.', 'error');
        redirect('angsuran.php');
    }

    if (($_POST['aksi'] ?? '') === 'bayar') {
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $pdo->beginTransaction();
            try {
                $st = $pdo->prepare(
                    'SELECT ang.*, p.no_pinjaman, p.status AS status_pinjaman, a.nama AS nama_anggota
                     FROM angsuran ang
                     JOIN pinjaman p ON p.id_pinjaman = ang.id_pinjaman
                     JOIN anggota a ON a.id_anggota = p.id_anggota
                     WHERE ang.id_angsuran = ? FOR UPDATE'
                );
                $st->execute([$id]);
                $r = $st->fetch();
                if (!$r || $r['status'] === 'Lunas') {
                    throw new InvalidArgumentException('Angsuran tidak ditemukan atau sudah lunas.');
                }
                if ($r['status_pinjaman'] !== 'Dicairkan') {
                    throw new InvalidArgumentException('Pinjaman ini tidak sedang berjalan.');
                }

                // Angsuran harus dibayar berurutan
                $st = $pdo->prepare("SELECT MIN(angsuran_ke) FROM angsuran WHERE id_pinjaman = ? AND status <> 'Lunas'");
                $st->execute([$r['id_pinjaman']]);
                $ke_berikut = (int) $st->fetchColumn();
                if ($ke_berikut !== (int) $r['angsuran_ke']) {
                    throw new InvalidArgumentException('Bayar angsuran ke-' . $ke_berikut . ' terlebih dahulu.');
                }

                $pokok = (float) $r['pokok'];
                $bunga = (float) $r['bunga'];
                [$hari, $denda] = kp_hitung_denda($pokok + $bunga, $r['jatuh_tempo'], $hari_ini, $persen_denda);
                $total = $pokok + $bunga + $denda;

                $pdo->prepare("UPDATE angsuran SET id_user = ?, tgl_bayar = ?, denda = ?, total = ?, status = 'Lunas' WHERE id_angsuran = ?")
                    ->execute([$id_user, $hari_ini, $denda, $total, $id]);

                kp_posting_kas(
                    $pdo, $id_user, $hari_ini, 'Masuk', 'Angsuran', $total,
                    'Angsuran ke-' . $r['angsuran_ke'] . ' ' . $r['no_pinjaman'] . ' a.n. ' . $r['nama_anggota'] . ($denda > 0 ? ' (termasuk denda)' : ''),
                    'ANGSURAN:' . $id
                );

                // Semua angsuran lunas = pinjaman lunas
                $st = $pdo->prepare("SELECT COUNT(*) FROM angsuran WHERE id_pinjaman = ? AND status <> 'Lunas'");
                $st->execute([$r['id_pinjaman']]);
                $pinjaman_lunas = (int) $st->fetchColumn() === 0;
                if ($pinjaman_lunas) {
                    $pdo->prepare("UPDATE pinjaman SET status = 'Lunas' WHERE id_pinjaman = ?")->execute([$r['id_pinjaman']]);
                }

                $pdo->commit();
                set_flash('Angsuran ke-' . $r['angsuran_ke'] . ' ' . $r['nama_anggota'] . ' lunas: ' . rupiah($total)
                    . ($denda > 0 ? ' (denda ' . rupiah($denda) . ' untuk ' . $hari . ' hari terlambat)' : '') . '.'
                    . ($pinjaman_lunas ? ' Pinjaman ' . $r['no_pinjaman'] . ' kini LUNAS.' : ''));
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $t;
            }
        } catch (InvalidArgumentException $e) {
            set_flash($e->getMessage(), 'error');
        } catch (PDOException $e) {
            set_flash('Gagal memproses pembayaran angsuran.', 'error');
        }
    }
    redirect('angsuran.php' . (!empty($_POST['kembali']) && preg_match('/^[a-z0-9=&_%-]+$/i', $_POST['kembali']) ? '?' . $_POST['kembali'] : ''));
}

/* ---------- Filter ---------- */
$tab = in_array($_GET['tab'] ?? '', ['pembayaran', 'jadwal', 'tunggakan'], true) ? $_GET['tab'] : 'pembayaran';
$bulan = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_GET['bulan'] ?? '') ? $_GET['bulan'] : date('Y-m');
$awal  = $bulan . '-01';
$akhir = date('Y-m-t', strtotime($awal));
$q     = trim($_GET['q'] ?? '');
$f_status = in_array($_GET['status'] ?? '', ['Lunas', 'Belum', 'Terlambat'], true) ? $_GET['status'] : '';

/** Tambahkan denda berjalan ke baris angsuran yang belum lunas. */
$hitung_baris = function (array $r) use ($hari_ini, $persen_denda): array {
    $r['telat'] = 0;
    if ($r['status'] !== 'Lunas' && $r['jatuh_tempo'] < $hari_ini) {
        [$r['telat'], $r['denda']] = kp_hitung_denda((float) $r['pokok'] + (float) $r['bunga'], $r['jatuh_tempo'], $hari_ini, $persen_denda);
        $r['total'] = (float) $r['pokok'] + (float) $r['bunga'] + $r['denda'];
    }
    return $r;
};

$dasar = 'FROM angsuran ang
          JOIN pinjaman p ON p.id_pinjaman = ang.id_pinjaman
          JOIN anggota a ON a.id_anggota = p.id_anggota';
$kolom = 'ang.*, p.no_pinjaman, a.no_anggota, a.nama AS nama_anggota, a.no_hp';

/* ---------- Kartu ringkasan (bulan terpilih) ---------- */
$st = $pdo->prepare(
    "SELECT COUNT(*) AS n,
            COALESCE(SUM(pokok + bunga), 0) AS tagihan,
            COALESCE(SUM(status = 'Lunas'), 0) AS n_lunas,
            COALESCE(SUM(CASE WHEN status = 'Lunas' THEN total END), 0) AS dibayar,
            COALESCE(SUM(CASE WHEN status <> 'Lunas' THEN pokok + bunga END), 0) AS belum,
            COALESCE(SUM(CASE WHEN status = 'Lunas' THEN denda END), 0) AS denda_lunas
     FROM angsuran WHERE jatuh_tempo BETWEEN ? AND ?"
);
$st->execute([$awal, $akhir]);
$kartu = $st->fetch();

$st = $pdo->prepare("SELECT pokok, bunga, jatuh_tempo, status FROM angsuran WHERE status <> 'Lunas' AND jatuh_tempo BETWEEN ? AND ? AND jatuh_tempo < ?");
$st->execute([$awal, $akhir, $hari_ini]);
$denda_berjalan = 0.0;
foreach ($st as $x) {
    $denda_berjalan += kp_hitung_denda((float) $x['pokok'] + (float) $x['bunga'], $x['jatuh_tempo'], $hari_ini, $persen_denda)[1];
}
$total_denda = (float) $kartu['denda_lunas'] + $denda_berjalan;

/* ---------- Data per tab ---------- */
$daftar = [];
$total = 0;
$page = 1;
$jadwal = [];
$daftar_pinjaman = [];
$pinjaman_terpilih = null;
$ringkas_tunggakan = ['n' => 0, 'total' => 0.0];
$pertama_belum = []; // id_pinjaman => angsuran_ke yang boleh dibayar berikutnya

if ($tab === 'pembayaran') {
    $w = ['ang.jatuh_tempo BETWEEN ? AND ?'];
    $p = [$awal, $akhir];
    if ($f_status !== '') { $w[] = 'ang.status = ?'; $p[] = $f_status; }
    if ($q !== '') {
        $w[] = '(p.no_pinjaman LIKE ? OR a.nama LIKE ? OR a.no_anggota LIKE ?)';
        array_push($p, '%' . $q . '%', '%' . $q . '%', '%' . $q . '%');
    }
    $where = implode(' AND ', $w);

    $h = $pdo->prepare("SELECT COUNT(*) $dasar WHERE $where");
    $h->execute($p);
    $total = (int) $h->fetchColumn();
    [$page, $offset] = kp_paginate($total, $per_hal);

    $h = $pdo->prepare("SELECT $kolom $dasar WHERE $where ORDER BY ang.jatuh_tempo, p.no_pinjaman LIMIT " . (int) $per_hal . ' OFFSET ' . (int) $offset);
    $h->execute($p);
    $daftar = array_map($hitung_baris, $h->fetchAll());
} elseif ($tab === 'tunggakan') {
    $w = ["ang.status <> 'Lunas'", 'ang.jatuh_tempo < ?', "p.status = 'Dicairkan'"];
    $p = [$hari_ini];
    if ($q !== '') {
        $w[] = '(p.no_pinjaman LIKE ? OR a.nama LIKE ? OR a.no_anggota LIKE ?)';
        array_push($p, '%' . $q . '%', '%' . $q . '%', '%' . $q . '%');
    }
    $where = implode(' AND ', $w);

    $h = $pdo->prepare("SELECT COUNT(*) $dasar WHERE $where");
    $h->execute($p);
    $total = (int) $h->fetchColumn();
    [$page, $offset] = kp_paginate($total, $per_hal);

    $h = $pdo->prepare("SELECT $kolom $dasar WHERE $where ORDER BY ang.jatuh_tempo, p.no_pinjaman LIMIT " . (int) $per_hal . ' OFFSET ' . (int) $offset);
    $h->execute($p);
    $daftar = array_map($hitung_baris, $h->fetchAll());

    // Total seluruh tunggakan (bukan hanya halaman ini)
    $h = $pdo->prepare("SELECT ang.pokok, ang.bunga, ang.jatuh_tempo, ang.status $dasar WHERE $where");
    $h->execute($p);
    foreach ($h as $x) {
        $x = $hitung_baris($x + ['denda' => 0, 'total' => 0]);
        $ringkas_tunggakan['n']++;
        $ringkas_tunggakan['total'] += (float) $x['total'];
    }
} else { // jadwal
    $daftar_pinjaman = $pdo->query(
        "SELECT p.id_pinjaman, p.no_pinjaman, a.nama
         FROM pinjaman p JOIN anggota a ON a.id_anggota = p.id_anggota
         WHERE p.status IN ('Dicairkan', 'Lunas')
         ORDER BY p.id_pinjaman DESC"
    )->fetchAll();

    $id_pilih = (int) ($_GET['pinjaman'] ?? 0);
    if (!$id_pilih && $daftar_pinjaman) $id_pilih = (int) $daftar_pinjaman[0]['id_pinjaman'];

    if ($id_pilih) {
        $h = $pdo->prepare(
            'SELECT p.*, a.no_anggota, a.nama AS nama_anggota, jp.nama AS jenis, jp.bunga_per_tahun
             FROM pinjaman p
             JOIN anggota a ON a.id_anggota = p.id_anggota
             JOIN jenis_pinjaman jp ON jp.id_jenis_pinjaman = p.id_jenis_pinjaman
             WHERE p.id_pinjaman = ?'
        );
        $h->execute([$id_pilih]);
        $pinjaman_terpilih = $h->fetch() ?: null;

        if ($pinjaman_terpilih) {
            $h = $pdo->prepare('SELECT ang.*, ? AS no_pinjaman FROM angsuran ang WHERE ang.id_pinjaman = ? ORDER BY ang.angsuran_ke');
            $h->execute([$pinjaman_terpilih['no_pinjaman'], $id_pilih]);
            $jadwal = array_map($hitung_baris, $h->fetchAll());
            foreach ($jadwal as $j) {
                if ($j['status'] !== 'Lunas') { $pertama_belum[$id_pilih] = (int) $j['angsuran_ke']; break; }
            }
        }
    }
}

// Untuk tab lain: angsuran berikutnya per pinjaman (aturan bayar berurutan)
if ($tab !== 'jadwal' && $daftar) {
    $ids = array_values(array_unique(array_map(fn($r) => (int) $r['id_pinjaman'], $daftar)));
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $h = $pdo->prepare("SELECT id_pinjaman, MIN(angsuran_ke) AS ke FROM angsuran WHERE status <> 'Lunas' AND id_pinjaman IN ($in) GROUP BY id_pinjaman");
    $h->execute($ids);
    foreach ($h as $x) $pertama_belum[(int) $x['id_pinjaman']] = (int) $x['ke'];
}

/* ---------- Konfirmasi bayar (?bayar=ID) ---------- */
$bayar = null;
if ($id_bayar = (int) ($_GET['bayar'] ?? 0)) {
    $h = $pdo->prepare(
        'SELECT ang.*, p.no_pinjaman, p.status AS status_pinjaman, a.no_anggota, a.nama AS nama_anggota
         FROM angsuran ang
         JOIN pinjaman p ON p.id_pinjaman = ang.id_pinjaman
         JOIN anggota a ON a.id_anggota = p.id_anggota
         WHERE ang.id_angsuran = ?'
    );
    $h->execute([$id_bayar]);
    $bayar = $h->fetch() ?: null;
    if ($bayar && $bayar['status'] !== 'Lunas') {
        [$bayar_hari, $bayar_denda] = kp_hitung_denda((float) $bayar['pokok'] + (float) $bayar['bunga'], $bayar['jatuh_tempo'], $hari_ini, $persen_denda);
        $bayar_total = (float) $bayar['pokok'] + (float) $bayar['bunga'] + $bayar_denda;
        $h = $pdo->prepare("SELECT MIN(angsuran_ke) FROM angsuran WHERE id_pinjaman = ? AND status <> 'Lunas'");
        $h->execute([$bayar['id_pinjaman']]);
        $bayar_urut_ok = (int) $h->fetchColumn() === (int) $bayar['angsuran_ke'];
    }
}

/** Tombol Bayar sebagai link ke kartu konfirmasi. */
$tombol_bayar = function (array $r) use ($pertama_belum): string {
    if ($r['status'] === 'Lunas') return '<span class="text-sm text-2">-</span>';
    $boleh = ($pertama_belum[(int) $r['id_pinjaman']] ?? 0) === (int) $r['angsuran_ke'];
    if (!$boleh) {
        return '<span class="text-sm text-2" title="Bayar angsuran sebelumnya dulu">Menunggu urutan</span>';
    }
    return '<a class="btn btn--primary" href="' . e(kp_url(['bayar' => $r['id_angsuran']])) . '#bayar"><span class="material-symbols-outlined">payments</span>Bayar</a>';
};

$badge = fn($s) => '<span class="badge badge--' . (['Lunas' => 'success', 'Belum' => 'warning', 'Terlambat' => 'error'][$s] ?? 'neutral') . '">' . e($s) . '</span>';
$label_bulan = kp_nama_bulan((int) substr($bulan, 5, 2)) . ' ' . substr($bulan, 0, 4);

include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/sidebar.php';
include __DIR__ . '/partials/header.php';
?>
    <main class="content">

      <div class="page-head">
        <div>
          <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="dashboard.php">KoperasiKu</a><span class="material-symbols-outlined">chevron_right</span><span>Angsuran</span>
          </nav>
          <h1 class="h1">Angsuran</h1>
          <p class="text-2 mt-1">Pembayaran angsuran, jadwal cicilan, dan tunggakan. Denda <?= e(rtrim(rtrim(number_format($persen_denda, 2, ',', '.'), '0'), ',')) ?>% per hari keterlambatan.</p>
        </div>
        <div class="page-actions">
          <button class="btn btn--outline" data-print><span class="material-symbols-outlined">print</span>Cetak</button>
        </div>
      </div>

      <!-- Ringkasan bulan terpilih -->
      <section class="grid grid-4">
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Angsuran <?= e($label_bulan) ?></div><div class="stat__value"><?= e(rupiah_singkat($kartu['tagihan'])) ?></div></div>
            <div class="stat__icon tone-primary"><span class="material-symbols-outlined">receipt_long</span></div>
          </div>
          <div class="stat__foot"><?= (int) $kartu['n'] ?> angsuran jatuh tempo</div>
        </article>
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Sudah Dibayar</div><div class="stat__value"><?= e(rupiah_singkat($kartu['dibayar'])) ?></div></div>
            <div class="stat__icon tone-info"><span class="material-symbols-outlined">check_circle</span></div>
          </div>
          <div class="stat__foot"><b class="text-success"><?= (int) $kartu['n_lunas'] ?></b> angsuran lunas</div>
        </article>
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Belum Dibayar</div><div class="stat__value"><?= e(rupiah_singkat($kartu['belum'])) ?></div></div>
            <div class="stat__icon tone-secondary"><span class="material-symbols-outlined">pending_actions</span></div>
          </div>
          <div class="stat__foot"><b><?= (int) $kartu['n'] - (int) $kartu['n_lunas'] ?></b> angsuran belum lunas</div>
        </article>
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Total Denda</div><div class="stat__value text-error"><?= e(rupiah_singkat($total_denda)) ?></div></div>
            <div class="stat__icon tone-error"><span class="material-symbols-outlined">gavel</span></div>
          </div>
          <div class="stat__foot">Terbayar + berjalan</div>
        </article>
      </section>

      <?php if ($bayar && $bayar['status'] !== 'Lunas'): ?>
      <!-- Konfirmasi pembayaran -->
      <section class="card card--pad" id="bayar">
        <div class="flex justify-between items-center wrap gap-2 mb-2">
          <div>
            <h2 class="h2">Bayar Angsuran ke-<?= (int) $bayar['angsuran_ke'] ?></h2>
            <p class="text-sm text-2"><?= e($bayar['nama_anggota']) ?> &middot; <?= e($bayar['no_anggota']) ?> &middot; <?= e($bayar['no_pinjaman']) ?></p>
          </div>
          <a class="btn btn--text" href="<?= e(kp_url(['bayar' => null])) ?>"><span class="material-symbols-outlined">close</span>Batal</a>
        </div>
        <div class="legend" style="max-width:520px">
          <div class="legend__row"><span>Jatuh tempo</span><b><?= e(tgl_indo($bayar['jatuh_tempo'])) ?></b></div>
          <div class="legend__row"><span>Tanggal bayar</span><b><?= e(tgl_indo($hari_ini)) ?></b></div>
          <div class="legend__row"><span>Pokok</span><b><?= e(rupiah($bayar['pokok'])) ?></b></div>
          <div class="legend__row"><span>Bunga</span><b><?= e(rupiah($bayar['bunga'])) ?></b></div>
          <div class="legend__row"><span>Denda<?= $bayar_hari ? ' (' . $bayar_hari . ' hari terlambat)' : '' ?></span><b class="<?= $bayar_denda > 0 ? 'text-error' : '' ?>"><?= e(rupiah($bayar_denda)) ?></b></div>
          <div class="legend__row"><span class="fw-600">Total yang harus dibayar</span><b class="h3 text-primary"><?= e(rupiah($bayar_total)) ?></b></div>
        </div>
        <?php if (!$bayar_urut_ok): ?>
          <div class="alert alert--error mt-2" role="alert"><span class="material-symbols-outlined">error</span><span>Angsuran sebelumnya belum lunas. Bayar sesuai urutan.</span></div>
        <?php elseif ($bayar['status_pinjaman'] !== 'Dicairkan'): ?>
          <div class="alert alert--error mt-2" role="alert"><span class="material-symbols-outlined">error</span><span>Pinjaman ini tidak sedang berjalan.</span></div>
        <?php else: ?>
          <form method="post" class="mt-2" onsubmit="return confirm(<?= e(json_encode('Terima pembayaran ' . rupiah($bayar_total) . ' dari ' . $bayar['nama_anggota'] . '?')) ?>)">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="bayar">
            <input type="hidden" name="id" value="<?= (int) $bayar['id_angsuran'] ?>">
            <input type="hidden" name="kembali" value="<?= e(http_build_query(array_diff_key($_GET, ['bayar' => 1]))) ?>">
            <button class="btn btn--primary" type="submit"><span class="material-symbols-outlined">check</span>Konfirmasi Pembayaran</button>
          </form>
        <?php endif; ?>
      </section>
      <?php elseif ($id_bayar): ?>
        <div class="alert alert--error" role="alert"><span class="material-symbols-outlined">error</span><span>Angsuran tidak ditemukan atau sudah lunas.</span></div>
      <?php endif; ?>

      <!-- Tab -->
      <section>
        <div class="tabs">
          <a class="tab<?= $tab === 'pembayaran' ? ' active' : '' ?>" style="text-decoration:none" href="<?= e(kp_url(['tab' => 'pembayaran', 'page' => null, 'bayar' => null, 'pinjaman' => null])) ?>"><span class="material-symbols-outlined">payments</span>Pembayaran</a>
          <a class="tab<?= $tab === 'jadwal' ? ' active' : '' ?>" style="text-decoration:none" href="<?= e(kp_url(['tab' => 'jadwal', 'page' => null, 'bayar' => null])) ?>"><span class="material-symbols-outlined">calendar_month</span>Jadwal Cicilan</a>
          <a class="tab<?= $tab === 'tunggakan' ? ' active' : '' ?>" style="text-decoration:none" href="<?= e(kp_url(['tab' => 'tunggakan', 'page' => null, 'bayar' => null, 'pinjaman' => null])) ?>"><span class="material-symbols-outlined">warning</span>Tunggakan</a>
        </div>

        <div class="card" style="border-radius:0 0 12px 12px">

        <?php if ($tab === 'pembayaran'): ?>
          <form class="toolbar" method="get">
            <input type="hidden" name="tab" value="pembayaran">
            <div class="search"><span class="material-symbols-outlined">search</span>
              <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari no. pinjaman, nama, atau no. anggota...">
            </div>
            <input class="input" type="month" name="bulan" value="<?= e($bulan) ?>" aria-label="Bulan jatuh tempo" title="Bulan jatuh tempo">
            <select class="select" name="status" aria-label="Filter status">
              <option value="">Semua Status</option>
              <?php foreach (['Lunas', 'Belum', 'Terlambat'] as $s): ?>
                <option value="<?= $s ?>" <?= $f_status === $s ? 'selected' : '' ?>><?= $s ?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn btn--outline" type="submit"><span class="material-symbols-outlined">filter_alt</span>Terapkan</button>
          </form>
        <?php elseif ($tab === 'tunggakan'): ?>
          <form class="toolbar" method="get">
            <input type="hidden" name="tab" value="tunggakan">
            <div class="search"><span class="material-symbols-outlined">search</span>
              <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari no. pinjaman, nama, atau no. anggota...">
            </div>
            <button class="btn btn--outline" type="submit"><span class="material-symbols-outlined">search</span>Cari</button>
            <div class="toolbar__spacer"></div>
            <span class="badge badge--error"><?= $ringkas_tunggakan['n'] ?> angsuran &middot; <?= e(rupiah($ringkas_tunggakan['total'])) ?></span>
          </form>
        <?php else: ?>
          <form class="toolbar" method="get">
            <input type="hidden" name="tab" value="jadwal">
            <select class="select" name="pinjaman" aria-label="Pilih pinjaman" onchange="this.form.submit()">
              <?php if (!$daftar_pinjaman): ?><option value="">Belum ada pinjaman yang dicairkan</option><?php endif; ?>
              <?php foreach ($daftar_pinjaman as $dp): ?>
                <option value="<?= (int) $dp['id_pinjaman'] ?>" <?= $pinjaman_terpilih && (int) $pinjaman_terpilih['id_pinjaman'] === (int) $dp['id_pinjaman'] ? 'selected' : '' ?>><?= e($dp['no_pinjaman'] . ' - ' . $dp['nama']) ?></option>
              <?php endforeach; ?>
            </select>
            <noscript><button class="btn btn--outline" type="submit">Tampilkan</button></noscript>
          </form>
        <?php endif; ?>

        <?php if ($tab === 'jadwal' && $pinjaman_terpilih):
            $lunas_n = count(array_filter($jadwal, fn($j) => $j['status'] === 'Lunas'));
            $terbayar_pokok = array_sum(array_map(fn($j) => $j['status'] === 'Lunas' ? (float) $j['pokok'] : 0, $jadwal)); ?>
          <div class="card--pad">
            <div class="grid grid-8-4">
              <div class="legend">
                <div class="legend__row"><span>Anggota</span><b><?= e($pinjaman_terpilih['nama_anggota']) ?> (<?= e($pinjaman_terpilih['no_anggota']) ?>)</b></div>
                <div class="legend__row"><span>Jenis pinjaman</span><b><?= e($pinjaman_terpilih['jenis']) ?></b></div>
                <div class="legend__row"><span>Jumlah pinjaman</span><b><?= e(rupiah($pinjaman_terpilih['jumlah'])) ?></b></div>
                <div class="legend__row"><span>Tanggal cair</span><b><?= $pinjaman_terpilih['tgl_cair'] ? e(tgl_indo($pinjaman_terpilih['tgl_cair'])) : '-' ?></b></div>
              </div>
              <div class="legend">
                <div class="legend__row"><span>Progres</span><b><?= $lunas_n ?> / <?= count($jadwal) ?> angsuran</b></div>
                <div class="legend__row"><span>Pokok terbayar</span><b><?= e(rupiah($terbayar_pokok)) ?></b></div>
                <div class="legend__row"><span>Sisa pokok</span><b class="text-primary"><?= e(rupiah((float) $pinjaman_terpilih['jumlah'] - $terbayar_pokok)) ?></b></div>
                <div class="legend__row"><span>Status</span><span class="badge badge--<?= $pinjaman_terpilih['status'] === 'Lunas' ? 'primary' : 'success' ?>"><?= e($pinjaman_terpilih['status']) ?></span></div>
              </div>
            </div>
          </div>
        <?php endif; ?>

          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr>
                  <?php if ($tab !== 'jadwal'): ?><th>No. Pinjaman</th><th>Anggota</th><?php endif; ?>
                  <th>Ke</th><th>Jatuh Tempo</th>
                  <?php if ($tab === 'tunggakan'): ?><th>Telat</th><?php endif; ?>
                  <th class="text-right">Pokok</th><th class="text-right">Bunga</th><th class="text-right">Denda</th><th class="text-right">Total</th><th>Status</th><th class="text-right">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php $baris = $tab === 'jadwal' ? $jadwal : $daftar; ?>
                <?php if (!$baris): ?>
                  <tr><td colspan="11"><div class="empty"><span class="material-symbols-outlined"><?= $tab === 'tunggakan' ? 'task_alt' : 'event_busy' ?></span><?= $tab === 'tunggakan' ? 'Tidak ada tunggakan' : ($tab === 'jadwal' ? 'Pilih pinjaman yang sudah dicairkan' : 'Tidak ada angsuran pada periode ini') ?></div></td></tr>
                <?php endif; ?>
                <?php foreach ($baris as $r): ?>
                  <tr>
                    <?php if ($tab !== 'jadwal'): ?>
                      <td class="nowrap"><span class="badge badge--primary"><?= e($r['no_pinjaman']) ?></span></td>
                      <td>
                        <div class="cell-user">
                          <div class="avatar avatar--sm"><?= e(inisial($r['nama_anggota'])) ?></div>
                          <div><div class="fw-600"><?= e($r['nama_anggota']) ?></div><div class="text-sm text-2"><?= e($r['no_anggota']) ?><?= $tab === 'tunggakan' && $r['no_hp'] ? ' &middot; ' . e($r['no_hp']) : '' ?></div></div>
                        </div>
                      </td>
                    <?php endif; ?>
                    <td><?= (int) $r['angsuran_ke'] ?></td>
                    <td class="nowrap"><?= e(tgl_indo($r['jatuh_tempo'])) ?></td>
                    <?php if ($tab === 'tunggakan'): ?><td class="nowrap text-error fw-600"><?= (int) $r['telat'] ?> hari</td><?php endif; ?>
                    <td class="text-right nowrap"><?= e(rupiah($r['pokok'])) ?></td>
                    <td class="text-right nowrap"><?= e(rupiah($r['bunga'])) ?></td>
                    <td class="text-right nowrap <?= (float) $r['denda'] > 0 ? 'text-error' : '' ?>"><?= e(rupiah($r['denda'])) ?></td>
                    <td class="text-right fw-600 nowrap"><?= e(rupiah($r['total'])) ?></td>
                    <td><?= $badge($r['status']) ?></td>
                    <td class="text-right"><?= $tombol_bayar($r) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <?php if ($tab === 'jadwal'): ?>
            <div class="pagination"><span><?= count($jadwal) ?> angsuran</span></div>
          <?php else: ?>
            <?= kp_pagination($total, $page, $per_hal, 'angsuran') ?>
          <?php endif; ?>
        </div>
      </section>

    </main>
<?php include __DIR__ . '/partials/footer.php'; ?>