
<?php
session_start();
include 'koneksi.php';

if (!isset($_SESSION['id_user'])) {
    header("Location: ../login.php");
    exit;
}

$pesan = "";
$edit = null;

// ==========================
// EDIT DATA TAMU
// ==========================
if (isset($_POST['update'])) {
    $id = (int) $_POST['id_tamu'];
    $nama = trim($_POST['nama']);
    $identitas = trim($_POST['no_identitas']);
    $hp = trim($_POST['no_hp']);
    $email = trim($_POST['email']);
    $alamat = trim($_POST['alamat']);

    $stmt = mysqli_prepare($koneksi, "
        UPDATE tamu
        SET nama=?, no_identitas=?, no_hp=?, email=?, alamat=?
        WHERE id_tamu=?
    ");

    mysqli_stmt_bind_param(
        $stmt,
        "sssssi",
        $nama,
        $identitas,
        $hp,
        $email,
        $alamat,
        $id
    );

    if (mysqli_stmt_execute($stmt)) {
        header("Location: tamu.php?pesan=updated");
        exit;
    } else {
        $pesan = "Gagal memperbarui data tamu.";
    }
}

// ==========================
// HAPUS PERMANEN DATA TAMU
// ==========================
if (isset($_POST['hapus'])) {
    $id = (int) $_POST['id_tamu'];

    mysqli_begin_transaction($koneksi);

    try {
        // Cek apakah tamu masih memiliki reservasi aktif
        $cek = mysqli_prepare($koneksi, "
            SELECT COUNT(*) AS jumlah
            FROM reservasi
            WHERE id_tamu=?
            AND LOWER(status) NOT LIKE '%batal%'
            AND tgl_checkout > CURDATE()
        ");

        mysqli_stmt_bind_param($cek, "i", $id);
        mysqli_stmt_execute($cek);

        $data_cek = mysqli_fetch_assoc(
            mysqli_stmt_get_result($cek)
        );

        if ($data_cek['jumlah'] > 0) {
            throw new Exception(
                "Tamu masih memiliki reservasi yang belum selesai."
            );
        }

        // Pastikan data tamu tersedia
        $cek_tamu = mysqli_prepare($koneksi, "
            SELECT id_tamu FROM tamu WHERE id_tamu=?
        ");

        mysqli_stmt_bind_param($cek_tamu, "i", $id);
        mysqli_stmt_execute($cek_tamu);

        $data_tamu_cek = mysqli_fetch_assoc(
            mysqli_stmt_get_result($cek_tamu)
        );

        if (!$data_tamu_cek) {
            throw new Exception("Data tamu tidak ditemukan.");
        }

        // Hapus pembayaran yang berhubungan dengan reservasi tamu
        $hapus_pembayaran = mysqli_prepare($koneksi, "
            DELETE FROM pembayaran
            WHERE id_reservasi IN (
                SELECT id_reservasi
                FROM reservasi
                WHERE id_tamu=?
            )
        ");

        mysqli_stmt_bind_param($hapus_pembayaran, "i", $id);
        mysqli_stmt_execute($hapus_pembayaran);

        // Hapus seluruh reservasi milik tamu
        $hapus_reservasi = mysqli_prepare($koneksi, "
            DELETE FROM reservasi
            WHERE id_tamu=?
        ");

        mysqli_stmt_bind_param($hapus_reservasi, "i", $id);
        mysqli_stmt_execute($hapus_reservasi);

        // Hapus data tamu
        $hapus_tamu = mysqli_prepare($koneksi, "
            DELETE FROM tamu
            WHERE id_tamu=?
        ");

        mysqli_stmt_bind_param($hapus_tamu, "i", $id);
        mysqli_stmt_execute($hapus_tamu);

        mysqli_commit($koneksi);

        header("Location: tamu.php?pesan=deleted");
        exit;

    } catch (Exception $e) {
        mysqli_rollback($koneksi);

        $pesan = "Gagal menghapus data: " . $e->getMessage();

    } catch (mysqli_sql_exception $e) {
        mysqli_rollback($koneksi);

        $pesan = "Gagal menghapus data karena masih ada data lain yang terhubung. Periksa relasi database.";
    }
}

// ==========================
// AMBIL DATA EDIT
// ==========================
if (isset($_GET['edit'])) {
    $id = (int) $_GET['edit'];

    $stmt = mysqli_prepare($koneksi, "
        SELECT * FROM tamu WHERE id_tamu=?
    ");

    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);

    $edit = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    );
}

// ==========================
// NOTIFIKASI
// ==========================
if (isset($_GET['pesan'])) {
    $notifikasi = [
        'updated' => 'Data tamu berhasil diperbarui.',
        'deleted' => 'Data tamu dan seluruh riwayat terkait berhasil dihapus permanen.'
    ];

    $kode = $_GET['pesan'];

    if (isset($notifikasi[$kode])) {
        $pesan = $notifikasi[$kode];
    }
}

// ==========================
// AMBIL DATA TAMU
// ==========================
$query = mysqli_query($koneksi, "
    SELECT
        t.*,
        r.tgl_checkin,
        r.tgl_checkout,
        r.status AS status_reservasi,

        CASE
            WHEN r.id_reservasi IS NULL THEN 'Belum Reservasi'
            WHEN LOWER(r.status) LIKE '%batal%' THEN 'Dibatalkan'
            WHEN CURDATE() >= r.tgl_checkout THEN 'Sudah Check-out'
            WHEN CURDATE() >= r.tgl_checkin THEN 'Sedang Menginap'
            ELSE 'Menunggu Check-in'
        END AS status_tamu

    FROM tamu t

    LEFT JOIN (
        SELECT r1.*
        FROM reservasi r1
        INNER JOIN (
            SELECT
                id_tamu,
                MAX(id_reservasi) AS reservasi_terakhir
            FROM reservasi
            GROUP BY id_tamu
        ) r2
        ON r1.id_reservasi = r2.reservasi_terakhir
    ) r
    ON t.id_tamu = r.id_tamu

    ORDER BY t.id_tamu DESC
");

if (!$query) {
    die("Query gagal: " . mysqli_error($koneksi));
}

$data_tamu = [];
$total = 0;
$sedang = 0;
$checkout = 0;
$batal = 0;

while ($row = mysqli_fetch_assoc($query)) {
    $data_tamu[] = $row;

    if (($row['status_arsip'] ?? 'aktif') == 'aktif') {
        $total++;

        if ($row['status_tamu'] == 'Sedang Menginap') {
            $sedang++;
        }

        if ($row['status_tamu'] == 'Sudah Check-out') {
            $checkout++;
        }

        if ($row['status_tamu'] == 'Dibatalkan') {
            $batal++;
        }
    }
}

function e($value) {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Data Tamu - Hotel Indah</title>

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

.sidebar {
    width: 245px;
    height: 100vh;
    background: #061a3a;
    position: fixed;
    left: 0;
    top: 0;
    padding: 25px 17px;
    color: white;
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

.cards {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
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

.search-area {
    display: grid;
    grid-template-columns: minmax(200px, 1fr) 220px 240px;
    gap: 12px;
    margin-bottom: 20px;
}

input, select, textarea {
    padding: 11px;
    border: 1px solid #d6deea;
    border-radius: 7px;
    width: 100%;
    font-size: 14px;
    background: white;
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

.table-wrap {
    overflow-x: auto;
}

.status {
    display: inline-block;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
}

.hijau { background: #dcfce7; color: #15803d; }
.biru { background: #dbeafe; color: #1d4ed8; }
.merah { background: #fee2e2; color: #b91c1c; }
.kuning { background: #fef3c7; color: #92400e; }
.abu { background: #e5e7eb; color: #374151; }

.btn {
    display: inline-block;
    padding: 8px 11px;
    border-radius: 6px;
    text-decoration: none;
    font-size: 12px;
    border: none;
    cursor: pointer;
    margin: 2px;
}

.btn-edit {
    background: #0752a0;
    color: white;
}

.btn-delete {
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

.form-group.full,
.form-actions {
    grid-column: 1 / -1;
}

.form-actions {
    display: flex;
    gap: 10px;
}

@media(max-width: 1100px) {
    .search-area {
        grid-template-columns: 1fr 1fr;
    }

    .search-area input {
        grid-column: 1 / -1;
    }

    .cards {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 900px) {
    .sidebar {
        width: 190px;
    }

    .main {
        margin-left: 190px;
        padding: 20px;
    }
}

@media(max-width: 600px) {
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
    .search-area {
        grid-template-columns: 1fr;
    }

    .search-area input {
        grid-column: auto;
    }
}
</style>
</head>

<body>

<div class="sidebar">
    <div class="logo">
        <h2>HI HOTEL</h2>
        <p>HOTEL INDAH - ADMIN</p>
    </div>

    <a href="http://localhost/Hotel2/admin.php">Dashboard</a>
    <a href="kamar.php">Data Kamar</a>
    <a href="tamu.php" class="active">Data Tamu</a>
    <a href="reservasi.php">Data Reservasi</a>
    <a href="pembayaran.php">Data Pembayaran</a>

    <div class="back">
        <a href="../index.php">Kembali ke Website</a>
    </div>
</div>

<div class="main">

    <div class="header">
        <h1>Data Tamu</h1>
        <p>Kelola informasi tamu dan riwayat menginap Hotel Indah.</p>
    </div>

    <?php if ($pesan != ""): ?>
        <div class="alert"><?= e($pesan) ?></div>
    <?php endif; ?>

    <div class="cards">
        <div class="card">
            <p>Total Tamu Aktif</p>
            <h2><?= $total ?></h2>
        </div>

        <div class="card">
            <p>Sedang Menginap</p>
            <h2><?= $sedang ?></h2>
        </div>

        <div class="card">
            <p>Sudah Check-out</p>
            <h2><?= $checkout ?></h2>
        </div>

        <div class="card">
            <p>Reservasi Dibatalkan</p>
            <h2><?= $batal ?></h2>
        </div>
    </div>

    <?php if ($edit): ?>
    <div class="panel">
        <h3>Edit Data Tamu</h3>

        <form method="POST" class="form-grid">
            <input type="hidden" name="id_tamu"
                   value="<?= e($edit['id_tamu']) ?>">

            <div class="form-group">
                <label>Nama Tamu</label>
                <input type="text" name="nama" required
                       value="<?= e($edit['nama']) ?>">
            </div>

            <div class="form-group">
                <label>Nomor Identitas</label>
                <input type="text" name="no_identitas"
                       value="<?= e($edit['no_identitas']) ?>">
            </div>

            <div class="form-group">
                <label>Nomor HP</label>
                <input type="text" name="no_hp"
                       value="<?= e($edit['no_hp']) ?>">
            </div>

            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email"
                       value="<?= e($edit['email']) ?>">
            </div>

            <div class="form-group full">
                <label>Alamat</label>
                <textarea name="alamat" rows="3"><?= e($edit['alamat']) ?></textarea>
            </div>

            <div class="form-actions">
                <button type="submit" name="update"
                        class="btn btn-save">
                    Simpan Perubahan
                </button>

                <a href="tamu.php" class="btn btn-cancel">
                    Batal
                </a>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="panel">
        <h3>Daftar Seluruh Tamu</h3>

        <div class="search-area">
            <input type="text" id="cari"
                   placeholder="Cari nama atau nomor HP...">

            <select id="filterArsip">
                <option value="semua">Semua Status Arsip</option>
                <option value="aktif">Tamu Aktif</option>
                <option value="arsip">Tamu Diarsipkan</option>
            </select>

            <select id="filterStatus">
                <option value="semua">Semua Status Menginap</option>
                <option value="Sedang Menginap">Sedang Menginap</option>
                <option value="Sudah Check-out">Sudah Check-out</option>
                <option value="Menunggu Check-in">Menunggu Check-in</option>
                <option value="Dibatalkan">Dibatalkan</option>
                <option value="Belum Reservasi">Belum Reservasi</option>
            </select>
        </div>

        <div class="table-wrap">
            <table id="tabelTamu">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama Tamu</th>
                        <th>No. Identitas</th>
                        <th>No. HP</th>
                        <th>Email</th>
                        <th>Check-in</th>
                        <th>Check-out</th>
                        <th>Status Menginap</th>
                        <th>Status Arsip</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>
                <?php $no = 1; ?>

                <?php foreach ($data_tamu as $tamu): ?>
                    <?php
                    $status = $tamu['status_tamu'];
                    $warna = 'abu';

                    if ($status == 'Sedang Menginap') {
                        $warna = 'hijau';
                    } elseif ($status == 'Sudah Check-out') {
                        $warna = 'biru';
                    } elseif ($status == 'Dibatalkan') {
                        $warna = 'merah';
                    } elseif ($status == 'Menunggu Check-in') {
                        $warna = 'kuning';
                    }

                    $arsip = $tamu['status_arsip'] ?? 'aktif';
                    ?>

                    <tr data-status="<?= e($status) ?>"
                        data-arsip="<?= e($arsip) ?>">

                        <td><?= $no++ ?></td>
                        <td><?= e($tamu['nama']) ?></td>
                        <td><?= e($tamu['no_identitas']) ?></td>
                        <td><?= e($tamu['no_hp']) ?></td>
                        <td><?= e($tamu['email']) ?></td>
                        <td><?= e($tamu['tgl_checkin'] ?: '-') ?></td>
                        <td><?= e($tamu['tgl_checkout'] ?: '-') ?></td>

                        <td>
                            <span class="status <?= $warna ?>">
                                <?= e($status) ?>
                            </span>
                        </td>

                        <td>
                            <?php if ($arsip == 'arsip'): ?>
                                <span class="status abu">Diarsipkan</span>
                            <?php else: ?>
                                <span class="status hijau">Aktif</span>
                            <?php endif; ?>
                        </td>

                        <td>
                            <a class="btn btn-edit"
                               href="tamu.php?edit=<?= (int)$tamu['id_tamu'] ?>">
                                Edit
                            </a>

                            <?php
                            // Tombol hapus ditampilkan untuk tamu
                            // yang belum reservasi, sudah check-out,
                            // atau reservasinya dibatalkan.
                            if (
                                $status == 'Belum Reservasi' ||
                                $status == 'Sudah Check-out' ||
                                $status == 'Dibatalkan'
                            ):
                            ?>

                                <form method="POST"
                                      style="display:inline"
                                      onsubmit="return confirm('PERINGATAN! Data tamu, seluruh reservasi, dan pembayaran terkait akan dihapus permanen. Yakin ingin melanjutkan?')">

                                    <input type="hidden"
                                           name="id_tamu"
                                           value="<?= (int)$tamu['id_tamu'] ?>">

                                    <button type="submit"
                                            name="hapus"
                                            class="btn btn-delete">
                                        Hapus
                                    </button>
                                </form>

                            <?php endif; ?>
                        </td>
                    </tr>

                <?php endforeach; ?>

                <?php if (count($data_tamu) == 0): ?>
                    <tr>
                        <td colspan="10" style="text-align:center">
                            Belum ada data tamu.
                        </td>
                    </tr>
                <?php endif; ?>

                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
const cari = document.getElementById('cari');
const filterArsip = document.getElementById('filterArsip');
const filterStatus = document.getElementById('filterStatus');

const baris = document.querySelectorAll('#tabelTamu tbody tr');

function tampilkanData() {
    const kata = cari.value.toLowerCase();
    const arsipPilihan = filterArsip.value;
    const statusPilihan = filterStatus.value;

    baris.forEach(row => {
        const isi = row.innerText.toLowerCase();
        const status = row.dataset.status;
        const arsip = row.dataset.arsip;

        const cocokCari = isi.includes(kata);

        const cocokArsip =
            arsipPilihan === 'semua' ||
            arsip === arsipPilihan;

        const cocokStatus =
            statusPilihan === 'semua' ||
            status === statusPilihan;

        row.style.display =
            cocokCari && cocokArsip && cocokStatus ? '' : 'none';
    });
}

cari.addEventListener('input', tampilkanData);
filterArsip.addEventListener('change', tampilkanData);
filterStatus.addEventListener('change', tampilkanData);
</script>

</body>
</html>
