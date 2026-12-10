
<?php
include 'koneksi.php';

$id_kamar = (int)($_GET['id'] ?? 0);

$query = mysqli_prepare($koneksi, "
    SELECT kamar.*, tipe_kamar.nama_tipe,
           tipe_kamar.harga_per_malam
    FROM kamar
    JOIN tipe_kamar
    ON kamar.id_tipe = tipe_kamar.id_tipe
    WHERE kamar.id_kamar = ?
    AND kamar.status = 'tersedia'
");

mysqli_stmt_bind_param($query, "i", $id_kamar);
mysqli_stmt_execute($query);

$hasil = mysqli_stmt_get_result($query);
$kamar = mysqli_fetch_assoc($hasil);

if (!$kamar) {
    die("Kamar tidak tersedia.");
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pemesanan Kamar</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<div class="form-container">

<h2>Form Pemesanan Hotel</h2>

<form action="simpan_pemesanan.php" method="POST" class="form-login">

    <input type="hidden" name="id_kamar"
           value="<?php echo $kamar['id_kamar']; ?>">

    <label>Nama Tamu</label>
    <input type="text" name="nama" required>

    <label>Nomor Identitas</label>
    <input type="text" name="no_identitas" required>

    <label>Nomor HP</label>
    <input type="text" name="no_hp" required>

    <label>Email</label>
    <input type="email" name="email">

    <label>Alamat</label>
    <textarea name="alamat"></textarea>

    <label>Tipe Kamar</label>
    <input type="text"
           value="<?php echo htmlspecialchars($kamar['nama_tipe']); ?>"
           readonly>

    <label>Nomor Kamar</label>
    <input type="text"
           value="<?php echo htmlspecialchars($kamar['no_kamar']); ?>"
           readonly>

    <label>Harga Per Malam</label>
    <input type="text"
           value="Rp <?php echo number_format($kamar['harga_per_malam'], 0, ',', '.'); ?>"
           readonly>

    <label>Tanggal Check-in</label>
    <input type="date" name="tgl_checkin" id="checkin" required>

    <label>Tanggal Check-out</label>
    <input type="date" name="tgl_checkout" id="checkout" required>

    <button type="submit">Kirim Pemesanan</button>

</form>

<a href="index.php">Kembali ke Beranda</a>

</div>

<script src="script.js"></script>
</body>
</html>
