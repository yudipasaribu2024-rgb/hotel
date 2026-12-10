
<?php
session_start();
include 'koneksi.php';

if (!isset($_SESSION['id_user'])) {
    header("Location: /Hotel2/login.php");
    exit;
}

$pesan = "";
$edit = null;
$detail = null;

// ==========================
// KONFIRMASI RESERVASI
// ==========================
if (isset($_POST['konfirmasi'])) {
    $id = (int)$_POST['id_reservasi'];

    $stmt = mysqli_prepare($koneksi, "
        UPDATE reservasi
        SET status = 'Dikonfirmasi'
        WHERE id_reservasi = ?
        AND LOWER(status) IN
        ('menunggu', 'menunggu konfirmasi', 'pending')
    ");

    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt) &&
        mysqli_stmt_affected_rows($stmt) > 0) {
        header("Location: reservasi.php?pesan=confirmed");
        exit;
    }

    $pesan = "Reservasi tidak dapat dikonfirmasi.";
}

// ==========================
// SELESAIKAN RESERVASI
// ==========================
if (isset($_POST['selesaikan'])) {
    $id = (int)$_POST['id_reservasi'];

    $stmt = mysqli_prepare($koneksi, "
        UPDATE reservasi
        SET status = 'Selesai'
        WHERE id_reservasi = ?
        AND LOWER(status) = 'dikonfirmasi'
        AND CURDATE() >= tgl_checkin
    ");

    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt) &&
        mysqli_stmt_affected_rows($stmt) > 0) {
        header("Location: reservasi.php?pesan=finished");
        exit;
    }

    $pesan = "Reservasi tidak dapat diselesaikan. Periksa status dan tanggal check-in.";
}

// ==========================
// BATALKAN RESERVASI
// ==========================
if (isset($_POST['batalkan'])) {
    $id = (int)$_POST['id_reservasi'];

    $stmt = mysqli_prepare($koneksi, "
        UPDATE reservasi
        SET status = 'Dibatalkan'
        WHERE id_reservasi = ?
        AND LOWER(status) NOT LIKE '%selesai%'
        AND LOWER(status) NOT LIKE '%batal%'
    ");

    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt) &&
        mysqli_stmt_affected_rows($stmt) > 0) {
        header("Location: reservasi.php?pesan=cancelled");
        exit;
    }

    $pesan = "Reservasi tidak dapat dibatalkan.";
}

