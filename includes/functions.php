<?php
// Helper umum: escape, format, flash, redirect, generator nomor, denda.

const DENDA_PERSEN_PER_HARI = 0.1; // 0,1% dari total angsuran per hari telat (sesuaikan)

function e($teks): string
{
    return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function rupiah($angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function rupiah_singkat($angka): string
{
    $n = (float) $angka;
    if ($n >= 1e9) return 'Rp ' . number_format($n / 1e9, 2, ',', '.') . ' M';
    if ($n >= 1e6) return 'Rp ' . number_format($n / 1e6, 1, ',', '.') . ' Jt';
    return rupiah($n);
}

function tgl_indo(?string $tanggal): string
{
    if (!$tanggal) return '-';
    $bln = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $t = strtotime($tanggal);
    return date('d', $t) . ' ' . $bln[(int) date('n', $t)] . ' ' . date('Y', $t);
}

function inisial(string $nama): string
{
    $kata = preg_split('/\s+/', trim($nama));
    $hasil = mb_substr($kata[0] ?? '', 0, 1);
    if (count($kata) > 1) $hasil .= mb_substr(end($kata), 0, 1);
    return mb_strtoupper($hasil);
}

// Badge status -> class CSS
function badge_status(string $status): string
{
    $map = [
        'Berhasil' => 'success', 'Lunas' => 'success', 'Aktif' => 'success',
        'Dicairkan' => 'info', 'Disetujui' => 'info',
        'Menunggu' => 'warning', 'Belum' => 'warning',
        'Ditolak' => 'error', 'Terlambat' => 'error', 'Nonaktif' => 'error',
    ];
    $kelas = $map[$status] ?? 'neutral';
    return '<span class="badge badge--' . $kelas . '">' . e($status) . '</span>';
}

// Pesan sekali tampil (toast)
function set_flash(string $pesan, string $tipe = 'success'): void
{
    $_SESSION['flash'] = ['pesan' => $pesan, 'tipe' => $tipe];
}

function ambil_flash(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

// Generator nomor, contoh: buat_nomor('anggota','no_anggota','ANG-') -> ANG-0013
function buat_nomor(string $tabel, string $kolom, string $prefix, int $panjang = 4): string
{
    $boleh = ['anggota' => 'no_anggota', 'pinjaman' => 'no_pinjaman', 'kas' => 'no_bukti'];
    if (!isset($boleh[$tabel]) || $boleh[$tabel] !== $kolom) {
        throw new InvalidArgumentException('Tabel/kolom tidak diizinkan.');
    }
    $st = db()->prepare("SELECT MAX($kolom) FROM $tabel WHERE $kolom LIKE ?");
    $st->execute([$prefix . '%']);
    $terakhir = $st->fetchColumn();
    $urut = $terakhir ? (int) substr($terakhir, strlen($prefix)) + 1 : 1;
    return $prefix . str_pad((string) $urut, $panjang, '0', STR_PAD_LEFT);
}

// Rumus angsuran (bunga flat)
function hitung_angsuran(float $jumlah, int $tenor, float $bunga_tahun): array
{
    $pokok = $jumlah / $tenor;
    $bunga = $jumlah * ($bunga_tahun / 100) / 12;
    return ['pokok' => $pokok, 'bunga' => $bunga, 'total' => $pokok + $bunga];
}

function hitung_denda(float $total_angsuran, string $jatuh_tempo, ?string $tgl_bayar = null): float
{
    $acuan = strtotime($tgl_bayar ?: date('Y-m-d'));
    $hari = (int) floor(($acuan - strtotime($jatuh_tempo)) / 86400);
    if ($hari <= 0) return 0.0;
    return round($total_angsuran * (DENDA_PERSEN_PER_HARI / 100) * $hari);
}