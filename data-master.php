<?php
require_once __DIR__ . '/includes/auth.php';
wajib_akses('data-master');

$pdo     = db();
$halaman = 'data-master';
$judul   = 'Data Master';

/* ---------- Proses form (POST lalu redirect) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        set_flash('Sesi form tidak valid, coba lagi.', 'error');
        redirect('data-master.php');
    }
    $aksi = $_POST['aksi'] ?? '';
    $tab  = str_contains($aksi, 'pinjaman') ? 'tabPinjaman' : 'tabSimpanan';

    try {
        if ($aksi === 'simpan_simpanan') {
            $id    = (int) ($_POST['id'] ?? 0);
            $kode  = strtoupper(trim($_POST['kode'] ?? ''));
            $nama  = trim($_POST['nama'] ?? '');
            $min   = max(0, (float) ($_POST['nominal_minimum'] ?? 0));
            $tarik = isset($_POST['bisa_ditarik']) ? 1 : 0;
            $aktif = isset($_POST['aktif']) ? 1 : 0;
            if ($kode === '' || $nama === '' || strlen($kode) > 10) {
                throw new InvalidArgumentException('Kode dan nama wajib diisi (kode maksimal 10 karakter).');
            }
            if ($id > 0) {
                $pdo->prepare('UPDATE jenis_simpanan SET kode=?, nama=?, nominal_minimum=?, bisa_ditarik=?, aktif=? WHERE id_jenis_simpanan=?')
                    ->execute([$kode, $nama, $min, $tarik, $aktif, $id]);
                set_flash('Jenis simpanan diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO jenis_simpanan (kode, nama, nominal_minimum, bisa_ditarik, aktif) VALUES (?,?,?,?,?)')
                    ->execute([$kode, $nama, $min, $tarik, $aktif]);
                set_flash('Jenis simpanan ditambahkan.');
            }
        } elseif ($aksi === 'simpan_pinjaman') {
            $id     = (int) ($_POST['id'] ?? 0);
            $nama   = trim($_POST['nama'] ?? '');
            $bunga  = (float) ($_POST['bunga_per_tahun'] ?? 0);
            $tenor  = (int) ($_POST['tenor_maks_bulan'] ?? 0);
            $plafon = (float) ($_POST['plafon_maks'] ?? 0);
            $aktif  = isset($_POST['aktif']) ? 1 : 0;
            if ($nama === '' || $bunga < 0 || $bunga > 100 || $tenor < 1 || $plafon < 0) {
                throw new InvalidArgumentException('Data pinjaman belum valid, cek lagi isiannya.');
            }
            if ($id > 0) {
                $pdo->prepare('UPDATE jenis_pinjaman SET nama=?, bunga_per_tahun=?, tenor_maks_bulan=?, plafon_maks=?, aktif=? WHERE id_jenis_pinjaman=?')
                    ->execute([$nama, $bunga, $tenor, $plafon, $aktif, $id]);
                set_flash('Jenis pinjaman diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO jenis_pinjaman (nama, bunga_per_tahun, tenor_maks_bulan, plafon_maks, aktif) VALUES (?,?,?,?,?)')
                    ->execute([$nama, $bunga, $tenor, $plafon, $aktif]);
                set_flash('Jenis pinjaman ditambahkan.');
            }
        } elseif ($aksi === 'toggle_simpanan') {
            $pdo->prepare('UPDATE jenis_simpanan SET aktif = 1 - aktif WHERE id_jenis_simpanan = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            set_flash('Status jenis simpanan diubah.');
        } elseif ($aksi === 'toggle_pinjaman') {
            $pdo->prepare('UPDATE jenis_pinjaman SET aktif = 1 - aktif WHERE id_jenis_pinjaman = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            set_flash('Status jenis pinjaman diubah.');
        }
    } catch (InvalidArgumentException $e) {
        set_flash($e->getMessage(), 'error');
    } catch (PDOException $e) {
        set_flash($e->getCode() === '23000' ? 'Kode sudah dipakai jenis simpanan lain.' : 'Gagal menyimpan data.', 'error');
    }
    redirect('data-master.php#' . $tab);
}

/* ---------- Ambil data ---------- */
$simpanan = $pdo->query('SELECT * FROM jenis_simpanan ORDER BY id_jenis_simpanan')->fetchAll();
$pinjaman = $pdo->query('SELECT * FROM jenis_pinjaman ORDER BY id_jenis_pinjaman')->fetchAll();

