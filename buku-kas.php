<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/kop_helpers.php';

/* Kunci modul bisa "buku-kas" atau "kas" tergantung isi tabel role_akses */
wajib_akses(boleh_akses('buku-kas') ? 'buku-kas' : 'kas');

$pdo     = db();
$halaman = 'buku-kas';
$judul   = 'Buku Kas';
$per_hal = 15;
$id_user = (int) (user()['id_user'] ?? 0);

/* Kategori yang boleh diinput manual. Simpanan, Angsuran, dan Pencairan dibuat otomatis oleh sistem. */
$kategori_manual = [
    'Masuk'  => ['Administrasi', 'Lainnya'],
    'Keluar' => ['Gaji', 'Operasional', 'Listrik', 'Lainnya'],
];
$net = "CASE WHEN jenis = 'Masuk' THEN nominal ELSE -nominal END";

/* ---------- Proses form (POST lalu redirect) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        set_flash('Sesi form tidak valid, coba lagi.', 'error');
        redirect('buku-kas.php');
    }
    $aksi = $_POST['aksi'] ?? '';

    try {
        if ($aksi === 'tambah') {
            $jenis    = $_POST['jenis'] ?? '';
            $kategori = $_POST['kategori'] ?? '';
            $nominal  = round((float) ($_POST['nominal'] ?? 0), 2);
            $tanggal  = trim($_POST['tanggal'] ?? '') ?: date('Y-m-d');
            $ket      = trim($_POST['keterangan'] ?? '');

            if (!isset($kategori_manual[$jenis]) || !in_array($kategori, $kategori_manual[$jenis], true)) {
                throw new InvalidArgumentException('Jenis atau kategori kas tidak valid.');
            }
            if ($nominal <= 0) {
                throw new InvalidArgumentException('Nominal harus lebih dari 0.');
            }
            if (!kp_valid_date($tanggal) || $tanggal > date('Y-m-d')) {
                throw new InvalidArgumentException('Tanggal tidak valid (tidak boleh melewati hari ini).');
            }
            if ($ket === '' || mb_strlen($ket) > 255) {
                throw new InvalidArgumentException('Keterangan wajib diisi (maksimal 255 karakter).');
            }

            if ($jenis === 'Keluar') {
                $saldo = (float) $pdo->query("SELECT COALESCE(SUM($net), 0) FROM kas")->fetchColumn();
                if ($nominal > $saldo) {
                    throw new InvalidArgumentException('Saldo kas tidak cukup. Saldo saat ini ' . rupiah($saldo) . '.');
                }
            }

            kp_posting_kas($pdo, $id_user, $tanggal, $jenis, $kategori, $nominal, $ket, '');
            set_flash('Kas ' . strtolower($jenis) . ' ' . rupiah($nominal) . ' (' . $kategori . ') berhasil dicatat.');
        } elseif ($aksi === 'hapus') {
            // Hanya catatan manual yang boleh dihapus. Catatan otomatis harus dikoreksi dari modul asalnya.
            $st = $pdo->prepare("DELETE FROM kas WHERE id_kas = ? AND (sumber_ref IS NULL OR sumber_ref = '')");
            $st->execute([(int) ($_POST['id'] ?? 0)]);
            if ($st->rowCount() === 0) {
                throw new InvalidArgumentException('Catatan otomatis dari modul lain tidak bisa dihapus di sini.');
            }
            set_flash('Catatan kas dihapus.');
        }
    } catch (InvalidArgumentException $e) {
        set_flash($e->getMessage(), 'error');
    } catch (PDOException $e) {
        set_flash('Gagal menyimpan catatan kas.', 'error');
    }
    redirect('buku-kas.php');
}

/* ---------- Filter ---------- */
$q     = trim($_GET['q'] ?? '');
$f_jenis = in_array($_GET['jenis'] ?? '', ['Masuk', 'Keluar'], true) ? $_GET['jenis'] : '';
$dari   = kp_valid_date($_GET['dari'] ?? '') ? $_GET['dari'] : '';
$sampai = kp_valid_date($_GET['sampai'] ?? '') ? $_GET['sampai'] : '';

