
<?php
session_start();
include 'koneksi.php';

// Memeriksa login admin
if (!isset($_SESSION['id_user'])) {
    header("Location: /Hotel2/login.php");
    exit;
}

// Fungsi menghitung jumlah data
function jumlah($koneksi, $sql) {
    $hasil = mysqli_query($koneksi, $sql);

    if (!$hasil) {
        die("Query gagal: " . mysqli_error($koneksi));
    }

    $data = mysqli_fetch_row($hasil);
    return $data[0] ?? 0;
}

// Mengambil data statistik
$kamar = jumlah($koneksi, "SELECT COUNT(*) FROM kamar");
$tamu = jumlah($koneksi, "SELECT COUNT(*) FROM tamu");
$reservasi = jumlah($koneksi, "SELECT COUNT(*) FROM reservasi");

$pembayaran = jumlah(
    $koneksi,
    "SELECT COALESCE(SUM(jumlah_bayar), 0) FROM pembayaran"
);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Admin - Hotel Indah</title>

    <link rel="stylesheet" href="/Hotel2/style.css">
</head>

<body id="admin-page">

<div class="admin-wrapper">

    <!-- SIDEBAR -->
    <aside class="admin-sidebar">

        <div class="admin-brand">
            <span class="admin-brand-icon">H</span>

            <div>
                <h2>HOTEL INDAH</h2>
                <small>ADMINISTRATOR</small>
            </div>
        </div>

        <p class="sidebar-label">MENU UTAMA</p>

        <nav class="admin-menu">

            <a href="/Hotel2/admin.php" class="active">
                <span>▦</span> Dashboard
            </a>

            <a href="/Hotel2/kamar.php">
                <span>▣</span> Data Kamar
            </a>

            <a href="/Hotel2/tamu.php">
                <span>♙</span> Data Tamu
            </a>

            <a href="/Hotel2/reservasi.php">
                <span>▤</span> Reservasi
            </a>

            <a href="/Hotel2/pembayaran.php">
                <span>▤</span> Pembayaran
            </a>

        </nav>

        <div class="sidebar-bottom">

            <a href="/Hotel2/index.php">
                ← Kembali ke Website
            </a>

            <a href="/Hotel2/logout.php" class="logout-link">
                ↪ Logout
            </a>

        </div>

    </aside>

    <!-- KONTEN UTAMA -->
    <main class="admin-main">

        <div class="admin-topbar">

            <div>
                <h1>Dashboard</h1>
                <p>Ringkasan informasi Hotel Indah</p>
            </div>

            <div class="admin-profile">
                <div class="profile-icon">A</div>

                <div>
                    <strong>
                        <?php
                        echo htmlspecialchars($_SESSION['nama'] ?? 'Admin');
                        ?>
                    </strong>

                    <small>Administrator</small>
                </div>
            </div>

        </div>

        <!-- SELAMAT DATANG -->
        <section class="welcome-panel">

            <div>
                <h2>Selamat Datang di Dashboard!</h2>

                <p>
                    Kelola kamar, tamu, reservasi, dan pembayaran
                    Hotel Indah melalui halaman administrator.
                </p>
            </div>

            <div class="welcome-icon">🏨</div>

        </section>

        <!-- RINGKASAN -->
        <h2 class="section-heading">Ringkasan Hotel</h2>

        <section class="admin-statistics">

            <div class="stat-card">
                <div class="stat-icon blue">▣</div>

                <div>
                    <p>Total Kamar</p>
                    <h2><?php echo $kamar; ?></h2>
                    <small>Jumlah seluruh kamar</small>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon green">♙</div>

                <div>
                    <p>Total Tamu</p>
                    <h2><?php echo $tamu; ?></h2>
                    <small>Data tamu terdaftar</small>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon orange">▤</div>

                <div>
                    <p>Total Reservasi</p>
                    <h2><?php echo $reservasi; ?></h2>
                    <small>Jumlah pemesanan</small>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon purple">Rp</div>

                <div>
                    <p>Total Pembayaran</p>

                    <h2 class="payment-number">
                        Rp <?php echo number_format($pembayaran, 0, ',', '.'); ?>
                    </h2>

                    <small>Total nominal pembayaran</small>
                </div>
            </div>

        </section>

        <!-- MENU KELOLA HOTEL -->
        <h2 class="section-heading">Kelola Hotel</h2>

        <section class="admin-shortcuts">

            <a href="/Hotel2/kamar.php" class="shortcut-card">
                <span>🛏️</span>
                <h3>Data Kamar</h3>
                <p>Kelola informasi dan status kamar hotel.</p>
                <strong>Buka Halaman →</strong>
            </a>

            <a href="/Hotel2/tamu.php" class="shortcut-card">
                <span>👥</span>
                <h3>Data Tamu</h3>
                <p>Lihat dan kelola data tamu hotel.</p>
                <strong>Buka Halaman →</strong>
            </a>

            <a href="/Hotel2/reservasi.php" class="shortcut-card">
                <span>📅</span>
                <h3>Reservasi</h3>
                <p>Periksa dan kelola pemesanan kamar.</p>
                <strong>Buka Halaman →</strong>
            </a>

            <a href="/Hotel2/pembayaran.php" class="shortcut-card">
                <span>💳</span>
                <h3>Pembayaran</h3>
                <p>Lihat dan kelola transaksi pembayaran.</p>
                <strong>Buka Halaman →</strong>
            </a>

        </section>

        <footer class="admin-footer">
            © 2026 Hotel Indah. Semua Hak Dilindungi.
        </footer>

    </main>

</div>

</body>
</html>