include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/sidebar.php';
include __DIR__ . '/partials/header.php';
?>
    <main class="content">

      <div class="page-head">
        <div>
          <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="dashboard.php">KoperasiKu</a><span class="material-symbols-outlined">chevron_right</span><span>Data Master</span>
          </nav>
          <h1 class="h1">Data Master</h1>
          <p class="text-2 mt-1">Kelola jenis simpanan dan jenis pinjaman koperasi.</p>
        </div>
      </div>

      <section>
        <div class="tabs" data-tabs>
          <button class="tab active" data-tab="tabSimpanan"><span class="material-symbols-outlined">savings</span>Jenis Simpanan</button>
          <button class="tab" data-tab="tabPinjaman"><span class="material-symbols-outlined">credit_card</span>Jenis Pinjaman</button>
        </div>

        <!-- Tab Jenis Simpanan -->
        <div class="card tab-panel active" id="tabSimpanan" style="border-radius:0 0 12px 12px">
          <div class="toolbar">
            <div class="search"><span class="material-symbols-outlined">search</span><input type="search" placeholder="Cari jenis simpanan..." data-filter-table="#tblSimpanan"></div>
            <div class="toolbar__spacer"></div>
            <button class="btn btn--primary" data-drawer-open="drawerSimpanan" data-title="Tambah Jenis Simpanan"><span class="material-symbols-outlined">add</span>Tambah Jenis Simpanan</button>
          </div>
          <div class="table-wrap">
            <table class="table" id="tblSimpanan">
              <thead><tr><th>Kode</th><th>Nama</th><th>Minimum Setoran</th><th>Bisa Ditarik</th><th>Status</th><th class="text-right">Aksi</th></tr></thead>
              <tbody>
                <?php foreach ($simpanan as $s): ?>
                  <tr>
                    <td><span class="badge badge--primary"><?= e($s['kode']) ?></span></td>
                    <td class="fw-600"><?= e($s['nama']) ?></td>
                    <td><?= e(rupiah($s['nominal_minimum'])) ?></td>
                    <td><?= $s['bisa_ditarik'] ? 'Ya' : 'Tidak' ?></td>
                    <td>
                      <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="toggle_simpanan">
                        <input type="hidden" name="id" value="<?= (int) $s['id_jenis_simpanan'] ?>">
                        <label class="switch switch--sm">
                          <input type="checkbox" <?= $s['aktif'] ? 'checked' : '' ?> onchange="this.form.submit()" aria-label="Status <?= e($s['nama']) ?>">
                          <span class="track"></span><span class="thumb"></span>
                        </label>
                      </form>
                    </td>
                    <td>
                      <div class="actions">
                        <button class="btn btn--icon" title="Edit" data-drawer-open="drawerSimpanan" data-title="Edit Jenis Simpanan"
                          data-fill='<?= e(json_encode([
                              'id' => (int) $s['id_jenis_simpanan'], 'kode' => $s['kode'], 'nama' => $s['nama'],
                              'nominal_minimum' => (float) $s['nominal_minimum'],
                              'bisa_ditarik' => (int) $s['bisa_ditarik'], 'aktif' => (int) $s['aktif'],
                          ])) ?>'>
                          <span class="material-symbols-outlined">edit</span>
                        </button>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
                <tr data-empty="1" hidden><td colspan="6"><div class="empty"><span class="material-symbols-outlined">search_off</span>Data tidak ditemukan</div></td></tr>
              </tbody>
            </table>
          </div>
          <div class="pagination"><span>Menampilkan <?= count($simpanan) ?> data</span></div>
        </div>

        <!-- Tab Jenis Pinjaman -->
        <div class="card tab-panel" id="tabPinjaman" style="border-radius:0 0 12px 12px">
          <div class="toolbar">
            <div class="search"><span class="material-symbols-outlined">search</span><input type="search" placeholder="Cari jenis pinjaman..." data-filter-table="#tblPinjaman"></div>
            <div class="toolbar__spacer"></div>
            <button class="btn btn--primary" data-drawer-open="drawerPinjaman" data-title="Tambah Jenis Pinjaman"><span class="material-symbols-outlined">add</span>Tambah Jenis Pinjaman</button>
          </div>
          <div class="table-wrap">
            <table class="table" id="tblPinjaman">
              <thead><tr><th>Nama</th><th>Bunga (Flat)</th><th>Tenor Maks</th><th>Plafon Maks</th><th>Status</th><th class="text-right">Aksi</th></tr></thead>
              <tbody>
                <?php foreach ($pinjaman as $p): ?>
                  <tr>
                    <td class="fw-600"><?= e($p['nama']) ?></td>
                    <td><?= e(rtrim(rtrim(number_format($p['bunga_per_tahun'], 2, ',', '.'), '0'), ',')) ?>% / tahun</td>
                    <td><?= (int) $p['tenor_maks_bulan'] ?> bulan</td>
                    <td><?= e(rupiah($p['plafon_maks'])) ?></td>
                    <td>
                      <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="toggle_pinjaman">
                        <input type="hidden" name="id" value="<?= (int) $p['id_jenis_pinjaman'] ?>">
                        <label class="switch switch--sm">
                          <input type="checkbox" <?= $p['aktif'] ? 'checked' : '' ?> onchange="this.form.submit()" aria-label="Status <?= e($p['nama']) ?>">
                          <span class="track"></span><span class="thumb"></span>
                        </label>
                      </form>
                    </td>
                    <td>
                      <div class="actions">
                        <button class="btn btn--icon" title="Edit" data-drawer-open="drawerPinjaman" data-title="Edit Jenis Pinjaman"
                          data-fill='<?= e(json_encode([
                              'id' => (int) $p['id_jenis_pinjaman'], 'nama' => $p['nama'],
                              'bunga_per_tahun' => (float) $p['bunga_per_tahun'],
                              'tenor_maks_bulan' => (int) $p['tenor_maks_bulan'],
                              'plafon_maks' => (float) $p['plafon_maks'], 'aktif' => (int) $p['aktif'],
                          ])) ?>'>
                          <span class="material-symbols-outlined">edit</span>
                        </button>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
                <tr data-empty="1" hidden><td colspan="6"><div class="empty"><span class="material-symbols-outlined">search_off</span>Data tidak ditemukan</div></td></tr>
              </tbody>
            </table>
          </div>
          <div class="pagination"><span>Menampilkan <?= count($pinjaman) ?> data</span></div>
        </div>
      </section>

      <!-- Drawer: Jenis Simpanan -->
      <div class="drawer-overlay" id="drawerSimpanan">
        <form class="drawer" method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="simpan_simpanan">
          <input type="hidden" name="id" value="">
          <div class="drawer__head">
            <div class="ico"><span class="material-symbols-outlined">note_add</span></div>
            <div class="grow"><h2 class="h3" data-title-target>Tambah Jenis Simpanan</h2><p class="text-sm text-2">Isi data produk simpanan</p></div>
            <button type="button" class="btn btn--icon" data-close aria-label="Tutup"><span class="material-symbols-outlined">close</span></button>
          </div>
          <div class="drawer__body">
            <div class="field"><label>Kode <span class="req">*</span></label><input class="input" name="kode" maxlength="10" placeholder="Contoh: SS" required><span class="field__hint">Unik, maksimal 10 karakter.</span></div>
            <div class="field"><label>Nama Simpanan <span class="req">*</span></label><input class="input" name="nama" maxlength="50" placeholder="Contoh: Sukarela" required></div>
            <div class="field"><label>Nominal Minimum Setoran <span class="req">*</span></label><div class="input-icon"><span class="prefix">Rp</span><input class="input" type="number" name="nominal_minimum" min="0" step="1000" value="0" required></div></div>
            <div class="setting-box"><div><div class="fw-600">Bisa Ditarik</div><div class="text-sm text-2">Dana boleh ditarik kapan saja.</div></div><label class="switch"><input type="checkbox" name="bisa_ditarik" value="1"><span class="track"></span><span class="thumb"></span></label></div>
            <div class="setting-box"><div><div class="fw-600">Aktif</div><div class="text-sm text-2">Muncul di form transaksi.</div></div><label class="switch"><input type="checkbox" name="aktif" value="1" checked><span class="track"></span><span class="thumb"></span></label></div>
          </div>
          <div class="drawer__foot"><button type="button" class="btn btn--text" data-close>Batal</button><button type="submit" class="btn btn--primary"><span class="material-symbols-outlined">check</span>Simpan</button></div>
        </form>
      </div>

      <!-- Drawer: Jenis Pinjaman -->
      <div class="drawer-overlay" id="drawerPinjaman">
        <form class="drawer" method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="simpan_pinjaman">
          <input type="hidden" name="id" value="">
          <div class="drawer__head">
            <div class="ico"><span class="material-symbols-outlined">credit_card</span></div>
            <div class="grow"><h2 class="h3" data-title-target>Tambah Jenis Pinjaman</h2><p class="text-sm text-2">Isi skema pinjaman</p></div>
            <button type="button" class="btn btn--icon" data-close aria-label="Tutup"><span class="material-symbols-outlined">close</span></button>
          </div>
          <div class="drawer__body">
            <div class="field"><label>Nama Pinjaman <span class="req">*</span></label><input class="input" name="nama" maxlength="50" placeholder="Contoh: Pinjaman Produktif" required></div>
            <div class="field"><label>Bunga per Tahun (%) <span class="req">*</span></label><input class="input" type="number" name="bunga_per_tahun" step="0.01" min="0" max="100" required><span class="field__hint">Bunga flat, dibagi 12 per bulan.</span></div>
            <div class="field"><label>Tenor Maksimal (bulan) <span class="req">*</span></label><input class="input" type="number" name="tenor_maks_bulan" min="1" required></div>
            <div class="field"><label>Plafon Maksimal <span class="req">*</span></label><div class="input-icon"><span class="prefix">Rp</span><input class="input" type="number" name="plafon_maks" min="0" step="100000" required></div></div>
            <div class="setting-box"><div><div class="fw-600">Aktif</div><div class="text-sm text-2">Bisa diajukan anggota.</div></div><label class="switch"><input type="checkbox" name="aktif" value="1" checked><span class="track"></span><span class="thumb"></span></label></div>
          </div>
          <div class="drawer__foot"><button type="button" class="btn btn--text" data-close>Batal</button><button type="submit" class="btn btn--primary"><span class="material-symbols-outlined">check</span>Simpan</button></div>
        </form>
      </div>

    </main>
<?php include __DIR__ . '/partials/footer.php'; ?>