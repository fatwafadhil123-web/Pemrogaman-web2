<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/kop_helpers.php';
wajib_akses('pinjaman');

$pdo     = db();
$halaman = 'pinjaman';
$judul   = 'Pinjaman';
$per_hal = 10;
$id_user = (int) (user()['id_user'] ?? 0);

/* Role yang boleh menyetujui/menolak dan mencairkan. Sesuaikan dengan isi tabel `role`. */
const PJ_ROLE_SETUJU = ['Admin', 'Ketua'];
const PJ_ROLE_CAIR   = ['Admin', 'Bendahara'];
$boleh_setuju = in_array(kp_role(), PJ_ROLE_SETUJU, true);
$boleh_cair   = in_array(kp_role(), PJ_ROLE_CAIR, true);

/* ---------- Fungsi lokal ---------- */

function pj_badge(string $status): string
{
    $tone = ['Menunggu' => 'warning', 'Disetujui' => 'info', 'Dicairkan' => 'success', 'Ditolak' => 'error', 'Lunas' => 'primary'][$status] ?? 'neutral';
    return '<span class="badge badge--' . $tone . '">' . e($status) . '</span>';
}

function pj_badge_angsuran(string $status): string
{
    $tone = ['Lunas' => 'success', 'Belum' => 'warning', 'Terlambat' => 'error'][$status] ?? 'neutral';
    return '<span class="badge badge--' . $tone . '">' . e($status) . '</span>';
}

/** Tombol aksi kecil berupa form POST dengan konfirmasi. */
function pj_tombol(string $aksi, int $id, string $ikon, string $judul, string $konfirmasi, string $kelas = 'btn btn--icon', string $label = '', string $warna = ''): string
{
    return '<form method="post" onsubmit="return confirm(' . e(json_encode($konfirmasi)) . ')">'
        . csrf_field()
        . '<input type="hidden" name="aksi" value="' . e($aksi) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<button class="' . e($kelas) . '" title="' . e($judul) . '" aria-label="' . e($judul) . '">'
        . '<span class="material-symbols-outlined ' . e($warna) . '">' . e($ikon) . '</span>' . e($label)
        . '</button></form>';
}

