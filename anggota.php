<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/kop_helpers.php';
wajib_akses('anggota');

$pdo      = db();
$halaman  = 'anggota';
$judul    = 'Data Anggota';
$per_hal  = 10;
$dir_foto = __DIR__ . '/assets/img/avatars/';
$web_foto = 'assets/img/avatars/';

/* ---------- Fungsi lokal ---------- */

/** Susun WHERE dari filter GET. Return [sql, params]. */
function anggota_filter(): array
{
    $w = ['1=1'];
    $p = [];

    $q = trim($_GET['q'] ?? '');
    if ($q !== '') {
        $w[]  = '(no_anggota LIKE ? OR nama LIKE ? OR nik LIKE ? OR no_hp LIKE ?)';
        $like = '%' . $q . '%';
        array_push($p, $like, $like, $like, $like);
    }
    $st = $_GET['status'] ?? '';
    if (in_array($st, ['Aktif', 'Nonaktif'], true)) {
        $w[] = 'status = ?';
        $p[] = $st;
    }
    if (kp_valid_date($_GET['dari'] ?? '')) {
        $w[] = 'tgl_bergabung >= ?';
        $p[] = $_GET['dari'];
    }
    if (kp_valid_date($_GET['sampai'] ?? '')) {
        $w[] = 'tgl_bergabung <= ?';
        $p[] = $_GET['sampai'];
    }
    return [implode(' AND ', $w), $p];
}

/** Simpan foto upload. Return path web, atau null kalau tidak ada file. */
function anggota_upload_foto(array $f, string $dir, string $web): ?string
{
    if (empty($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Upload foto gagal, coba lagi.');
    }
    if ($f['size'] > 2 * 1024 * 1024) {
        throw new InvalidArgumentException('Ukuran foto maksimal 2 MB.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext) {
        throw new InvalidArgumentException('Foto harus berformat JPG, PNG, atau WEBP.');
    }
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $nama = 'ang-' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . $nama)) {
        throw new InvalidArgumentException('Foto tidak bisa disimpan di server.');
    }
    return $web . $nama;
}

/** Hapus file foto hasil upload (hanya yang berawalan "ang-", foto seed tidak disentuh). */
function anggota_hapus_file(?string $path, string $dir): void
{
    if ($path && str_starts_with(basename($path), 'ang-')) {
        $file = $dir . basename($path);
        if (is_file($file)) @unlink($file);
    }
}

/** Cegah formula injection saat dibuka di Excel. */
function anggota_csv_aman(string $v): string
{
    return preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v;
}

