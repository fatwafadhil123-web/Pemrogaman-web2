<?php
// Menu muncul sesuai hak akses role. Menu aktif otomatis dari $halaman.
$menu = [
    'dashboard'   => ['Dashboard',    'dashboard',              'dashboard.php'],
    'anggota'     => ['Data Anggota', 'groups',                 'anggota.php'],
    'data-master' => ['Data Master',  'database',               'data-master.php'],
    'simpanan'    => ['Simpanan',     'account_balance_wallet', 'simpanan.php'],
    'pinjaman'    => ['Pinjaman',     'credit_score',           'pinjaman.php'],
    'angsuran'    => ['Angsuran',     'receipt_long',           'angsuran.php'],
    'buku-kas'    => ['Buku Kas',     'menu_book',              'buku-kas.php'],
    'laporan'     => ['Laporan',      'analytics',              'laporan.php'],
    'pengaturan'  => ['Pengaturan',   'settings',               'pengaturan.php'],
];
?>
<div class="app">
  <aside class="sidebar" id="sidebar" aria-label="Menu utama">
    <div class="sidebar__brand">
      <div class="brand-logo"><span class="material-symbols-outlined">handshake</span></div>
      <div class="brand-text">
        <div class="brand-name">KoperasiKu</div>
        <div class="brand-tag">Simpan Pinjam Modern</div>
      </div>
    </div>
    <nav class="sidebar__nav">
      <div class="nav-label">Menu Utama</div>
      <?php foreach ($menu as $kunci => [$nama, $ikon, $file]): ?>
        <?php if (!boleh_akses($kunci)) continue; ?>
        <a class="nav-item<?= $kunci === $halaman ? ' active' : '' ?>" href="<?= e($file) ?>" data-page="<?= e($kunci) ?>" title="<?= e($nama) ?>">
          <span class="material-symbols-outlined"><?= e($ikon) ?></span><span class="nav-text"><?= e($nama) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar__foot">
      <span class="foot-text"><span class="dot"></span>Server Aktif</span>
      <span class="foot-text">v1.0</span>
    </div>
  </aside>
  <div class="scrim"></div>