
<?php
session_start();
include 'config/database.php';

$pesan = "";

// TAMBAH USER
if (isset($_POST['tambah'])) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $idrole = (int) $_POST['idrole'];

    if ($username != "" && $password != "" && $idrole > 0) {
        $query_id = mysqli_query($conn, "SELECT COALESCE(MAX(iduser), 0) + 1 AS idbaru FROM `user`");
        $data_id = mysqli_fetch_assoc($query_id);
        $iduser = $data_id['idbaru'];

        $password_hash = password_hash($password, PASSWORD_DEFAULT);

        $stmt = mysqli_prepare($conn,
            "INSERT INTO `user` (iduser, username, password, idrole)
             VALUES (?, ?, ?, ?)"
        );

        mysqli_stmt_bind_param($stmt, "issi",
            $iduser, $username, $password_hash, $idrole
        );

        if (mysqli_stmt_execute($stmt)) {
            header("Location: user.php?pesan=tambah");
            exit;
        } else {
            $pesan = "Gagal menambahkan user. Username mungkin sudah digunakan.";
        }
    } else {
        $pesan = "Semua data wajib diisi.";
    }
}

// EDIT USER
if (isset($_POST['edit'])) {
    $iduser = (int) $_POST['iduser'];
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $idrole = (int) $_POST['idrole'];

    if ($username != "" && $idrole > 0) {

        if ($password != "") {
            $password_hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = mysqli_prepare($conn,
                "UPDATE `user`
                 SET username = ?, password = ?, idrole = ?
                 WHERE iduser = ?"
            );

            mysqli_stmt_bind_param($stmt, "ssii",
                $username, $password_hash, $idrole, $iduser
            );

        } else {
            $stmt = mysqli_prepare($conn,
                "UPDATE `user`
                 SET username = ?, idrole = ?
                 WHERE iduser = ?"
            );

            mysqli_stmt_bind_param($stmt, "sii",
                $username, $idrole, $iduser
            );
        }

        if (mysqli_stmt_execute($stmt)) {
            header("Location: user.php?pesan=edit");
            exit;
        } else {
            $pesan = "Gagal memperbarui user. Username mungkin sudah digunakan.";
        }
    } else {
        $pesan = "Username dan role wajib diisi.";
    }
}

// HAPUS USER
if (isset($_GET['hapus'])) {
    $iduser = (int) $_GET['hapus'];

    if (isset($_SESSION['iduser']) && $iduser == $_SESSION['iduser']) {
        $pesan = "Kamu tidak dapat menghapus akun yang sedang digunakan.";
    } else {
        $stmt = mysqli_prepare($conn,
            "DELETE FROM `user` WHERE iduser = ?"
        );

        mysqli_stmt_bind_param($stmt, "i", $iduser);

        if (mysqli_stmt_execute($stmt)) {
            header("Location: user.php?pesan=hapus");
            exit;
        } else {
            $pesan = "Gagal menghapus user. User mungkin masih digunakan dalam transaksi.";
        }
    }
}

// AMBIL DATA UNTUK EDIT
$data_edit = null;

if (isset($_GET['edit'])) {
    $iduser = (int) $_GET['edit'];

    $stmt = mysqli_prepare($conn,
        "SELECT * FROM `user` WHERE iduser = ?"
    );

    mysqli_stmt_bind_param($stmt, "i", $iduser);
    mysqli_stmt_execute($stmt);

    $result_edit = mysqli_stmt_get_result($stmt);
    $data_edit = mysqli_fetch_assoc($result_edit);
}

// AMBIL DATA ROLE
$result_role = mysqli_query($conn,
    "SELECT idrole, nama_role FROM `role` ORDER BY idrole"
);

$daftar_role = [];

while ($role = mysqli_fetch_assoc($result_role)) {
    $daftar_role[] = $role;
}

// PESAN
if (isset($_GET['pesan'])) {
    if ($_GET['pesan'] == 'tambah') {
        $pesan = "User berhasil ditambahkan.";
    } elseif ($_GET['pesan'] == 'edit') {
        $pesan = "User berhasil diperbarui.";
    } elseif ($_GET['pesan'] == 'hapus') {
        $pesan = "User berhasil dihapus.";
    }
}