/* ---------- Proses form (POST lalu redirect) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        set_flash('Sesi form tidak valid, coba lagi.', 'error');
        redirect('pinjaman.php');
    }
    $aksi = $_POST['aksi'] ?? '';
    $id   = (int) ($_POST['id'] ?? 0);

    try {
        if ($aksi === 'ajukan') {
            $id_anggota = (int) ($_POST['id_anggota'] ?? 0);
            $id_jenis   = (int) ($_POST['id_jenis_pinjaman'] ?? 0);
            $jumlah     = round((float) ($_POST['jumlah'] ?? 0), 2);
            $tenor      = (int) ($_POST['tenor_bulan'] ?? 0);
            $tgl        = trim($_POST['tgl_pengajuan'] ?? '') ?: date('Y-m-d');

            if (!kp_valid_date($tgl) || $tgl > date('Y-m-d')) {
                throw new InvalidArgumentException('Tanggal pengajuan tidak valid (tidak boleh melewati hari ini).');
            }

            $pdo->beginTransaction();
            try {
                $st = $pdo->prepare('SELECT id_anggota, nama, status FROM anggota WHERE id_anggota = ? FOR UPDATE');
                $st->execute([$id_anggota]);
                $anggota = $st->fetch();
                if (!$anggota || $anggota['status'] !== 'Aktif') {
                    throw new InvalidArgumentException('Anggota tidak ditemukan atau berstatus nonaktif.');
                }

                $st = $pdo->prepare('SELECT * FROM jenis_pinjaman WHERE id_jenis_pinjaman = ? AND aktif = 1');
                $st->execute([$id_jenis]);
                $jenis = $st->fetch();
                if (!$jenis) {
                    throw new InvalidArgumentException('Jenis pinjaman tidak ditemukan atau nonaktif.');
                }

                if ($jumlah <= 0) {
                    throw new InvalidArgumentException('Jumlah pinjaman harus lebih dari 0.');
                }
                if ((float) $jenis['plafon_maks'] > 0 && $jumlah > (float) $jenis['plafon_maks']) {
                    throw new InvalidArgumentException('Jumlah melebihi plafon ' . $jenis['nama'] . ' (maksimal ' . rupiah($jenis['plafon_maks']) . ').');
                }
                if ($tenor < 1 || $tenor > (int) $jenis['tenor_maks_bulan']) {
                    throw new InvalidArgumentException('Tenor harus antara 1 dan ' . (int) $jenis['tenor_maks_bulan'] . ' bulan.');
                }

                $st = $pdo->prepare("SELECT COUNT(*) FROM pinjaman WHERE id_anggota = ? AND id_jenis_pinjaman = ? AND status IN ('Menunggu','Disetujui','Dicairkan')");
                $st->execute([$id_anggota, $id_jenis]);
                if ((int) $st->fetchColumn() > 0) {
                    throw new InvalidArgumentException($anggota['nama'] . ' masih punya ' . $jenis['nama'] . ' yang belum selesai.');
                }

                $no = kp_nomor_berikut($pdo, 'pinjaman', 'no_pinjaman', 'PJ-', 4);
                $pdo->prepare(
                    "INSERT INTO pinjaman (no_pinjaman, id_anggota, id_jenis_pinjaman, jumlah, tenor_bulan, tgl_pengajuan, status)
                     VALUES (?,?,?,?,?,?,'Menunggu')"
                )->execute([$no, $id_anggota, $id_jenis, $jumlah, $tenor, $tgl]);

                $pdo->commit();
                set_flash('Pengajuan ' . $no . ' atas nama ' . $anggota['nama'] . ' berhasil dibuat dan menunggu persetujuan.');
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $t;
            }
        } elseif ($aksi === 'setujui' || $aksi === 'tolak') {
            if (!$boleh_setuju) {
                throw new InvalidArgumentException('Role Anda tidak berwenang menyetujui atau menolak pinjaman.');
            }
            $baru = $aksi === 'setujui' ? 'Disetujui' : 'Ditolak';
            $st = $pdo->prepare("UPDATE pinjaman SET status = ? WHERE id_pinjaman = ? AND status = 'Menunggu'");
            $st->execute([$baru, $id]);
            if ($st->rowCount() === 0) {
                throw new InvalidArgumentException('Status pinjaman sudah berubah, muat ulang halaman.');
            }
            set_flash('Pinjaman ' . ($aksi === 'setujui' ? 'disetujui.' : 'ditolak.'));
        } elseif ($aksi === 'cairkan') {
            if (!$boleh_cair) {
                throw new InvalidArgumentException('Role Anda tidak berwenang mencairkan pinjaman.');
            }

            $pdo->beginTransaction();
            try {
                $st = $pdo->prepare(
                    'SELECT p.*, jp.bunga_per_tahun, a.nama AS nama_anggota
                     FROM pinjaman p
                     JOIN jenis_pinjaman jp ON jp.id_jenis_pinjaman = p.id_jenis_pinjaman
                     JOIN anggota a ON a.id_anggota = p.id_anggota
                     WHERE p.id_pinjaman = ? FOR UPDATE'
                );
                $st->execute([$id]);
                $p = $st->fetch();
                if (!$p || $p['status'] !== 'Disetujui') {
                    throw new InvalidArgumentException('Hanya pinjaman berstatus Disetujui yang bisa dicairkan.');
                }

                $tgl_cair = date('Y-m-d');
                $pdo->prepare("UPDATE pinjaman SET status = 'Dicairkan', tgl_cair = ? WHERE id_pinjaman = ?")->execute([$tgl_cair, $id]);

                // Jadwal angsuran dibuat otomatis
                $ins = $pdo->prepare(
                    "INSERT INTO angsuran (id_pinjaman, id_user, angsuran_ke, jatuh_tempo, tgl_bayar, pokok, bunga, denda, total, status)
                     VALUES (?, NULL, ?, ?, NULL, ?, ?, 0, ?, 'Belum')"
                );
                foreach (kp_jadwal((float) $p['jumlah'], (int) $p['tenor_bulan'], (float) $p['bunga_per_tahun'], $tgl_cair) as $r) {
                    $ins->execute([$id, $r['ke'], $r['jatuh_tempo'], $r['pokok'], $r['bunga'], $r['total']]);
                }

                // Dana keluar tercatat di Buku Kas
                kp_posting_kas(
                    $pdo, $id_user, $tgl_cair, 'Keluar', 'Pencairan', (float) $p['jumlah'],
                    'Pencairan ' . $p['no_pinjaman'] . ' a.n. ' . $p['nama_anggota'], 'PINJAMAN:' . $id
                );

                $pdo->commit();
                set_flash('Pinjaman ' . $p['no_pinjaman'] . ' dicairkan sebesar ' . rupiah($p['jumlah']) . '. Jadwal ' . (int) $p['tenor_bulan'] . ' angsuran sudah dibuat.');
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $t;
            }
        }
    } catch (InvalidArgumentException $e) {
        set_flash($e->getMessage(), 'error');
    } catch (PDOException $e) {
        set_flash('Gagal memproses pinjaman.', 'error');
    }
    redirect('pinjaman.php' . (($aksi !== 'ajukan' && $id) ? '?detail=' . $id . '#detail' : ''));
}

/* ---------- Statistik + hitungan chip status ---------- */
$s = $pdo->query(
    "SELECT COUNT(*) AS semua,
            COALESCE(SUM(status = 'Menunggu'), 0)  AS menunggu,
            COALESCE(SUM(status = 'Disetujui'), 0) AS disetujui,
            COALESCE(SUM(status = 'Dicairkan'), 0) AS dicairkan,
            COALESCE(SUM(status = 'Ditolak'), 0)   AS ditolak,
            COALESCE(SUM(status = 'Lunas'), 0)     AS lunas,
            COALESCE(SUM(CASE WHEN status = 'Dicairkan' THEN jumlah END), 0) AS nominal_berjalan,
            COALESCE(SUM(YEAR(tgl_pengajuan) = YEAR(CURDATE()) AND MONTH(tgl_pengajuan) = MONTH(CURDATE())), 0) AS bulan_ini
     FROM pinjaman"
)->fetch();

