<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/kop_helpers.php';
wajib_akses('simpanan');

$pdo     = db();
$halaman = 'simpanan';
$judul   = 'Simpanan';
$per_hal = 10;
$id_user = (int) (user()['id_user'] ?? 0);

$ekspresi_saldo = "CASE WHEN tipe = 'Setoran' THEN nominal ELSE -nominal END";

/* ---------- Proses transaksi (POST lalu redirect) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        set_flash('Sesi form tidak valid, coba lagi.', 'error');
        redirect('simpanan.php');
    }

    if (($_POST['aksi'] ?? '') === 'transaksi') {
        try {
            $id_anggota = (int) ($_POST['id_anggota'] ?? 0);
            $id_jenis   = (int) ($_POST['id_jenis_simpanan'] ?? 0);
            $tipe       = $_POST['tipe'] ?? '';
            $nominal    = round((float) ($_POST['nominal'] ?? 0), 2);
            $tanggal    = trim($_POST['tanggal'] ?? '') ?: date('Y-m-d');
            $ket        = trim($_POST['keterangan'] ?? '');

            if (!in_array($tipe, ['Setoran', 'Penarikan'], true)) {
                throw new InvalidArgumentException('Jenis transaksi tidak valid.');
            }
            if ($nominal <= 0) {
                throw new InvalidArgumentException('Nominal harus lebih dari 0.');
            }
            if (!kp_valid_date($tanggal) || $tanggal > date('Y-m-d')) {
                throw new InvalidArgumentException('Tanggal tidak valid (tidak boleh melewati hari ini).');
            }
            if (mb_strlen($ket) > 255) {
                throw new InvalidArgumentException('Keterangan maksimal 255 karakter.');
            }

            $pdo->beginTransaction();
            try {
                // Kunci baris anggota supaya dua transaksi bersamaan tidak membuat saldo salah
                $st = $pdo->prepare('SELECT id_anggota, nama, status FROM anggota WHERE id_anggota = ? FOR UPDATE');
                $st->execute([$id_anggota]);
                $anggota = $st->fetch();
                if (!$anggota || $anggota['status'] !== 'Aktif') {
                    throw new InvalidArgumentException('Anggota tidak ditemukan atau berstatus nonaktif.');
                }

                $st = $pdo->prepare('SELECT * FROM jenis_simpanan WHERE id_jenis_simpanan = ? AND aktif = 1');
                $st->execute([$id_jenis]);
                $jenis = $st->fetch();
                if (!$jenis) {
                    throw new InvalidArgumentException('Jenis simpanan tidak ditemukan atau nonaktif.');
                }

                $st = $pdo->prepare("SELECT COALESCE(SUM($ekspresi_saldo), 0) FROM transaksi_simpanan WHERE id_anggota = ? AND id_jenis_simpanan = ?");
                $st->execute([$id_anggota, $id_jenis]);
                $saldo = (float) $st->fetchColumn();

                if ($tipe === 'Setoran') {
                    if ($nominal < (float) $jenis['nominal_minimum']) {
                        throw new InvalidArgumentException('Setoran Simpanan ' . $jenis['nama'] . ' minimal ' . rupiah($jenis['nominal_minimum']) . '.');
                    }
                    $saldo_baru = $saldo + $nominal;
                } else {
                    if (!$jenis['bisa_ditarik']) {
                        throw new InvalidArgumentException('Simpanan ' . $jenis['nama'] . ' tidak bisa ditarik.');
                    }
                    if ($nominal > $saldo) {
                        throw new InvalidArgumentException('Saldo tidak cukup. Saldo Simpanan ' . $jenis['nama'] . ' saat ini ' . rupiah($saldo) . '.');
                    }
                    $saldo_baru = $saldo - $nominal;
                }

                if ($ket === '') {
                    $ket = $tipe . ' Simpanan ' . $jenis['nama'];
                }

                $pdo->prepare(
                    'INSERT INTO transaksi_simpanan (id_anggota, id_jenis_simpanan, id_user, tanggal, tipe, nominal, saldo, keterangan)
                     VALUES (?,?,?,?,?,?,?,?)'
                )->execute([$id_anggota, $id_jenis, $id_user, $tanggal, $tipe, $nominal, $saldo_baru, $ket]);
                $id_trx = (int) $pdo->lastInsertId();

                kp_posting_kas(
                    $pdo, $id_user, $tanggal,
                    $tipe === 'Setoran' ? 'Masuk' : 'Keluar', 'Simpanan', $nominal,
                    $ket . ' - ' . $anggota['nama'], 'SIMPANAN:' . $id_trx
                );

                $pdo->commit();
                set_flash($tipe . ' ' . rupiah($nominal) . ' dari ' . $anggota['nama'] . ' berhasil dicatat.');
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $t;
            }
        } catch (InvalidArgumentException $e) {
            set_flash($e->getMessage(), 'error');
        } catch (PDOException $e) {
            set_flash('Gagal mencatat transaksi simpanan.', 'error');
        }
    }
    redirect('simpanan.php');
}

/* ---------- Data pendukung ---------- */
$jenis_semua = $pdo->query('SELECT * FROM jenis_simpanan ORDER BY id_jenis_simpanan')->fetchAll();
$jenis_aktif = array_values(array_filter($jenis_semua, fn($j) => $j['aktif']));
$anggota_aktif = $pdo->query("SELECT id_anggota, no_anggota, nama FROM anggota WHERE status = 'Aktif' ORDER BY nama")->fetchAll();

