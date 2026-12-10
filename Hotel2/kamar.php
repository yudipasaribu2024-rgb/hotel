
<?php
session_start();
include 'koneksi.php';

// ==========================
// CEK LOGIN ADMIN
// ==========================
if (!isset($_SESSION['id_user'])) {
    header("Location: /Hotel2/login.php");
    exit;
}

$pesan = "";
$jenis_pesan = "success";

// ==========================
// TAMBAH KAMAR
// ==========================
if (isset($_POST['tambah'])) {

    $no_kamar = trim($_POST['no_kamar']);
    $id_tipe = (int) $_POST['id_tipe'];
    $status = $_POST['status'];

    $stmt = mysqli_prepare(
        $koneksi,
        "INSERT INTO kamar (no_kamar, id_tipe, status)
         VALUES (?, ?, ?)"
    );

    mysqli_stmt_bind_param($stmt, "sis", $no_kamar, $id_tipe, $status);

    if (mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        header("Location: /Hotel2/kamar.php?pesan=tambah");
        exit;
    } else {
        $pesan = "Gagal menambahkan kamar. Periksa nomor kamar.";
        $jenis_pesan = "error";
    }

    mysqli_stmt_close($stmt);
}

// ==========================
// EDIT KAMAR
// ==========================
if (isset($_POST['edit'])) {

    $id_kamar = (int) $_POST['id_kamar'];
    $no_kamar = trim($_POST['no_kamar']);
    $id_tipe = (int) $_POST['id_tipe'];
    $status = $_POST['status'];

    $stmt = mysqli_prepare(
        $koneksi,
        "UPDATE kamar
         SET no_kamar=?, id_tipe=?, status=?
         WHERE id_kamar=?"
    );

    mysqli_stmt_bind_param(
        $stmt,
        "sisi",
        $no_kamar,
        $id_tipe,
        $status,
        $id_kamar
    );

    if (mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        header("Location: /Hotel2/kamar.php?pesan=edit");
        exit;
    } else {
        $pesan = "Gagal memperbarui kamar.";
        $jenis_pesan = "error";
    }

    mysqli_stmt_close($stmt);
}

// ==========================
// HAPUS KAMAR
// ==========================
if (isset($_POST['hapus'])) {

    $id_kamar = (int) $_POST['id_kamar'];

    // Memeriksa apakah kamar memiliki reservasi
    $stmt = mysqli_prepare(
        $koneksi,
        "SELECT COUNT(*) FROM reservasi WHERE id_kamar=?"
    );

    mysqli_stmt_bind_param($stmt, "i", $id_kamar);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_bind_result($stmt, $jumlah);
    mysqli_stmt_fetch($stmt);
    mysqli_stmt_close($stmt);

    if ($jumlah > 0) {
        header("Location: /Hotel2/kamar.php?pesan=terpakai");
        exit;
    }

    // Menghapus kamar
    $stmt = mysqli_prepare(
        $koneksi,
        "DELETE FROM kamar WHERE id_kamar=?"
    );

    mysqli_stmt_bind_param($stmt, "i", $id_kamar);

    if (mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        header("Location: /Hotel2/kamar.php?pesan=hapus");
        exit;
    } else {
        $pesan = "Gagal menghapus kamar.";
        $jenis_pesan = "error";
    }

    mysqli_stmt_close($stmt);
}

// ==========================
// NOTIFIKASI
// ==========================
if (isset($_GET['pesan'])) {

    $notifikasi = [
        'tambah' => 'Data kamar berhasil ditambahkan!',
        'edit' => 'Data kamar berhasil diperbarui!',
        'hapus' => 'Data kamar berhasil dihapus!',
        'terpakai' => 'Kamar tidak dapat dihapus karena sudah memiliki reservasi.'
    ];

    if (isset($notifikasi[$_GET['pesan']])) {
        $pesan = $notifikasi[$_GET['pesan']];

        if ($_GET['pesan'] == 'terpakai') {
            $jenis_pesan = 'error';
        }
    }
}

// ==========================
// DATA EDIT
// ==========================
$data_edit = null;