$chip = ['' => ['Semua', (int) $s['semua']], 'Menunggu' => ['Pengajuan', (int) $s['menunggu']], 'Disetujui' => ['Disetujui', (int) $s['disetujui']],
         'Dicairkan' => ['Dicairkan', (int) $s['dicairkan']], 'Ditolak' => ['Ditolak', (int) $s['ditolak']], 'Lunas' => ['Lunas', (int) $s['lunas']]];

/* ---------- Filter + daftar ---------- */
$f_status = $_GET['status'] ?? '';
if (!isset($chip[$f_status])) $f_status = '';
$q = trim($_GET['q'] ?? '');

$w = ['1=1'];
$p = [];
if ($f_status !== '') { $w[] = 'p.status = ?'; $p[] = $f_status; }
if ($q !== '') {
    $w[] = '(p.no_pinjaman LIKE ? OR a.no_anggota LIKE ? OR a.nama LIKE ? OR jp.nama LIKE ?)';
    array_push($p, '%' . $q . '%', '%' . $q . '%', '%' . $q . '%', '%' . $q . '%');
}
$where = implode(' AND ', $w);

$dasar = 'FROM pinjaman p
          JOIN anggota a ON a.id_anggota = p.id_anggota
          JOIN jenis_pinjaman jp ON jp.id_jenis_pinjaman = p.id_jenis_pinjaman';

