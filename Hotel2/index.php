
<?php
include 'koneksi.php';

// MENGAMBIL DATA KAMAR YANG TERSEDIA
$query_kamar = mysqli_query($koneksi, "
    SELECT kamar.id_kamar, kamar.no_kamar,
           tipe_kamar.nama_tipe,
           tipe_kamar.harga_per_malam,
           tipe_kamar.kapasitas,
           tipe_kamar.deskripsi
    FROM kamar
    JOIN tipe_kamar ON kamar.id_tipe = tipe_kamar.id_tipe
    WHERE kamar.status = 'tersedia'
    ORDER BY tipe_kamar.id_tipe, kamar.no_kamar
");

$daftar_kamar = [];
$daftar_tipe = [];

if ($query_kamar) {
    while ($row = mysqli_fetch_assoc($query_kamar)) {
        $daftar_kamar[] = $row;

        $nama_tipe = $row['nama_tipe'];

        if (!isset($daftar_tipe[$nama_tipe])) {
            $daftar_tipe[$nama_tipe] = [
                'nama_tipe' => $row['nama_tipe'],
                'harga_per_malam' => $row['harga_per_malam'],
                'kapasitas' => $row['kapasitas'],
                'deskripsi' => $row['deskripsi'],
                'jumlah_tersedia' => 0
            ];
        }

        $daftar_tipe[$nama_tipe]['jumlah_tersedia']++;
    }
}


// MENGAMBIL 4 DATA RESERVASI TERBARU
$query_reservasi = mysqli_query($koneksi, "
    SELECT reservasi.id_reservasi,
           tamu.nama,
           tipe_kamar.nama_tipe,
           reservasi.tgl_checkin,
           reservasi.tgl_checkout,
           reservasi.total_biaya
    FROM reservasi
    JOIN tamu ON reservasi.id_tamu = tamu.id_tamu
    JOIN kamar ON reservasi.id_kamar = kamar.id_kamar
    JOIN tipe_kamar ON kamar.id_tipe = tipe_kamar.id_tipe
    ORDER BY reservasi.id_reservasi DESC
    LIMIT 4
");


// FOTO KAMAR BERDASARKAN TIPE
function fotoKamar($nama) {
    $nama = strtolower($nama);

    if (strpos($nama, 'standard') !== false) {
        return 'https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=900';
    } elseif (strpos($nama, 'deluxe') !== false) {
        return 'https://images.unsplash.com/photo-1616486338812-3dadae4b4ace?w=900';
    } else {
        return 'https://images.unsplash.com/photo-1618221195710-dd6b41faaea6?w=900';
    }
}

// FASILITAS KAMAR
function fasilitasKamar($nama) {
    $nama = strtolower($nama);

    $fasilitas = [
        ['ikon' => '📶', 'nama' => 'WiFi'],
        ['ikon' => '❄️', 'nama' => 'AC'],
        ['ikon' => '📺', 'nama' => 'TV'],
        ['ikon' => '🚿', 'nama' => 'Shower']
    ];

    if (strpos($nama, 'deluxe') !== false) {
        $fasilitas[] = ['ikon' => '🍳', 'nama' => 'Sarapan'];
    }

    if (strpos($nama, 'suite') !== false) {
        $fasilitas[] = ['ikon' => '🛋️', 'nama' => 'Sofa'];
        $fasilitas[] = ['ikon' => '🛁', 'nama' => 'Bathtub'];
        $fasilitas[] = ['ikon' => '🍳', 'nama' => 'Sarapan'];
    }

    return $fasilitas;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Hotel Indah - Pemesanan Hotel</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
}

body {
    font-family: Arial, sans-serif;
    background: #f4f7fc;
    color: #102344;
}

/* NAVBAR */
.navbar {
    background: #061a3a;
    color: white;
    padding: 12px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    position: sticky;
    top: 0;
    z-index: 100;
}

.logo {
    display: flex;
    align-items: center;
    gap: 10px;
}

.logo-icon {
    width: 43px;
    height: 43px;
    background: #ffc02e;
    color: #061a3a;
    border-radius: 9px;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 21px;
    font-weight: bold;
}

.logo-name {
    font-size: 19px;
    font-weight: bold;
}

.logo-name span {
    color: #ffc02e;
}

.logo-name small {
    display: block;
    font-size: 8px;
    letter-spacing: 2px;
    color: #dce7f5;
    margin-top: 3px;
}

.menu {
    display: flex;
    align-items: center;
    gap: 20px;
}

.menu a {
    color: white;
    text-decoration: none;
    font-size: 13px;
    font-weight: bold;
    display: flex;
    align-items: center;
    gap: 7px;
}

.menu a:hover {
    color: #ffc02e;
}

/* HERO SLIDESHOW */
.hero {
    height: 510px;
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    padding: 50px 9%;
    color: white;
    background: #061a3a;
}

.hero-slide {
    position: absolute;
    inset: 0;
    background-size: cover;
    background-position: center;
    opacity: 0;
    transition: opacity 1.2s ease-in-out;
}

.hero-slide::after {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(
        90deg,
        rgba(3,23,51,.95),
        rgba(3,23,51,.20)
    );
}

.hero-slide.active {
    opacity: 1;
}

.hero-content {
    max-width: 650px;
    position: relative;
    z-index: 2;
}

.welcome {
    color: #ffc02e;
    font-weight: bold;
    letter-spacing: 2px;
    margin-bottom: 18px;
}

.hero h1 {
    font-size: 44px;
    line-height: 1.2;
    margin-bottom: 18px;
}

.hero p {
    line-height: 1.7;
    margin-bottom: 23px;
}

.btn {
    display: inline-block;
    background: #ffc02e;
    color: #061a3a;
    padding: 14px 25px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: bold;
}

.btn:hover {
    background: #e9a900;
}

/* INFORMASI */
.info {
    background: white;
    width: 82%;
    margin: -25px auto 35px;
    position: relative;
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    padding: 22px;
    border-radius: 13px;
    box-shadow: 0 5px 20px rgba(0,0,0,.12);
    text-align: center;
}

.info h2 {
    color: #092b5c;
    font-size: 25px;
    margin-bottom: 5px;
}

.info p {
    color: #64748b;
}

/* BAGIAN KAMAR */
.section {
    padding: 35px 8%;
}

.judul {
    text-align: center;
    font-size: 30px;
    color: #092b5c;
    margin-bottom: 10px;
}

.subjudul {
    text-align: center;
    color: #64748b;
    margin-bottom: 30px;
}

.room-container {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 25px;
}

.room-card {
    background: white;
    border-radius: 13px;
    overflow: hidden;
    box-shadow: 0 4px 14px rgba(0,0,0,.10);
    transition: .3s;
}

.room-card:hover {
    transform: translateY(-5px);
}

.room-card img {
    width: 100%;
    height: 220px;
    object-fit: cover;
}

.room-content {
    padding: 18px;
}

.room-content h3 {
    color: #092b5c;
    margin-bottom: 10px;
    font-size: 21px;
}

.room-content p {
    color: #64748b;
    margin-bottom: 9px;
    font-size: 14px;
}

.harga {
    color: #0752a0;
    font-weight: bold;
    font-size: 20px;
    margin: 15px 0;
}

/* FASILITAS */
.fasilitas {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    padding: 15px 0;
    border-top: 1px solid #e2e8f0;
    border-bottom: 1px solid #e2e8f0;
    margin-top: 12px;
}

.fasilitas-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-width: 48px;
}

.fasilitas-icon {
    width: 45px;
    height: 45px;
    background: #edf3fb;
    border-radius: 10px;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 23px;
    transition: .3s;
}

.fasilitas-item:hover .fasilitas-icon {
    background: #dce9fa;
    transform: translateY(-3px);
}

.fasilitas-item small {
    color: #334155;
    font-size: 12px;
    font-weight: bold;
    text-align: center;
}

.tombol-pesan {
    display: inline-block;
    background: #092b5c;
    color: white;
    padding: 11px 20px;
    border-radius: 7px;
    text-decoration: none;
    font-weight: bold;
    margin-top: 8px;
}

.tombol-pesan:hover {
    background: #0752a0;
}

/* FORM PEMESANAN */
.booking {
    margin: 25px 2%;
    background: #092b5c;
    border-radius: 13px;
    padding: 35px;
    color: white;
}

.booking .judul,
.booking .subjudul {
    color: white;
}

.booking-form {
    max-width: 850px;
    margin: auto;
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.form-group.full {
    grid-column: 1 / -1;
}

.form-group label {
    font-size: 14px;
    font-weight: bold;
}

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
    padding: 12px;
    border: none;
    border-radius: 6px;
    font-size: 14px;
}

.booking-form button {
    background: #ffc02e;
    color: #061a3a;
    border: none;
    border-radius: 7px;
    padding: 14px;
    font-size: 15px;
    font-weight: bold;
    cursor: pointer;
}

.booking-form button:hover {
    background: #e9a900;
}

/* DAFTAR RESERVASI */
.table-container {
    overflow-x: auto;
    background: white;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,.08);
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th {
    background: #092b5c;
    color: white;
    padding: 14px;
}

td {
    padding: 13px;
    text-align: center;
    border-bottom: 1px solid #e2e8f0;
}

/* FOOTER */
footer {
    background: #061a3a;
    color: white;
    text-align: center;
    padding: 30px;
    margin-top: 35px;
}

footer h2 {
    margin-bottom: 10px;
}

footer span {
    color: #ffc02e;
}

/* RESPONSIVE */
@media(max-width: 850px) {
    .room-container {
        grid-template-columns: repeat(2, 1fr);
    }

    .navbar {
        flex-direction: column;
        gap: 15px;
    }

    .menu {
        flex-wrap: wrap;
        justify-content: center;
    }
}

@media(max-width: 600px) {
    .room-container {
        grid-template-columns: 1fr;
    }

    .hero {
        height: 430px;
        padding: 35px 7%;
    }

    .hero h1 {
        font-size: 30px;
    }

    .info {
        width: 92%;
        gap: 10px;
    }

    .info h2 {
        font-size: 19px;
    }

    .info p {
        font-size: 12px;
    }

    .booking-form {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .menu {
        gap: 13px;
    }
}
</style>
</head>

<body>

<!-- NAVBAR -->
<header class="navbar">
    <div class="logo">
        <div class="logo-icon">HI</div>
        <div class="logo-name">
            HOTEL <span>INDAH</span>
            <small>COMFORT & QUALITY</small>
        </div>
    </div>

    <nav class="menu">
        <a href="#home">🏠 Beranda</a>
        <a href="#kamar">🛏️ Kamar</a>
        <a href="#pesan">📅 Pemesanan</a>
        <a href="#daftar">📋 Daftar Pesanan</a>
    </nav>
</header>

<!-- HERO SLIDESHOW -->
<section class="hero" id="home">

    <div class="hero-slide active"
         style="background-image: url('https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=1600');">
    </div>

    <div class="hero-slide"
         style="background-image: url('https://images.unsplash.com/photo-1616486338812-3dadae4b4ace?w=1600');">
    </div>

    <div class="hero-slide"
         style="background-image: url('https://images.unsplash.com/photo-1618221195710-dd6b41faaea6?w=1600');">
    </div>

    <div class="hero-slide"
         style="background-image: url('https://images.unsplash.com/photo-1566665797739-1674de7a421a?w=1600');">
    </div>

    <div class="hero-content">
        <p class="welcome">SELAMAT DATANG DI HOTEL INDAH</p>

        <h1>Pengalaman Menginap yang Nyaman dan Berkesan</h1>

        <p>
            Nikmati pelayanan terbaik, fasilitas lengkap,
            dan suasana yang nyaman untuk setiap kunjungan Anda.
        </p>

        <a href="#kamar" class="btn">Lihat Kamar →</a>
    </div>
</section>

<!-- INFORMASI -->
<section class="info">
    <div>
        <h2>3+</h2>
        <p>Pilihan Kamar</p>
    </div>

    <div>
        <h2>24 Jam</h2>
        <p>Pelayanan</p>
    </div>

    <div>
        <h2>100%</h2>
        <p>Kenyamanan</p>
    </div>
</section>

<!-- PILIHAN KAMAR -->
<section class="section" id="kamar">

    <h2 class="judul">Pilihan Kamar Hotel</h2>
    <p class="subjudul">Pilih tipe kamar sesuai kebutuhan Anda</p>

    <div class="room-container">

        <?php if (count($daftar_tipe) > 0) { ?>

            <?php foreach ($daftar_tipe as $tipe) { ?>

                <div class="room-card">

                    <img
                        src="<?php echo htmlspecialchars(fotoKamar($tipe['nama_tipe'])); ?>"
                        alt="Foto <?php echo htmlspecialchars($tipe['nama_tipe']); ?>"
                    >

                    <div class="room-content">

                        <h3>
                            <?php echo htmlspecialchars($tipe['nama_tipe']); ?>
                        </h3>

                        <p>
                            Kamar tersedia:
                            <?php echo (int)$tipe['jumlah_tersedia']; ?> unit
                        </p>

                        <p>
                            Kapasitas:
                            <?php echo htmlspecialchars($tipe['kapasitas']); ?> orang
                        </p>

                        <p>
                            <?php echo htmlspecialchars($tipe['deskripsi']); ?>
                        </p>

                        <div class="fasilitas">

                            <?php foreach (fasilitasKamar($tipe['nama_tipe']) as $fasilitas) { ?>

                                <div class="fasilitas-item">

                                    <span class="fasilitas-icon">
                                        <?php echo $fasilitas['ikon']; ?>
                                    </span>

                                    <small>
                                        <?php echo $fasilitas['nama']; ?>
                                    </small>

                                </div>

                            <?php } ?>

                        </div>

                        <div class="harga">
                            Rp <?php echo number_format($tipe['harga_per_malam'], 0, ',', '.'); ?>
                            <small>/ malam</small>
                        </div>

                        <a class="tombol-pesan tombol-pilih-tipe"
                           href="#pesan"
                           data-pilih-tipe="<?php echo htmlspecialchars($tipe['nama_tipe'], ENT_QUOTES); ?>">
                            Pesan Sekarang
                        </a>

                    </div>
                </div>

            <?php } ?>

        <?php } else { ?>

            <p>Belum ada kamar yang tersedia.</p>

        <?php } ?>

    </div>
</section>

<!-- FORMULIR PEMESANAN -->
<section class="section booking" id="pesan">

    <h2 class="judul">Formulir Pemesanan</h2>
    <p class="subjudul">Silakan isi data pemesanan kamar Anda</p>

    <form action="simpan_pemesanan.php"
          method="POST"
          class="booking-form">

        <div class="form-group">
            <label>Nama Pelanggan</label>
            <input type="text" name="nama"
                   placeholder="Masukkan nama lengkap" required>
        </div>

        <div class="form-group">
            <label>Nomor Identitas / NIK</label>
            <input type="text" name="no_identitas"
                   placeholder="Masukkan nomor identitas" required>
        </div>

        <div class="form-group">
            <label>Nomor Telepon</label>
            <input type="text" name="no_hp"
                   placeholder="Masukkan nomor telepon" required>
        </div>

        <div class="form-group">
            <label>Email</label>
            <input type="email" name="email"
                   placeholder="Masukkan email">
        </div>

        <div class="form-group">
            <label>Pilih Tipe Kamar</label>

            <select id="pilih_tipe" required>
                <option value="">-- Pilih Tipe Kamar --</option>

                <?php foreach ($daftar_tipe as $tipe) { ?>

                    <option value="<?php echo htmlspecialchars($tipe['nama_tipe'], ENT_QUOTES); ?>">
                        <?php echo htmlspecialchars($tipe['nama_tipe']); ?>
                    </option>

                <?php } ?>

            </select>
        </div>

        <div class="form-group">
            <label>Pilih Nomor Kamar</label>

            <select name="id_kamar" id="pilih_kamar" required>

                <option value="">-- Pilih Tipe Kamar Terlebih Dahulu --</option>

                <?php foreach ($daftar_kamar as $pilihan) { ?>

                    <option
                        value="<?php echo (int)$pilihan['id_kamar']; ?>"
                        data-tipe="<?php echo htmlspecialchars($pilihan['nama_tipe'], ENT_QUOTES); ?>"
                        hidden
                    >
                        <?php
                        echo htmlspecialchars($pilihan['nama_tipe']);
                        echo " - Kamar ";
                        echo htmlspecialchars($pilihan['no_kamar']);
                        echo " - Rp ";
                        echo number_format($pilihan['harga_per_malam'], 0, ',', '.');
                        ?>
                    </option>

                <?php } ?>

            </select>
        </div>

        <div class="form-group">
            <label>Alamat</label>
            <input type="text" name="alamat"
                   placeholder="Masukkan alamat">
        </div>

        <div class="form-group">
            <label>Tanggal Check-in</label>
            <input type="date" name="tgl_checkin"
                   id="tgl_checkin" required>
        </div>

        <div class="form-group">
            <label>Tanggal Check-out</label>
            <input type="date" name="tgl_checkout"
                   id="tgl_checkout" required>
        </div>

        <div class="form-group full">
            <button type="submit">Kirim Pemesanan</button>
        </div>

    </form>
</section>

<!-- DAFTAR PESANAN -->
<section class="section" id="daftar">

    <h2 class="judul">Daftar Pemesanan</h2>
    <p class="subjudul">Informasi reservasi pelanggan</p>

    <div class="table-container">

        <table>

            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama</th>
                    <th>Jenis Kamar</th>
                    <th>Check-in</th>
                    <th>Check-out</th>
                    <th>Total Harga</th>
                </tr>
            </thead>

            <tbody>

                <?php
                $no = 1;

                if ($query_reservasi && mysqli_num_rows($query_reservasi) > 0) {
                    while ($data = mysqli_fetch_assoc($query_reservasi)) {
                ?>

                    <tr>
                        <td><?php echo $no++; ?></td>
                        <td>********</td>
                        <td><?php echo htmlspecialchars($data['nama_tipe']); ?></td>
                        <td><?php echo htmlspecialchars($data['tgl_checkin']); ?></td>
                        <td><?php echo htmlspecialchars($data['tgl_checkout']); ?></td>

                        <td>
                            Rp <?php echo number_format($data['total_biaya'], 0, ',', '.'); ?>
                        </td>
                    </tr>

                <?php
                    }
                } else {
                ?>

                    <tr>
                        <td colspan="6">Belum ada data pemesanan.</td>
                    </tr>

                <?php } ?>

            </tbody>
        </table>

    </div>
</section>

<!-- FOOTER -->
<footer>
    <h2>HOTEL <span>INDAH</span></h2>
    <p>Memberikan kenyamanan terbaik untuk setiap tamu.</p>
    <br>
    <p>&copy; 2026 Hotel Indah. All Rights Reserved.</p>
</footer>

<!-- JAVASCRIPT -->
<script>

// SLIDESHOW OTOMATIS
const slides = document.querySelectorAll(".hero-slide");
let nomorSlide = 0;

function slideBerikutnya() {
    slides[nomorSlide].classList.remove("active");

    nomorSlide = (nomorSlide + 1) % slides.length;

    slides[nomorSlide].classList.add("active");
}

setInterval(slideBerikutnya, 4000);


// PILIH TIPE KAMAR DAN NOMOR KAMAR
const pilihTipe = document.getElementById("pilih_tipe");
const pilihKamar = document.getElementById("pilih_kamar");

const tombolPilihTipe = document.querySelectorAll(".tombol-pilih-tipe");

function filterKamar(namaTipe) {

    pilihKamar.value = "";

    const opsiKamar = pilihKamar.querySelectorAll("option[data-tipe]");

    let jumlahCocok = 0;

    opsiKamar.forEach(function(opsi) {

        const cocok = opsi.dataset.tipe === namaTipe;

        opsi.hidden = !cocok;
        opsi.disabled = !cocok;

        if (cocok) {
            jumlahCocok++;
        }

    });

    pilihKamar.options[0].text = jumlahCocok > 0
        ? "-- Pilih Nomor Kamar --"
        : "-- Tidak Ada Kamar Tersedia --";
}

pilihTipe.addEventListener("change", function() {
    filterKamar(this.value);
});

tombolPilihTipe.forEach(function(tombol) {

    tombol.addEventListener("click", function() {

        const namaTipe = this.dataset.pilihTipe;

        pilihTipe.value = namaTipe;

        filterKamar(namaTipe);

    });

});


// TANGGAL CHECK-IN DAN CHECK-OUT
const checkin = document.getElementById("tgl_checkin");
const checkout = document.getElementById("tgl_checkout");

const hariIni = new Date().toISOString().split("T")[0];

checkin.min = hariIni;
checkout.min = hariIni;

checkin.addEventListener("change", function() {

    checkout.min = this.value;

    if (checkout.value && checkout.value <= this.value) {
        checkout.value = "";
    }

});

</script>

</body>
</html>