// ==========================
// HAPUS RESERVASI YANG SUDAH CHECK-OUT
// ==========================
if (isset($_POST['hapus'])) {
    $id = (int)$_POST['id_reservasi'];

    $stmt = mysqli_prepare($koneksi, "
        DELETE FROM reservasi
        WHERE id_reservasi = ?
          AND tgl_checkout <= CURDATE()
          AND (
              LOWER(status) LIKE '%selesai%'
              OR LOWER(status) = 'dikonfirmasi'
          )
    ");

    mysqli_stmt_bind_param($stmt, "i", $id);

    try {
        if (mysqli_stmt_execute($stmt) &&
            mysqli_stmt_affected_rows($stmt) > 0) {
            header("Location: reservasi.php?pesan=deleted");
            exit;
        }

        $pesan = "Reservasi belum melewati tanggal check-out atau tidak memenuhi syarat untuk dihapus.";
    } catch (mysqli_sql_exception $e) {
        $pesan = "Reservasi tidak dapat dihapus karena masih terhubung dengan data pembayaran atau data lainnya.";
    }
}

// ==========================
// UPDATE RESERVASI
// ==========================
if (isset($_POST['update'])) {
    $id = (int)$_POST['id_reservasi'];
    $checkin = $_POST['tgl_checkin'];
    $checkout = $_POST['tgl_checkout'];
    $total_biaya = (float)$_POST['total_biaya'];
    $status = trim($_POST['status']);

    $status_valid = [
        'Menunggu',
        'Dikonfirmasi',
        'Dibatalkan',
        'Selesai'
    ];

    if (
        empty($checkin) ||
        empty($checkout) ||
        strtotime($checkout) <= strtotime($checkin) ||
        $total_biaya < 0 ||
        !in_array($status, $status_valid, true)
    ) {
        $pesan = "Tanggal, total biaya, atau status tidak valid.";
    } else {
        $stmt = mysqli_prepare($koneksi, "
            UPDATE reservasi
            SET tgl_checkin = ?,
                tgl_checkout = ?,
                total_biaya = ?,
                status = ?
            WHERE id_reservasi = ?
        ");

        mysqli_stmt_bind_param(
            $stmt,
            "ssdsi",
            $checkin,
            $checkout,
            $total_biaya,
            $status,
            $id
        );

        if (mysqli_stmt_execute($stmt)) {
            header("Location: reservasi.php?pesan=updated");
            exit;
        }

        $pesan = "Gagal memperbarui reservasi: " .
                 mysqli_stmt_error($stmt);
    }
}

// ==========================
// NOTIFIKASI
// ==========================
if (isset($_GET['pesan'])) {
    $notifikasi = [
        'updated' => 'Data reservasi berhasil diperbarui.',
        'confirmed' => 'Reservasi berhasil dikonfirmasi.',
        'finished' => 'Reservasi berhasil diselesaikan.',
        'cancelled' => 'Reservasi berhasil dibatalkan.',
        'deleted' => 'Data reservasi berhasil dihapus.'
    ];

    $kode = $_GET['pesan'];

    if (isset($notifikasi[$kode])) {
        $pesan = $notifikasi[$kode];
    }
}

// ==========================
// AMBIL DATA RESERVASI
// ==========================
$query = mysqli_query($koneksi, "
    SELECT
        r.id_reservasi,
        r.id_tamu,
        r.id_kamar,
        r.tgl_checkin,
        r.tgl_checkout,
        r.status,
        r.sumber,
        r.total_biaya,
        t.nama,
        t.no_hp,
        t.email,
        k.no_kamar,
        tk.nama_tipe,

        CASE
            WHEN LOWER(COALESCE(r.status, '')) LIKE '%batal%'
                THEN 'Dibatalkan'

            WHEN LOWER(COALESCE(r.status, '')) LIKE '%selesai%'
                THEN 'Selesai'

            WHEN LOWER(COALESCE(r.status, '')) LIKE '%menunggu%'
                OR LOWER(COALESCE(r.status, '')) LIKE '%pending%'
                THEN 'Menunggu Konfirmasi'

            WHEN LOWER(COALESCE(r.status, '')) LIKE '%dikonfirmasi%'
                 AND CURDATE() >= r.tgl_checkout
                THEN 'Selesai'

            WHEN LOWER(COALESCE(r.status, '')) LIKE '%dikonfirmasi%'
                 AND CURDATE() >= r.tgl_checkin
                THEN 'Sedang Menginap'

            ELSE 'Dikonfirmasi'
        END AS status_tampilan

    FROM reservasi r
    LEFT JOIN tamu t ON r.id_tamu = t.id_tamu
    LEFT JOIN kamar k ON r.id_kamar = k.id_kamar
    LEFT JOIN tipe_kamar tk ON k.id_tipe = tk.id_tipe
    ORDER BY r.id_reservasi DESC
");

if (!$query) {
    die("Query gagal: " . mysqli_error($koneksi));
}

$data_reservasi = [];

$total = 0;
$menunggu = 0;
$sedang = 0;
$selesai = 0;
$batal = 0;

while ($row = mysqli_fetch_assoc($query)) {
    $data_reservasi[] = $row;

    $status = $row['status_tampilan'];

    $total++;

    if ($status == 'Menunggu Konfirmasi') {
        $menunggu++;
    } elseif ($status == 'Sedang Menginap') {
        $sedang++;
    } elseif ($status == 'Selesai') {
        $selesai++;
    } elseif ($status == 'Dibatalkan') {
        $batal++;
    }
}

$data_tampil = $data_reservasi;

// ==========================
// AMBIL DATA EDIT
// ==========================
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];

    $stmt = mysqli_prepare($koneksi, "
        SELECT *
        FROM reservasi
        WHERE id_reservasi = ?
    ");

    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);

    $edit = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    );
}

// ==========================
// AMBIL DATA DETAIL
// ==========================
if (isset($_GET['detail'])) {
    $id = (int)$_GET['detail'];

    foreach ($data_reservasi as $item) {
        if ((int)$item['id_reservasi'] === $id) {
            $detail = $item;
            break;
        }
    }
}

// ==========================
// FUNGSI
// ==========================
function e($value) {
    return htmlspecialchars(
        $value ?? '',
        ENT_QUOTES,
        'UTF-8'
    );
}

function rupiah($angka) {
    return 'Rp ' . number_format(
        (float)$angka,
        0,
        ',',
        '.'
    );
}
?>

<!DOCTYPE html>
<html lang="id">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Data Reservasi - Hotel Indah</title>

<style>

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
    font-family: Arial, sans-serif;
}