$hitung = $pdo->prepare("SELECT COUNT(*) $dasar WHERE $where");
$hitung->execute($p);
$total = (int) $hitung->fetchColumn();
[$page, $offset] = kp_paginate($total, $per_hal);

$st = $pdo->prepare(
    "SELECT p.*, a.no_anggota, a.nama AS nama_anggota, jp.nama AS jenis
     $dasar WHERE $where
     ORDER BY p.tgl_pengajuan DESC, p.id_pinjaman DESC
     LIMIT " . (int) $per_hal . ' OFFSET ' . (int) $offset
);
$st->execute($p);
$daftar = $st->fetchAll();

/* ---------- Data untuk form pengajuan ---------- */
$anggota_aktif = $pdo->query("SELECT id_anggota, no_anggota, nama FROM anggota WHERE status = 'Aktif' ORDER BY nama")->fetchAll();
$jenis_aktif   = $pdo->query('SELECT * FROM jenis_pinjaman WHERE aktif = 1 ORDER BY id_jenis_pinjaman')->fetchAll();

/* ---------- Detail pinjaman (?detail=ID) ---------- */
$detail = null;
if ($id_detail = (int) ($_GET['detail'] ?? 0)) {
    $st = $pdo->prepare(
        "SELECT p.*, a.no_anggota, a.nama AS nama_anggota, jp.nama AS jenis, jp.bunga_per_tahun
         $dasar WHERE p.id_pinjaman = ?"
    );
    $st->execute([$id_detail]);
    $detail = $st->fetch() ?: null;

    if ($detail) {
        $st = $pdo->prepare('SELECT * FROM angsuran WHERE id_pinjaman = ? ORDER BY angsuran_ke');
        $st->execute([$id_detail]);
        $jadwal = $st->fetchAll();

        if ($jadwal) {
            $sim_pokok = (float) $jadwal[0]['pokok'];
            $sim_bunga = (float) $jadwal[0]['bunga'];
            $sim_total_bunga = array_sum(array_map('floatval', array_column($jadwal, 'bunga')));
            $sim_total_bayar = array_sum(array_map('floatval', array_column($jadwal, 'total')));
        } else {
            $sim = kp_jadwal((float) $detail['jumlah'], (int) $detail['tenor_bulan'], (float) $detail['bunga_per_tahun'], date('Y-m-d'));
            $sim_pokok = (float) $sim[0]['pokok'];
            $sim_bunga = (float) $sim[0]['bunga'];
            $sim_total_bunga = array_sum(array_column($sim, 'bunga'));
            $sim_total_bayar = array_sum(array_column($sim, 'total'));
        }
    }
}