/* ---------- Export CSV (ikut filter yang aktif) ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    [$where, $params] = anggota_filter();
    $st = $pdo->prepare("SELECT no_anggota, nama, nik, alamat, no_hp, tgl_bergabung, status FROM anggota WHERE $where ORDER BY no_anggota");
    $st->execute($params);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="anggota-' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['No. Anggota', 'Nama', 'NIK', 'Alamat', 'No. HP', 'Tanggal Bergabung', 'Status']);
    foreach ($st as $r) {
        fputcsv($out, [
            $r['no_anggota'], anggota_csv_aman($r['nama']), "\t" . $r['nik'],
            anggota_csv_aman((string) $r['alamat']), "\t" . $r['no_hp'], $r['tgl_bergabung'], $r['status'],
        ]);
    }
    fclose($out);
    exit;
}

/* ---------- Proses form (POST lalu redirect) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        set_flash('Sesi form tidak valid, coba lagi.', 'error');
        redirect('anggota.php');
    }
    $aksi      = $_POST['aksi'] ?? '';
    $foto_baru = null;

    try {
        if ($aksi === 'simpan') {
            $id     = (int) ($_POST['id'] ?? 0);
            $nama   = trim($_POST['nama'] ?? '');
            $nik    = preg_replace('/\D/', '', $_POST['nik'] ?? '');
            $alamat = trim($_POST['alamat'] ?? '');
            $hp     = preg_replace('/[\s-]/', '', trim($_POST['no_hp'] ?? ''));
            $tgl    = trim($_POST['tgl_bergabung'] ?? '') ?: date('Y-m-d');
            $status = $_POST['status'] ?? 'Aktif';

            if ($nama === '' || mb_strlen($nama) > 100) {
                throw new InvalidArgumentException('Nama wajib diisi (maksimal 100 karakter).');
            }
            if (strlen($nik) !== 16) {
                throw new InvalidArgumentException('NIK harus 16 digit angka.');
            }
            if ($hp !== '' && !preg_match('/^(\+62|62|0)8\d{7,12}$/', $hp)) {
                throw new InvalidArgumentException('Nomor HP tidak valid. Contoh: 081234567890.');
            }
            if (!kp_valid_date($tgl)) {
                throw new InvalidArgumentException('Tanggal bergabung tidak valid.');
            }
            if (!in_array($status, ['Aktif', 'Nonaktif'], true)) {
                throw new InvalidArgumentException('Status tidak valid.');
            }

            $cek = $pdo->prepare('SELECT id_anggota FROM anggota WHERE nik = ? AND id_anggota <> ?');
            $cek->execute([$nik, $id]);
            if ($cek->fetchColumn()) {
                throw new InvalidArgumentException('NIK sudah terdaftar pada anggota lain.');
            }

            $foto_baru = anggota_upload_foto($_FILES['foto'] ?? [], $dir_foto, $web_foto);

            if ($id > 0) {
                $lama = $pdo->prepare('SELECT foto FROM anggota WHERE id_anggota = ?');
                $lama->execute([$id]);
                $row = $lama->fetch();
                if (!$row) throw new InvalidArgumentException('Data anggota tidak ditemukan.');

                if ($foto_baru) {
                    $pdo->prepare('UPDATE anggota SET nama=?, nik=?, alamat=?, no_hp=?, tgl_bergabung=?, status=?, foto=? WHERE id_anggota=?')
                        ->execute([$nama, $nik, $alamat, $hp ?: null, $tgl, $status, $foto_baru, $id]);
                    anggota_hapus_file($row['foto'], $dir_foto);
                } else {
                    $pdo->prepare('UPDATE anggota SET nama=?, nik=?, alamat=?, no_hp=?, tgl_bergabung=?, status=? WHERE id_anggota=?')
                        ->execute([$nama, $nik, $alamat, $hp ?: null, $tgl, $status, $id]);
                }
                set_flash('Data anggota ' . $nama . ' diperbarui.');
            } else {
                $no = kp_nomor_berikut($pdo, 'anggota', 'no_anggota', 'ANG-', 4);
                $pdo->prepare('INSERT INTO anggota (no_anggota, nama, nik, alamat, no_hp, tgl_bergabung, foto, status) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$no, $nama, $nik, $alamat, $hp ?: null, $tgl, $foto_baru, $status]);
                set_flash('Anggota ' . $nama . ' ditambahkan dengan nomor ' . $no . '.');
            }
        } elseif ($aksi === 'hapus') {
            $id = (int) ($_POST['id'] ?? 0);

            $ada = $pdo->prepare(
                'SELECT (SELECT COUNT(*) FROM transaksi_simpanan WHERE id_anggota = ?)
                      + (SELECT COUNT(*) FROM pinjaman WHERE id_anggota = ?)'
            );
            $ada->execute([$id, $id]);
            if ((int) $ada->fetchColumn() > 0) {
                throw new InvalidArgumentException('Anggota ini punya riwayat simpanan atau pinjaman, jadi tidak bisa dihapus. Ubah statusnya menjadi Nonaktif saja.');
            }

            $lama = $pdo->prepare('SELECT foto FROM anggota WHERE id_anggota = ?');
            $lama->execute([$id]);
            $foto = $lama->fetchColumn();

            $pdo->prepare('DELETE FROM anggota WHERE id_anggota = ?')->execute([$id]);
            anggota_hapus_file($foto ?: null, $dir_foto);
            set_flash('Anggota dihapus.');
        }
    } catch (InvalidArgumentException $e) {
        anggota_hapus_file($foto_baru, $dir_foto);
        set_flash($e->getMessage(), 'error');
    } catch (PDOException $e) {
        anggota_hapus_file($foto_baru, $dir_foto);
        set_flash('Gagal menyimpan data anggota.', 'error');
    }
    redirect('anggota.php');
}

/* ---------- Statistik ---------- */
$stat = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status = 'Aktif'), 0)    AS aktif,
            COALESCE(SUM(status = 'Nonaktif'), 0) AS nonaktif,
            COALESCE(SUM(YEAR(tgl_bergabung) = YEAR(CURDATE()) AND MONTH(tgl_bergabung) = MONTH(CURDATE())), 0) AS baru
     FROM anggota"
)->fetch();

