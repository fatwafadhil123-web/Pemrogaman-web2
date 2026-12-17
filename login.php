<?php
require_once __DIR__ . '/includes/auth.php';

if (sudah_login()) redirect('dashboard.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!csrf_valid()) {
        $error = 'Sesi form tidak valid, muat ulang halaman.';
    } elseif ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $st = db()->prepare(
            'SELECT u.id_user, u.id_role, u.nama_lengkap, u.username, u.password_hash, u.status, r.nama_role
             FROM users u JOIN role r ON r.id_role = u.id_role
             WHERE u.username = ? LIMIT 1'
        );
        $st->execute([$username]);
        $u = $st->fetch();

        if ($u && $u['status'] === 'Aktif' && password_verify($password, $u['password_hash'])) {
            session_regenerate_id(true);
            unset($u['password_hash']);
            $_SESSION['user'] = $u;
            redirect('dashboard.php');
        }
        $error = 'Username atau password salah, atau akun nonaktif.';
    }
}

$halaman = 'login';
$judul   = 'Masuk';
include __DIR__ . '/partials/head.php';
?>
<div class="login">
  <section class="login__art">
    <div class="flex items-center gap-2">
      <div class="brand-logo"><span class="material-symbols-outlined">handshake</span></div>
      <div class="brand-name">KoperasiKu</div>
    </div>
    <div>
      <h1 class="h1" style="font-size:40px;line-height:48px">Kelola simpan pinjam<br>dengan rapi dan transparan.</h1>
      <p style="margin-top:16px;max-width:420px;opacity:.85">Satu panel untuk anggota, simpanan, pinjaman, angsuran, dan laporan keuangan koperasi.</p>
    </div>
    <div class="text-sm" style="opacity:.7">&copy; <?= date('Y') ?> KoperasiKu</div>
  </section>

  <section class="login__form">
    <form class="login__box" method="post" autocomplete="on">
      <?= csrf_field() ?>
      <div>
        <h2 class="h1">Masuk</h2>
        <p class="text-2 mt-1">Gunakan akun petugas koperasi.</p>
      </div>

      <?php if ($error): ?>
        <div class="alert alert--error" role="alert"><span class="material-symbols-outlined">error</span><span><?= e($error) ?></span></div>
      <?php endif; ?>

      <div class="field">
        <label for="username">Username</label>
        <div class="input-icon">
          <span class="material-symbols-outlined">person</span>
          <input class="input" id="username" name="username" value="<?= e($_POST['username'] ?? '') ?>" autocomplete="username" required autofocus>
        </div>
      </div>

      <div class="field">
        <label for="password">Password</label>
        <div class="input-icon">
          <span class="material-symbols-outlined">lock</span>
          <input class="input" id="password" name="password" type="password" autocomplete="current-password" required>
          <button type="button" class="btn btn--icon" data-toggle-password="password" style="position:absolute;right:6px;top:6px" aria-label="Tampilkan password"><span class="material-symbols-outlined">visibility</span></button>
        </div>
      </div>

      <button class="btn btn--primary btn--block" type="submit" style="height:48px"><span class="material-symbols-outlined">login</span>Masuk</button>
    </form>
  </section>
</div>
<script src="assets/js/app.js"></script>
</body>
</html>