$fmt_bunga = fn($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');

include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/sidebar.php';
include __DIR__ . '/partials/header.php';
?>
    <main class="content">

      <div class="page-head">
        <div>
          <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="dashboard.php">KoperasiKu</a><span class="material-symbols-outlined">chevron_right</span><span>Pinjaman</span>
          </nav>
          <h1 class="h1">Pinjaman</h1>
          <p class="text-2 mt-1">Pengajuan, persetujuan, dan pencairan pinjaman anggota.</p>
        </div>
        <div class="page-actions">
          <button class="btn btn--primary" data-modal-open="modalAjukan"><span class="material-symbols-outlined">add</span>Pengajuan Baru</button>
        </div>
      </div>

      <!-- Statistik -->
      <section class="grid grid-4">
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Menunggu Persetujuan</div><div class="stat__value"><?= (int) $s['menunggu'] ?></div></div>
            <div class="stat__icon tone-secondary"><span class="material-symbols-outlined">hourglass_top</span></div>
          </div>
          <div class="stat__foot">Perlu ditinjau Ketua</div>
        </article>
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Siap Dicairkan</div><div class="stat__value"><?= (int) $s['disetujui'] ?></div></div>
            <div class="stat__icon tone-info"><span class="material-symbols-outlined">task_alt</span></div>
          </div>
          <div class="stat__foot">Sudah disetujui</div>
        </article>
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Pinjaman Berjalan</div><div class="stat__value"><?= e(rupiah_singkat($s['nominal_berjalan'])) ?></div></div>
            <div class="stat__icon tone-primary"><span class="material-symbols-outlined">payments</span></div>
          </div>
          <div class="stat__foot"><?= (int) $s['dicairkan'] ?> pinjaman dicairkan</div>
        </article>
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Pengajuan Bulan Ini</div><div class="stat__value"><?= (int) $s['bulan_ini'] ?></div></div>
            <div class="stat__icon tone-error"><span class="material-symbols-outlined">request_quote</span></div>
          </div>
          <div class="stat__foot"><?= e(date('F Y')) ?></div>
        </article>
      </section>

      <?php if ($detail): ?>
      <!-- Detail pinjaman -->
      <section class="card card--pad" id="detail">
        <div class="flex justify-between items-center wrap gap-2 mb-2">
          <div>
            <h2 class="h2"><?= e($detail['no_pinjaman']) ?> <?= pj_badge($detail['status']) ?></h2>
            <p class="text-sm text-2"><?= e($detail['nama_anggota']) ?> &middot; <?= e($detail['no_anggota']) ?></p>
          </div>
          <div class="flex items-center gap-1 wrap">
            <?php if ($detail['status'] === 'Menunggu' && $boleh_setuju): ?>
              <?= pj_tombol('setujui', (int) $detail['id_pinjaman'], 'check_circle', 'Setujui', 'Setujui pinjaman ' . $detail['no_pinjaman'] . ' sebesar ' . rupiah($detail['jumlah']) . '?', 'btn btn--primary', 'Setujui') ?>
              <?= pj_tombol('tolak', (int) $detail['id_pinjaman'], 'cancel', 'Tolak', 'Tolak pinjaman ' . $detail['no_pinjaman'] . '?', 'btn btn--outline', 'Tolak') ?>
            <?php endif; ?>
            <?php if ($detail['status'] === 'Disetujui' && $boleh_cair): ?>
              <?= pj_tombol('cairkan', (int) $detail['id_pinjaman'], 'payments', 'Cairkan', 'Cairkan ' . rupiah($detail['jumlah']) . ' untuk ' . $detail['nama_anggota'] . '? Dana akan tercatat sebagai kas keluar dan jadwal angsuran dibuat.', 'btn btn--primary', 'Cairkan') ?>
            <?php endif; ?>
            <a class="btn btn--text" href="<?= e(kp_url(['detail' => null])) ?>"><span class="material-symbols-outlined">close</span>Tutup detail</a>
          </div>
        </div>

        <div class="grid grid-8-4">
          <div class="legend">
            <div class="legend__row"><span>Jenis Pinjaman</span><b><?= e($detail['jenis']) ?></b></div>
            <div class="legend__row"><span>Jumlah Pinjaman</span><b><?= e(rupiah($detail['jumlah'])) ?></b></div>
            <div class="legend__row"><span>Tenor</span><b><?= (int) $detail['tenor_bulan'] ?> bulan</b></div>
            <div class="legend__row"><span>Bunga</span><b><?= e($fmt_bunga($detail['bunga_per_tahun'])) ?>% / tahun (flat)</b></div>
            <div class="legend__row"><span>Tanggal Pengajuan</span><b><?= e(tgl_indo($detail['tgl_pengajuan'])) ?></b></div>
            <div class="legend__row"><span>Tanggal Pencairan</span><b><?= $detail['tgl_cair'] ? e(tgl_indo($detail['tgl_cair'])) : '-' ?></b></div>
          </div>
          <div class="legend">
            <div class="legend__row"><span class="fw-600"><?= $jadwal ? 'Ringkasan Cicilan' : 'Simulasi Cicilan' ?></span></div>
            <div class="legend__row"><span>Pokok / bulan</span><b><?= e(rupiah($sim_pokok)) ?></b></div>
            <div class="legend__row"><span>Bunga / bulan</span><b><?= e(rupiah($sim_bunga)) ?></b></div>
            <div class="legend__row"><span>Angsuran / bulan</span><b class="text-primary"><?= e(rupiah($sim_pokok + $sim_bunga)) ?></b></div>
            <div class="legend__row"><span>Total bunga</span><b><?= e(rupiah($sim_total_bunga)) ?></b></div>
            <div class="legend__row"><span>Total pembayaran</span><b><?= e(rupiah($sim_total_bayar)) ?></b></div>
          </div>
        </div>

        <?php if ($jadwal): ?>
          <h3 class="h3 mt-2 mb-2">Jadwal Angsuran</h3>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Ke</th><th>Jatuh Tempo</th><th class="text-right">Pokok</th><th class="text-right">Bunga</th><th class="text-right">Denda</th><th class="text-right">Total</th><th>Status</th></tr></thead>
              <tbody>
                <?php foreach ($jadwal as $j): ?>
                  <tr>
                    <td><?= (int) $j['angsuran_ke'] ?></td>
                    <td class="nowrap"><?= e(tgl_indo($j['jatuh_tempo'])) ?></td>
                    <td class="text-right nowrap"><?= e(rupiah($j['pokok'])) ?></td>
                    <td class="text-right nowrap"><?= e(rupiah($j['bunga'])) ?></td>
                    <td class="text-right nowrap"><?= e(rupiah($j['denda'])) ?></td>
                    <td class="text-right fw-600 nowrap"><?= e(rupiah($j['total'])) ?></td>
                    <td><?= pj_badge_angsuran($j['status']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php elseif (in_array($detail['status'], ['Menunggu', 'Disetujui'], true)): ?>
          <p class="text-sm text-2 mt-2">Jadwal angsuran akan dibuat otomatis saat pinjaman dicairkan.</p>
        <?php endif; ?>
      </section>
      <?php elseif ($id_detail): ?>
        <div class="alert alert--error" role="alert"><span class="material-symbols-outlined">error</span><span>Data pinjaman tidak ditemukan.</span></div>
      <?php endif; ?>

      <!-- Tabel -->
      <section class="card">
        <div class="card__head">
          <div><h2 class="h2">Daftar Pinjaman</h2><p class="text-sm text-2">Filter berdasarkan status pengajuan</p></div>
          <form class="segmented" method="get">
            <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
            <?php foreach ($chip as $nilai => [$label, $jml]): ?>
              <button type="submit" name="status" value="<?= e($nilai) ?>" class="<?= $f_status === $nilai ? 'active' : '' ?>"><?= e($label) ?> (<?= $jml ?>)</button>
            <?php endforeach; ?>
          </form>
        </div>

        <form class="toolbar" method="get">
          <?php if ($f_status !== ''): ?><input type="hidden" name="status" value="<?= e($f_status) ?>"><?php endif; ?>
          <div class="search"><span class="material-symbols-outlined">search</span>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari no. pinjaman, anggota, atau jenis...">
          </div>
          <button class="btn btn--outline" type="submit"><span class="material-symbols-outlined">filter_alt</span>Cari</button>
          <?php if ($q !== ''): ?>
            <a class="btn btn--text" href="<?= e(kp_url(['q' => null, 'page' => null])) ?>"><span class="material-symbols-outlined">close</span>Reset</a>
          <?php endif; ?>
        </form>

        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>No. Pinjaman</th><th>Anggota</th><th>Jenis</th><th class="text-right">Jumlah</th><th>Tenor</th><th>Pengajuan</th><th>Status</th><th class="text-right">Aksi</th></tr></thead>
            <tbody>
              <?php if (!$daftar): ?>
                <tr><td colspan="8"><div class="empty"><span class="material-symbols-outlined">request_quote</span>Belum ada data pinjaman</div></td></tr>
              <?php endif; ?>
              <?php foreach ($daftar as $r): ?>
                <tr>
                  <td class="nowrap"><span class="badge badge--primary"><?= e($r['no_pinjaman']) ?></span></td>
                  <td>
                    <div class="cell-user">
                      <div class="avatar avatar--sm"><?= e(inisial($r['nama_anggota'])) ?></div>
                      <div><div class="fw-600"><?= e($r['nama_anggota']) ?></div><div class="text-sm text-2"><?= e($r['no_anggota']) ?></div></div>
                    </div>
                  </td>
                  <td><?= e($r['jenis']) ?></td>
                  <td class="text-right fw-600 nowrap"><?= e(rupiah($r['jumlah'])) ?></td>
                  <td class="nowrap"><?= (int) $r['tenor_bulan'] ?> bln</td>
                  <td class="nowrap"><?= e(tgl_indo($r['tgl_pengajuan'])) ?></td>
                  <td><?= pj_badge($r['status']) ?></td>
                  <td>
                    <div class="actions">
                      <a class="btn btn--icon" title="Detail" aria-label="Detail <?= e($r['no_pinjaman']) ?>" href="<?= e(kp_url(['detail' => $r['id_pinjaman']])) ?>#detail"><span class="material-symbols-outlined">visibility</span></a>
                      <?php if ($r['status'] === 'Menunggu' && $boleh_setuju): ?>
                        <?= pj_tombol('setujui', (int) $r['id_pinjaman'], 'check_circle', 'Setujui', 'Setujui pinjaman ' . $r['no_pinjaman'] . ' a.n. ' . $r['nama_anggota'] . ' sebesar ' . rupiah($r['jumlah']) . '?', 'btn btn--icon', '', 'text-success') ?>
                        <?= pj_tombol('tolak', (int) $r['id_pinjaman'], 'cancel', 'Tolak', 'Tolak pinjaman ' . $r['no_pinjaman'] . ' a.n. ' . $r['nama_anggota'] . '?', 'btn btn--icon', '', 'text-error') ?>
                      <?php elseif ($r['status'] === 'Disetujui' && $boleh_cair): ?>
                        <?= pj_tombol('cairkan', (int) $r['id_pinjaman'], 'payments', 'Cairkan', 'Cairkan ' . rupiah($r['jumlah']) . ' untuk ' . $r['nama_anggota'] . '? Dana akan tercatat sebagai kas keluar dan jadwal angsuran dibuat.', 'btn btn--icon', '', 'text-primary') ?>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?= kp_pagination($total, $page, $per_hal, 'pinjaman') ?>
      </section>

      <!-- Modal: Pengajuan Baru -->
      <div class="overlay" id="modalAjukan" role="dialog" aria-modal="true" aria-labelledby="modalAjukanTitle">
        <form class="modal" method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="ajukan">
          <div class="modal__head">
            <div class="ico"><span class="material-symbols-outlined">request_quote</span></div>
            <div class="grow"><h2 class="h3" id="modalAjukanTitle">Pengajuan Pinjaman Baru</h2><p class="text-sm text-2">Status awal: Menunggu persetujuan</p></div>
            <button type="button" class="btn btn--icon" data-close aria-label="Tutup"><span class="material-symbols-outlined">close</span></button>
          </div>
          <div class="modal__body">
            <div class="form-grid">
              <div class="field full"><label for="pjAnggota">Anggota <span class="req">*</span></label>
                <select class="select" id="pjAnggota" name="id_anggota" required>
                  <option value="">Pilih anggota</option>
                  <?php foreach ($anggota_aktif as $a): ?>
                    <option value="<?= (int) $a['id_anggota'] ?>"><?= e($a['no_anggota'] . ' - ' . $a['nama']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field full"><label for="pjJenis">Jenis Pinjaman <span class="req">*</span></label>
                <select class="select" id="pjJenis" name="id_jenis_pinjaman" required>
                  <option value="">Pilih jenis pinjaman</option>
                  <?php foreach ($jenis_aktif as $j): ?>
                    <option value="<?= (int) $j['id_jenis_pinjaman'] ?>" data-bunga="<?= (float) $j['bunga_per_tahun'] ?>" data-tenor="<?= (int) $j['tenor_maks_bulan'] ?>" data-plafon="<?= (float) $j['plafon_maks'] ?>">
                      <?= e($j['nama']) ?> (<?= e($fmt_bunga($j['bunga_per_tahun'])) ?>%/thn)
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field"><label for="pjJumlah">Jumlah Pinjaman <span class="req">*</span></label>
                <div class="input-icon"><span class="prefix">Rp</span><input class="input" id="pjJumlah" type="number" name="jumlah" min="1" step="100000" placeholder="0" required></div>
                <span class="field__hint" id="pjHintJumlah">Pilih jenis pinjaman dulu.</span>
              </div>
              <div class="field"><label for="pjTenor">Tenor (bulan) <span class="req">*</span></label>
                <input class="input" id="pjTenor" type="number" name="tenor_bulan" min="1" placeholder="12" required>
                <span class="field__hint" id="pjHintTenor">&nbsp;</span>
              </div>
              <div class="field full"><label for="pjTgl">Tanggal Pengajuan</label><input class="input" id="pjTgl" type="date" name="tgl_pengajuan" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>"></div>
              <div class="field full">
                <div class="callout" aria-live="polite">
                  <span class="flex items-center gap-1"><span class="material-symbols-outlined text-primary">calculate</span>Estimasi angsuran / bulan</span>
                  <b class="h3 text-primary" id="pjSimulasi">-</b>
                </div>
                <span class="field__hint" id="pjSimDetail">Isi jumlah dan tenor untuk melihat simulasi (bunga flat).</span>
              </div>
            </div>
          </div>
          <div class="modal__foot">
            <button type="button" class="btn btn--text" data-close>Batal</button>
            <button type="submit" class="btn btn--primary"><span class="material-symbols-outlined">send</span>Ajukan</button>
          </div>
        </form>
      </div>

    </main>

<script>
(function () {
  var rp = function (n) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(n); };
  var jenis = document.getElementById('pjJenis'), jumlah = document.getElementById('pjJumlah'),
      tenor = document.getElementById('pjTenor'), hJumlah = document.getElementById('pjHintJumlah'),
      hTenor = document.getElementById('pjHintTenor'), sim = document.getElementById('pjSimulasi'),
      simDetail = document.getElementById('pjSimDetail');

  function hitung() {
    var o = jenis.selectedOptions[0];
    if (!jenis.value || !o) {
      hJumlah.textContent = 'Pilih jenis pinjaman dulu.'; hTenor.innerHTML = '&nbsp;';
      sim.textContent = '-'; return;
    }
    var bunga = parseFloat(o.dataset.bunga) || 0, plafon = parseFloat(o.dataset.plafon) || 0, tmax = parseInt(o.dataset.tenor, 10) || 0;
    jumlah.max = plafon > 0 ? plafon : '';
    tenor.max = tmax;
    hJumlah.textContent = plafon > 0 ? 'Maksimal ' + rp(plafon) + '.' : '';
    hTenor.textContent = 'Maksimal ' + tmax + ' bulan.';

    var j = parseFloat(jumlah.value), t = parseInt(tenor.value, 10);
    if (j > 0 && t > 0) {
      var pokok = Math.floor(j / t), b = Math.round(j * bunga / 100 / 12);
      sim.textContent = rp(pokok + b);
      simDetail.textContent = 'Pokok ' + rp(pokok) + ' + bunga ' + rp(b) + ' per bulan. Total bunga ' + rp(b * t) + '.';
    } else {
      sim.textContent = '-';
      simDetail.textContent = 'Isi jumlah dan tenor untuk melihat simulasi (bunga flat).';
    }
  }
  [jenis, jumlah, tenor].forEach(function (el) { el.addEventListener('input', hitung); el.addEventListener('change', hitung); });
})();
</script>
<?php include __DIR__ . '/partials/footer.php'; ?>