/* ---------- Daftar + pagination ---------- */
[$where, $params] = anggota_filter();

$hitung = $pdo->prepare("SELECT COUNT(*) FROM anggota WHERE $where");
$hitung->execute($params);
$total = (int) $hitung->fetchColumn();
[$page, $offset] = kp_paginate($total, $per_hal);

$st = $pdo->prepare(
    "SELECT * FROM anggota WHERE $where ORDER BY id_anggota DESC LIMIT " . (int) $per_hal . ' OFFSET ' . (int) $offset
);
$st->execute($params);
$daftar = $st->fetchAll();

$ada_filter = trim($_GET['q'] ?? '') !== '' || ($_GET['status'] ?? '') !== '' || ($_GET['dari'] ?? '') !== '' || ($_GET['sampai'] ?? '') !== '';

/* ---------- Detail anggota (?detail=ID) ---------- */
$detail = null;
if ($id_detail = (int) ($_GET['detail'] ?? 0)) {
    $st = $pdo->prepare('SELECT * FROM anggota WHERE id_anggota = ?');
    $st->execute([$id_detail]);
    $detail = $st->fetch() ?: null;

    if ($detail) {
        $st = $pdo->prepare(
            "SELECT js.nama, COALESCE(SUM(CASE WHEN ts.tipe = 'Setoran' THEN ts.nominal ELSE -ts.nominal END), 0) AS total
             FROM jenis_simpanan js
             LEFT JOIN transaksi_simpanan ts ON ts.id_jenis_simpanan = js.id_jenis_simpanan AND ts.id_anggota = ?
             GROUP BY js.id_jenis_simpanan, js.nama
             ORDER BY js.id_jenis_simpanan"
        );
        $st->execute([$id_detail]);
        $det_simpanan = $st->fetchAll();
        $det_total    = array_sum(array_map('floatval', array_column($det_simpanan, 'total')));

        $st = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(jumlah), 0) AS total FROM pinjaman WHERE id_anggota = ? AND status = 'Dicairkan'");
        $st->execute([$id_detail]);
        $det_pinjaman = $st->fetch();

        $st = $pdo->prepare(
            "SELECT COUNT(*) FROM angsuran ang JOIN pinjaman p ON p.id_pinjaman = ang.id_pinjaman
             WHERE p.id_anggota = ? AND ang.status <> 'Lunas' AND ang.jatuh_tempo < CURDATE()"
        );
        $st->execute([$id_detail]);
        $det_tunggakan = (int) $st->fetchColumn();
    }
}

