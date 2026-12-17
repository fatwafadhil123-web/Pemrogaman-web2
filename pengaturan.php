<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/kop_helpers.php';
wajib_akses('pengaturan');

$pdo     = db();
$halaman = 'pengaturan';
$judul   = 'Pengaturan';

/* Modul yang bisa diatur aksesnya: kunci => [label, ikon] */
const PG_MODUL = [
    'dashboard'   => ['Dashboard',    'dashboard'],
    'anggota'     => ['Data Anggota', 'groups'],
    'data-master' => ['Data Master',  'database'],
    'simpanan'    => ['Simpanan',     'savings'],
    'pinjaman'    => ['Pinjaman',     'payments'],
    'angsuran'    => ['Angsuran',     'event_repeat'],
    'buku-kas'    => ['Buku Kas',     'menu_book'],
    'laporan'     => ['Laporan',      'assessment'],
    'pengaturan'  => ['Pengaturan',   'settings'],
];
const PG_LOGO_MAX = 1048576; // 1 MB

function pg_num($v): float
{
    return (float) str_replace(',', '.', trim((string) $v));
}

/* Simpan logo upload. Kembalikan path relatif, atau null bila tidak ada file. */
function pg_upload_logo(?string $logo_lama): ?string
{
    $f = $_FILES['logo'] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) throw new InvalidArgumentException('Logo gagal diunggah, coba lagi.');
    if ($f['size'] > PG_LOGO_MAX) throw new InvalidArgumentException('Ukuran logo maksimal 1 MB.');

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ekstensi = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] ?? null;
    if ($ekstensi === null || @getimagesize($f['tmp_name']) === false) {
        throw new InvalidArgumentException('Logo harus berupa gambar PNG, JPG, atau WebP.');
    }

    $dir = __DIR__ . '/assets/img/';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new InvalidArgumentException('Folder assets/img tidak bisa dibuat.');
    $nama = 'logo-' . bin2hex(random_bytes(4)) . '.' . $ekstensi;
    if (!move_uploaded_file($f['tmp_name'], $dir . $nama)) throw new InvalidArgumentException('Logo gagal disimpan.');

    // Hapus logo lama, hanya bila memang hasil upload sebelumnya
    if ($logo_lama && preg_match('#^assets/img/logo-[a-f0-9]+\.(png|jpg|webp)$#', $logo_lama)) {
        @unlink(__DIR__ . '/' . $logo_lama);
    }
    return 'assets/img/' . $nama;
}

$roles = $pdo->query('SELECT id_role, nama_role FROM role ORDER BY id_role')->fetchAll();

