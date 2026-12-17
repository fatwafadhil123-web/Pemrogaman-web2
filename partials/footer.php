<?php
// Menutup .main-wrap dan .app. Set $pakai_chart = true di halaman yang butuh grafik.
$flash = ambil_flash();
?>
    <footer class="footer">
      <span>&copy; <?= date('Y') ?> KoperasiKu &mdash; Sistem Informasi Koperasi Simpan Pinjam</span>
      <span>v1.0</span>
    </footer>
  </div><!-- /.main-wrap -->
</div><!-- /.app -->

<?php if (!empty($pakai_chart)): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<?php endif; ?>
<script src="assets/js/app.js"></script>
<?php if ($flash): ?>
<script>KoperasiKu.toast(<?= json_encode($flash['pesan']) ?>, <?= json_encode($flash['tipe']) ?>);</script>
<?php endif; ?>
</body>
</html>