$w = ['1=1'];
$p = [];
if ($q !== '') { $w[] = '(keterangan LIKE ? OR no_bukti LIKE ? OR kategori LIKE ?)'; array_push($p, '%' . $q . '%', '%' . $q . '%', '%' . $q . '%'); }
if ($f_jenis !== '') { $w[] = 'jenis = ?'; $p[] = $f_jenis; }
if ($dari !== '')    { $w[] = 'tanggal >= ?'; $p[] = $dari; }
if ($sampai !== '')  { $w[] = 'tanggal <= ?'; $p[] = $sampai; }
$where = implode(' AND ', $w);

/* ---------- Ringkasan ---------- */
// Total masuk/keluar mengikuti rentang tanggal (jenis dan pencarian tidak memengaruhi kartu)
$wk = ['1=1']; $pk = [];
if ($dari !== '')   { $wk[] = 'tanggal >= ?'; $pk[] = $dari; }
if ($sampai !== '') { $wk[] = 'tanggal <= ?'; $pk[] = $sampai; }
$st = $pdo->prepare(
    "SELECT COALESCE(SUM(CASE WHEN jenis = 'Masuk' THEN nominal END), 0) AS masuk,
            COALESCE(SUM(CASE WHEN jenis = 'Keluar' THEN nominal END), 0) AS keluar
     FROM kas WHERE " . implode(' AND ', $wk)
);
$st->execute($pk);
$ring = $st->fetch();

// Saldo awal = sebelum tanggal "dari"; saldo akhir = sampai tanggal "sampai"
$saldo_awal = 0.0;
if ($dari !== '') {
    $st = $pdo->prepare("SELECT COALESCE(SUM($net), 0) FROM kas WHERE tanggal < ?");
    $st->execute([$dari]);
    $saldo_awal = (float) $st->fetchColumn();
}
$saldo_akhir = $saldo_awal + (float) $ring['masuk'] - (float) $ring['keluar'];

/* ---------- Daftar buku kas ---------- */
$h = $pdo->prepare("SELECT COUNT(*) FROM kas WHERE $where");
$h->execute($p);
$total = (int) $h->fetchColumn();
[$page, $offset] = kp_paginate($total, $per_hal);

// Saldo berjalan dihitung global (urut tanggal, lalu id), jadi tetap benar saat difilter
$h = $pdo->prepare(
    "SELECT k.*, u.nama_lengkap AS petugas,
            (SELECT COALESCE(SUM(CASE WHEN k2.jenis = 'Masuk' THEN k2.nominal ELSE -k2.nominal END), 0)
             FROM kas k2
             WHERE k2.tanggal < k.tanggal OR (k2.tanggal = k.tanggal AND k2.id_kas <= k.id_kas)) AS saldo
     FROM (SELECT * FROM kas WHERE $where ORDER BY tanggal DESC, id_kas DESC
           LIMIT " . (int) $per_hal . ' OFFSET ' . (int) $offset . ") k
     LEFT JOIN users u ON u.id_user = k.id_user
     ORDER BY k.tanggal DESC, k.id_kas DESC"
);
$h->execute($p);
$daftar = $h->fetchAll();

$ada_filter = $q !== '' || $f_jenis !== '' || $dari !== '' || $sampai !== '';
$periode = ($dari || $sampai)
    ? ($dari ? tgl_indo($dari) : 'awal') . ' s.d. ' . ($sampai ? tgl_indo($sampai) : 'sekarang')
    : 'Semua periode';