/* ---------- Proses form (POST lalu redirect) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        set_flash('Sesi form tidak valid, coba lagi.', 'error');
        redirect('pengaturan.php');
    }
    $aksi = $_POST['aksi'] ?? '';
    $tab  = $aksi === 'simpan_profil' ? 'tabProfil' : ($aksi === 'simpan_akses' ? 'tabAkses' : 'tabBunga');

    try {
        if ($aksi === 'simpan_profil') {
            $nama    = trim($_POST['nama_koperasi'] ?? '');
            $alamat  = trim($_POST['alamat'] ?? '');
            $telepon = trim($_POST['telepon'] ?? '');
            $email   = trim($_POST['email'] ?? '');
            $badan   = trim($_POST['no_badan_hukum'] ?? '');

            if ($nama === '' || mb_strlen($nama) > 100) throw new InvalidArgumentException('Nama koperasi wajib diisi (maksimal 100 karakter).');
            if (mb_strlen($alamat) > 255) throw new InvalidArgumentException('Alamat maksimal 255 karakter.');
            if ($telepon !== '' && (!preg_match('/^[0-9+\-\s()]+$/', $telepon) || strlen($telepon) > 20)) {
                throw new InvalidArgumentException('Nomor telepon hanya boleh angka, spasi, +, -, dan tanda kurung (maksimal 20 karakter).');
            }
            if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100)) {
                throw new InvalidArgumentException('Format email tidak valid.');
            }
            if (mb_strlen($badan) > 50) throw new InvalidArgumentException('Nomor badan hukum maksimal 50 karakter.');

            $lama = $pdo->query('SELECT id_profil, logo FROM profil_koperasi ORDER BY id_profil LIMIT 1')->fetch();
            $logo = pg_upload_logo($lama['logo'] ?? null) ?? ($lama['logo'] ?? null);

            if ($lama) {
                $pdo->prepare('UPDATE profil_koperasi SET nama_koperasi=?, alamat=?, telepon=?, email=?, no_badan_hukum=?, logo=? WHERE id_profil=?')
                    ->execute([$nama, $alamat, $telepon, $email, $badan, $logo, $lama['id_profil']]);
            } else {
                $pdo->prepare('INSERT INTO profil_koperasi (nama_koperasi, alamat, telepon, email, no_badan_hukum, logo) VALUES (?,?,?,?,?,?)')
                    ->execute([$nama, $alamat, $telepon, $email, $badan, $logo]);
            }
            set_flash('Profil koperasi disimpan.');

        } elseif ($aksi === 'simpan_bunga') {
            $bunga = $_POST['bunga'] ?? [];
            $denda = pg_num($_POST['denda_persen_per_hari'] ?? '0');
            if (!is_array($bunga)) $bunga = [];
            if ($denda < 0 || $denda > 5) throw new InvalidArgumentException('Denda per hari harus antara 0% dan 5%.');

            $pdo->beginTransaction();
            try {
                $up = $pdo->prepare('UPDATE jenis_pinjaman SET bunga_per_tahun = ? WHERE id_jenis_pinjaman = ?');
                foreach ($bunga as $id => $nilai) {
                    $nilai = pg_num($nilai);
                    if ($nilai < 0 || $nilai > 100) throw new InvalidArgumentException('Bunga per tahun harus antara 0% dan 100%.');
                    $up->execute([$nilai, (int) $id]);
                }
                kp_simpan_pengaturan($pdo, 'denda_persen_per_hari', $denda);
                $pdo->commit();
            } catch (Throwable $t) {
                $pdo->rollBack();
                throw $t;
            }
            set_flash('Suku bunga dan denda disimpan. Pinjaman yang sudah berjalan tetap memakai jadwal angsurannya.');

        } elseif ($aksi === 'simpan_shu') {
            $nilai = [];
            $total = 0.0;
            foreach (array_keys(kp_shu_default()) as $k) {
                $v = pg_num($_POST[$k] ?? '0');
                if ($v < 0 || $v > 100) throw new InvalidArgumentException('Tiap persentase SHU harus antara 0% dan 100%.');
                $nilai[$k] = $v;
                $total += $v;
            }
            if (abs($total - 100) > 0.001) {
                throw new InvalidArgumentException('Total persentase SHU harus tepat 100%. Saat ini ' . rtrim(rtrim(number_format($total, 2, ',', '.'), '0'), ',') . '%.');
            }
            foreach ($nilai as $k => $v) kp_simpan_pengaturan($pdo, $k, $v);
            set_flash('Pembagian SHU disimpan.');

        } elseif ($aksi === 'simpan_akses') {
            $kiriman = $_POST['akses'] ?? [];
            if (!is_array($kiriman)) $kiriman = [];

            $pdo->beginTransaction();
            try {
                $up = $pdo->prepare(
                    'INSERT INTO role_akses (id_role, modul, boleh_akses) VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE boleh_akses = VALUES(boleh_akses)'
                );
                foreach ($roles as $r) {
                    $admin = $r['nama_role'] === 'Admin';
                    foreach (array_keys(PG_MODUL) as $modul) {
                        // Admin selalu penuh, Dashboard selalu aktif sebagai halaman awal
                        $boleh = ($admin || $modul === 'dashboard' || isset($kiriman[$r['id_role']][$modul])) ? 1 : 0;
                        $up->execute([$r['id_role'], $modul, $boleh]);
                    }
                }
                $pdo->commit();
            } catch (Throwable $t) {
                $pdo->rollBack();
                throw $t;
            }
            set_flash('Hak akses disimpan. Pengguna yang sedang login mungkin perlu masuk ulang.');
        }
    } catch (InvalidArgumentException $e) {
        set_flash($e->getMessage(), 'error');
    } catch (PDOException $e) {
        set_flash('Gagal menyimpan pengaturan. Pastikan database/pengaturan.sql sudah dijalankan.', 'error');
    }
    redirect('pengaturan.php#' . $tab);
}

/* ---------- Ambil data ---------- */
$profil = $pdo->query('SELECT * FROM profil_koperasi ORDER BY id_profil LIMIT 1')->fetch() ?: [
    'nama_koperasi' => '', 'alamat' => '', 'telepon' => '', 'email' => '', 'no_badan_hukum' => '', 'logo' => null,
];
$jenis_pinjaman = $pdo->query('SELECT id_jenis_pinjaman, nama, bunga_per_tahun, aktif FROM jenis_pinjaman ORDER BY id_jenis_pinjaman')->fetchAll();