if (isset($_GET['edit'])) {

    $id_edit = (int) $_GET['edit'];

    $hasil_edit = mysqli_query(
        $koneksi,
        "SELECT * FROM kamar WHERE id_kamar=$id_edit"
    );

    if ($hasil_edit && mysqli_num_rows($hasil_edit) > 0) {
        $data_edit = mysqli_fetch_assoc($hasil_edit);
    }
}

// ==========================
// DATA TIPE KAMAR
// ==========================
$query_tipe = mysqli_query(
    $koneksi,
    "SELECT * FROM tipe_kamar ORDER BY nama_tipe"
);

$daftar_tipe = [];

if ($query_tipe) {
    while ($tipe = mysqli_fetch_assoc($query_tipe)) {
        $daftar_tipe[] = $tipe;
    }
}

// ==========================
// DATA KAMAR
// ==========================

// DATA KAMAR DENGAN STATUS OTOMATIS

$query = mysqli_query($koneksi, "
    SELECT
        k.id_kamar,
        k.no_kamar,
        k.id_tipe,
        t.nama_tipe,
        t.harga_per_malam,

        CASE
            WHEN k.status = 'perbaikan' THEN 'perbaikan'

            WHEN EXISTS (
                SELECT 1
                FROM reservasi r
                WHERE r.id_kamar = k.id_kamar
                AND LOWER(COALESCE(r.status, '')) NOT LIKE '%batal%'
                AND r.tgl_checkin <= CURDATE()
                AND r.tgl_checkout > CURDATE()
            ) THEN 'terisi'

            ELSE 'tersedia'
        END AS status

    FROM kamar k
    JOIN tipe_kamar t ON k.id_tipe = t.id_tipe
    ORDER BY k.no_kamar
");

if (!$query) {
    die("Gagal mengambil data kamar: " . mysqli_error($koneksi));
}

$daftar_kamar = [];

$total_tersedia = 0;
$total_terisi = 0;
$total_perbaikan = 0;

while ($data = mysqli_fetch_assoc($query)) {

    $daftar_kamar[] = $data;

    if ($data['status'] == 'tersedia') {
        $total_tersedia++;
    } elseif ($data['status'] == 'terisi') {
        $total_terisi++;
    } elseif ($data['status'] == 'perbaikan') {
        $total_perbaikan++;
    }
}

$total_kamar = count($daftar_kamar);

?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Data Kamar - Hotel Indah</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f1f5fb;
    color: #172b4d;
}

/* SIDEBAR */
.sidebar {
    width: 250px;
    height: 100vh;
    background: #061a3a;
    color: white;
    position: fixed;
    left: 0;
    top: 0;
    padding: 25px 18px;
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    padding-bottom: 35px;
    border-bottom: 1px solid #29415f;
}

.brand-icon {
    width: 48px;
    height: 48px;
    background: #ffc02e;
    color: #061a3a;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    font-size: 23px;
    font-weight: bold;
}

.brand h2 {
    font-size: 17px;
}

.brand small {
    display: block;
    font-size: 9px;
    letter-spacing: 2px;
    color: #b8c9df;
    margin-top: 5px;
}

.menu-title {
    color: #8da5c4;
    font-size: 11px;
    margin: 30px 12px 15px;
    letter-spacing: 1px;
}

.sidebar a {
    display: block;
    color: #dce7f5;
    text-decoration: none;
    padding: 14px 15px;
    border-radius: 9px;
    margin-bottom: 8px;
    font-size: 14px;
    transition: .2s;
}

.sidebar a:hover,
.sidebar a.active {
    background: #0752a0;
    color: white;
}

.sidebar .back {
    position: absolute;
    bottom: 25px;
    left: 18px;
    right: 18px;
    border-top: 1px solid #29415f;
    border-radius: 0;
    padding-top: 22px;
}

/* MAIN */
.main {
    margin-left: 250px;
    padding: 30px;
}

/* HEADER */
.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 28px;
}

.topbar h1 {
    font-size: 28px;
    color: #092b5c;
}

.topbar p {
    color: #718096;
    margin-top: 7px;
    font-size: 14px;
}

.admin-info {
    background: white;
    padding: 12px 18px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    gap: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
}