// Total saldo per jenis (untuk kartu ringkasan)
$total_jenis = [];
foreach ($pdo->query("SELECT id_jenis_simpanan, COALESCE(SUM($ekspresi_saldo), 0) AS total FROM transaksi_simpanan GROUP BY id_jenis_simpanan") as $r) {
    $total_jenis[(int) $r['id_jenis_simpanan']] = (float) $r['total'];
}
$total_semua = array_sum($total_jenis);

// Peta saldo anggota x jenis (untuk petunjuk saldo di form)
$peta_saldo = [];
foreach ($pdo->query("SELECT id_anggota, id_jenis_simpanan, SUM($ekspresi_saldo) AS saldo FROM transaksi_simpanan GROUP BY id_anggota, id_jenis_simpanan") as $r) {
    $peta_saldo[$r['id_anggota'] . '-' . $r['id_jenis_simpanan']] = (float) $r['saldo'];
}

/* ---------- Filter + daftar transaksi ---------- */
$f_jenis = (int) ($_GET['jenis'] ?? 0);
if (!in_array($f_jenis, array_map('intval', array_column($jenis_semua, 'id_jenis_simpanan')), true)) $f_jenis = 0;

$w = ['1=1'];
$p = [];
if ($f_jenis) { $w[] = 'ts.id_jenis_simpanan = ?'; $p[] = $f_jenis; }
$q = trim($_GET['q'] ?? '');
if ($q !== '') {
    $w[] = '(a.nama LIKE ? OR a.no_anggota LIKE ?)';
    $p[] = '%' . $q . '%';
    $p[] = '%' . $q . '%';
}
if (in_array($_GET['tipe'] ?? '', ['Setoran', 'Penarikan'], true)) { $w[] = 'ts.tipe = ?'; $p[] = $_GET['tipe']; }
if (kp_valid_date($_GET['dari'] ?? ''))   { $w[] = 'ts.tanggal >= ?'; $p[] = $_GET['dari']; }
if (kp_valid_date($_GET['sampai'] ?? '')) { $w[] = 'ts.tanggal <= ?'; $p[] = $_GET['sampai']; }
$where = implode(' AND ', $w);

$dasar = 'FROM transaksi_simpanan ts
          JOIN anggota a ON a.id_anggota = ts.id_anggota
          JOIN jenis_simpanan js ON js.id_jenis_simpanan = ts.id_jenis_simpanan
          LEFT JOIN users u ON u.id_user = ts.id_user';

