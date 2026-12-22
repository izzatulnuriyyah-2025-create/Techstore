
<?php
session_start();
include 'config/database.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare(
        "SELECT iduser, username, password, idrole
         FROM user
         WHERE username = ?"
    );

    $stmt->bind_param("s", $username);
    $stmt->execute();

    $stmt->bind_result($iduser, $dbUsername, $dbPassword, $idrole);

    if ($stmt->fetch()) {
        // Mendukung password hash maupun password biasa
        $info = password_get_info($dbPassword);

        if ($info['algoName'] !== 'unknown') {
            $valid = password_verify($password, $dbPassword);
        } else {
            $valid = hash_equals($dbPassword, $password);
        }

        if ($valid) {
            session_regenerate_id(true);

            $_SESSION['iduser'] = $iduser;
            $_SESSION['username'] = $dbUsername;
            $_SESSION['idrole'] = $idrole;

            header("Location: index.php");
            exit;
        }
    }

    $error = "Username atau password salah!";
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - TechStore</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>

<div class="main-content">
    <div class="card" style="max-width:400px; margin:80px auto;">
        <h1>Login TechStore</h1>
        <p>Silakan masuk menggunakan akun Anda.</p>

        <?php if ($error != '') { ?>
            <p style="color:red;">
                <?= htmlspecialchars($error) ?>
            </p>
        <?php } ?>

        <form method="POST">
            <label>Username</label>
            <input type="text" name="username" required>

            <label>Password</label>
            <input type="password" name="password" required>

            <button type="submit">Login</button>
        </form>
    </div>
</div>

</body>
</html>