include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/sidebar.php';
include __DIR__ . '/partials/header.php';
?>
    <main class="content">

      <div class="page-head">
        <div>
          <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="dashboard.php">KoperasiKu</a><span class="material-symbols-outlined">chevron_right</span><span>Data Anggota</span>
          </nav>
          <h1 class="h1">Data Anggota</h1>
          <p class="text-2 mt-1">Kelola data anggota koperasi yang terdaftar.</p>
        </div>
        <div class="page-actions">
          <a class="btn btn--outline" href="<?= e(kp_url(['export' => 'csv', 'page' => null, 'detail' => null])) ?>"><span class="material-symbols-outlined">download</span>Export CSV</a>
          <button class="btn btn--primary" data-drawer-open="drawerAnggota" data-title="Tambah Anggota"><span class="material-symbols-outlined">person_add</span>Tambah Anggota</button>
        </div>
      </div>

      <!-- Statistik -->
      <section class="grid grid-4">
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Total Anggota</div><div class="stat__value"><?= number_format((int) $stat['total'], 0, ',', '.') ?></div></div>
            <div class="stat__icon tone-primary"><span class="material-symbols-outlined">groups</span></div>
          </div>
          <div class="stat__foot">Seluruh anggota terdaftar</div>
        </article>
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Anggota Aktif</div><div class="stat__value"><?= number_format((int) $stat['aktif'], 0, ',', '.') ?></div></div>
            <div class="stat__icon tone-info"><span class="material-symbols-outlined">how_to_reg</span></div>
          </div>
          <div class="stat__foot">Bisa bertransaksi</div>
        </article>
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Anggota Nonaktif</div><div class="stat__value"><?= number_format((int) $stat['nonaktif'], 0, ',', '.') ?></div></div>
            <div class="stat__icon tone-error"><span class="material-symbols-outlined">person_off</span></div>
          </div>
          <div class="stat__foot">Tidak bisa bertransaksi</div>
        </article>
        <article class="card card--hover stat">
          <div class="stat__top">
            <div><div class="label-caps">Bergabung Bulan Ini</div><div class="stat__value"><?= number_format((int) $stat['baru'], 0, ',', '.') ?></div></div>
            <div class="stat__icon tone-secondary"><span class="material-symbols-outlined">person_add</span></div>
          </div>
          <div class="stat__foot"><?= e(date('F Y')) ?></div>
        </article>
      </section>

      <?php if ($detail): ?>
      <!-- Detail anggota -->
      <section class="card card--pad" id="detail">
        <div class="flex justify-between items-center wrap gap-2 mb-2">
          <div class="cell-user">
            <div class="avatar">
              <?php if (!empty($detail['foto'])): ?>
                <img src="<?= e($detail['foto']) ?>" alt="<?= e($detail['nama']) ?>" style="width:100%;height:100%;object-fit:cover;border-radius:inherit">
              <?php else: ?><?= e(inisial($detail['nama'])) ?><?php endif; ?>
            </div>
            <div>
              <h2 class="h2"><?= e($detail['nama']) ?></h2>
              <p class="text-sm text-2"><?= e($detail['no_anggota']) ?></p>
            </div>
          </div>
          <a class="btn btn--text" href="<?= e(kp_url(['detail' => null])) ?>"><span class="material-symbols-outlined">close</span>Tutup detail</a>
        </div>

        <div class="grid grid-8-4">
          <div class="legend">
            <div class="legend__row"><span>NIK</span><b><?= e($detail['nik']) ?></b></div>
            <div class="legend__row"><span>No. HP</span><b><?= e($detail['no_hp'] ?: '-') ?></b></div>
            <div class="legend__row"><span>Alamat</span><b><?= e($detail['alamat'] ?: '-') ?></b></div>
            <div class="legend__row"><span>Tanggal Bergabung</span><b><?= e(tgl_indo($detail['tgl_bergabung'])) ?></b></div>
            <div class="legend__row"><span>Status</span><span class="badge badge--<?= $detail['status'] === 'Aktif' ? 'success' : 'neutral' ?>"><?= e($detail['status']) ?></span></div>
          </div>
          <div class="legend">
            <?php foreach ($det_simpanan as $s): ?>
              <div class="legend__row"><span>Simpanan <?= e($s['nama']) ?></span><b><?= e(rupiah($s['total'])) ?></b></div>
            <?php endforeach; ?>
            <div class="legend__row"><span class="fw-600">Total Simpanan</span><b class="text-primary"><?= e(rupiah($det_total)) ?></b></div>
            <div class="legend__row"><span>Pinjaman berjalan</span><b><?= (int) $det_pinjaman['n'] ?> &middot; <?= e(rupiah($det_pinjaman['total'])) ?></b></div>
            <div class="legend__row"><span>Angsuran tertunggak</span><b class="<?= $det_tunggakan ? 'text-error' : '' ?>"><?= $det_tunggakan ?></b></div>
          </div>
        </div>
      </section>
      <?php elseif ($id_detail): ?>
        <div class="alert alert--error" role="alert"><span class="material-symbols-outlined">error</span><span>Data anggota tidak ditemukan.</span></div>
      <?php endif; ?>

      <!-- Tabel -->
      <section class="card">
        <form class="toolbar" method="get">
          <div class="search"><span class="material-symbols-outlined">search</span>
            <input type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Cari no. anggota, nama, NIK, atau no. HP...">
          </div>
          <select class="select" name="status" aria-label="Filter status">
            <option value="">Semua Status</option>
            <option value="Aktif" <?= ($_GET['status'] ?? '') === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
            <option value="Nonaktif" <?= ($_GET['status'] ?? '') === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
          </select>
          <input class="input" type="date" name="dari" value="<?= e($_GET['dari'] ?? '') ?>" aria-label="Bergabung dari tanggal" title="Bergabung dari">
          <input class="input" type="date" name="sampai" value="<?= e($_GET['sampai'] ?? '') ?>" aria-label="Bergabung sampai tanggal" title="Bergabung sampai">
          <button class="btn btn--outline" type="submit"><span class="material-symbols-outlined">filter_alt</span>Terapkan</button>
          <?php if ($ada_filter): ?>
            <a class="btn btn--text" href="anggota.php"><span class="material-symbols-outlined">close</span>Reset</a>
          <?php endif; ?>
        </form>

        <div class="table-wrap">
          <table class="table" id="tblAnggota">
            <thead><tr><th>No. Anggota</th><th>Anggota</th><th>NIK</th><th>No. HP</th><th>Bergabung</th><th>Status</th><th class="text-right">Aksi</th></tr></thead>
            <tbody>
              <?php if (!$daftar): ?>
                <tr><td colspan="7"><div class="empty"><span class="material-symbols-outlined">group_off</span>Data anggota tidak ditemukan</div></td></tr>
              <?php endif; ?>
              <?php foreach ($daftar as $a): ?>
                <tr>
                  <td class="nowrap"><span class="badge badge--primary"><?= e($a['no_anggota']) ?></span></td>
                  <td>
                    <div class="cell-user">
                      <div class="avatar avatar--sm">
                        <?php if (!empty($a['foto'])): ?>
                          <img src="<?= e($a['foto']) ?>" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:inherit">
                        <?php else: ?><?= e(inisial($a['nama'])) ?><?php endif; ?>
                      </div>
                      <div class="fw-600"><?= e($a['nama']) ?></div>
                    </div>
                  </td>
                  <td class="nowrap"><?= e($a['nik']) ?></td>
                  <td class="nowrap"><?= e($a['no_hp'] ?: '-') ?></td>
                  <td class="nowrap"><?= e(tgl_indo($a['tgl_bergabung'])) ?></td>
                  <td><span class="badge badge--<?= $a['status'] === 'Aktif' ? 'success' : 'neutral' ?>"><?= e($a['status']) ?></span></td>
                  <td>
                    <div class="actions">
                      <a class="btn btn--icon" title="Lihat detail" aria-label="Lihat detail <?= e($a['nama']) ?>" href="<?= e(kp_url(['detail' => $a['id_anggota']])) ?>#detail"><span class="material-symbols-outlined">visibility</span></a>
                      <button class="btn btn--icon" title="Edit" aria-label="Edit <?= e($a['nama']) ?>" data-drawer-open="drawerAnggota" data-title="Edit Anggota"
                        data-fill='<?= e(json_encode([
                            'id' => (int) $a['id_anggota'], 'no_anggota' => $a['no_anggota'], 'nama' => $a['nama'],
                            'nik' => $a['nik'], 'alamat' => $a['alamat'], 'no_hp' => $a['no_hp'],
                            'tgl_bergabung' => $a['tgl_bergabung'], 'status' => $a['status'],
                        ])) ?>'>
                        <span class="material-symbols-outlined">edit</span>
                      </button>
                      <form method="post" onsubmit="return confirm(<?= e(json_encode('Hapus anggota ' . $a['nama'] . '? Tindakan ini tidak bisa dibatalkan.')) ?>)">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="hapus">
                        <input type="hidden" name="id" value="<?= (int) $a['id_anggota'] ?>">
                        <button class="btn btn--icon" title="Hapus" aria-label="Hapus <?= e($a['nama']) ?>"><span class="material-symbols-outlined text-error">delete</span></button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?= kp_pagination($total, $page, $per_hal, 'anggota') ?>
      </section>

      <!-- Drawer: Tambah / Edit Anggota -->
      <div class="drawer-overlay" id="drawerAnggota">
        <form class="drawer" method="post" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="simpan">
          <input type="hidden" name="id" value="">
          <div class="drawer__head">
            <div class="ico"><span class="material-symbols-outlined">person_add</span></div>
            <div class="grow"><h2 class="h3" data-title-target>Tambah Anggota</h2><p class="text-sm text-2">Lengkapi data anggota koperasi</p></div>
            <button type="button" class="btn btn--icon" data-close aria-label="Tutup"><span class="material-symbols-outlined">close</span></button>
          </div>
          <div class="drawer__body">
            <div class="field"><label>No. Anggota</label><input class="input" name="no_anggota" placeholder="Dibuat otomatis" readonly><span class="field__hint">Nomor dibuat otomatis saat disimpan.</span></div>
            <div class="field"><label>Nama Lengkap <span class="req">*</span></label><input class="input" name="nama" maxlength="100" placeholder="Sesuai KTP" required></div>
            <div class="field"><label>NIK <span class="req">*</span></label><input class="input" name="nik" inputmode="numeric" pattern="\d{16}" maxlength="16" placeholder="16 digit angka" required><span class="field__hint">Harus 16 digit dan belum terdaftar.</span></div>
            <div class="field"><label>No. HP</label><input class="input" name="no_hp" inputmode="tel" maxlength="16" placeholder="081234567890"></div>
            <div class="field"><label>Alamat</label><textarea class="textarea" name="alamat" rows="3" placeholder="Alamat lengkap"></textarea></div>
            <div class="field"><label>Tanggal Bergabung <span class="req">*</span></label><input class="input" type="date" name="tgl_bergabung" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required></div>
            <div class="field"><label>Status</label>
              <select class="select" name="status"><option value="Aktif">Aktif</option><option value="Nonaktif">Nonaktif</option></select>
            </div>
            <div class="field"><label>Foto</label><input class="input" type="file" name="foto" accept="image/jpeg,image/png,image/webp"><span class="field__hint">JPG, PNG, atau WEBP, maksimal 2 MB. Kosongkan jika tidak diganti.</span></div>
          </div>
          <div class="drawer__foot"><button type="button" class="btn btn--text" data-close>Batal</button><button type="submit" class="btn btn--primary"><span class="material-symbols-outlined">check</span>Simpan</button></div>
        </form>
      </div>

    </main>
<?php include __DIR__ . '/partials/footer.php'; ?>