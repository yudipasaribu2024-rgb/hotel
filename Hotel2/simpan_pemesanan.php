
<?php
include 'koneksi.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit;
}

// Mengambil data dari form
$id_kamar = (int)($_POST['id_kamar'] ?? 0);
$nama = trim($_POST['nama'] ?? '');
$no_identitas = trim($_POST['no_identitas'] ?? '');
$no_hp = trim($_POST['no_hp'] ?? '');
$email = trim($_POST['email'] ?? '');
$alamat = trim($_POST['alamat'] ?? '');
$checkin = $_POST['tgl_checkin'] ?? '';
$checkout = $_POST['tgl_checkout'] ?? '';

// Inisialisasi variabel agar selalu tersedia
$berhasil = false;
$error = '';
$data_kamar = null;
$lama = 0;
$harga = 0;
$total = 0;
$id_reservasi = 0;
$id_tamu = 0;

// Fungsi keamanan
function aman($data) {
    return htmlspecialchars((string)$data, ENT_QUOTES, 'UTF-8');
}

// Fungsi tanggal Indonesia
function tanggalIndonesia($tanggal) {
    return date('d-m-Y', strtotime($tanggal));
}

// Validasi data
if (
    !$id_kamar || !$nama || !$no_identitas ||
    !$no_hp || !$checkin || !$checkout
) {
    $error = "Semua data wajib harus diisi.";
} else {

    $masuk = DateTime::createFromFormat('Y-m-d', $checkin);
    $keluar = DateTime::createFromFormat('Y-m-d', $checkout);

    if (
        !$masuk || !$keluar ||
        $masuk->format('Y-m-d') !== $checkin ||
        $keluar->format('Y-m-d') !== $checkout ||
        $checkin < date('Y-m-d') ||
        $checkout <= $checkin
    ) {
        $error = "Tanggal pemesanan tidak valid.";
    } else {

        mysqli_begin_transaction($koneksi);

        try {

            // Mengambil informasi kamar
            $stmt = mysqli_prepare($koneksi, "
                SELECT
                    k.id_kamar,
                    k.no_kamar,
                    t.nama_tipe,
                    t.harga_per_malam
                FROM kamar k
                JOIN tipe_kamar t ON k.id_tipe = t.id_tipe
                WHERE k.id_kamar = ?
                AND k.status = 'tersedia'
                FOR UPDATE
            ");

            if (!$stmt) {
                throw new Exception("Gagal mengambil data kamar.");
            }

            mysqli_stmt_bind_param($stmt, "i", $id_kamar);
            mysqli_stmt_execute($stmt);

            $data_kamar = mysqli_fetch_assoc(
                mysqli_stmt_get_result($stmt)
            );

            mysqli_stmt_close($stmt);

            if (!$data_kamar) {
                throw new Exception("Kamar tidak tersedia.");
            }

            // Memeriksa bentrok tanggal reservasi
            $stmt = mysqli_prepare($koneksi, "
                SELECT id_reservasi
                FROM reservasi
                WHERE id_kamar = ?
                AND status != 'dibatalkan'
                AND tgl_checkin < ?
                AND tgl_checkout > ?
                LIMIT 1
            ");

            if (!$stmt) {
                throw new Exception("Gagal memeriksa jadwal kamar.");
            }

            mysqli_stmt_bind_param(
                $stmt,
                "iss",
                $id_kamar,
                $checkout,
                $checkin
            );

            mysqli_stmt_execute($stmt);

            $hasil_bentrok = mysqli_stmt_get_result($stmt);
            $bentrok = mysqli_num_rows($hasil_bentrok) > 0;

            mysqli_stmt_close($stmt);

            if ($bentrok) {
                throw new Exception(
                    "Kamar sudah dipesan pada tanggal tersebut."
                );
            }

            // Menghitung lama menginap dan biaya
            $lama = $masuk->diff($keluar)->days;
            $harga = (float)$data_kamar['harga_per_malam'];
            $total = $lama * $harga;

            // Menyimpan data tamu
            $stmt = mysqli_prepare($koneksi, "
                INSERT INTO tamu
                (nama, no_identitas, no_hp, email, alamat)
                VALUES (?, ?, ?, ?, ?)
            ");

            if (!$stmt) {
                throw new Exception("Gagal menyiapkan penyimpanan tamu.");
            }

            mysqli_stmt_bind_param(
                $stmt,
                "sssss",
                $nama,
                $no_identitas,
                $no_hp,
                $email,
                $alamat
            );

            mysqli_stmt_execute($stmt);

            $id_tamu = mysqli_insert_id($koneksi);

            mysqli_stmt_close($stmt);

            // Menyimpan data reservasi
            $status = 'menunggu';
            $sumber = 'online';

            $stmt = mysqli_prepare($koneksi, "
                INSERT INTO reservasi
                (
                    id_tamu,
                    id_kamar,
                    id_user,
                    tgl_checkin,
                    tgl_checkout,
                    status,
                    sumber,
                    total_biaya
                )
                VALUES (?, ?, NULL, ?, ?, ?, ?, ?)
            ");

            if (!$stmt) {
                throw new Exception("Gagal menyiapkan penyimpanan reservasi.");
            }

            mysqli_stmt_bind_param(
                $stmt,
                "iissssd",
                $id_tamu,
                $id_kamar,
                $checkin,
                $checkout,
                $status,
                $sumber,
                $total
            );

            mysqli_stmt_execute($stmt);

            $id_reservasi = mysqli_insert_id($koneksi);

            mysqli_stmt_close($stmt);

            // Menyelesaikan transaksi
            mysqli_commit($koneksi);

            $berhasil = true;

        } catch (Throwable $e) {

            mysqli_rollback($koneksi);
            $error = $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Pemesanan Berhasil - Hotel Indah</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Segoe UI', Arial, sans-serif;
}

body {
    min-height: 100vh;
    background: linear-gradient(135deg, #071b35, #123d67, #eaf0f7);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 30px 15px;
    color: #26364b;
}

.container {
    width: 100%;
    max-width: 650px;
}

.brand {
    text-align: center;
    color: white;
    margin-bottom: 25px;
}

.brand-logo {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 55px;
    height: 55px;
    background: #f7bd36;
    color: #102844;
    font-size: 25px;
    font-weight: 900;
    border-radius: 14px;
    margin-bottom: 10px;
}

.brand h2 {
    font-size: 23px;
    letter-spacing: 1px;
}

.brand p {
    color: #c4d3e4;
    font-size: 11px;
    letter-spacing: 3px;
    margin-top: 4px;
}

.card {
    background: white;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 20px 60px rgba(0,0,0,.2);
}

.card-top {
    padding: 35px 25px 30px;
    text-align: center;
    background: #f9fbfd;
}

.success-icon {
    width: 85px;
    height: 85px;
    border-radius: 50%;
    background: #e2f7eb;
    color: #20a45a;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 45px;
    font-weight: bold;
    margin: 0 auto 20px;
    border: 5px solid #c7eed6;
}

.card-top h1 {
    font-size: 26px;
    color: #153654;
    margin-bottom: 10px;
}

.card-top p {
    font-size: 14px;
    line-height: 1.7;
    color: #78879a;
}

.card-body {
    padding: 28px;
}

.booking-number {
    text-align: center;
    background: #f1f6fc;
    padding: 17px;
    border-radius: 12px;
    margin-bottom: 25px;
}

.booking-number small {
    display: block;
    color: #8795a7;
    font-size: 12px;
    margin-bottom: 6px;
}

.booking-number strong {
    color: #1765a5;
    font-size: 23px;
    letter-spacing: 1px;
}

.section-title {
    font-size: 16px;
    color: #173452;
    margin-bottom: 17px;
}

.detail {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 13px 0;
    border-bottom: 1px solid #edf0f4;
    font-size: 14px;
}

.detail span {
    color: #8190a1;
}

.detail strong {
    color: #34485e;
    text-align: right;
}

.total-box {
    background: #102d4d;
    color: white;
    border-radius: 13px;
    padding: 20px;
    margin-top: 23px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
}

.total-box span {
    color: #d3dfec;
    font-size: 14px;
}

.total-box strong {
    color: #ffd05a;
    font-size: 21px;
    text-align: right;
}

.note {
    background: #fff7e5;
    color: #87621b;
    border-left: 4px solid #e9b53e;
    padding: 13px 15px;
    border-radius: 7px;
    font-size: 12px;
    line-height: 1.7;
    margin-top: 22px;
}

.actions {
    display: flex;
    gap: 12px;
    margin-top: 25px;
}

.btn {
    flex: 1;
    text-align: center;
    text-decoration: none;
    padding: 14px 12px;
    border-radius: 9px;
    font-size: 14px;
    font-weight: 700;
    transition: .2s;
}

.btn-home {
    background: #1765a5;
    color: white;
}

.btn-home:hover {
    background: #104d80;
    transform: translateY(-2px);
}

.btn-print {
    background: #edf2f7;
    color: #344b64;
    cursor: pointer;
    border: none;
}

.btn-print:hover {
    background: #dce6f0;
}

.error-card {
    background: white;
    padding: 40px 30px;
    text-align: center;
    border-radius: 18px;
}

.error-icon {
    font-size: 55px;
    margin-bottom: 15px;
}

.error-card h1 {
    color: #b83b36;
    margin-bottom: 12px;
}

.error-card p {
    color: #68788b;
    line-height: 1.7;
    margin-bottom: 25px;
}

.footer {
    text-align: center;
    color: #d1dbe7;
    font-size: 12px;
    margin-top: 22px;
}

@media(max-width: 500px) {
    .card-top h1 {
        font-size: 22px;
    }

    .card-body {
        padding: 20px;
    }

    .detail {
        font-size: 13px;
    }

    .total-box {
        flex-direction: column;
        align-items: flex-start;
    }

    .total-box strong {
        text-align: left;
    }

    .actions {
        flex-direction: column;
    }
}

@media print {
    body {
        background: white;
        padding: 0;
    }

    .brand {
        color: #102844;
    }

    .brand p {
        color: #555;
    }

    .actions,
    .footer {
        display: none;
    }

    .card {
        box-shadow: none;
        border: 1px solid #ddd;
    }
}
</style>
</head>

<body>

<div class="container">

    <div class="brand">
        <div class="brand-logo">HI</div>
        <h2>HOTEL INDAH</h2>
        <p>COMFORT & QUALITY</p>
    </div>

    <?php if ($berhasil): ?>

    <div class="card">

        <div class="card-top">
            <div class="success-icon">✓</div>

            <h1>Pemesanan Berhasil!</h1>

            <p>
                Terima kasih telah memilih Hotel Indah.
                Data pemesanan Anda berhasil kami terima.
            </p>
        </div>

        <div class="card-body">

            <div class="booking-number">
                <small>NOMOR RESERVASI</small>
                <strong>
                    HI-<?= str_pad($id_reservasi, 4, '0', STR_PAD_LEFT) ?>
                </strong>
            </div>

            <h3 class="section-title">Detail Pemesanan</h3>

            <div class="detail">
                <span>Nama Tamu</span>
                <strong><?= aman($nama) ?></strong>
            </div>

            <div class="detail">
                <span>Tipe Kamar</span>
                <strong><?= aman($data_kamar['nama_tipe']) ?></strong>
            </div>

            <div class="detail">
                <span>Nomor Kamar</span>
                <strong><?= aman($data_kamar['no_kamar']) ?></strong>
            </div>

            <div class="detail">
                <span>Check-in</span>
                <strong><?= tanggalIndonesia($checkin) ?></strong>
            </div>

            <div class="detail">
                <span>Check-out</span>
                <strong><?= tanggalIndonesia($checkout) ?></strong>
            </div>

            <div class="detail">
                <span>Lama Menginap</span>
                <strong><?= $lama ?> Malam</strong>
            </div>

            <div class="detail">
                <span>Harga per Malam</span>
                <strong>
                    Rp <?= number_format($harga, 0, ',', '.') ?>
                </strong>
            </div>

            <div class="total-box">
                <span>Total Biaya Pemesanan</span>
                <strong>
                    Rp <?= number_format($total, 0, ',', '.') ?>
                </strong>
            </div>

            <div class="note">
                <strong>Informasi:</strong>
                Pemesanan Anda saat ini berstatus menunggu konfirmasi.
                Silakan hubungi pihak Hotel Indah untuk informasi lebih lanjut.
            </div>

            <div class="actions">
                <a href="index.php" class="btn btn-home">
                    ← Kembali ke Beranda
                </a>

                <button onclick="window.print()" class="btn btn-print">
                    Cetak Bukti
                </button>
            </div>

        </div>
    </div>

    <?php else: ?>

    <div class="error-card">
        <div class="error-icon">⚠️</div>

        <h1>Pemesanan Gagal</h1>

        <p><?= aman($error) ?></p>

        <a href="index.php" class="btn btn-home">
            Kembali ke Beranda
        </a>
    </div>

    <?php endif; ?>

    <div class="footer">
        © 2026 Hotel Indah. Semua Hak Dilindungi.
    </div>

</div>

</body>
</html>
