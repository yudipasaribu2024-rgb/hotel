
<?php
session_start();
include 'koneksi.php';

if (!isset($_SESSION['id_user'])) {
    header("Location: login.php");
    exit;
}

function aman($data) {
    return htmlspecialchars((string)$data, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka) {
    return "Rp " . number_format((float)$angka, 0, ',', '.');
}

$pesan = "";
$jenisPesan = "";
$edit = null;

// =================================
// SIMPAN DAN UPDATE PEMBAYARAN
// =================================
if (isset($_POST['simpan'])) {
    $id = (int)($_POST['id_pembayaran'] ?? 0);
    $id_reservasi = (int)($_POST['id_reservasi'] ?? 0);
    $jumlah = (float)($_POST['jumlah_bayar'] ?? 0);
    $metode = $_POST['metode'] ?? '';
    $jenis = $_POST['jenis'] ?? '';
    $tanggal = $_POST['tgl_bayar'] ?? '';

    if (
        $id_reservasi <= 0 ||
        $jumlah <= 0 ||
        empty($tanggal) ||
        !in_array($metode, ['tunai', 'transfer', 'qris']) ||
        !in_array($jenis, ['dp', 'pelunasan'])
    ) {
        $pesan = "Mohon lengkapi data pembayaran dengan benar.";
        $jenisPesan = "error";
    } else {
        $stmt = mysqli_prepare($koneksi, "
            SELECT total_biaya
            FROM reservasi
            WHERE id_reservasi = ?
        ");

        mysqli_stmt_bind_param($stmt, "i", $id_reservasi);
        mysqli_stmt_execute($stmt);
        $reservasi = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$reservasi) {
            $pesan = "Data reservasi tidak ditemukan.";
            $jenisPesan = "error";
        } else {
            $total = (float)$reservasi['total_biaya'];

            $stmt = mysqli_prepare($koneksi, "
                SELECT COALESCE(SUM(jumlah_bayar), 0) AS sudah_dibayar
                FROM pembayaran
                WHERE id_reservasi = ?
                AND id_pembayaran != ?
            ");

            mysqli_stmt_bind_param($stmt, "ii", $id_reservasi, $id);
            mysqli_stmt_execute($stmt);
            $dataBayar = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            $sisa = $total - (float)$dataBayar['sudah_dibayar'];

            if ($jumlah > $sisa) {
                $pesan = "Pembayaran melebihi sisa tagihan " . rupiah(max(0, $sisa));
                $jenisPesan = "error";
            } else {
                $tanggal = str_replace('T', ' ', $tanggal);

                if (strlen($tanggal) == 16) {
                    $tanggal .= ':00';
                }

                if ($id > 0) {
                    $stmt = mysqli_prepare($koneksi, "
                        UPDATE pembayaran
                        SET id_reservasi = ?,
                            tgl_bayar = ?,
                            jumlah_bayar = ?,
                            metode = ?,
                            jenis = ?
                        WHERE id_pembayaran = ?
                    ");

                    mysqli_stmt_bind_param(
                        $stmt,
                        "isdssi",
                        $id_reservasi,
                        $tanggal,
                        $jumlah,
                        $metode,
                        $jenis,
                        $id
                    );
                } else {
                    $stmt = mysqli_prepare($koneksi, "
                        INSERT INTO pembayaran
                        (id_reservasi, tgl_bayar, jumlah_bayar, metode, jenis)
                        VALUES (?, ?, ?, ?, ?)
                    ");

                    mysqli_stmt_bind_param(
                        $stmt,
                        "isdss",
                        $id_reservasi,
                        $tanggal,
                        $jumlah,
                        $metode,
                        $jenis
                    );
                }

                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    header("Location: pembayaran.php?berhasil=1");
                    exit;
                } else {
                    $pesan = "Gagal menyimpan pembayaran.";
                    $jenisPesan = "error";
                    mysqli_stmt_close($stmt);
                }
            }
        }
    }
}

// =================================
// HAPUS PEMBAYARAN
// =================================
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];

    $stmt = mysqli_prepare($koneksi, "
        DELETE FROM pembayaran
        WHERE id_pembayaran = ?
    ");

    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        header("Location: pembayaran.php?terhapus=1");
        exit;
    }

    $pesan = "Gagal menghapus pembayaran.";
    $jenisPesan = "error";
    mysqli_stmt_close($stmt);
}

// =================================
// NOTIFIKASI
// =================================
if (isset($_GET['berhasil'])) {
    $pesan = "Pembayaran berhasil disimpan.";
    $jenisPesan = "success";
}

if (isset($_GET['terhapus'])) {
    $pesan = "Pembayaran berhasil dihapus.";
    $jenisPesan = "success";
}

// =================================
// DATA EDIT
// =================================
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];

    $stmt = mysqli_prepare($koneksi, "
        SELECT *
        FROM pembayaran
        WHERE id_pembayaran = ?
    ");

    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $edit = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

// =================================
// DATA RESERVASI
// =================================
$query_reservasi = mysqli_query($koneksi, "
    SELECT
        r.id_reservasi,
        r.total_biaya,
        t.nama,
        k.no_kamar,
        COALESCE(b.total_bayar, 0) AS total_bayar
    FROM reservasi r
    JOIN tamu t ON r.id_tamu = t.id_tamu
    JOIN kamar k ON r.id_kamar = k.id_kamar
    LEFT JOIN (
        SELECT id_reservasi, SUM(jumlah_bayar) AS total_bayar
        FROM pembayaran
        GROUP BY id_reservasi
    ) b ON r.id_reservasi = b.id_reservasi
    ORDER BY r.id_reservasi DESC
");

// =================================
// RINGKASAN PEMBAYARAN
// =================================
$query_ringkasan = mysqli_query($koneksi, "
    SELECT
        COUNT(*) AS jumlah_transaksi,
        COALESCE(SUM(jumlah_bayar), 0) AS total_masuk,
        COALESCE(SUM(
            CASE WHEN jenis = 'dp'
            THEN jumlah_bayar ELSE 0 END
        ), 0) AS total_dp,
        COALESCE(SUM(
            CASE WHEN jenis = 'pelunasan'
            THEN jumlah_bayar ELSE 0 END
        ), 0) AS total_pelunasan
    FROM pembayaran
");

$ringkasan = mysqli_fetch_assoc($query_ringkasan);

// =================================
// DAFTAR SELURUH PEMBAYARAN
// =================================
$query_pembayaran = mysqli_query($koneksi, "
    SELECT
        p.*,
        r.total_biaya,
        t.nama,
        k.no_kamar,
        COALESCE(b.total_bayar, 0) AS total_bayar
    FROM pembayaran p
    JOIN reservasi r ON p.id_reservasi = r.id_reservasi
    JOIN tamu t ON r.id_tamu = t.id_tamu
    JOIN kamar k ON r.id_kamar = k.id_kamar
    LEFT JOIN (
        SELECT id_reservasi, SUM(jumlah_bayar) AS total_bayar
        FROM pembayaran
        GROUP BY id_reservasi
    ) b ON p.id_reservasi = b.id_reservasi
    ORDER BY p.tgl_bayar DESC, p.id_pembayaran DESC
");

$nilaiTanggal = $edit
    ? date('Y-m-d\TH:i', strtotime($edit['tgl_bayar']))
    : date('Y-m-d\TH:i');
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Data Pembayaran - Hotel Indah</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Segoe UI', Arial, sans-serif;
}

body {
    background: #f2f5f9;
    color: #26364b;
}

/* SIDEBAR */
.sidebar {
    width: 245px;
    height: 100vh;
    position: fixed;
    background: #102844;
    padding: 28px 18px;
    color: white;
}

.logo {
    color: #e9bd58;
    font-size: 27px;
    font-weight: bold;
    padding: 8px 12px;
}

.logo-sub {
    color: #bdc9d8;
    font-size: 12px;
    padding: 0 12px 25px;
    border-bottom: 1px solid #34465e;
}

.menu {
    margin-top: 25px;
}

.menu a {
    display: block;
    padding: 14px 15px;
    color: #dce5ef;
    text-decoration: none;
    border-radius: 9px;
    margin-bottom: 7px;
    font-size: 14px;
    transition: .2s;
}

.menu a:hover {
    background: #1b3d60;
    transform: translateX(3px);
}

.menu a.active {
    background: #1765a5;
    color: white;
}

/* KONTEN */
.main {
    margin-left: 245px;
    padding: 32px;
    min-height: 100vh;
}

.header {
    margin-bottom: 27px;
    padding: 5px 0 18px;
    border-bottom: 1px solid #e0e6ed;
}

.header h1 {
    font-size: 28px;
    color: #173452;
    margin-bottom: 7px;
}

.header p {
    font-size: 14px;
    color: #8290a1;
}

/* NOTIFIKASI */
.alert {
    padding: 14px 17px;
    border-radius: 9px;
    margin-bottom: 18px;
    font-size: 14px;
}

.success {
    color: #176b42;
    background: #e4f5eb;
}

.error {
    color: #a52e2e;
    background: #fdeaea;
}

/* KARTU */
.cards {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 25px;
}

.card {
    background: white;
    padding: 23px;
    border-radius: 13px;
    border: 1px solid #e8edf3;
    border-top: 3px solid #d9b45b;
    box-shadow: 0 4px 15px rgba(31,55,80,.05);
    transition: .2s;
}

.card:hover {
    transform: translateY(-3px);
}

.card span {
    color: #7c899a;
    font-size: 13px;
}

.card h2 {
    color: #17588d;
    font-size: 21px;
    margin-top: 12px;
    overflow-wrap: anywhere;
}

/* PANEL */
.panel {
    background: white;
    padding: 25px;
    border-radius: 13px;
    border: 1px solid #e8edf3;
    margin-bottom: 24px;
    box-shadow: 0 4px 15px rgba(31,55,80,.045);
}

.panel h2 {
    font-size: 19px;
    color: #203650;
    margin-bottom: 21px;
}

/* FORM */
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.form-group label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 8px;
    color: #46566b;
}

.form-group input,
.form-group select {
    width: 100%;
    padding: 12px 13px;
    border: 1px solid #dce2e9;
    border-radius: 8px;
    font-size: 14px;
    color: #33445a;
    background: #fbfcfe;
    outline: none;
}

.form-group input:focus,
.form-group select:focus {
    border-color: #397bad;
    background: white;
    box-shadow: 0 0 0 3px rgba(57,123,173,.09);
}

.form-group.full {
    grid-column: 1 / -1;
}

/* TOMBOL */
.btn {
    padding: 10px 16px;
    border: none;
    border-radius: 8px;
    text-decoration: none;
    display: inline-block;
    cursor: pointer;
    font-size: 13px;
    font-weight: 600;
    transition: .2s;
}

.btn-primary {
    background: #1765a5;
    color: white;
}

.btn-primary:hover {
    background: #104d80;
}

.btn-secondary {
    background: #edf1f5;
    color: #43546b;
}

.btn-danger {
    background: #fff0ef;
    color: #b43d38;
}

.form-actions {
    display: flex;
    gap: 9px;
    margin-top: 21px;
}

/* PENCARIAN */
.table-tools {
    display: flex;
    gap: 10px;
    margin-bottom: 18px;
}

.table-tools input,
.table-tools select {
    padding: 11px 13px;
    border: 1px solid #dce2e9;
    border-radius: 8px;
    font-size: 13px;
    outline: none;
    background: #fbfcfe;
}

.table-tools input {
    flex: 1;
}

/* TABEL */
.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1050px;
}

thead th {
    background: #f2f5f9;
    color: #52657c;
    font-size: 12px;
    text-align: left;
    padding: 15px 12px;
    white-space: nowrap;
}

tbody td {
    padding: 15px 12px;
    font-size: 13px;
    color: #45566b;
    border-bottom: 1px solid #edf0f3;
    white-space: nowrap;
}

tbody tr:hover {
    background: #f8fafc;
}

/* STATUS */
.status {
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

.lunas {
    background: #e0f4e8;
    color: #187343;
}

.dp-status {
    background: #fff2d3;
    color: #946200;
}

.belum {
    background: #fde9e7;
    color: #b13d36;
}

/* AKSI */
.aksi {
    display: flex;
    gap: 6px;
}

.aksi .btn {
    padding: 7px 10px;
    font-size: 12px;
}

/* RESPONSIVE */
@media(max-width: 1100px) {
    .cards {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 800px) {
    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .menu {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
    }

    .main {
        margin-left: 0;
        padding: 20px;
    }
}

@media(max-width: 550px) {
    .cards,
    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .table-tools {
        flex-direction: column;
    }

    .panel {
        padding: 17px;
    }
}
</style>
</head>

<body>

<aside class="sidebar">

    <div class="logo">HI HOTEL</div>
    <div class="logo-sub">HOTEL INDAH - ADMIN</div>

    <nav class="menu">
       <a href="http://localhost/Hotel2/admin.php">Dashboard</a>
        <a href="kamar.php">Data Kamar</a>
        <a href="tamu.php">Data Tamu</a>
        <a href="reservasi.php">Data Reservasi</a>
        <a href="pembayaran.php" class="active">Data Pembayaran</a>
        <a href="index.php">Kembali ke Website</a>
    </nav>

</aside>

<main class="main">

    <div class="header">
        <h1>Data Pembayaran</h1>
        <p>Kelola transaksi pembayaran tamu Hotel Indah.</p>
    </div>

    <?php if ($pesan): ?>
        <div class="alert <?= aman($jenisPesan) ?>">
            <?= aman($pesan) ?>
        </div>
    <?php endif; ?>

    <!-- RINGKASAN -->
    <section class="cards">

        <div class="card">
            <span>Total Transaksi</span>
            <h2><?= (int)$ringkasan['jumlah_transaksi'] ?></h2>
        </div>

        <div class="card">
            <span>Total Uang Masuk</span>
            <h2><?= rupiah($ringkasan['total_masuk']) ?></h2>
        </div>

        <div class="card">
            <span>Total Pembayaran DP</span>
            <h2><?= rupiah($ringkasan['total_dp']) ?></h2>
        </div>

        <div class="card">
            <span>Total Pelunasan</span>
            <h2><?= rupiah($ringkasan['total_pelunasan']) ?></h2>
        </div>

    </section>

    <!-- FORM TAMBAH PEMBAYARAN -->
    <section class="panel">

        <h2><?= $edit ? 'Edit Pembayaran' : 'Tambah Pembayaran' ?></h2>

        <form method="POST" action="pembayaran.php">

            <input type="hidden" name="id_pembayaran"
                   value="<?= aman($edit['id_pembayaran'] ?? 0) ?>">

            <div class="form-grid">

                <div class="form-group full">
                    <label>Pilih Reservasi / Nama Tamu</label>

                    <select name="id_reservasi" required>
                        <option value="">-- Pilih Reservasi --</option>

                        <?php while ($r = mysqli_fetch_assoc($query_reservasi)): ?>
                            <option value="<?= (int)$r['id_reservasi'] ?>"
                                <?= (
                                    isset($edit['id_reservasi']) &&
                                    $edit['id_reservasi'] == $r['id_reservasi']
                                ) ? 'selected' : '' ?>>

                                <?= aman($r['nama']) ?>
                                - Kamar <?= aman($r['no_kamar']) ?>
                                - Reservasi #<?= (int)$r['id_reservasi'] ?>
                                - Tagihan <?= rupiah($r['total_biaya']) ?>
                                - Dibayar <?= rupiah($r['total_bayar']) ?>

                            </option>
                        <?php endwhile; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Jumlah Pembayaran (Rp)</label>
                    <input type="number"
                           name="jumlah_bayar"
                           min="1"
                           step="0.01"
                           required
                           value="<?= aman($edit['jumlah_bayar'] ?? '') ?>"
                           placeholder="Contoh: 300000">
                </div>

                <div class="form-group">
                    <label>Tanggal Pembayaran</label>
                    <input type="datetime-local"
                           name="tgl_bayar"
                           value="<?= aman($nilaiTanggal) ?>"
                           required>
                </div>

                <div class="form-group">
                    <label>Metode Pembayaran</label>
                    <select name="metode" required>
                        <option value="">-- Pilih Metode --</option>

                        <option value="tunai"
                            <?= (($edit['metode'] ?? '') == 'tunai') ? 'selected' : '' ?>>
                            Tunai
                        </option>

                        <option value="transfer"
                            <?= (($edit['metode'] ?? '') == 'transfer') ? 'selected' : '' ?>>
                            Transfer
                        </option>

                        <option value="qris"
                            <?= (($edit['metode'] ?? '') == 'qris') ? 'selected' : '' ?>>
                            QRIS
                        </option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Jenis Pembayaran</label>
                    <select name="jenis" required>
                        <option value="">-- Pilih Jenis --</option>

                        <option value="dp"
                            <?= (($edit['jenis'] ?? '') == 'dp') ? 'selected' : '' ?>>
                            DP
                        </option>

                        <option value="pelunasan"
                            <?= (($edit['jenis'] ?? '') == 'pelunasan') ? 'selected' : '' ?>>
                            Pelunasan
                        </option>
                    </select>
                </div>

            </div>

            <div class="form-actions">

                <button type="submit" name="simpan" class="btn btn-primary">
                    <?= $edit ? 'Simpan Perubahan' : 'Simpan Pembayaran' ?>
                </button>

                <?php if ($edit): ?>
                    <a href="pembayaran.php" class="btn btn-secondary">
                        Batal
                    </a>
                <?php endif; ?>

            </div>

        </form>

    </section>

    <!-- DAFTAR PEMBAYARAN -->
    <section class="panel">

        <h2>Daftar Seluruh Pembayaran</h2>

        <div class="table-tools">

            <input type="text"
                   id="cariPembayaran"
                   placeholder="Cari nama tamu atau nomor kamar...">

            <select id="filterStatus">
                <option value="">Semua Status Pembayaran</option>
                <option value="lunas">Lunas</option>
                <option value="dp">Sudah DP</option>
                <option value="belum">Belum Lunas</option>
            </select>

        </div>

        <div class="table-wrap">

            <table id="tabelPembayaran">

                <thead>
                    <tr>
                        <th>No</th>
                        <th>ID Pembayaran</th>
                        <th>Nama Tamu</th>
                        <th>Kamar</th>
                        <th>Tanggal</th>
                        <th>Jenis</th>
                        <th>Metode</th>
                        <th>Jumlah Bayar</th>
                        <th>Total Dibayar</th>
                        <th>Sisa Tagihan</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php
                $no = 1;

                while ($p = mysqli_fetch_assoc($query_pembayaran)):

                    $total = (float)$p['total_biaya'];
                    $dibayar = (float)$p['total_bayar'];
                    $sisa = max(0, $total - $dibayar);

                    if ($dibayar >= $total && $total > 0) {
                        $status = "Lunas";
                        $kelas = "lunas";
                        $filter = "lunas";
                    } elseif ($dibayar > 0) {
                        $status = "Sudah DP";
                        $kelas = "dp-status";
                        $filter = "dp";
                    } else {
                        $status = "Belum Lunas";
                        $kelas = "belum";
                        $filter = "belum";
                    }
                ?>

                    <tr data-status="<?= $filter ?>">

                        <td><?= $no++ ?></td>

                        <td>
                            P<?= str_pad($p['id_pembayaran'], 3, '0', STR_PAD_LEFT) ?>
                        </td>

                        <td><?= aman($p['nama']) ?></td>

                        <td><?= aman($p['no_kamar']) ?></td>

                        <td>
                            <?= date('d-m-Y H:i', strtotime($p['tgl_bayar'])) ?>
                        </td>

                        <td><?= strtoupper(aman($p['jenis'])) ?></td>

                        <td><?= strtoupper(aman($p['metode'])) ?></td>

                        <td><?= rupiah($p['jumlah_bayar']) ?></td>

                        <td><?= rupiah($dibayar) ?></td>

                        <td><?= rupiah($sisa) ?></td>

                        <td>
                            <span class="status <?= $kelas ?>">
                                <?= $status ?>
                            </span>
                        </td>

                        <td>
                            <div class="aksi">

                                <a class="btn btn-secondary"
                                   href="pembayaran.php?edit=<?= (int)$p['id_pembayaran'] ?>">
                                    Edit
                                </a>

                                <a class="btn btn-danger"
                                   href="pembayaran.php?hapus=<?= (int)$p['id_pembayaran'] ?>"
                                   onclick="return confirm('Yakin ingin menghapus pembayaran ini?')">
                                    Hapus
                                </a>

                            </div>
                        </td>

                    </tr>

                <?php endwhile; ?>

                <?php if (mysqli_num_rows($query_pembayaran) == 0): ?>
                    <tr>
                        <td colspan="12" style="text-align:center;padding:25px;">
                            Belum ada transaksi pembayaran.
                        </td>
                    </tr>
                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<script>
const cari = document.getElementById('cariPembayaran');
const filter = document.getElementById('filterStatus');
const baris = document.querySelectorAll('#tabelPembayaran tbody tr');

function filterPembayaran() {
    const kata = cari.value.toLowerCase();
    const status = filter.value;

    baris.forEach(function(row) {
        const cocokNama = row.innerText.toLowerCase().includes(kata);
        const cocokStatus = !status || row.dataset.status === status;

        row.style.display =
            cocokNama && cocokStatus ? '' : 'none';
    });
}

cari.addEventListener('input', filterPembayaran);
filter.addEventListener('change', filterPembayaran);
</script>

</body>
</html>