$hitung = $pdo->prepare("SELECT COUNT(*) $dasar WHERE $where");
$hitung->execute($p);
$total = (int) $hitung->fetchColumn();
[$page, $offset] = kp_paginate($total, $per_hal);

$st = $pdo->prepare(
    "SELECT ts.*, a.no_anggota, a.nama, js.nama AS jenis, u.nama_lengkap AS petugas
     $dasar WHERE $where
     ORDER BY ts.tanggal DESC, ts.id_simpanan DESC
     LIMIT " . (int) $per_hal . ' OFFSET ' . (int) $offset
);
$st->execute($p);
$daftar = $st->fetchAll();

$ada_filter = $q !== '' || ($_GET['tipe'] ?? '') !== '' || ($_GET['dari'] ?? '') !== '' || ($_GET['sampai'] ?? '') !== '';
$ikon_jenis = ['savings', 'event_repeat', 'volunteer_activism', 'account_balance'];
$tone_jenis = ['tone-primary', 'tone-info', 'tone-secondary', 'tone-error'];

include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/sidebar.php';
include __DIR__ . '/partials/header.php';
?>
    <main class="content">

      <div class="page-head">
        <div>
          <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="dashboard.php">KoperasiKu</a><span class="material-symbols-outlined">chevron_right</span><span>Simpanan</span>
          </nav>
          <h1 class="h1">Simpanan</h1>
          <p class="text-2 mt-1">Catat setoran dan penarikan simpanan anggota.</p>
        </div>
        <div class="page-actions">
          <button class="btn btn--outline" data-print><span class="material-symbols-outlined">print</span>Cetak</button>
          <button class="btn btn--outline" data-modal-open="modalTransaksi" data-tipe="Penarikan"><span class="material-symbols-outlined">south_west</span>Penarikan</button>
          <button class="btn btn--primary" data-modal-open="modalTransaksi" data-tipe="Setoran"><span class="material-symbols-outlined">north_east</span>Setoran</button>
        </div>
      </div>

      <!-- Ringkasan -->
      <section class="grid grid-4">
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Total Simpanan</div><div class="stat__value"><?= e(rupiah_singkat($total_semua)) ?></div></div>
            <div class="stat__icon tone-primary"><span class="material-symbols-outlined">account_balance_wallet</span></div>
          </div>
          <div class="stat__foot"><?= e(rupiah($total_semua)) ?></div>
        </article>
        <?php foreach (array_slice($jenis_semua, 0, 3) as $i => $j): ?>
          <article class="card card--hover stat">
            <div class="stat__top">
              <div><div class="label-caps">Simpanan <?= e($j['nama']) ?></div><div class="stat__value"><?= e(rupiah_singkat($total_jenis[(int) $j['id_jenis_simpanan']] ?? 0)) ?></div></div>
              <div class="stat__icon <?= $tone_jenis[($i + 1) % 4] ?>"><span class="material-symbols-outlined"><?= $ikon_jenis[($i + 1) % 4] ?></span></div>
            </div>
            <div class="stat__foot"><?= e(rupiah($total_jenis[(int) $j['id_jenis_simpanan']] ?? 0)) ?></div>
          </article>
        <?php endforeach; ?>
      </section>

      <!-- Tab jenis + tabel -->
      <section>
        <div class="tabs">
          <a class="tab<?= $f_jenis === 0 ? ' active' : '' ?>" style="text-decoration:none" href="<?= e(kp_url(['jenis' => null, 'page' => null])) ?>">Semua</a>
          <?php foreach ($jenis_semua as $j): ?>
            <a class="tab<?= $f_jenis === (int) $j['id_jenis_simpanan'] ? ' active' : '' ?>" style="text-decoration:none"
               href="<?= e(kp_url(['jenis' => $j['id_jenis_simpanan'], 'page' => null])) ?>"><?= e($j['nama']) ?></a>
          <?php endforeach; ?>
        </div>

        <div class="card" style="border-radius:0 0 12px 12px">
          <form class="toolbar" method="get">
            <?php if ($f_jenis): ?><input type="hidden" name="jenis" value="<?= $f_jenis ?>"><?php endif; ?>
            <div class="search"><span class="material-symbols-outlined">search</span>
              <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama atau no. anggota...">
            </div>
            <select class="select" name="tipe" aria-label="Filter jenis transaksi">
              <option value="">Semua Transaksi</option>
              <option value="Setoran" <?= ($_GET['tipe'] ?? '') === 'Setoran' ? 'selected' : '' ?>>Setoran</option>
              <option value="Penarikan" <?= ($_GET['tipe'] ?? '') === 'Penarikan' ? 'selected' : '' ?>>Penarikan</option>
            </select>
            <input class="input" type="date" name="dari" value="<?= e($_GET['dari'] ?? '') ?>" aria-label="Dari tanggal" title="Dari tanggal">
            <input class="input" type="date" name="sampai" value="<?= e($_GET['sampai'] ?? '') ?>" aria-label="Sampai tanggal" title="Sampai tanggal">
            <button class="btn btn--outline" type="submit"><span class="material-symbols-outlined">filter_alt</span>Terapkan</button>
            <?php if ($ada_filter): ?>
              <a class="btn btn--text" href="<?= e(kp_url(['q' => null, 'tipe' => null, 'dari' => null, 'sampai' => null, 'page' => null])) ?>"><span class="material-symbols-outlined">close</span>Reset</a>
            <?php endif; ?>
          </form>

          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Tanggal</th><th>Anggota</th><th>Jenis</th><th>Transaksi</th><th class="text-right">Nominal</th><th class="text-right">Saldo</th><th>Petugas</th></tr></thead>
              <tbody>
                <?php if (!$daftar): ?>
                  <tr><td colspan="7"><div class="empty"><span class="material-symbols-outlined">receipt_long</span>Belum ada transaksi simpanan</div></td></tr>
                <?php endif; ?>
                <?php foreach ($daftar as $t): $masuk = $t['tipe'] === 'Setoran'; ?>
                  <tr>
                    <td class="nowrap"><?= e(tgl_indo($t['tanggal'])) ?></td>
                    <td>
                      <div class="cell-user">
                        <div class="avatar avatar--sm"><?= e(inisial($t['nama'])) ?></div>
                        <div><div class="fw-600"><?= e($t['nama']) ?></div><div class="text-sm text-2"><?= e($t['no_anggota']) ?></div></div>
                      </div>
                    </td>
                    <td><span class="badge badge--primary"><?= e($t['jenis']) ?></span></td>
                    <td><span class="badge badge--<?= $masuk ? 'success' : 'warning' ?>"><?= e($t['tipe']) ?></span></td>
                    <td class="text-right fw-600 nowrap <?= $masuk ? 'text-success' : 'text-error' ?>"><?= $masuk ? '+' : '-' ?><?= e(rupiah($t['nominal'])) ?></td>
                    <td class="text-right nowrap"><?= e(rupiah($t['saldo'])) ?></td>
                    <td class="nowrap"><?= e($t['petugas'] ?: '-') ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?= kp_pagination($total, $page, $per_hal, 'transaksi') ?>
        </div>
      </section>

      <!-- Modal: Setoran / Penarikan -->
      <div class="overlay" id="modalTransaksi" role="dialog" aria-modal="true" aria-labelledby="modalTransaksiTitle">
        <form class="modal" method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="transaksi">
          <div class="modal__head">
            <div class="ico"><span class="material-symbols-outlined">savings</span></div>
            <div class="grow"><h2 class="h3" id="modalTransaksiTitle">Setoran Simpanan</h2><p class="text-sm text-2">Transaksi otomatis tercatat di Buku Kas</p></div>
            <button type="button" class="btn btn--icon" data-close aria-label="Tutup"><span class="material-symbols-outlined">close</span></button>
          </div>
          <div class="modal__body">
            <div class="form-grid">
              <div class="field full"><label for="trxAnggota">Anggota <span class="req">*</span></label>
                <select class="select" id="trxAnggota" name="id_anggota" required>
                  <option value="">Pilih anggota</option>
                  <?php foreach ($anggota_aktif as $a): ?>
                    <option value="<?= (int) $a['id_anggota'] ?>"><?= e($a['no_anggota'] . ' - ' . $a['nama']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field"><label for="trxJenis">Jenis Simpanan <span class="req">*</span></label>
                <select class="select" id="trxJenis" name="id_jenis_simpanan" required>
                  <option value="">Pilih jenis</option>
                  <?php foreach ($jenis_aktif as $j): ?>
                    <option value="<?= (int) $j['id_jenis_simpanan'] ?>" data-min="<?= (float) $j['nominal_minimum'] ?>" data-tarik="<?= (int) $j['bisa_ditarik'] ?>"><?= e($j['nama']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field"><label for="trxTipe">Transaksi <span class="req">*</span></label>
                <select class="select" id="trxTipe" name="tipe" required><option value="Setoran">Setoran</option><option value="Penarikan">Penarikan</option></select>
              </div>
              <div class="field full"><label for="trxNominal">Nominal <span class="req">*</span></label>
                <div class="input-icon"><span class="prefix">Rp</span><input class="input" id="trxNominal" type="number" name="nominal" min="1" step="1000" placeholder="0" required></div>
                <span class="field__hint" id="trxHint">Pilih anggota dan jenis simpanan untuk melihat saldo.</span>
              </div>
              <div class="field"><label for="trxTanggal">Tanggal <span class="req">*</span></label><input class="input" id="trxTanggal" type="date" name="tanggal" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required></div>
              <div class="field full"><label for="trxKet">Keterangan</label><textarea class="textarea" id="trxKet" name="keterangan" maxlength="255" placeholder="Opsional"></textarea></div>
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
  var saldo = <?= json_encode($peta_saldo, JSON_FORCE_OBJECT) ?>;
  var rp = function (n) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(n); };
  var elA = document.getElementById('trxAnggota'), elJ = document.getElementById('trxJenis'),
      elT = document.getElementById('trxTipe'), hint = document.getElementById('trxHint'),
      judul = document.getElementById('modalTransaksiTitle');

  function perbarui() {
    judul.textContent = elT.value + ' Simpanan';
    var o = elJ.selectedOptions[0];
    if (!elA.value || !elJ.value || !o) { hint.textContent = 'Pilih anggota dan jenis simpanan untuk melihat saldo.'; return; }
    var s = saldo[elA.value + '-' + elJ.value] || 0;
    if (elT.value === 'Penarikan') {
      hint.textContent = o.dataset.tarik === '1' ? 'Saldo saat ini ' + rp(s) + '. Penarikan tidak boleh melebihi saldo.'
                                                  : 'Simpanan ' + o.textContent + ' tidak bisa ditarik.';
    } else {
      var m = parseFloat(o.dataset.min) || 0;
      hint.textContent = 'Saldo saat ini ' + rp(s) + (m > 0 ? '. Setoran minimal ' + rp(m) + '.' : '.');
    }
  }
  [elA, elJ, elT].forEach(function (el) { el.addEventListener('change', perbarui); });

  // Tombol Setoran / Penarikan mengisi jenis transaksi. Ditunda sedikit agar setelah modal terbuka.
  document.querySelectorAll('[data-tipe]').forEach(function (b) {
    b.addEventListener('click', function () {
      setTimeout(function () { elT.value = b.dataset.tipe; perbarui(); }, 30);
    });
  });
})();
</script>
<?php include __DIR__ . '/partials/footer.php'; ?>