body {
    background: #f1f5fb;
    color: #172b4d;
}

/* SIDEBAR */

.sidebar {
    width: 245px;
    height: 100vh;
    background: #061a3a;
    position: fixed;
    left: 0;
    top: 0;
    padding: 25px 17px;
    color: white;
    overflow-y: auto;
}

.logo {
    padding: 8px 10px 30px;
    border-bottom: 1px solid #29405f;
    margin-bottom: 25px;
}

.logo h2 {
    color: #ffc02e;
    font-size: 23px;
}

.logo p {
    font-size: 11px;
    color: #b8c6d9;
    margin-top: 5px;
}

.sidebar a {
    display: block;
    color: #dce6f3;
    text-decoration: none;
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 7px;
    font-size: 14px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #0752a0;
    color: white;
}

.sidebar .back {
    margin-top: 30px;
    border-top: 1px solid #29405f;
    padding-top: 22px;
}

/* MAIN */

.main {
    margin-left: 245px;
    padding: 30px;
}

.header {
    margin-bottom: 25px;
}

.header h1 {
    font-size: 27px;
    margin-bottom: 8px;
}

.header p {
    color: #718096;
    font-size: 14px;
}

/* STATISTIK */

.cards {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 16px;
    margin-bottom: 25px;
}

.card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 3px 12px #dce3ee;
}

.card p {
    color: #718096;
    font-size: 13px;
}

.card h2 {
    font-size: 27px;
    margin-top: 10px;
    color: #0752a0;
}

/* PANEL */

.panel {
    background: white;
    padding: 24px;
    border-radius: 12px;
    box-shadow: 0 3px 12px #dce3ee;
    margin-bottom: 22px;
}

.panel h3 {
    margin-bottom: 18px;
}

.alert {
    padding: 13px 16px;
    border-radius: 8px;
    margin-bottom: 20px;
    background: #e8f1ff;
    color: #0752a0;
}

/* SEARCH */

.search-area {
    display: grid;
    grid-template-columns: minmax(200px, 1fr) 230px;
    gap: 12px;
    margin-bottom: 20px;
}

input, select {
    padding: 11px;
    border: 1px solid #d6deea;
    border-radius: 7px;
    width: 100%;
    font-size: 14px;
    background: white;
}

/* TABLE */

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1050px;
}

th, td {
    padding: 14px 12px;
    border-bottom: 1px solid #edf0f5;
    text-align: left;
    font-size: 13px;
}

th {
    background: #f5f7fb;
    color: #52647e;
}

/* STATUS */

.status {
    display: inline-block;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
    white-space: nowrap;
}

.hijau {
    background: #dcfce7;
    color: #15803d;
}

.biru {
    background: #dbeafe;
    color: #1d4ed8;
}

.merah {
    background: #fee2e2;
    color: #b91c1c;
}

.kuning {
    background: #fef3c7;
    color: #92400e;
}

.abu {
    background: #e5e7eb;
    color: #374151;
}

/* BUTTON */

.btn {
    display: inline-block;
    padding: 8px 11px;
    border-radius: 6px;
    text-decoration: none;
    font-size: 12px;
    border: none;
    cursor: pointer;
    margin: 2px;
    white-space: nowrap;
}

.btn-detail {
    background: #0752a0;
    color: white;
}

.btn-edit {
    background: #d97706;
    color: white;
}

.btn-confirm,
.btn-finish {
    background: #15803d;
    color: white;
}

.btn-danger {
    background: #dc2626;
    color: white;
}

.btn-save {
    background: #0752a0;
    color: white;
    padding: 12px 20px;
}

.btn-cancel {
    background: #e5e7eb;
    color: #333;
    padding: 12px 20px;
}

/* FORM */

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
}

.form-group label {
    display: block;
    margin-bottom: 7px;
    font-size: 13px;
    font-weight: bold;
}

.form-actions {
    grid-column: 1 / -1;
    display: flex;
    gap: 10px;
}

/* DETAIL */

.detail-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.detail-item {
    padding: 13px;
    background: #f5f7fb;
    border-radius: 8px;
}

.detail-item small {
    color: #718096;
    display: block;
    margin-bottom: 7px;
}

.detail-item strong {
    font-size: 14px;
}

/* RESPONSIVE */

@media(max-width:1250px) {
    .cards {
        grid-template-columns: repeat(3, 1fr);
    }
}

