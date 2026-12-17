<?php
require_once __DIR__ . '/includes/auth.php';
wajib_akses('dashboard');

$pdo       = db();
$halaman   = 'dashboard';
$judul     = 'Dashboard';
$pakai_chart = true;

$bulan_singkat = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

/* ---------- Stat card ---------- */
$anggota_aktif = (int) $pdo->query("SELECT COUNT(*) FROM anggota WHERE status = 'Aktif'")->fetchColumn();
$anggota_baru  = (int) $pdo->query(
    "SELECT COUNT(*) FROM anggota
     WHERE YEAR(tgl_bergabung) = YEAR(CURDATE()) AND MONTH(tgl_bergabung) = MONTH(CURDATE())"
)->fetchColumn();

$saldo_expr = "CASE WHEN tipe = 'Setoran' THEN nominal ELSE -nominal END";
$total_simpanan = (float) $pdo->query("SELECT COALESCE(SUM($saldo_expr), 0) FROM transaksi_simpanan")->fetchColumn();
$simpanan_lalu  = (float) $pdo->query(
    "SELECT COALESCE(SUM($saldo_expr), 0) FROM transaksi_simpanan
     WHERE tanggal < DATE_FORMAT(CURDATE(), '%Y-%m-01')"
)->fetchColumn();
$tumbuh = $simpanan_lalu > 0 ? ($total_simpanan - $simpanan_lalu) / $simpanan_lalu * 100 : 0;

$pj = $pdo->query("SELECT COUNT(*) AS n, COALESCE(SUM(jumlah), 0) AS total FROM pinjaman WHERE status = 'Dicairkan'")->fetch();

$jt = $pdo->query(
    "SELECT COUNT(*) AS total, COALESCE(SUM(jatuh_tempo = CURDATE()), 0) AS hari_ini
     FROM angsuran
     WHERE status <> 'Lunas' AND jatuh_tempo <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)"
)->fetch();

/* ---------- Kas 6 bulan terakhir (dalam jutaan) ---------- */
$bulan = [];
for ($i = 5; $i >= 0; $i--) {
    $bulan[date('Y-m', strtotime("first day of -$i month"))] = ['Masuk' => 0, 'Keluar' => 0];
}
$rows = $pdo->query(
    "SELECT DATE_FORMAT(tanggal, '%Y-%m') AS ym, jenis, SUM(nominal) AS total
     FROM kas
     WHERE tanggal >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
     GROUP BY ym, jenis"
)->fetchAll();
foreach ($rows as $r) {
    if (isset($bulan[$r['ym']])) $bulan[$r['ym']][$r['jenis']] = (float) $r['total'];
}

$kas_chart = ['labels' => [], 'masuk' => [], 'keluar' => []];
foreach ($bulan as $ym => $v) {
    [$th, $bl] = explode('-', $ym);
    $kas_chart['labels'][] = $bulan_singkat[(int) $bl] . ' ' . substr($th, 2);
    $kas_chart['masuk'][]  = round($v['Masuk'] / 1e6, 2);
    $kas_chart['keluar'][] = round($v['Keluar'] / 1e6, 2);
}

$bulan_ini = $bulan[date('Y-m')] ?? ['Masuk' => 0, 'Keluar' => 0];
$surplus   = $bulan_ini['Masuk'] - $bulan_ini['Keluar'];

/* ---------- Komposisi simpanan ---------- */
$komposisi = $pdo->query(
    "SELECT js.nama, COALESCE(SUM(CASE WHEN ts.tipe = 'Setoran' THEN ts.nominal ELSE -ts.nominal END), 0) AS total
     FROM jenis_simpanan js
     LEFT JOIN transaksi_simpanan ts ON ts.id_jenis_simpanan = js.id_jenis_simpanan
     GROUP BY js.id_jenis_simpanan, js.nama
     ORDER BY total DESC"
)->fetchAll();
$warna = ['#0F766E', '#F59E0B', '#5EEAD4', '#2563EB'];
$donut = ['labels' => array_column($komposisi, 'nama'), 'values' => array_map('floatval', array_column($komposisi, 'total'))];

/* ---------- Transaksi terbaru (simpanan + angsuran + pinjaman) ---------- */
$transaksi = $pdo->query(
    "(SELECT ts.tanggal, a.no_anggota, a.nama,
             CONCAT(ts.tipe, ' Simpanan ', js.nama) AS transaksi, ts.nominal, 'Berhasil' AS status
      FROM transaksi_simpanan ts
      JOIN anggota a ON a.id_anggota = ts.id_anggota
      JOIN jenis_simpanan js ON js.id_jenis_simpanan = ts.id_jenis_simpanan)
     UNION ALL
     (SELECT ang.tgl_bayar, a.no_anggota, a.nama,
             CONCAT('Angsuran ke-', ang.angsuran_ke), ang.total, 'Berhasil'
      FROM angsuran ang
      JOIN pinjaman p ON p.id_pinjaman = ang.id_pinjaman
      JOIN anggota a ON a.id_anggota = p.id_anggota
      WHERE ang.status = 'Lunas' AND ang.tgl_bayar IS NOT NULL)
     UNION ALL
     (SELECT COALESCE(p.tgl_cair, p.tgl_pengajuan), a.no_anggota, a.nama,
             CONCAT(IF(p.status = 'Dicairkan', 'Pencairan ', 'Pengajuan '), jp.nama), p.jumlah, p.status
      FROM pinjaman p
      JOIN anggota a ON a.id_anggota = p.id_anggota
      JOIN jenis_pinjaman jp ON jp.id_jenis_pinjaman = p.id_jenis_pinjaman)
     ORDER BY tanggal DESC
     LIMIT 5"
)->fetchAll();

