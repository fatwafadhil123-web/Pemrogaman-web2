/* =====================================================================
   KoperasiKu - app.js  (satu file JS untuk semua halaman)
   Lokasi: koperasiku/assets/js/app.js
   Isi: helper | sidebar | dropdown | tab | modal | drawer | toast |
        filter tabel | toggle | chart | isi form otomatis | init
   Tanpa framework. Semua perilaku dipicu lewat atribut data-*.
   ===================================================================== */
(function () {
  'use strict';

  /* ---------- Helper ---------- */
  const $  = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  const rupiah = (n) => 'Rp ' + Number(n || 0).toLocaleString('id-ID');
  const tanggal = (iso) => {
    const d = new Date(iso);
    return isNaN(d) ? '-' : d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
  };
  window.KoperasiKu = { rupiah, tanggal, toast: null, openModal: null, closeModal: null, openDrawer: null, closeDrawer: null };

  /* ---------- Sidebar (drawer di mobile) ---------- */
  function initSidebar() {
    const sidebar = $('.sidebar');
    const scrim = $('.scrim');
    const btn = $('[data-menu-toggle]');
    if (!sidebar) return;

    const close = () => { sidebar.classList.remove('open'); scrim && scrim.classList.remove('show'); };
    const open  = () => { sidebar.classList.add('open'); scrim && scrim.classList.add('show'); };

    btn && btn.addEventListener('click', () => (sidebar.classList.contains('open') ? close() : open()));
    scrim && scrim.addEventListener('click', close);
    window.addEventListener('resize', () => { if (window.innerWidth >= 768) close(); });

    // Fallback menu aktif (di PHP ditentukan sidebar.php): cocokkan data-page di <body>
    const page = document.body.dataset.page;
    if (page && !$('.nav-item.active', sidebar)) {
      const el = $(`.nav-item[data-page="${page}"]`, sidebar);
      el && el.classList.add('active');
    }
  }

  /* ---------- Dropdown (menu user) ---------- */
  function initDropdown() {
    $$('[data-dropdown]').forEach((trigger) => {
      const menu = document.getElementById(trigger.dataset.dropdown);
      if (!menu) return;
      trigger.addEventListener('click', (e) => { e.stopPropagation(); menu.hidden = !menu.hidden; });
      menu.addEventListener('click', (e) => e.stopPropagation());
    });
    document.addEventListener('click', () => $$('.dropdown').forEach((m) => (m.hidden = true)));
  }

  /* ---------- Tab ----------
     <div data-tabs> <button class="tab" data-tab="x"> ... </div>
     <div class="tab-panel" id="x"> */
  function initTabs() {
    $$('[data-tabs]').forEach((group) => {
      const tabs = $$('[data-tab]', group);
      const activate = (id) => {
        tabs.forEach((t) => t.classList.toggle('active', t.dataset.tab === id));
        const scope = group.dataset.tabs ? document : document;
        tabs.forEach((t) => {
          const panel = scope.getElementById(t.dataset.tab);
          panel && panel.classList.toggle('active', t.dataset.tab === id);
        });
      };
      tabs.forEach((t) => t.addEventListener('click', () => {
        activate(t.dataset.tab);
        history.replaceState(null, '', '#' + t.dataset.tab);
      }));
      const hash = location.hash.slice(1);
      const start = tabs.find((t) => t.dataset.tab === hash) || tabs.find((t) => t.classList.contains('active')) || tabs[0];
      start && activate(start.dataset.tab);
    });
  }

  /* ---------- Chip / segmented (satu aktif) ---------- */
  function initChips() {
    $$('[data-chips]').forEach((group) => {
      group.addEventListener('click', (e) => {
        const item = e.target.closest('.chip, button');
        if (!item || !group.contains(item)) return;
        $$('.chip, button', group).forEach((c) => c.classList.remove('active'));
        item.classList.add('active');
        group.dispatchEvent(new CustomEvent('chipchange', { detail: item.dataset.value || item.textContent.trim(), bubbles: true }));
      });
    });
  }

  /* ---------- Modal ---------- */
  function openModal(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.add('open');
    document.body.style.overflow = 'hidden';
    const first = $('input:not([type=hidden]), select, textarea', el);
    first && setTimeout(() => first.focus(), 50);
  }
  function closeModal(el) {
    const m = typeof el === 'string' ? document.getElementById(el) : el;
    if (!m) return;
    m.classList.remove('open');
    if (!$('.overlay.open') && !$('.drawer-overlay.open')) document.body.style.overflow = '';
  }

  /* ---------- Drawer ---------- */
  function openDrawer(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.add('open');
    document.body.style.overflow = 'hidden';
  }
  function closeDrawer(el) { closeModal(el); }

  function initOverlays() {
    document.addEventListener('click', (e) => {
      const openM = e.target.closest('[data-modal-open]');
      if (openM) { e.preventDefault(); openModal(openM.dataset.modalOpen); return; }
      const openD = e.target.closest('[data-drawer-open]');
      if (openD) { e.preventDefault(); openDrawer(openD.dataset.drawerOpen); return; }
      if (e.target.closest('[data-close]')) {
        const box = e.target.closest('.overlay, .drawer-overlay');
        box && closeModal(box);
        return;
      }
      // klik area gelap = tutup
      if (e.target.classList.contains('overlay') || e.target.classList.contains('drawer-overlay')) closeModal(e.target);
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') $$('.overlay.open, .drawer-overlay.open').forEach(closeModal);
    });
  }

  /* ---------- Toast ---------- */
  function toast(pesan, tipe = 'success') {
    let stack = $('.toast-stack');
    if (!stack) { stack = document.createElement('div'); stack.className = 'toast-stack'; document.body.appendChild(stack); }
    const el = document.createElement('div');
    el.className = 'toast toast--' + tipe;
    el.setAttribute('role', 'status');
    const icon = tipe === 'error' ? 'error' : 'check_circle';
    el.innerHTML = `<span class="material-symbols-outlined fill">${icon}</span><span></span>`;
    el.lastElementChild.textContent = pesan;
    stack.appendChild(el);
    setTimeout(() => { el.style.opacity = '0'; el.style.transition = 'opacity .3s'; setTimeout(() => el.remove(), 300); }, 3200);
  }

  /* ---------- Filter tabel sisi klien ----------
     <input data-filter-table="#idTabel"> */
  function initTableFilter() {
    $$('[data-filter-table]').forEach((input) => {
      const table = $(input.dataset.filterTable);
      if (!table) return;
      input.addEventListener('input', () => {
        const q = input.value.trim().toLowerCase();
        let n = 0;
        $$('tbody tr', table).forEach((tr) => {
          if (tr.dataset.empty) return;
          const hit = tr.textContent.toLowerCase().includes(q);
          tr.hidden = !hit;
          if (hit) n++;
        });
        const empty = $('tr[data-empty]', table);
        empty && (empty.hidden = n !== 0);
      });
    });
  }

  /* ---------- Toggle status (switch) ---------- */
  function initSwitches() {
    document.addEventListener('change', (e) => {
      const sw = e.target.closest('.switch input[data-toast]');
      if (!sw) return;
      toast(sw.dataset.toast + (sw.checked ? ' diaktifkan' : ' dinonaktifkan'));
    });
  }

  /* ---------- Tampil/sembunyi password ---------- */
  function initPassword() {
    $$('[data-toggle-password]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const input = document.getElementById(btn.dataset.togglePassword);
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.firstElementChild.textContent = show ? 'visibility_off' : 'visibility';
      });
    });
  }

  /* ---------- Form demo (Milestone 2: belum ada back-end) ---------- */
  function initDemoForms() {
    $$('form[data-demo]').forEach((f) => {
      f.addEventListener('submit', (e) => {
        e.preventDefault();
        const box = f.closest('.overlay, .drawer-overlay');
        box && closeModal(box);
        toast(f.dataset.demo || 'Data tersimpan (demo)');
        f.reset();
      });
    });
  }

  /* ---------- Chart.js ---------- */
  function initCharts() {
    if (typeof Chart === 'undefined') return;
    Chart.defaults.font.family = "'Roboto', sans-serif";
    Chart.defaults.color = '#6B7280';

    const kas = document.getElementById('chartKas');
    if (kas) {
      const data = JSON.parse(kas.dataset.chart || 'null') || {
        labels: ['Okt 25', 'Nov 25', 'Des 25', 'Jan 26', 'Feb 26', 'Mar 26'],
        masuk: [320, 360, 410, 380, 440, 495],
        keluar: [240, 290, 330, 270, 310, 345],
      };
      new Chart(kas, {
        type: 'bar',
        data: {
          labels: data.labels,
          datasets: [
            { label: 'Kas Masuk', data: data.masuk, backgroundColor: '#0F766E', borderRadius: 6, maxBarThickness: 28 },
            { label: 'Kas Keluar', data: data.keluar, backgroundColor: '#F59E0B', borderRadius: 6, maxBarThickness: 28 },
          ],
        },
        options: {
          responsive: true, maintainAspectRatio: false,
          plugins: {
            legend: { position: 'bottom', labels: { usePointStyle: true, pointStyle: 'rectRounded', boxWidth: 10 } },
            tooltip: { callbacks: { label: (c) => ` ${c.dataset.label}: ${rupiah(c.parsed.y * 1000000)}` } },
          },
          scales: {
            x: { grid: { display: false } },
            y: { beginAtZero: true, border: { display: false }, grid: { color: '#E5E7EB', borderDash: [3, 3] }, ticks: { callback: (v) => v + ' Jt' } },
          },
        },
      });
    }

    const simp = document.getElementById('chartSimpanan');
    if (simp) {
      const d = JSON.parse(simp.dataset.chart || 'null') || { labels: ['Wajib', 'Sukarela', 'Pokok'], values: [60, 30, 10] };
      new Chart(simp, {
        type: 'doughnut',
        data: { labels: d.labels, datasets: [{ data: d.values, backgroundColor: ['#0F766E', '#F59E0B', '#5EEAD4'], borderWidth: 0, hoverOffset: 6 }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: '72%', plugins: { legend: { display: false } } },
      });
    }

    const lap = document.getElementById('chartLaporan');
    if (lap) {
      const d = JSON.parse(lap.dataset.chart || 'null') || { labels: [], series: [] };
      new Chart(lap, {
        type: 'line',
        data: { labels: d.labels, datasets: d.series.map((s, i) => ({ label: s.label, data: s.data, borderColor: ['#0F766E', '#F59E0B', '#2563EB'][i % 3], backgroundColor: 'transparent', tension: .35, pointRadius: 3 })) },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { usePointStyle: true } } }, scales: { x: { grid: { display: false } }, y: { border: { display: false }, grid: { color: '#E5E7EB' } } } },
      });
    }
  }

  /* ---------- Cetak ---------- */
  function initPrint() {
    document.addEventListener('click', (e) => { if (e.target.closest('[data-print]')) window.print(); });
  }

  /* ---------- Isi form otomatis (tombol Tambah/Edit) ----------
     <button data-drawer-open="id" data-title="Edit X" data-fill='{"nama":"..."}'> */
  function initFill() {
    document.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-drawer-open], [data-modal-open]');
      if (!btn) return;
      const box = document.getElementById(btn.dataset.drawerOpen || btn.dataset.modalOpen);
      const form = box && $('form', box);
      if (!form) return;
      form.reset();
      const ada = !!btn.dataset.fill;
      const data = ada ? JSON.parse(btn.dataset.fill) : {};
      Array.from(form.elements).forEach((el) => {
        if (!el.name || el.name === 'csrf' || el.name === 'aksi') return;
        const v = data[el.name];
        if (el.type === 'checkbox') el.checked = ada ? Number(v) === 1 : el.defaultChecked;
        else if (el.type === 'hidden') el.value = v ?? '';
        else if (v !== undefined) el.value = v;
      });
      const judul = $('[data-title-target]', box);
      if (judul && btn.dataset.title) judul.textContent = btn.dataset.title;
    });
  }

  /* ---------- Init ---------- */
  function init() {
    initSidebar(); initDropdown(); initTabs(); initChips(); initOverlays();
    initTableFilter(); initSwitches(); initPassword(); initDemoForms(); initCharts(); initPrint();
    initFill();
    Object.assign(window.KoperasiKu, { toast, openModal, closeModal, openDrawer, closeDrawer });
  }
  document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', init) : init();
})();