$denda_persen = (float) kp_setting($pdo, 'denda_persen_per_hari', 0.1);
$def_shu      = kp_shu_default();
$shu          = array_map('floatval', array_merge($def_shu, array_intersect_key(kp_pengaturan($pdo), $def_shu)));
$label_shu    = [
    'shu_cadangan'      => ['Dana Cadangan',          'Diambil lebih dulu untuk memperkuat modal koperasi.'],
    'shu_jasa_simpanan' => ['Jasa Simpanan Anggota',  'Dibagi sesuai saldo simpanan tiap anggota.'],
    'shu_jasa_pinjaman' => ['Jasa Pinjaman Anggota',  'Dibagi sesuai bunga yang dibayar tiap anggota.'],
    'shu_pengurus'      => ['Pengurus dan Pengawas',  'Imbalan pengurus dan pengawas.'],
    'shu_pendidikan'    => ['Dana Pendidikan',        'Pelatihan dan pendidikan anggota.'],
    'shu_sosial'        => ['Dana Sosial',            'Bantuan sosial untuk anggota.'],
];
$total_shu = array_sum($shu);

$akses = [];
foreach ($pdo->query('SELECT id_role, modul, boleh_akses FROM role_akses') as $a) {
    $akses[(int) $a['id_role']][$a['modul']] = (int) $a['boleh_akses'];
}

function pg_persen($n): string
{
    return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
}