/* ---------- Angsuran jatuh tempo (termasuk yang sudah telat) ---------- */
$tempo = $pdo->query(
    "SELECT a.nama, a.no_anggota, jp.nama AS jenis, ang.total, ang.jatuh_tempo,
            DATEDIFF(ang.jatuh_tempo, CURDATE()) AS selisih
     FROM angsuran ang
     JOIN pinjaman p ON p.id_pinjaman = ang.id_pinjaman
     JOIN anggota a ON a.id_anggota = p.id_anggota
     JOIN jenis_pinjaman jp ON jp.id_jenis_pinjaman = p.id_jenis_pinjaman
     WHERE ang.status <> 'Lunas' AND ang.jatuh_tempo <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
     ORDER BY ang.jatuh_tempo ASC
     LIMIT 4"
)->fetchAll();

function label_tempo(int $selisih): array
{
    if ($selisih < 0)  return ['Telat ' . abs($selisih) . ' hari', 'error'];
    if ($selisih === 0) return ['Hari ini', 'error'];
    if ($selisih === 1) return ['1 hari lagi', 'warning'];
    return [$selisih . ' hari lagi', 'neutral'];
}

include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/sidebar.php';
include __DIR__ . '/partials/header.php';
?>
    <main class="content">

      <div class="page-head">
        <div>
          <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="dashboard.php">KoperasiKu</a><span class="material-symbols-outlined">chevron_right</span><span>Dashboard</span>
          </nav>
          <h1 class="h1">Dashboard</h1>
          <p class="text-2 mt-1">Halo, <?= e(user()['nama_lengkap']) ?>. Ringkasan koperasi per <?= e(tgl_indo(date('Y-m-d'))) ?>.</p>
        </div>
        <div class="page-actions">
          <button class="btn btn--outline" data-print><span class="material-symbols-outlined">print</span>Cetak</button>
          <?php if (boleh_akses('simpanan')): ?>
            <a class="btn btn--primary" href="simpanan.php"><span class="material-symbols-outlined">add_circle</span>Catat Simpanan</a>
          <?php endif; ?>
        </div>
      </div>

      <!-- 4 stat card -->
      <section class="grid grid-4">
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Total Anggota</div><div class="stat__value"><?= number_format($anggota_aktif, 0, ',', '.') ?></div></div>
            <div class="stat__icon tone-primary"><span class="material-symbols-outlined">groups</span></div>
          </div>
          <div class="stat__foot"><b class="text-primary"><span class="material-symbols-outlined">arrow_upward</span>+<?= $anggota_baru ?></b>anggota baru bulan ini</div>
        </article>

        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Total Simpanan</div><div class="stat__value"><?= e(rupiah_singkat($total_simpanan)) ?></div></div>
            <div class="stat__icon tone-info"><span class="material-symbols-outlined">account_balance_wallet</span></div>
          </div>
          <div class="stat__foot">
            <b class="<?= $tumbuh >= 0 ? 'text-primary' : 'text-error' ?>">
              <span class="material-symbols-outlined"><?= $tumbuh >= 0 ? 'trending_up' : 'trending_down' ?></span><?= ($tumbuh >= 0 ? '+' : '') . number_format($tumbuh, 1, ',', '.') ?>%
            </b>dibanding bulan lalu
          </div>
        </article>

        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Pinjaman Aktif</div><div class="stat__value"><?= e(rupiah_singkat($pj['total'])) ?></div></div>
            <div class="stat__icon tone-secondary"><span class="material-symbols-outlined">payments</span></div>
          </div>
          <div class="stat__foot"><b class="text-success"><span class="material-symbols-outlined">check_circle</span><?= (int) $pj['n'] ?></b>pinjaman berjalan</div>
        </article>

        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Jatuh Tempo</div><div class="stat__value text-error"><?= (int) $jt['total'] ?></div></div>
            <div class="stat__icon tone-error"><span class="material-symbols-outlined">event_busy</span></div>
          </div>
          <div class="stat__foot"><b class="text-error"><span class="material-symbols-outlined">priority_high</span><?= (int) $jt['hari_ini'] ?></b>jatuh tempo hari ini</div>
        </article>
      </section>

      <!-- Grafik -->
      <section class="grid grid-8-4">
        <article class="card card--pad">
          <div class="mb-2">
            <h2 class="h2">Arus Kas: Masuk vs Keluar</h2>
            <p class="text-sm text-2">6 bulan terakhir (dalam jutaan rupiah)</p>
          </div>
          <div class="chart-box">
            <canvas id="chartKas" data-chart="<?= e(json_encode($kas_chart)) ?>" aria-label="Grafik kas masuk dan keluar" role="img"></canvas>
          </div>
          <div class="callout mt-2">
            <span class="flex items-center gap-1"><span class="material-symbols-outlined text-primary">savings</span>Surplus kas bulan ini</span>
            <span class="flex items-center gap-1">
              <b class="h3 <?= $surplus >= 0 ? 'text-primary' : 'text-error' ?>"><?= ($surplus >= 0 ? '+' : '-') . e(rupiah(abs($surplus))) ?></b>
              <span class="badge badge--<?= $surplus >= 0 ? 'success' : 'error' ?>"><?= $surplus >= 0 ? 'Aman' : 'Defisit' ?></span>
            </span>
          </div>
        </article>

        <article class="card card--pad">
          <h2 class="h2">Komposisi Simpanan</h2>
          <p class="text-sm text-2 mb-2">Struktur dana anggota</p>
          <div class="chart-box chart-box--donut">
            <canvas id="chartSimpanan" data-chart="<?= e(json_encode($donut)) ?>" aria-label="Donut komposisi simpanan" role="img"></canvas>
            <div class="donut-center"><span class="label-caps">Total</span><span class="h3"><?= e(rupiah_singkat($total_simpanan)) ?></span></div>
          </div>
          <div class="legend mt-2">
            <?php foreach ($komposisi as $i => $k):
                $persen = $total_simpanan > 0 ? $k['total'] / $total_simpanan * 100 : 0; ?>
              <div class="legend__row">
                <span class="flex items-center gap-1"><span class="swatch" style="background:<?= $warna[$i % count($warna)] ?>"></span>Simpanan <?= e($k['nama']) ?></span>
                <b><?= number_format($persen, 0) ?>%</b>
              </div>
            <?php endforeach; ?>
          </div>
        </article>
      </section>

      <!-- Tabel + jatuh tempo -->
      <section class="grid grid-8-4">
        <article class="card">
          <div class="card__head">
            <div>
              <h2 class="h2">Transaksi Terbaru</h2>
              <p class="text-sm text-2">Simpanan, pinjaman, dan angsuran terkini</p>
            </div>
          </div>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Tanggal</th><th>Anggota</th><th>Transaksi</th><th class="text-right">Nominal</th><th>Status</th></tr></thead>
              <tbody>
                <?php if (!$transaksi): ?>
                  <tr><td colspan="5"><div class="empty"><span class="material-symbols-outlined">receipt_long</span>Belum ada transaksi</div></td></tr>
                <?php endif; ?>
                <?php foreach ($transaksi as $t): ?>
                  <tr>
                    <td><?= e(tgl_indo($t['tanggal'])) ?></td>
                    <td>
                      <div class="cell-user">
                        <div class="avatar avatar--sm"><?= e(inisial($t['nama'])) ?></div>
                        <div><div class="fw-600"><?= e($t['nama']) ?></div><div class="text-sm text-2"><?= e($t['no_anggota']) ?></div></div>
                      </div>
                    </td>
                    <td><?= e($t['transaksi']) ?></td>
                    <td class="text-right fw-600"><?= e(rupiah($t['nominal'])) ?></td>
                    <td><?= badge_status($t['status']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="card__foot"><span>Menampilkan 5 transaksi terbaru</span></div>
        </article>

        <article class="card card--pad">
          <div class="flex justify-between items-center mb-2">
            <div>
              <h2 class="h2">Jatuh Tempo</h2>
              <p class="text-sm text-2">7 hari ke depan + yang telat</p>
            </div>
            <span class="badge badge--error"><?= (int) $jt['total'] ?> angsuran</span>
          </div>
          <div class="list-stack">
            <?php if (!$tempo): ?>
              <div class="empty"><span class="material-symbols-outlined">task_alt</span>Tidak ada angsuran jatuh tempo</div>
            <?php endif; ?>
            <?php foreach ($tempo as $x): [$teks, $tone] = label_tempo((int) $x['selisih']); ?>
              <div class="list-item<?= $x['selisih'] <= 0 ? ' urgent' : '' ?>">
                <div class="flex justify-between items-start">
                  <div>
                    <div class="fw-600"><?= e($x['nama']) ?></div>
                    <div class="text-sm text-2"><?= e($x['no_anggota']) ?> &middot; <?= e($x['jenis']) ?></div>
                  </div>
                  <span class="badge badge--<?= $tone ?>"><?= e($teks) ?></span>
                </div>
                <div class="flex justify-between">
                  <b class="<?= $x['selisih'] <= 0 ? 'text-error' : '' ?>"><?= e(rupiah($x['total'])) ?></b>
                  <span class="text-sm text-2"><?= e(tgl_indo($x['jatuh_tempo'])) ?></span>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
          <?php if (boleh_akses('angsuran')): ?>
            <a href="angsuran.php#tabTunggakan" class="btn btn--text btn--block mt-2"><span class="material-symbols-outlined">list_alt</span>Kelola jadwal penagihan</a>
          <?php endif; ?>
        </article>
      </section>

    </main>
<?php include __DIR__ . '/partials/footer.php'; ?>