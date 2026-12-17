<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/kop_helpers.php';
wajib_akses('laporan');

$pdo     = db();
$halaman = 'laporan';
$judul   = 'Laporan';

/* ---------- Fungsi lokal ---------- */

/** Laba rugi satu periode. Bunga dan denda diambil dari angsuran lunas, sisanya dari Buku Kas. */
function lap_laba_rugi(PDO $pdo, string $awal, string $akhir): array
{
    $st = $pdo->prepare("SELECT COALESCE(SUM(bunga), 0) AS bunga, COALESCE(SUM(denda), 0) AS denda
                         FROM angsuran WHERE status = 'Lunas' AND tgl_bayar BETWEEN ? AND ?");
    $st->execute([$awal, $akhir]);
    $a = $st->fetch();

    // Arus pokok (simpanan, angsuran, pencairan) bukan pendapatan atau beban
    $st = $pdo->prepare(
        "SELECT jenis, kategori, SUM(nominal) AS total FROM kas
         WHERE tanggal BETWEEN ? AND ?
           AND NOT (jenis = 'Masuk'  AND kategori IN ('Simpanan', 'Angsuran'))
           AND NOT (jenis = 'Keluar' AND kategori IN ('Pencairan', 'Simpanan'))
         GROUP BY jenis, kategori ORDER BY total DESC"
    );
    $st->execute([$awal, $akhir]);

    $pendapatan = [['Bunga Pinjaman', (float) $a['bunga']], ['Denda', (float) $a['denda']]];
    $beban = [];
    foreach ($st as $r) {
        if ($r['jenis'] === 'Masuk') $pendapatan[] = [$r['kategori'], (float) $r['total']];
        else                         $beban[]      = [$r['kategori'], (float) $r['total']];
    }
    $tp = array_sum(array_column($pendapatan, 1));
    $tb = array_sum(array_column($beban, 1));
    return ['pendapatan' => $pendapatan, 'beban' => $beban, 'total_pendapatan' => $tp, 'total_beban' => $tb, 'shu' => $tp - $tb];
}

/** Laba per bulan (indeks 0-11) untuk satu tahun. */
function lap_seri_bulanan(PDO $pdo, int $tahun): array
{
    $laba = array_fill(1, 12, 0.0);

    $st = $pdo->prepare("SELECT MONTH(tgl_bayar) AS m, SUM(bunga + denda) AS t FROM angsuran
                         WHERE status = 'Lunas' AND YEAR(tgl_bayar) = ? GROUP BY m");
    $st->execute([$tahun]);
    foreach ($st as $r) $laba[(int) $r['m']] += (float) $r['t'];

    $st = $pdo->prepare(
        "SELECT MONTH(tanggal) AS m, jenis, SUM(nominal) AS t FROM kas
         WHERE YEAR(tanggal) = ?
           AND NOT (jenis = 'Masuk'  AND kategori IN ('Simpanan', 'Angsuran'))
           AND NOT (jenis = 'Keluar' AND kategori IN ('Pencairan', 'Simpanan'))
         GROUP BY m, jenis"
    );
    $st->execute([$tahun]);
    foreach ($st as $r) $laba[(int) $r['m']] += ($r['jenis'] === 'Masuk' ? 1 : -1) * (float) $r['t'];

    return array_values($laba);
}

/* ---------- Filter ---------- */
$tab = in_array($_GET['tab'] ?? '', ['simpanan', 'pinjaman', 'labarugi', 'shu'], true) ? $_GET['tab'] : 'labarugi';

$tahun_list = $pdo->query(
    "SELECT DISTINCT y FROM (
        SELECT YEAR(tanggal) AS y FROM kas
        UNION SELECT YEAR(tgl_pengajuan) FROM pinjaman
        UNION SELECT YEAR(tanggal) FROM transaksi_simpanan
     ) t WHERE y IS NOT NULL ORDER BY y DESC"
)->fetchAll(PDO::FETCH_COLUMN);
$tahun_list = array_map('intval', $tahun_list);
if (!in_array((int) date('Y'), $tahun_list, true)) array_unshift($tahun_list, (int) date('Y'));

$tahun = (int) ($_GET['tahun'] ?? date('Y'));
if (!in_array($tahun, $tahun_list, true)) $tahun = (int) date('Y');
$bulan = $tab === 'shu' ? 0 : max(0, min(12, (int) ($_GET['bulan'] ?? 0)));

if ($bulan > 0) {
    $awal  = sprintf('%04d-%02d-01', $tahun, $bulan);
    $akhir = date('Y-m-t', strtotime($awal));
    $label_periode = kp_nama_bulan($bulan) . ' ' . $tahun;
} else {
    $awal  = $tahun . '-01-01';
    $akhir = $tahun . '-12-31';
    $label_periode = 'Tahun ' . $tahun;
}

$judul_tab = ['simpanan' => 'Laporan Simpanan', 'pinjaman' => 'Laporan Pinjaman', 'labarugi' => 'Laporan Laba Rugi', 'shu' => 'Perhitungan Sisa Hasil Usaha'][$tab];
$csv_header = [];
$csv_rows   = [];

/* ---------- Data per tab ---------- */
if ($tab === 'simpanan') {
    $jenis_s = $pdo->query('SELECT id_jenis_simpanan, nama FROM jenis_simpanan ORDER BY id_jenis_simpanan')->fetchAll();

    $peta = [];
    $st = $pdo->prepare(
        "SELECT id_anggota, id_jenis_simpanan, SUM(CASE WHEN tipe = 'Setoran' THEN nominal ELSE -nominal END) AS s
         FROM transaksi_simpanan WHERE tanggal <= ? GROUP BY id_anggota, id_jenis_simpanan"
    );
    $st->execute([$akhir]);
    foreach ($st as $r) $peta[(int) $r['id_anggota']][(int) $r['id_jenis_simpanan']] = (float) $r['s'];

    $rows_s = [];
    $tot_kolom = array_fill_keys(array_column($jenis_s, 'id_jenis_simpanan'), 0.0);
    $tot_semua = 0.0;
    foreach ($pdo->query('SELECT id_anggota, no_anggota, nama, status FROM anggota ORDER BY no_anggota') as $a) {
        $per = [];
        $tot = 0.0;
        foreach ($jenis_s as $j) {
            $v = $peta[(int) $a['id_anggota']][(int) $j['id_jenis_simpanan']] ?? 0.0;
            $per[$j['id_jenis_simpanan']] = $v;
            $tot += $v;
        }
        if ($a['status'] !== 'Aktif' && abs($tot) < 0.005) continue;
        foreach ($per as $k => $v) $tot_kolom[$k] += $v;
        $tot_semua += $tot;
        $rows_s[] = ['no' => $a['no_anggota'], 'nama' => $a['nama'], 'per' => $per, 'total' => $tot];
    }

    $csv_header = array_merge(['No. Anggota', 'Nama'], array_column($jenis_s, 'nama'), ['Total']);
    foreach ($rows_s as $r) $csv_rows[] = array_merge([$r['no'], $r['nama']], array_values($r['per']), [$r['total']]);
    $csv_rows[] = array_merge(['', 'TOTAL'], array_values($tot_kolom), [$tot_semua]);

} elseif ($tab === 'pinjaman') {
    $st = $pdo->prepare(
        "SELECT p.*, a.no_anggota, a.nama AS nama_anggota, jp.nama AS jenis,
                COALESCE((SELECT SUM(ang.pokok) FROM angsuran ang
                          WHERE ang.id_pinjaman = p.id_pinjaman AND ang.status = 'Lunas' AND ang.tgl_bayar <= ?), 0) AS terbayar
         FROM pinjaman p
         JOIN anggota a ON a.id_anggota = p.id_anggota
         JOIN jenis_pinjaman jp ON jp.id_jenis_pinjaman = p.id_jenis_pinjaman
         WHERE p.tgl_pengajuan BETWEEN ? AND ?
         ORDER BY p.tgl_pengajuan, p.id_pinjaman"
    );
    $st->execute([$akhir, $awal, $akhir]);
    $rows_p = $st->fetchAll();

    $rekap = ['Menunggu' => [0, 0.0], 'Disetujui' => [0, 0.0], 'Dicairkan' => [0, 0.0], 'Lunas' => [0, 0.0], 'Ditolak' => [0, 0.0]];
    $tot_jumlah = 0.0;
    $tot_sisa   = 0.0;
    foreach ($rows_p as &$r) {
        $r['sisa'] = $r['status'] === 'Dicairkan' ? (float) $r['jumlah'] - (float) $r['terbayar']
                   : ($r['status'] === 'Lunas' ? 0.0 : null);
        if (isset($rekap[$r['status']])) { $rekap[$r['status']][0]++; $rekap[$r['status']][1] += (float) $r['jumlah']; }
        if (in_array($r['status'], ['Dicairkan', 'Lunas'], true)) $tot_jumlah += (float) $r['jumlah'];
        $tot_sisa += (float) ($r['sisa'] ?? 0);
    }
    unset($r);

    $csv_header = ['No. Pinjaman', 'No. Anggota', 'Nama', 'Jenis', 'Tgl Pengajuan', 'Jumlah', 'Tenor (bln)', 'Status', 'Pokok Terbayar', 'Sisa Pokok'];
    foreach ($rows_p as $r) {
        $csv_rows[] = [$r['no_pinjaman'], $r['no_anggota'], $r['nama_anggota'], $r['jenis'], $r['tgl_pengajuan'], $r['jumlah'],
                       $r['tenor_bulan'], $r['status'], $r['terbayar'], $r['sisa'] ?? ''];
    }

} elseif ($tab === 'labarugi') {
    $lr    = lap_laba_rugi($pdo, $awal, $akhir);
    $seri  = lap_seri_bulanan($pdo, $tahun);
    $chart = [
        'labels' => ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],
        'laba'   => array_map(fn($v) => round($v / 1e6, 2), $seri),
    ];

    $csv_header = ['Bagian', 'Uraian', 'Nominal'];
    foreach ($lr['pendapatan'] as [$n, $v]) $csv_rows[] = ['Pendapatan', $n, $v];
    $csv_rows[] = ['Pendapatan', 'TOTAL PENDAPATAN', $lr['total_pendapatan']];
    foreach ($lr['beban'] as [$n, $v]) $csv_rows[] = ['Beban', $n, $v];
    $csv_rows[] = ['Beban', 'TOTAL BEBAN', $lr['total_beban']];
    $csv_rows[] = ['', 'SISA HASIL USAHA', $lr['shu']];

} else { // shu
    $lr  = lap_laba_rugi($pdo, $awal, $akhir);
    $shu = $lr['shu'];

    $def    = kp_shu_default();
    $simpan = array_intersect_key(kp_pengaturan($pdo), $def);
    $persen = array_map('floatval', array_merge($def, $simpan));
    $label_alokasi = [
        'shu_cadangan'      => 'Dana Cadangan',
        'shu_jasa_simpanan' => 'Jasa Simpanan Anggota',
        'shu_jasa_pinjaman' => 'Jasa Pinjaman Anggota',
        'shu_pengurus'      => 'Pengurus dan Pengawas',
        'shu_pendidikan'    => 'Dana Pendidikan',
        'shu_sosial'        => 'Dana Sosial',
    ];
    $alokasi = [];
    foreach ($label_alokasi as $k => $label) {
        $alokasi[$k] = ['label' => $label, 'persen' => $persen[$k], 'nilai' => $shu > 0 ? round($shu * $persen[$k] / 100) : 0.0];
    }

    // Saldo simpanan anggota pada akhir tahun (atau hari ini bila tahun berjalan)
    $batas = min($akhir, date('Y-m-d'));
    $st = $pdo->prepare(
        "SELECT id_anggota, SUM(CASE WHEN tipe = 'Setoran' THEN nominal ELSE -nominal END) AS s
         FROM transaksi_simpanan WHERE tanggal <= ? GROUP BY id_anggota"
    );
    $st->execute([$batas]);
    $saldo_a = $st->fetchAll(PDO::FETCH_KEY_PAIR);

    // Bunga yang dibayar anggota selama tahun tersebut
    $st = $pdo->prepare(
        "SELECT p.id_anggota, SUM(ang.bunga) AS b
         FROM angsuran ang JOIN pinjaman p ON p.id_pinjaman = ang.id_pinjaman
         WHERE ang.status = 'Lunas' AND ang.tgl_bayar BETWEEN ? AND ?
         GROUP BY p.id_anggota"
    );
    $st->execute([$awal, $akhir]);
    $bunga_a = $st->fetchAll(PDO::FETCH_KEY_PAIR);

    $T = array_sum(array_filter(array_map('floatval', $saldo_a), fn($v) => $v > 0));
    $B = array_sum(array_map('floatval', $bunga_a));

    $rows_shu = [];
    foreach ($pdo->query('SELECT id_anggota, no_anggota, nama FROM anggota ORDER BY no_anggota') as $a) {
        $s = max(0.0, (float) ($saldo_a[$a['id_anggota']] ?? 0));
        $b = (float) ($bunga_a[$a['id_anggota']] ?? 0);
        if ($s <= 0 && $b <= 0) continue;
        $js = ($shu > 0 && $T > 0) ? round($alokasi['shu_jasa_simpanan']['nilai'] * $s / $T) : 0.0;
        $jp = ($shu > 0 && $B > 0) ? round($alokasi['shu_jasa_pinjaman']['nilai'] * $b / $B) : 0.0;
        $rows_shu[] = ['no' => $a['no_anggota'], 'nama' => $a['nama'], 'simpanan' => $s, 'bunga' => $b, 'js' => $js, 'jp' => $jp, 'total' => $js + $jp];
    }
    $tot_shu_anggota = array_sum(array_column($rows_shu, 'total'));

    $csv_header = ['No. Anggota', 'Nama', 'Saldo Simpanan', 'Bunga Dibayar', 'SHU Jasa Simpanan', 'SHU Jasa Pinjaman', 'Total SHU'];
    foreach ($rows_shu as $r) $csv_rows[] = [$r['no'], $r['nama'], $r['simpanan'], $r['bunga'], $r['js'], $r['jp'], $r['total']];
}