.admin-avatar {
    width: 40px;
    height: 40px;
    background: #0752a0;
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
}

.admin-info small {
    display: block;
    color: #718096;
    margin-top: 4px;
}

/* WELCOME */
.welcome {
    background: linear-gradient(110deg, #061a3a, #0752a0);
    color: white;
    padding: 27px 30px;
    border-radius: 15px;
    margin-bottom: 27px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.welcome h2 {
    margin-bottom: 9px;
    font-size: 22px;
}

.welcome p {
    color: #dce7f5;
    font-size: 14px;
}

.welcome-icon {
    font-size: 55px;
}

/* STATISTIK */
.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 13px;
    box-shadow: 0 4px 14px rgba(0,0,0,.04);
    display: flex;
    align-items: center;
    gap: 14px;
}

.stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 23px;
}

.blue { background: #e0edff; }
.green { background: #dcfce7; }
.orange { background: #ffedd5; }
.red { background: #fee2e2; }

.stat-card p {
    font-size: 12px;
    color: #718096;
    margin-bottom: 7px;
}

.stat-card h3 {
    font-size: 23px;
    color: #092b5c;
}

/* CONTENT */
.content-grid {
    display: grid;
    grid-template-columns: 350px 1fr;
    gap: 22px;
    align-items: start;
}

.panel {
    background: white;
    border-radius: 14px;
    padding: 22px;
    box-shadow: 0 4px 15px rgba(0,0,0,.04);
}

.panel h3 {
    font-size: 18px;
    color: #092b5c;
    margin-bottom: 7px;
}

.panel-desc {
    font-size: 13px;
    color: #8492a6;
    margin-bottom: 22px;
}

/* FORM */
.form-group {
    margin-bottom: 17px;
}

.form-group label {
    display: block;
    font-weight: bold;
    font-size: 13px;
    margin-bottom: 8px;
    color: #334155;
}

.form-group input,
.form-group select {
    width: 100%;
    padding: 12px;
    border: 1px solid #dbe3ee;
    border-radius: 8px;
    outline: none;
    background: #fbfdff;
    font-size: 13px;
}

.form-group input:focus,
.form-group select:focus {
    border-color: #0752a0;
    box-shadow: 0 0 0 3px rgba(7,82,160,.10);
}

.btn {
    border: none;
    padding: 12px 17px;
    border-radius: 8px;
    font-weight: bold;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    font-size: 13px;
}

.btn-primary {
    background: #0752a0;
    color: white;
    width: 100%;
}

.btn-primary:hover {
    background: #063d78;
}

.btn-cancel {
    background: #e2e8f0;
    color: #334155;
    text-align: center;
    width: 100%;
    margin-top: 9px;
}

/* ALERT */
.alert {
    padding: 14px 17px;
    border-radius: 9px;
    margin-bottom: 20px;
    font-size: 14px;
}

.alert.success {
    background: #dcfce7;
    color: #166534;
}

.alert.error {
    background: #fee2e2;
    color: #991b1b;
}

/* TABLE */
.table-panel {
    min-width: 0;
}

.table-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 18px;
}

.table-head p {
    font-size: 13px;
    color: #8492a6;
    margin-top: 6px;
}

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 570px;
}

th {
    background: #f1f5fb;
    color: #52647c;
    font-size: 12px;
    text-align: left;
    padding: 14px 12px;
}

td {
    padding: 15px 12px;
    border-bottom: 1px solid #edf1f6;
    font-size: 13px;
}

tr:hover td {
    background: #fafcff;
}

.room-number {
    font-weight: bold;
    color: #0752a0;
}

.price {
    font-weight: bold;
    color: #092b5c;
}

.status {
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
    display: inline-block;
}

.status.tersedia {
    background: #dcfce7;
    color: #15803d;
}

.status.terisi {
    background: #fee2e2;
    color: #b91c1c;
}

.status.perbaikan {
    background: #ffedd5;
    color: #c2410c;
}

.action {
    display: flex;
    gap: 6px;
}

.btn-edit {
    background: #fff3cd;
    color: #9a6700;
    padding: 8px 10px;
}

.btn-delete {
    background: #fee2e2;
    color: #b91c1c;
    padding: 8px 10px;
}

/* RESPONSIVE */
@media(max-width: 1150px) {
    .content-grid {
        grid-template-columns: 1fr;
    }

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 750px) {
    .sidebar {
        width: 100%;
        height: auto;
        position: relative;
    }

    .sidebar .back {
        position: static;
        margin-top: 15px;
    }

    .main {
        margin-left: 0;
        padding: 18px;
    }

    .topbar {
        align-items: flex-start;
        gap: 15px;
        flex-direction: column;
    }

    .welcome {
        padding: 22px;
    }

    .welcome-icon {
        display: none;
    }

    .stats {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .stat-card {
        padding: 13px;
    }
}

@media(max-width: 420px) {
    .stats {
        grid-template-columns: 1fr;
    }
}
</style>
</head>

<body>

<!-- SIDEBAR -->
<aside class="sidebar">

    <div class="brand">
        <div class="brand-icon">HI</div>

        <div>
            <h2>HOTEL INDAH</h2>
            <small>ADMINISTRATOR</small>
        </div>
    </div>

    <p class="menu-title">MENU UTAMA</p>

    <a href="/Hotel2/admin.php">
        ▦ &nbsp; Dashboard
    </a>

    <a href="/Hotel2/kamar.php" class="active">
        ▣ &nbsp; Data Kamar
    </a>

    <a href="/Hotel2/tamu.php">
        ♙ &nbsp; Data Tamu
    </a>

    <a href="/Hotel2/reservasi.php">
        ▤ &nbsp; Reservasi
    </a>

    <a href="/Hotel2/pembayaran.php">
        ▤ &nbsp; Pembayaran
    </a>

    <a href="/Hotel2/index.php" class="back">
        ← Kembali ke Website
    </a>

</aside>

<!-- KONTEN UTAMA -->
<main class="main">

    <div class="topbar">

        <div>
            <h1>Data Kamar</h1>
            <p>Kelola informasi dan status kamar Hotel Indah</p>
        </div>

        <div class="admin-info">
            <div class="admin-avatar">A</div>

            <div>
                <strong>Administrator</strong>
                <small>Pengelola Hotel</small>
            </div>
        </div>

    </div>

    <section class="welcome">

        <div>
            <h2>Manajemen Kamar Hotel</h2>
            <p>Tambah, ubah, dan kelola informasi kamar Hotel Indah dengan mudah.</p>
        </div>

        <div class="welcome-icon">🏨</div>

    </section>

    <?php if ($pesan != "") { ?>
        <div class="alert <?php echo $jenis_pesan; ?>">
            <?php echo htmlspecialchars($pesan); ?>
        </div>
    <?php } ?>

    <!-- STATISTIK -->
    <section class="stats">

        <div class="stat-card">
            <div class="stat-icon blue">🛏️</div>
            <div>
                <p>Total Kamar</p>
                <h3><?php echo $total_kamar; ?></h3>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon green">✓</div>
            <div>
                <p>Kamar Tersedia</p>
                <h3><?php echo $total_tersedia; ?></h3>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon red">♙</div>
            <div>
                <p>Kamar Terisi</p>
                <h3><?php echo $total_terisi; ?></h3>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon orange">🔧</div>
            <div>
                <p>Dalam Perbaikan</p>
                <h3><?php echo $total_perbaikan; ?></h3>
            </div>
        </div>

    </section>

    <!-- FORM DAN TABEL -->
    <section class="content-grid">

        <!-- FORM TAMBAH / EDIT -->
        <div class="panel">

            <h3>
                <?php echo $data_edit ? "✏️ Edit Kamar" : "+ Tambah Kamar"; ?>
            </h3>

            <p class="panel-desc">
                <?php
                echo $data_edit
                    ? "Ubah informasi kamar yang dipilih."
                    : "Masukkan informasi kamar baru.";
                ?>
            </p>

            <form method="POST" action="/Hotel2/kamar.php">

                <?php if ($data_edit) { ?>
                    <input type="hidden" name="id_kamar"
                           value="<?php echo $data_edit['id_kamar']; ?>">
                <?php } ?>

                <div class="form-group">
                    <label>Nomor Kamar</label>

                    <input type="text"
                           name="no_kamar"
                           maxlength="10"
                           placeholder="Contoh: 101"
                           value="<?php echo $data_edit
                               ? htmlspecialchars($data_edit['no_kamar'])
                               : ''; ?>"
                           required>
                </div>

                <div class="form-group">
                    <label>Tipe Kamar</label>

                    <select name="id_tipe" required>
                        <option value="">-- Pilih Tipe Kamar --</option>

                        <?php foreach ($daftar_tipe as $tipe) { ?>
                            <option value="<?php echo $tipe['id_tipe']; ?>"
                                <?php
                                if ($data_edit &&
                                    $data_edit['id_tipe'] == $tipe['id_tipe']) {
                                    echo "selected";
                                }
                                ?>>
                                <?php echo htmlspecialchars($tipe['nama_tipe']); ?>
                            </option>
                        <?php } ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Status Kamar</label>

                    <select name="status" required>

                        <?php
                        $status_sekarang = $data_edit
                            ? $data_edit['status']
                            : 'tersedia';

                        $status_list = [
                            'tersedia' => 'Tersedia',
                            'terisi' => 'Terisi',
                            'perbaikan' => 'Perbaikan'
                        ];

                        foreach ($status_list as $nilai => $label) {
                        ?>
                            <option value="<?php echo $nilai; ?>"
                                <?php echo $status_sekarang == $nilai
                                    ? 'selected'
                                    : ''; ?>>
                                <?php echo $label; ?>
                            </option>
                        <?php } ?>

                    </select>
                </div>

                <?php if ($data_edit) { ?>

                    <button type="submit" name="edit"
                            class="btn btn-primary">
                        Simpan Perubahan
                    </button>

                    <a href="/Hotel2/kamar.php"
                       class="btn btn-cancel">
                        Batal Edit
                    </a>

                <?php } else { ?>

                    <button type="submit" name="tambah"
                            class="btn btn-primary">
                        + Tambahkan Kamar
                    </button>

                <?php } ?>

            </form>

        </div>

        <!-- TABEL KAMAR -->
        <div class="panel table-panel">

            <div class="table-head">
                <div>
                    <h3>Daftar Kamar Hotel</h3>
                    <p>Informasi seluruh kamar yang terdaftar</p>
                </div>
            </div>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Kamar</th>
                            <th>Tipe</th>
                            <th>Harga</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if ($total_kamar > 0) { ?>

                            <?php $no = 1; ?>

                            <?php foreach ($daftar_kamar as $data) { ?>

                                <tr>

                                    <td><?php echo $no++; ?></td>

                                    <td class="room-number">
                                        <?php echo htmlspecialchars($data['no_kamar']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($data['nama_tipe']); ?>
                                    </td>

                                    <td class="price">
                                        Rp <?php echo number_format(
                                            $data['harga_per_malam'],
                                            0, ',', '.'
                                        ); ?>
                                    </td>

                                    <td>
                                        <span class="status <?php echo htmlspecialchars($data['status']); ?>">
                                            <?php echo ucfirst(htmlspecialchars($data['status'])); ?>
                                        </span>
                                    </td>

                                    <td>

                                        <div class="action">

                                            <a class="btn btn-edit"
                                               href="/Hotel2/kamar.php?edit=<?php echo $data['id_kamar']; ?>">
                                                Edit
                                            </a>

                                            <form method="POST"
                                                  action="/Hotel2/kamar.php"
                                                  onsubmit="return confirm('Yakin ingin menghapus kamar ini?')">

                                                <input type="hidden"
                                                       name="id_kamar"
                                                       value="<?php echo $data['id_kamar']; ?>">

                                                <button type="submit"
                                                        name="hapus"
                                                        class="btn btn-delete">
                                                    Hapus
                                                </button>

                                            </form>

                                        </div>

                                    </td>

                                </tr>

                            <?php } ?>

                        <?php } else { ?>

                            <tr>
                                <td colspan="6" style="text-align:center;">
                                    Belum ada data kamar.
                                </td>
                            </tr>

                        <?php } ?>

                    </tbody>

                </table>

            </div>

        </div>

    </section>

</main>

</body>
</html>