include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/sidebar.php';
include __DIR__ . '/partials/header.php';
?>
    <main class="content">

      <div class="page-head">
        <div>
          <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="dashboard.php">KoperasiKu</a><span class="material-symbols-outlined">chevron_right</span><span>Pengaturan</span>
          </nav>
          <h1 class="h1">Pengaturan</h1>
          <p class="text-2 mt-1">Atur profil koperasi, suku bunga, denda, pembagian SHU, dan hak akses petugas.</p>
        </div>
      </div>

      <section>
        <div class="tabs" data-tabs>
          <button class="tab active" data-tab="tabProfil"><span class="material-symbols-outlined">apartment</span>Profil Koperasi</button>
          <button class="tab" data-tab="tabBunga"><span class="material-symbols-outlined">percent</span>Suku Bunga &amp; Denda</button>
          <button class="tab" data-tab="tabAkses"><span class="material-symbols-outlined">admin_panel_settings</span>Hak Akses</button>
        </div>

        <!-- Tab Profil Koperasi -->
        <div class="card tab-panel active" id="tabProfil" style="border-radius:0 0 12px 12px">
          <form method="post" enctype="multipart/form-data" class="card__body" style="display:grid;gap:24px">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="simpan_profil">

            <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap">
              <?php if (!empty($profil['logo'])): ?>
                <img src="<?= e($profil['logo']) ?>" alt="Logo koperasi" style="width:72px;height:72px;object-fit:contain;border:1px solid var(--border);border-radius:12px;background:#fff">
              <?php else: ?>
                <div style="width:72px;height:72px;display:grid;place-items:center;border:1px dashed var(--border);border-radius:12px;color:var(--text-2)"><span class="material-symbols-outlined">image</span></div>
              <?php endif; ?>
              <div class="field" style="margin:0">
                <label for="logo">Logo koperasi</label>
                <input class="input" type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/webp">
                <span class="field__hint">PNG, JPG, atau WebP, maksimal 1 MB. Kosongkan bila tidak ingin mengganti.</span>
              </div>
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px">
              <div class="field"><label for="nama_koperasi">Nama koperasi <span class="req">*</span></label><input class="input" id="nama_koperasi" name="nama_koperasi" maxlength="100" value="<?= e($profil['nama_koperasi']) ?>" required></div>
              <div class="field"><label for="no_badan_hukum">Nomor badan hukum</label><input class="input" id="no_badan_hukum" name="no_badan_hukum" maxlength="50" value="<?= e($profil['no_badan_hukum']) ?>"></div>
              <div class="field"><label for="telepon">Telepon</label><input class="input" id="telepon" name="telepon" maxlength="20" inputmode="tel" value="<?= e($profil['telepon']) ?>"></div>
              <div class="field"><label for="email">Email</label><input class="input" id="email" type="email" name="email" maxlength="100" value="<?= e($profil['email']) ?>"></div>
            </div>
            <div class="field"><label for="alamat">Alamat</label><textarea class="input" id="alamat" name="alamat" rows="3" maxlength="255" style="height:auto;padding-top:12px"><?= e($profil['alamat']) ?></textarea></div>

            <div style="display:flex;justify-content:flex-end"><button type="submit" class="btn btn--primary"><span class="material-symbols-outlined">check</span>Simpan profil</button></div>
          </form>
        </div>

        <!-- Tab Suku Bunga & Denda -->
        <div class="card tab-panel" id="tabBunga" style="border-radius:0 0 12px 12px">
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="simpan_bunga">
            <div class="card__body" style="display:grid;gap:24px">
              <div>
                <h2 class="h2">Suku bunga pinjaman</h2>
                <p class="text-sm text-2 mt-1">Bunga flat per tahun, dibagi 12 untuk bunga per bulan. Perubahan hanya berlaku untuk pinjaman baru.</p>
              </div>
              <div class="table-wrap">
                <table class="table">
                  <thead><tr><th>Jenis pinjaman</th><th>Status</th><th style="width:220px">Bunga per tahun</th></tr></thead>
                  <tbody>
                    <?php foreach ($jenis_pinjaman as $p): ?>
                      <tr>
                        <td class="fw-600"><?= e($p['nama']) ?></td>
                        <td><span class="badge badge--<?= $p['aktif'] ? 'success' : 'neutral' ?>"><?= $p['aktif'] ? 'Aktif' : 'Nonaktif' ?></span></td>
                        <td>
                          <div class="input-icon">
                            <input class="input" type="number" name="bunga[<?= (int) $p['id_jenis_pinjaman'] ?>]" min="0" max="100" step="0.01" value="<?= e(pg_persen($p['bunga_per_tahun'])) ?>" aria-label="Bunga <?= e($p['nama']) ?>" required>
                            <span class="prefix" style="left:auto;right:12px">%</span>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (!$jenis_pinjaman): ?>
                      <tr><td colspan="3"><div class="empty"><span class="material-symbols-outlined">credit_card_off</span>Belum ada jenis pinjaman. Tambahkan di Data Master.</div></td></tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>

              <div>
                <h2 class="h2">Denda keterlambatan</h2>
                <p class="text-sm text-2 mt-1">Dihitung per hari dari (pokok + bunga) angsuran yang terlambat.</p>
              </div>
              <div class="field" style="max-width:320px">
                <label for="denda">Denda per hari <span class="req">*</span></label>
                <div class="input-icon">
                  <input class="input" id="denda" type="number" name="denda_persen_per_hari" min="0" max="5" step="0.01" value="<?= e(pg_persen($denda_persen)) ?>" required>
                  <span class="prefix" style="left:auto;right:12px">%</span>
                </div>
                <span class="field__hint">Contoh: 0,1% dari angsuran Rp 1.060.000 menjadi Rp 1.060 per hari terlambat.</span>
              </div>

              <div style="display:flex;justify-content:flex-end"><button type="submit" class="btn btn--primary"><span class="material-symbols-outlined">check</span>Simpan bunga dan denda</button></div>
            </div>
          </form>

          <form method="post" style="border-top:1px solid var(--border)">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="simpan_shu">
            <div class="card__body" style="display:grid;gap:24px">
              <div>
                <h2 class="h2">Pembagian SHU</h2>
                <p class="text-sm text-2 mt-1">Persentase pembagian Sisa Hasil Usaha. Total harus tepat 100%. Dipakai di Laporan &gt; SHU.</p>
              </div>
              <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px">
                <?php foreach ($label_shu as $k => [$label, $ket]): ?>
                  <div class="field">
                    <label for="<?= e($k) ?>"><?= e($label) ?></label>
                    <div class="input-icon">
                      <input class="input" id="<?= e($k) ?>" type="number" name="<?= e($k) ?>" min="0" max="100" step="0.01" value="<?= e(pg_persen($shu[$k])) ?>" required>
                      <span class="prefix" style="left:auto;right:12px">%</span>
                    </div>
                    <span class="field__hint"><?= e($ket) ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
              <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
                <span class="badge badge--<?= abs($total_shu - 100) < 0.001 ? 'success' : 'error' ?>">Total tersimpan: <?= e(pg_persen($total_shu)) ?>%</span>
                <button type="submit" class="btn btn--primary"><span class="material-symbols-outlined">check</span>Simpan pembagian SHU</button>
              </div>
            </div>
          </form>
        </div>

        <!-- Tab Hak Akses -->
        <div class="card tab-panel" id="tabAkses" style="border-radius:0 0 12px 12px">
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="simpan_akses">
            <div class="card__body">
              <h2 class="h2">Hak akses per peran</h2>
              <p class="text-sm text-2 mt-1">Nyalakan modul yang boleh dibuka tiap peran. Admin selalu punya akses penuh, dan Dashboard selalu aktif sebagai halaman awal.</p>
            </div>
            <div class="table-wrap">
              <table class="table">
                <thead>
                  <tr>
                    <th>Modul</th>
                    <?php foreach ($roles as $r): ?><th class="text-center"><?= e($r['nama_role']) ?></th><?php endforeach; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach (PG_MODUL as $modul => [$label, $ikon]): ?>
                    <tr>
                      <td><span style="display:inline-flex;align-items:center;gap:12px" class="fw-600"><span class="material-symbols-outlined text-primary"><?= e($ikon) ?></span><?= e($label) ?></span></td>
                      <?php foreach ($roles as $r):
                          $kunci = $r['nama_role'] === 'Admin' || $modul === 'dashboard';
                          $on    = $kunci || !empty($akses[(int) $r['id_role']][$modul]); ?>
                        <td class="text-center">
                          <label class="switch switch--sm">
                            <input type="checkbox" name="akses[<?= (int) $r['id_role'] ?>][<?= e($modul) ?>]" value="1" <?= $on ? 'checked' : '' ?> <?= $kunci ? 'disabled' : '' ?> aria-label="<?= e($r['nama_role'] . ' - ' . $label) ?>">
                            <span class="track"></span><span class="thumb"></span>
                          </label>
                        </td>
                      <?php endforeach; ?>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <div class="card__body" style="display:flex;justify-content:flex-end;border-top:1px solid var(--border)">
              <button type="submit" class="btn btn--primary"><span class="material-symbols-outlined">check</span>Simpan hak akses</button>
            </div>
          </form>
        </div>
      </section>

    </main>
<?php include __DIR__ . '/partials/footer.php'; ?>