include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/sidebar.php';
include __DIR__ . '/partials/header.php';
?>
    <main class="content">

      <div class="page-head">
        <div>
          <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="dashboard.php">KoperasiKu</a><span class="material-symbols-outlined">chevron_right</span><span>Buku Kas</span>
          </nav>
          <h1 class="h1">Buku Kas</h1>
          <p class="text-2 mt-1">Seluruh arus kas koperasi. Simpanan, angsuran, dan pencairan tercatat otomatis.</p>
        </div>
        <div class="page-actions">
          <button class="btn btn--outline" data-print><span class="material-symbols-outlined">print</span>Cetak</button>
          <button class="btn btn--outline" data-modal-open="modalKas" data-jenis="Keluar"><span class="material-symbols-outlined">remove</span>Kas Keluar</button>
          <button class="btn btn--primary" data-modal-open="modalKas" data-jenis="Masuk"><span class="material-symbols-outlined">add</span>Kas Masuk</button>
        </div>
      </div>

      <!-- Ringkasan -->
      <section class="grid grid-3" style="grid-template-columns:repeat(auto-fit,minmax(240px,1fr))">
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Total Kas Masuk</div><div class="stat__value text-success"><?= e(rupiah_singkat($ring['masuk'])) ?></div></div>
            <div class="stat__icon tone-primary"><span class="material-symbols-outlined">south_west</span></div>
          </div>
          <div class="stat__foot"><?= e($periode) ?></div>
        </article>
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Total Kas Keluar</div><div class="stat__value text-error"><?= e(rupiah_singkat($ring['keluar'])) ?></div></div>
            <div class="stat__icon tone-error"><span class="material-symbols-outlined">north_east</span></div>
          </div>
          <div class="stat__foot"><?= e($periode) ?></div>
        </article>
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Saldo Akhir</div><div class="stat__value text-primary"><?= e(rupiah_singkat($saldo_akhir)) ?></div></div>
            <div class="stat__icon tone-info"><span class="material-symbols-outlined">account_balance</span></div>
          </div>
          <div class="stat__foot"><?= $dari !== '' ? 'Saldo awal ' . e(rupiah($saldo_awal)) : e(rupiah($saldo_akhir)) ?></div>
        </article>
      </section>

      <!-- Ledger -->
      <section class="card">
        <form class="toolbar" method="get">
          <div class="search"><span class="material-symbols-outlined">search</span>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari no. bukti, keterangan, atau kategori...">
          </div>
          <select class="select" name="jenis" aria-label="Filter jenis kas">
            <option value="">Masuk &amp; Keluar</option>
            <option value="Masuk" <?= $f_jenis === 'Masuk' ? 'selected' : '' ?>>Kas Masuk</option>
            <option value="Keluar" <?= $f_jenis === 'Keluar' ? 'selected' : '' ?>>Kas Keluar</option>
          </select>
          <input class="input" type="date" name="dari" value="<?= e($dari) ?>" aria-label="Dari tanggal" title="Dari tanggal">
          <input class="input" type="date" name="sampai" value="<?= e($sampai) ?>" aria-label="Sampai tanggal" title="Sampai tanggal">
          <button class="btn btn--outline" type="submit"><span class="material-symbols-outlined">filter_alt</span>Terapkan</button>
          <?php if ($ada_filter): ?>
            <a class="btn btn--text" href="buku-kas.php"><span class="material-symbols-outlined">close</span>Reset</a>
          <?php endif; ?>
        </form>

        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr><th>Tanggal</th><th>No. Bukti</th><th>Keterangan</th><th>Kategori</th><th class="text-right">Debit (Masuk)</th><th class="text-right">Kredit (Keluar)</th><th class="text-right">Saldo</th><th class="text-right">Aksi</th></tr>
            </thead>
            <tbody>
              <?php if (!$daftar): ?>
                <tr><td colspan="8"><div class="empty"><span class="material-symbols-outlined">menu_book</span>Belum ada catatan kas</div></td></tr>
              <?php endif; ?>
              <?php foreach ($daftar as $k):
                  $masuk  = $k['jenis'] === 'Masuk';
                  $manual = ($k['sumber_ref'] ?? '') === ''; ?>
                <tr>
                  <td class="nowrap"><?= e(tgl_indo($k['tanggal'])) ?></td>
                  <td class="nowrap"><span class="badge badge--neutral"><?= e($k['no_bukti']) ?></span></td>
                  <td><?= e($k['keterangan']) ?><div class="text-sm text-2"><?= e($k['petugas'] ?: '-') ?></div></td>
                  <td><span class="badge badge--<?= $masuk ? 'success' : 'warning' ?>"><?= e($k['kategori']) ?></span></td>
                  <td class="text-right nowrap fw-600 text-success"><?= $masuk ? e(rupiah($k['nominal'])) : '' ?></td>
                  <td class="text-right nowrap fw-600 text-error"><?= !$masuk ? e(rupiah($k['nominal'])) : '' ?></td>
                  <td class="text-right nowrap fw-600"><?= e(rupiah($k['saldo'])) ?></td>
                  <td>
                    <div class="actions">
                      <?php if ($manual): ?>
                        <form method="post" onsubmit="return confirm(<?= e(json_encode('Hapus catatan ' . $k['no_bukti'] . ' (' . rupiah($k['nominal']) . ')?')) ?>)">
                          <?= csrf_field() ?>
                          <input type="hidden" name="aksi" value="hapus">
                          <input type="hidden" name="id" value="<?= (int) $k['id_kas'] ?>">
                          <button class="btn btn--icon" title="Hapus" aria-label="Hapus <?= e($k['no_bukti']) ?>"><span class="material-symbols-outlined text-error">delete</span></button>
                        </form>
                      <?php else: ?>
                        <span class="material-symbols-outlined text-2" title="Otomatis dari modul <?= e(strtolower(strtok($k['sumber_ref'], ':'))) ?>">link</span>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?= kp_pagination($total, $page, $per_hal, 'catatan') ?>
      </section>

      <!-- Modal: Kas Masuk / Keluar -->
      <div class="overlay" id="modalKas" role="dialog" aria-modal="true" aria-labelledby="modalKasTitle">
        <form class="modal" method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="tambah">
          <div class="modal__head">
            <div class="ico"><span class="material-symbols-outlined">menu_book</span></div>
            <div class="grow"><h2 class="h3" id="modalKasTitle">Kas Masuk</h2><p class="text-sm text-2">Pencatatan manual di luar simpanan dan angsuran</p></div>
            <button type="button" class="btn btn--icon" data-close aria-label="Tutup"><span class="material-symbols-outlined">close</span></button>
          </div>
          <div class="modal__body">
            <div class="form-grid">
              <div class="field"><label for="kasJenis">Jenis <span class="req">*</span></label>
                <select class="select" id="kasJenis" name="jenis" required><option value="Masuk">Kas Masuk</option><option value="Keluar">Kas Keluar</option></select>
              </div>
              <div class="field"><label for="kasKategori">Kategori <span class="req">*</span></label>
                <select class="select" id="kasKategori" name="kategori" required></select>
              </div>
              <div class="field"><label for="kasTanggal">Tanggal <span class="req">*</span></label><input class="input" id="kasTanggal" type="date" name="tanggal" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required></div>
              <div class="field"><label for="kasNominal">Nominal <span class="req">*</span></label>
                <div class="input-icon"><span class="prefix">Rp</span><input class="input" id="kasNominal" type="number" name="nominal" min="1" step="1000" placeholder="0" required></div>
              </div>
              <div class="field full"><label for="kasKet">Keterangan <span class="req">*</span></label><textarea class="textarea" id="kasKet" name="keterangan" maxlength="255" placeholder="Contoh: Pembayaran listrik Oktober" required></textarea></div>
            </div>
          </div>
          <div class="modal__foot">
            <button type="button" class="btn btn--text" data-close>Batal</button>
            <button type="submit" class="btn btn--primary"><span class="material-symbols-outlined">check</span>Simpan</button>
          </div>
        </form>
      </div>

    </main>

<script>
(function () {
  var kategori = <?= json_encode($kategori_manual) ?>;
  var elJ = document.getElementById('kasJenis'), elK = document.getElementById('kasKategori'),
      judul = document.getElementById('modalKasTitle');

  function isiKategori() {
    elK.innerHTML = '';
    (kategori[elJ.value] || []).forEach(function (k) {
      var o = document.createElement('option'); o.value = k; o.textContent = k; elK.appendChild(o);
    });
    judul.textContent = 'Kas ' + elJ.value;
  }
  elJ.addEventListener('change', isiKategori);
  isiKategori();

  // Ditunda sedikit agar berjalan setelah modal terbuka
  document.querySelectorAll('[data-jenis]').forEach(function (b) {
    b.addEventListener('click', function () {
      setTimeout(function () { elJ.value = b.dataset.jenis; isiKategori(); }, 30);
    });
  });
})();
</script>
<?php include __DIR__ . '/partials/footer.php'; ?>