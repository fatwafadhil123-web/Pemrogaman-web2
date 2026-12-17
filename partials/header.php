<?php $u = user(); ?>
  <div class="main-wrap">
    <header class="header">
      <div class="header__left">
        <button class="icon-btn menu-toggle" data-menu-toggle aria-label="Buka menu"><span class="material-symbols-outlined">menu</span></button>
        <div class="search">
          <span class="material-symbols-outlined">search</span>
          <input type="search" placeholder="Cari anggota, transaksi, nomor pinjaman..." aria-label="Pencarian">
        </div>
      </div>
      <div class="header__right">
        <button class="icon-btn" title="Bantuan"><span class="material-symbols-outlined">help</span></button>
        <button class="icon-btn" title="Notifikasi"><span class="material-symbols-outlined">notifications</span></button>
        <div class="vr"></div>
        <div class="user" data-dropdown="menuUser" tabindex="0">
          <div class="user__info">
            <div class="user__name"><?= e($u['nama_lengkap'] ?? '') ?></div>
            <div class="user__role"><?= e($u['nama_role'] ?? '') ?></div>
          </div>
          <div class="avatar"><?= e(inisial($u['nama_lengkap'] ?? '?')) ?></div>
          <div class="dropdown" id="menuUser" hidden>
            <a href="pengaturan.php"><span class="material-symbols-outlined">person</span>Profil Saya</a>
            <a href="logout.php" class="danger"><span class="material-symbols-outlined">logout</span>Keluar</a>
          </div>
        </div>
      </div>
    </header>