@media(max-width:1100px) {
    .cards {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width:900px) {
    .sidebar {
        width: 190px;
    }

    .main {
        margin-left: 190px;
        padding: 20px;
    }
}

@media(max-width:600px) {
    .sidebar {
        position: static;
        width: 100%;
        height: auto;
    }

    .main {
        margin-left: 0;
        padding: 15px;
    }

    .cards,
    .form-grid,
    .detail-grid,
    .search-area {
        grid-template-columns: 1fr;
    }
}

</style>
</head>

<body>

<!-- SIDEBAR -->
<div class="sidebar">

    <div class="logo">
        <h2>HI HOTEL</h2>
        <p>HOTEL INDAH - ADMIN</p>
    </div>

    <a href="/Hotel2/admin.php">
        Dashboard
    </a>

    <a href="/Hotel2/kamar.php">
        Data Kamar
    </a>

    <a href="/Hotel2/tamu.php">
        Data Tamu
    </a>

    <a href="/Hotel2/reservasi.php" class="active">
        Data Reservasi
    </a>

    <a href="/Hotel2/pembayaran.php">
        Data Pembayaran
    </a>

    <div class="back">

        <a href="/Hotel2/index.php">
            Kembali ke Website
        </a>

        <a href="/Hotel2/logout.php">
            Logout
        </a>

    </div>

</div>

<!-- MAIN -->
<div class="main">

    <div class="header">

        <h1>Data Reservasi</h1>

        <p>
            Kelola pemesanan kamar Hotel Indah.
        </p>

    </div>

    <?php if ($pesan != ""): ?>
        <div class="alert">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <div class="cards">

        <div class="card">
            <p>Total Reservasi</p>
            <h2><?= $total ?></h2>
        </div>

        <div class="card">
            <p>Menunggu Konfirmasi</p>
            <h2><?= $menunggu ?></h2>
        </div>

        <div class="card">
            <p>Sedang Menginap</p>
            <h2><?= $sedang ?></h2>
        </div>

        <div class="card">
            <p>Reservasi Selesai</p>
            <h2><?= $selesai ?></h2>
        </div>

        <div class="card">
            <p>Dibatalkan</p>
            <h2><?= $batal ?></h2>
        </div>

    </div>

    <!-- PENGELOLAAN RESERVASI -->
    <div class="panel">

        <h3>Pengelolaan Reservasi</h3>

        <!-- PENCARIAN -->
        <div class="search-area">

            <input
                type="text"
                id="cari"
                placeholder="Cari nama tamu atau nomor kamar..."
            >

            <select id="filterStatus">

                <option value="semua">
                    Semua Status Reservasi
                </option>

                <option value="menunggu">
                    Menunggu Konfirmasi
                </option>

                <option value="dikonfirmasi">
                    Dikonfirmasi
                </option>

                <option value="menginap">
                    Sedang Menginap
                </option>

                <option value="selesai">
                    Selesai
                </option>

                <option value="dibatalkan">
                    Dibatalkan
                </option>

            </select>

        </div>

        <!-- TABEL -->
        <div class="table-wrap">

            <table id="tabelReservasi">

                <thead>
                    <tr>
                        <th>No</th>
                        <th>ID Reservasi</th>
                        <th>Nama Tamu</th>
                        <th>No. Kamar</th>
                        <th>Tipe Kamar</th>
                        <th>Check-in</th>
                        <th>Check-out</th>
                        <th>Total Biaya</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($data_tampil) > 0): ?>

                    <?php $no = 1; ?>

                    <?php foreach ($data_tampil as $r): ?>

                        <?php
                        $status = $r['status_tampilan'];
                        $warna = 'abu';

                        if ($status == 'Dibatalkan') {
                            $warna = 'merah';
                        } elseif ($status == 'Selesai') {
                            $warna = 'biru';
                        } elseif (
                            $status == 'Dikonfirmasi' ||
                            $status == 'Sedang Menginap'
                        ) {
                            $warna = 'hijau';
                        } elseif ($status == 'Menunggu Konfirmasi') {
                            $warna = 'kuning';
                        }
                        ?>

                        <tr data-status="<?= e(strtolower($status)) ?>">

                            <td><?= $no++ ?></td>

                            <td>
                                R<?= str_pad(
                                    $r['id_reservasi'],
                                    3,
                                    '0',
                                    STR_PAD_LEFT
                                ) ?>
                            </td>

                            <td><?= e($r['nama']) ?></td>

                            <td><?= e($r['no_kamar']) ?></td>

                            <td><?= e($r['nama_tipe']) ?></td>

                            <td><?= e($r['tgl_checkin']) ?></td>

                            <td><?= e($r['tgl_checkout']) ?></td>

                            <td><?= rupiah($r['total_biaya']) ?></td>

                            <td>
                                <span class="status <?= $warna ?>">
                                    <?= e($status) ?>
                                </span>
                            </td>

                            <td>

                                <!-- DETAIL -->
                                <a class="btn btn-detail"
                                   href="reservasi.php?detail=<?= (int)$r['id_reservasi'] ?>">
                                    Detail
                                </a>

                                <!-- KONFIRMASI -->
                                <?php if ($status == 'Menunggu Konfirmasi'): ?>

                                    <form method="POST"
                                          style="display:inline;"
                                          onsubmit="return confirm('Apakah kamu yakin ingin mengonfirmasi reservasi ini?')">

                                        <input type="hidden"
                                               name="id_reservasi"
                                               value="<?= (int)$r['id_reservasi'] ?>">

                                        <button type="submit"
                                                name="konfirmasi"
                                                class="btn btn-confirm">
                                            Konfirmasi
                                        </button>

                                    </form>

                                <?php endif; ?>

                                <!-- SELESAIKAN -->
                                <?php if ($status == 'Dikonfirmasi' || $status == 'Sedang Menginap'): ?>

                                    <form method="POST"
                                          style="display:inline;"
                                          onsubmit="return confirm('Tandai reservasi ini sudah selesai menginap?')">

                                        <input type="hidden"
                                               name="id_reservasi"
                                               value="<?= (int)$r['id_reservasi'] ?>">

                                        <button type="submit"
                                                name="selesaikan"
                                                class="btn btn-finish">
                                            Selesaikan
                                        </button>

                                    </form>

                                <?php endif; ?>

                                <!-- BATALKAN DAN EDIT -->
                                <?php if (
                                    $status == 'Menunggu Konfirmasi' ||
                                    $status == 'Dikonfirmasi' ||
                                    $status == 'Sedang Menginap'
                                ): ?>

                                    <form method="POST"
                                          style="display:inline;"
                                          onsubmit="return confirm('Yakin ingin membatalkan reservasi ini?')">

                                        <input type="hidden"
                                               name="id_reservasi"
                                               value="<?= (int)$r['id_reservasi'] ?>">

                                        <button type="submit"
                                                name="batalkan"
                                                class="btn btn-danger">
                                            Batalkan
                                        </button>

                                    </form>

                                    <a class="btn btn-edit"
                                       href="reservasi.php?edit=<?= (int)$r['id_reservasi'] ?>">
                                        Edit
                                    </a>

                                <?php endif; ?>

                                <!-- HAPUS HANYA JIKA CHECK-OUT SUDAH TERLEWATI -->
                                <?php if (
                                    $status == 'Selesai' &&
                                    $r['tgl_checkout'] <= date('Y-m-d')
                                ): ?>

                                    <form method="POST"
                                          style="display:inline;"
                                          onsubmit="return confirm('Yakin ingin menghapus permanen reservasi yang sudah selesai ini?')">

                                        <input type="hidden"
                                               name="id_reservasi"
                                               value="<?= (int)$r['id_reservasi'] ?>">

                                        <button type="submit"
                                                name="hapus"
                                                class="btn btn-danger">
                                            Hapus
                                        </button>

                                    </form>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="10"
                            style="text-align:center;padding:25px;">
                            Belum ada data reservasi.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <!-- FORM EDIT -->
    <?php if ($edit): ?>

        <div class="panel">

            <h3>Edit Data Reservasi</h3>

            <form method="POST" class="form-grid">

                <input
                    type="hidden"
                    name="id_reservasi"
                    value="<?= e($edit['id_reservasi']) ?>"
                >

                <div class="form-group">

                    <label>Tanggal Check-in</label>

                    <input
                        type="date"
                        name="tgl_checkin"
                        required
                        value="<?= e($edit['tgl_checkin']) ?>"
                    >

                </div>

                <div class="form-group">

                    <label>Tanggal Check-out</label>

                    <input
                        type="date"
                        name="tgl_checkout"
                        required
                        value="<?= e($edit['tgl_checkout']) ?>"
                    >

                </div>

                <div class="form-group">

                    <label>Total Biaya (Rp)</label>

                    <input
                        type="number"
                        name="total_biaya"
                        min="0"
                        required
                        value="<?= e($edit['total_biaya']) ?>"
                    >

                </div>

                <div class="form-group">

                    <label>Status Reservasi</label>

                    <select name="status" required>

                        <option value="Menunggu"
                            <?= in_array(
                                strtolower($edit['status']),
                                ['menunggu', 'menunggu konfirmasi', 'pending']
                            ) ? 'selected' : '' ?>>
                            Menunggu Konfirmasi
                        </option>

                        <option value="Dikonfirmasi"
                            <?= strtolower($edit['status']) == 'dikonfirmasi'
                                ? 'selected' : '' ?>>
                            Dikonfirmasi
                        </option>

                        <option value="Selesai"
                            <?= strtolower($edit['status']) == 'selesai'
                                ? 'selected' : '' ?>>
                            Selesai
                        </option>

                        <option value="Dibatalkan"
                            <?= strpos(strtolower($edit['status']), 'batal') !== false
                                ? 'selected' : '' ?>>
                            Dibatalkan
                        </option>

                    </select>

                </div>

                <div class="form-actions">

                    <button
                        type="submit"
                        name="update"
                        class="btn btn-save">
                        Simpan Perubahan
                    </button>

                    <a
                        href="reservasi.php"
                        class="btn btn-cancel">
                        Batal
                    </a>

                </div>

            </form>

        </div>

    <?php endif; ?>

    <!-- DETAIL RESERVASI -->
    <?php if ($detail): ?>

        <div class="panel">

            <h3>
                Detail Reservasi #<?= e($detail['id_reservasi']) ?>
            </h3>

            <div class="detail-grid">

                <div class="detail-item">
                    <small>Nama Tamu</small>
                    <strong><?= e($detail['nama']) ?></strong>
                </div>

                <div class="detail-item">
                    <small>Nomor HP</small>
                    <strong><?= e($detail['no_hp']) ?></strong>
                </div>

                <div class="detail-item">
                    <small>Email</small>
                    <strong><?= e($detail['email']) ?></strong>
                </div>

                <div class="detail-item">
                    <small>Nomor Kamar</small>
                    <strong><?= e($detail['no_kamar']) ?></strong>
                </div>

                <div class="detail-item">
                    <small>Tipe Kamar</small>
                    <strong><?= e($detail['nama_tipe']) ?></strong>
                </div>

                <div class="detail-item">
                    <small>Tanggal Check-in</small>
                    <strong><?= e($detail['tgl_checkin']) ?></strong>
                </div>

                <div class="detail-item">
                    <small>Tanggal Check-out</small>
                    <strong><?= e($detail['tgl_checkout']) ?></strong>
                </div>

                <div class="detail-item">
                    <small>Total Biaya</small>
                    <strong><?= rupiah($detail['total_biaya']) ?></strong>
                </div>

                <div class="detail-item">
                    <small>Sumber Reservasi</small>
                    <strong><?= e($detail['sumber'] ?: '-') ?></strong>
                </div>

                <div class="detail-item">
                    <small>Status Reservasi</small>
                    <strong><?= e($detail['status_tampilan']) ?></strong>
                </div>

            </div>

            <br>

            <a href="reservasi.php"
               class="btn btn-cancel">
                Tutup Detail
            </a>

        </div>

    <?php endif; ?>