/* ---------- Export CSV ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    $aman = fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v;
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-' . $tab . '-' . ($bulan ? sprintf('%04d-%02d', $tahun, $bulan) : $tahun) . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, [$judul_tab . ' - ' . $label_periode]);
    fputcsv($out, $csv_header);
    foreach ($csv_rows as $r) fputcsv($out, array_map($aman, $r));
    fclose($out);
    exit;
}

$pakai_chart = $tab === 'labarugi';
$tab_link = fn($t) => e(kp_url(['tab' => $t, 'export' => null]));

include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/sidebar.php';
include __DIR__ . '/partials/header.php';
?>
    <main class="content">

      <div class="page-head">
        <div>
          <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="dashboard.php">KoperasiKu</a><span class="material-symbols-outlined">chevron_right</span><span>Laporan</span>
          </nav>
          <h1 class="h1">Laporan</h1>
          <p class="text-2 mt-1">Laporan simpanan, pinjaman, laba rugi, dan SHU.</p>
        </div>
        <div class="page-actions">
          <button class="btn btn--outline" data-print><span class="material-symbols-outlined">print</span>Cetak</button>
          <a class="btn btn--primary" href="<?= e(kp_url(['export' => 'csv'])) ?>"><span class="material-symbols-outlined">download</span>Export CSV</a>
        </div>
      </div>

      <section>
        <div class="tabs">
          <a class="tab<?= $tab === 'simpanan' ? ' active' : '' ?>" style="text-decoration:none" href="<?= $tab_link('simpanan') ?>"><span class="material-symbols-outlined">savings</span>Simpanan</a>
          <a class="tab<?= $tab === 'pinjaman' ? ' active' : '' ?>" style="text-decoration:none" href="<?= $tab_link('pinjaman') ?>"><span class="material-symbols-outlined">credit_card</span>Pinjaman</a>
          <a class="tab<?= $tab === 'labarugi' ? ' active' : '' ?>" style="text-decoration:none" href="<?= $tab_link('labarugi') ?>"><span class="material-symbols-outlined">monitoring</span>Laba Rugi</a>
          <a class="tab<?= $tab === 'shu' ? ' active' : '' ?>" style="text-decoration:none" href="<?= $tab_link('shu') ?>"><span class="material-symbols-outlined">volunteer_activism</span>SHU</a>
        </div>

        <div class="card" style="border-radius:0 0 12px 12px">
          <form class="toolbar" method="get">
            <input type="hidden" name="tab" value="<?= e($tab) ?>">
            <select class="select" name="tahun" aria-label="Tahun">
              <?php foreach ($tahun_list as $y): ?><option value="<?= $y ?>" <?= $y === $tahun ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?>
            </select>
            <?php if ($tab !== 'shu'): ?>
              <select class="select" name="bulan" aria-label="Bulan">
                <option value="0">Setahun penuh</option>
                <?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= $m === $bulan ? 'selected' : '' ?>><?= kp_nama_bulan($m) ?></option><?php endfor; ?>
              </select>
            <?php endif; ?>
            <button class="btn btn--outline" type="submit"><span class="material-symbols-outlined">filter_alt</span>Tampilkan</button>
            <div class="toolbar__spacer"></div>
            <span class="badge badge--primary"><?= e($label_periode) ?></span>
          </form>

          <div class="card--pad">

          <?php if ($tab === 'labarugi'): ?>
            <div class="mb-2">
              <h2 class="h2">Laba Bulanan Tahun <?= $tahun ?></h2>
              <p class="text-sm text-2">Pendapatan dikurangi beban, dalam jutaan rupiah</p>
            </div>
            <div class="chart-box"><canvas id="chartLaba" data-series="<?= e(json_encode($chart)) ?>" aria-label="Grafik laba bulanan" role="img"></canvas></div>

            <h2 class="h2 mt-2">Laporan Laba Rugi &mdash; <?= e($label_periode) ?></h2>
            <div class="table-wrap mt-1">
              <table class="table">
                <tbody>
                  <tr><td colspan="2" class="fw-700 text-primary">PENDAPATAN</td></tr>
                  <?php foreach ($lr['pendapatan'] as [$n, $v]): ?>
                    <tr><td><?= e($n) ?></td><td class="text-right nowrap"><?= e(rupiah($v)) ?></td></tr>
                  <?php endforeach; ?>
                  <tr><td class="fw-600">Total Pendapatan</td><td class="text-right fw-600 nowrap"><?= e(rupiah($lr['total_pendapatan'])) ?></td></tr>

                  <tr><td colspan="2" class="fw-700 text-error">BEBAN</td></tr>
                  <?php if (!$lr['beban']): ?><tr><td colspan="2" class="text-2">Tidak ada beban tercatat pada periode ini.</td></tr><?php endif; ?>
                  <?php foreach ($lr['beban'] as [$n, $v]): ?>
                    <tr><td><?= e($n) ?></td><td class="text-right nowrap"><?= e(rupiah($v)) ?></td></tr>
                  <?php endforeach; ?>
                  <tr><td class="fw-600">Total Beban</td><td class="text-right fw-600 nowrap"><?= e(rupiah($lr['total_beban'])) ?></td></tr>
                </tbody>
              </table>
            </div>
            <div class="callout mt-2">
              <span class="flex items-center gap-1"><span class="material-symbols-outlined text-primary">savings</span><b>Sisa Hasil Usaha</b></span>
              <b class="h3 <?= $lr['shu'] >= 0 ? 'text-primary' : 'text-error' ?>"><?= $lr['shu'] < 0 ? '-' : '' ?><?= e(rupiah(abs($lr['shu']))) ?></b>
            </div>
            <p class="text-sm text-2 mt-1">Bunga dan denda dihitung dari angsuran yang sudah dibayar. Simpanan, angsuran pokok, dan pencairan tidak dihitung sebagai pendapatan atau beban.</p>

          <?php elseif ($tab === 'simpanan'): ?>
            <h2 class="h2">Laporan Simpanan Anggota</h2>
            <p class="text-sm text-2 mb-2">Saldo per anggota sampai dengan <?= e(tgl_indo($akhir)) ?></p>
            <div class="table-wrap">
              <table class="table">
                <thead><tr><th>No. Anggota</th><th>Nama</th><?php foreach ($jenis_s as $j): ?><th class="text-right"><?= e($j['nama']) ?></th><?php endforeach; ?><th class="text-right">Total</th></tr></thead>
                <tbody>
                  <?php if (!$rows_s): ?><tr><td colspan="<?= count($jenis_s) + 3 ?>"><div class="empty"><span class="material-symbols-outlined">savings</span>Belum ada data simpanan</div></td></tr><?php endif; ?>
                  <?php foreach ($rows_s as $r): ?>
                    <tr>
                      <td class="nowrap"><span class="badge badge--primary"><?= e($r['no']) ?></span></td>
                      <td class="fw-600"><?= e($r['nama']) ?></td>
                      <?php foreach ($r['per'] as $v): ?><td class="text-right nowrap"><?= e(rupiah($v)) ?></td><?php endforeach; ?>
                      <td class="text-right fw-600 nowrap"><?= e(rupiah($r['total'])) ?></td>
                    </tr>
                  <?php endforeach; ?>
                  <?php if ($rows_s): ?>
                    <tr>
                      <td colspan="2" class="fw-700">TOTAL</td>
                      <?php foreach ($tot_kolom as $v): ?><td class="text-right fw-700 nowrap"><?= e(rupiah($v)) ?></td><?php endforeach; ?>
                      <td class="text-right fw-700 text-primary nowrap"><?= e(rupiah($tot_semua)) ?></td>
                    </tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>

          <?php elseif ($tab === 'pinjaman'): ?>
            <h2 class="h2">Laporan Pinjaman</h2>
            <p class="text-sm text-2 mb-2">Pinjaman yang diajukan pada <?= e($label_periode) ?>. Pokok terbayar dihitung sampai <?= e(tgl_indo($akhir)) ?>.</p>

            <div class="grid grid-4 mb-2">
              <?php foreach ($rekap as $status => [$n, $nilai]): ?>
                <article class="card stat">
                  <div class="stat__top"><div><div class="label-caps"><?= e($status) ?></div><div class="stat__value"><?= $n ?></div></div></div>
                  <div class="stat__foot"><?= e(rupiah($nilai)) ?></div>
                </article>
              <?php endforeach; ?>
            </div>

            <div class="table-wrap">
              <table class="table">
                <thead><tr><th>No. Pinjaman</th><th>Anggota</th><th>Jenis</th><th>Pengajuan</th><th class="text-right">Jumlah</th><th>Tenor</th><th>Status</th><th class="text-right">Pokok Terbayar</th><th class="text-right">Sisa Pokok</th></tr></thead>
                <tbody>
                  <?php if (!$rows_p): ?><tr><td colspan="9"><div class="empty"><span class="material-symbols-outlined">credit_card</span>Tidak ada pinjaman pada periode ini</div></td></tr><?php endif; ?>
                  <?php foreach ($rows_p as $r):
                      $tone = ['Menunggu' => 'warning', 'Disetujui' => 'info', 'Dicairkan' => 'success', 'Ditolak' => 'error', 'Lunas' => 'primary'][$r['status']] ?? 'neutral'; ?>
                    <tr>
                      <td class="nowrap"><span class="badge badge--primary"><?= e($r['no_pinjaman']) ?></span></td>
                      <td><div class="fw-600"><?= e($r['nama_anggota']) ?></div><div class="text-sm text-2"><?= e($r['no_anggota']) ?></div></td>
                      <td><?= e($r['jenis']) ?></td>
                      <td class="nowrap"><?= e(tgl_indo($r['tgl_pengajuan'])) ?></td>
                      <td class="text-right nowrap fw-600"><?= e(rupiah($r['jumlah'])) ?></td>
                      <td class="nowrap"><?= (int) $r['tenor_bulan'] ?> bln</td>
                      <td><span class="badge badge--<?= $tone ?>"><?= e($r['status']) ?></span></td>
                      <td class="text-right nowrap"><?= $r['sisa'] === null ? '-' : e(rupiah($r['terbayar'])) ?></td>
                      <td class="text-right nowrap fw-600"><?= $r['sisa'] === null ? '-' : e(rupiah($r['sisa'])) ?></td>
                    </tr>
                  <?php endforeach; ?>
                  <?php if ($rows_p): ?>
                    <tr>
                      <td colspan="4" class="fw-700">TOTAL DICAIRKAN</td>
                      <td class="text-right fw-700 nowrap"><?= e(rupiah($tot_jumlah)) ?></td>
                      <td colspan="3"></td>
                      <td class="text-right fw-700 text-primary nowrap"><?= e(rupiah($tot_sisa)) ?></td>
                    </tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>

          <?php else: ?>
            <h2 class="h2">Sisa Hasil Usaha Tahun <?= $tahun ?></h2>
            <p class="text-sm text-2 mb-2">Pembagian mengikuti persentase di menu Pengaturan &gt; Suku Bunga &amp; Denda.</p>

            <div class="callout mb-2">
              <span class="flex items-center gap-1"><span class="material-symbols-outlined text-primary">savings</span><b>Total SHU yang dibagikan</b></span>
              <b class="h3 <?= $shu > 0 ? 'text-primary' : 'text-error' ?>"><?= $shu < 0 ? '-' : '' ?><?= e(rupiah(abs($shu))) ?></b>
            </div>

            <?php if ($shu <= 0): ?>
              <div class="alert alert--error" role="alert"><span class="material-symbols-outlined">info</span><span>Tahun <?= $tahun ?> belum menghasilkan SHU positif, jadi tidak ada yang dibagikan.</span></div>
            <?php endif; ?>

            <h3 class="h3 mb-2">Alokasi SHU</h3>
            <div class="table-wrap mb-2">
              <table class="table">
                <thead><tr><th>Komponen</th><th class="text-right">Persentase</th><th class="text-right">Nilai</th></tr></thead>
                <tbody>
                  <?php foreach ($alokasi as $a): ?>
                    <tr><td><?= e($a['label']) ?></td><td class="text-right"><?= e(rtrim(rtrim(number_format($a['persen'], 2, ',', '.'), '0'), ',')) ?>%</td><td class="text-right nowrap fw-600"><?= e(rupiah($a['nilai'])) ?></td></tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>

            <h3 class="h3 mb-2">SHU per Anggota</h3>
            <p class="text-sm text-2 mb-2">Jasa simpanan dibagi sesuai saldo simpanan, jasa pinjaman dibagi sesuai bunga yang dibayar sepanjang tahun.</p>
            <div class="table-wrap">
              <table class="table">
                <thead><tr><th>No. Anggota</th><th>Nama</th><th class="text-right">Saldo Simpanan</th><th class="text-right">Bunga Dibayar</th><th class="text-right">SHU Jasa Simpanan</th><th class="text-right">SHU Jasa Pinjaman</th><th class="text-right">Total SHU</th></tr></thead>
                <tbody>
                  <?php if (!$rows_shu): ?><tr><td colspan="7"><div class="empty"><span class="material-symbols-outlined">volunteer_activism</span>Belum ada anggota dengan simpanan atau bunga pada tahun ini</div></td></tr><?php endif; ?>
                  <?php foreach ($rows_shu as $r): ?>
                    <tr>
                      <td class="nowrap"><span class="badge badge--primary"><?= e($r['no']) ?></span></td>
                      <td class="fw-600"><?= e($r['nama']) ?></td>
                      <td class="text-right nowrap"><?= e(rupiah($r['simpanan'])) ?></td>
                      <td class="text-right nowrap"><?= e(rupiah($r['bunga'])) ?></td>
                      <td class="text-right nowrap"><?= e(rupiah($r['js'])) ?></td>
                      <td class="text-right nowrap"><?= e(rupiah($r['jp'])) ?></td>
                      <td class="text-right nowrap fw-700 text-primary"><?= e(rupiah($r['total'])) ?></td>
                    </tr>
                  <?php endforeach; ?>
                  <?php if ($rows_shu): ?>
                    <tr><td colspan="6" class="fw-700">TOTAL DIBAGIKAN KE ANGGOTA</td><td class="text-right fw-700 nowrap"><?= e(rupiah($tot_shu_anggota)) ?></td></tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>

          </div>
        </div>
      </section>

    </main>

<?php if ($tab === 'labarugi'): ?>
<script>
// Chart.js dimuat oleh footer, jadi inisialisasi menunggu semua script selesai dimuat
window.addEventListener('load', function () {
  var cv = document.getElementById('chartLaba');
  if (!cv || !window.Chart || Chart.getChart(cv)) return;
  var d = JSON.parse(cv.dataset.series);
  new Chart(cv, {
    type: 'line',
    data: {
      labels: d.labels,
      datasets: [{
        label: 'Laba (juta Rp)', data: d.laba, borderColor: '#0F766E', backgroundColor: 'rgba(15,118,110,.12)',
        fill: true, tension: .35, pointRadius: 3, pointBackgroundColor: '#0F766E'
      }]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: { y: { ticks: { callback: function (v) { return v + ' jt'; } } } }
    }
  });
});
</script>
<?php endif; ?>
<?php include __DIR__ . '/partials/footer.php'; ?>