// TAMPIL DATA USER
$query = "SELECT * FROM view_master_user ORDER BY iduser";
$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data User - TechStore</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>

<div class="sidebar">
    <h2>TECHSTORE</h2>

    <p class="menu-title">MENU UTAMA</p>
    <a href="index.php">Dashboard</a>

    <p class="menu-title">DATA MASTER</p>
    <a href="role.php">Role</a>
    <a href="user.php" class="active">User</a>
    <a href="margin.php">Margin Penjualan</a>
    <a href="satuan.php">Satuan</a>
    <a href="vendor.php">Vendor</a>
    <a href="barang.php">Barang</a>
</div>

<div class="main-content">

    <h1>Data User</h1>

    <div class="content-box">

        <?php if ($pesan != "") { ?>
            <p style="color: green; font-weight: bold;">
                <?= htmlspecialchars($pesan); ?>
            </p>
        <?php } ?>

        <?php if (isset($_GET['edit']) && $data_edit) { ?>

            <h2>Edit User</h2>

            <form method="POST" action="user.php">

                <input type="hidden" name="iduser"
                    value="<?= htmlspecialchars($data_edit['iduser']); ?>">

                <label>Username</label>
                <input type="text" name="username"
                    value="<?= htmlspecialchars($data_edit['username']); ?>"
                    maxlength="45" required>

                <label>Password</label>
                <input type="password" name="password"
                    placeholder="Kosongkan jika tidak ingin mengubah password">

                <label>Role</label>
                <select name="idrole" required>
                    <option value="">-- Pilih Role --</option>

                    <?php foreach ($daftar_role as $role) { ?>
                        <option value="<?= $role['idrole']; ?>"
                            <?= ($data_edit['idrole'] == $role['idrole']) ? 'selected' : ''; ?>>
                            <?= htmlspecialchars($role['nama_role']); ?>
                        </option>
                    <?php } ?>
                </select>

                <button type="submit" name="edit" class="btn-tambah">
                    Simpan Perubahan
                </button>

                <a href="user.php">Batal</a>

            </form>

        <?php } elseif (isset($_GET['tambah'])) { ?>

            <h2>Tambah User</h2>

            <form method="POST" action="user.php">

                <label>Username</label>
                <input type="text" name="username"
                    placeholder="Masukkan username"
                    maxlength="45" required>

                <label>Password</label>
                <input type="password" name="password"
                    placeholder="Masukkan password"
                    required>

                <label>Role</label>
                <select name="idrole" required>
                    <option value="">-- Pilih Role --</option>

                    <?php foreach ($daftar_role as $role) { ?>
                        <option value="<?= $role['idrole']; ?>">
                            <?= htmlspecialchars($role['nama_role']); ?>
                        </option>
                    <?php } ?>
                </select>

                <button type="submit" name="tambah" class="btn-tambah">
                    Simpan
                </button>

                <a href="user.php">Batal</a>

            </form>

        <?php } ?>

        <div class="header-table">
            <h2>Daftar User</h2>

            <a href="user.php?tambah=1" class="btn-tambah">
                + Tambah User
            </a>
        </div>

        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>ID User</th>
                    <th>Username</th>
                    <th>Role</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>
                <?php
                $no = 1;

                while ($row = mysqli_fetch_assoc($result)) {
                ?>
                    <tr>
                        <td><?= $no++; ?></td>
                        <td><?= htmlspecialchars($row['iduser']); ?></td>
                        <td><?= htmlspecialchars($row['username']); ?></td>
                        <td><?= htmlspecialchars($row['nama_role']); ?></td>

                        <td>
                            <a href="user.php?edit=<?= $row['iduser']; ?>">
                                Edit
                            </a>

                            |

                            <a href="user.php?hapus=<?= $row['iduser']; ?>"
                               onclick="return confirm('Yakin ingin menghapus user ini?')">
                                Hapus
                            </a>
                        </td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>

    </div>
</div>

</body>
</html>