</div>

<!-- JAVASCRIPT PENCARIAN DAN FILTER -->
<script>

const cari = document.getElementById('cari');
const filterStatus = document.getElementById('filterStatus');

if (cari && filterStatus) {

    const baris = document.querySelectorAll(
        '#tabelReservasi tbody tr'
    );

    function tampilkanData() {

        const kata = cari.value.toLowerCase();
        const pilihan = filterStatus.value;

        baris.forEach(row => {

            const isi = row.innerText.toLowerCase();
            const status = row.dataset.status;

            const cocokCari = isi.includes(kata);

            let cocokStatus = pilihan === 'semua';

            if (pilihan === 'menunggu') {
                cocokStatus = status === 'menunggu konfirmasi';
            } else if (pilihan === 'dikonfirmasi') {
                cocokStatus = status === 'dikonfirmasi';
            } else if (pilihan === 'menginap') {
                cocokStatus = status === 'sedang menginap';
            } else if (pilihan === 'selesai') {
                cocokStatus = status === 'selesai';
            } else if (pilihan === 'dibatalkan') {
                cocokStatus = status === 'dibatalkan';
            }

            row.style.display =
                cocokCari && cocokStatus ? '' : 'none';

        });
    }

    cari.addEventListener('input', tampilkanData);
    filterStatus.addEventListener('change', tampilkanData);
}

</script>

</body>
</html>
