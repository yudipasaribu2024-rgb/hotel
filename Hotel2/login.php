
<?php
session_start();
include 'koneksi.php';

$error = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $username = trim($_POST['username']);
    $password = $_POST['password'];

    $stmt = mysqli_prepare($koneksi,
        "SELECT * FROM users WHERE username = ? AND role = 'admin'"
    );

    mysqli_stmt_bind_param($stmt, "s", $username);
    mysqli_stmt_execute($stmt);

    $hasil = mysqli_stmt_get_result($stmt);
    $admin = mysqli_fetch_assoc($hasil);

    // Memeriksa password biasa, MD5, atau password_hash
    $password_benar = false;

    if ($admin) {
        $password_benar =
            password_verify($password, $admin['password']) ||
            $admin['password'] === md5($password) ||
            $admin['password'] === $password;
    }

    if ($password_benar) {

        // Mengubah password lama menjadi password_hash
        if (!password_verify($password, $admin['password'])) {

            $hash = password_hash($password, PASSWORD_DEFAULT);

            $update = mysqli_prepare($koneksi,
                "UPDATE users SET password = ? WHERE id_user = ?"
            );

            mysqli_stmt_bind_param(
                $update, "si", $hash, $admin['id_user']
            );

            mysqli_stmt_execute($update);
        }

        session_regenerate_id(true);

        $_SESSION['id_user'] = $admin['id_user'];
        $_SESSION['nama'] = $admin['nama'];

        // Masuk ke halaman admin
        header("Location: admin.php");
        exit;

    } else {
        $error = "Username atau password salah!";
    }
}
?>



<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<div class="form-container">

    <h2>Login Administrator</h2>

    <p class="error">
        <?php echo htmlspecialchars($error); ?>
    </p>

    <form method="POST" class="form-login">

        <div class="form-group">
            <label>Username</label>
            <input type="text" name="username"
                   placeholder="Masukkan username" required>
        </div>

        <div class="form-group">
            <label>Password</label>
            <input type="password" name="password"
                   placeholder="Masukkan password" required>
        </div>

        <button type="submit">Login</button>

    </form>

    <a href="index.php">Kembali ke Website</a>

</div>

</body>
</html>
