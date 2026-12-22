
<?php
include 'config/database.php';

$pesan = "";

// TAMBAH ROLE
if (isset($_POST['tambah'])) {
    $nama_role = trim($_POST['nama_role']);

    if ($nama_role != "") {
        $query_id = mysqli_query($conn, "SELECT COALESCE(MAX(idrole), 0) + 1 AS idbaru FROM `role`");
        $data_id = mysqli_fetch_assoc($query_id);
        $idrole = $data_id['idbaru'];

        $stmt = mysqli_prepare($conn, "INSERT INTO `role` (idrole, nama_role) VALUES (?, ?)");
        mysqli_stmt_bind_param($stmt, "is", $idrole, $nama_role);

        if (mysqli_stmt_execute($stmt)) {
            header("Location: role.php?pesan=tambah");
            exit;
        } else {
            $pesan = "Gagal menambahkan role.";
        }
    }
}

// EDIT ROLE
if (isset($_POST['edit'])) {
    $idrole = $_POST['idrole'];
    $nama_role = trim($_POST['nama_role']);

    if ($nama_role != "") {
        $stmt = mysqli_prepare($conn, "UPDATE `role` SET nama_role = ? WHERE idrole = ?");
        mysqli_stmt_bind_param($stmt, "si", $nama_role, $idrole);

        if (mysqli_stmt_execute($stmt)) {
            header("Location: role.php?pesan=edit");
            exit;
        } else {
            $pesan = "Gagal memperbarui role.";
        }
    }
}

// HAPUS ROLE
if (isset($_GET['hapus'])) {
    $idrole = (int) $_GET['hapus'];

    $stmt = mysqli_prepare($conn, "DELETE FROM `role` WHERE idrole = ?");
    mysqli_stmt_bind_param($stmt, "i", $idrole);

    if (mysqli_stmt_execute($stmt)) {
        header("Location: role.php?pesan=hapus");
        exit;
    } else {
        $pesan = "Gagal menghapus role. Role mungkin masih digunakan oleh data user.";
    }
}

// AMBIL DATA UNTUK EDIT
$data_edit = null;

if (isset($_GET['edit'])) {
    $idrole = (int) $_GET['edit'];

    $stmt = mysqli_prepare($conn, "SELECT * FROM `role` WHERE idrole = ?");
    mysqli_stmt_bind_param($stmt, "i", $idrole);
    mysqli_stmt_execute($stmt);

    $result_edit = mysqli_stmt_get_result($stmt);
    $data_edit = mysqli_fetch_assoc($result_edit);
}

// PESAN
if (isset($_GET['pesan'])) {
    if ($_GET['pesan'] == 'tambah') {
        $pesan = "Role berhasil ditambahkan.";
    } elseif ($_GET['pesan'] == 'edit') {
        $pesan = "Role berhasil diperbarui.";
    } elseif ($_GET['pesan'] == 'hapus') {
        $pesan = "Role berhasil dihapus.";
    }
}

// TAMPIL DATA
$query = "SELECT * FROM view_master_role";
$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Role - TechStore</title>
    <link rel="stylesheet" href="assets/style.css">
</head>

<body>

<div class="sidebar">
    <h2>TECHSTORE</h2>

    <p class="menu-title">MENU UTAMA</p>
    <a href="index.php">Dashboard</a>

    <p class="menu-title">DATA MASTER</p>
    <a href="role.php" class="active">Role</a>
    <a href="user.php">User</a>
    <a href="margin.php">Margin Penjualan</a>
    <a href="satuan.php">Satuan</a>
    <a href="vendor.php">Vendor</a>
    <a href="barang.php">Barang</a>
</div>

<div class="main-content">

    <h1>Data Role</h1>

    <div class="content-box">

        <?php if ($pesan != "") { ?>
            <p style="color: green; font-weight: bold;">
                <?= htmlspecialchars($pesan); ?>
            </p>
        <?php } ?>

        <?php if (isset($_GET['edit']) && $data_edit) { ?>

            <h2>Edit Role</h2>

            <form method="POST" action="role.php">
                <input type="hidden" name="idrole"
                       value="<?= htmlspecialchars($data_edit['idrole']); ?>">

                <label>Nama Role</label>
                <input type="text" name="nama_role"
                       value="<?= htmlspecialchars($data_edit['nama_role']); ?>"
                       required>

                <button type="submit" name="edit" class="btn-tambah">
                    Simpan Perubahan
                </button>

                <a href="role.php">Batal</a>
            </form>

        <?php } elseif (isset($_GET['tambah'])) { ?>

            <h2>Tambah Role</h2>

            <form method="POST" action="role.php">
                <label>Nama Role</label>
                <input type="text" name="nama_role"
                       placeholder="Masukkan nama role" required>

                <button type="submit" name="tambah" class="btn-tambah">
                    Simpan
                </button>

                <a href="role.php">Batal</a>
            </form>

        <?php } ?>

        <div class="header-table">
            <h2>Daftar Role</h2>

            <a href="role.php?tambah=1" class="btn-tambah">
                + Tambah Role
            </a>
        </div>

        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>ID Role</th>
                    <th>Nama Role</th>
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
                        <td><?= htmlspecialchars($row['idrole']); ?></td>
                        <td><?= htmlspecialchars($row['nama_role']); ?></td>
                        <td>
                            <a href="role.php?edit=<?= $row['idrole']; ?>">
                                Edit
                            </a>

                            |

                            <a href="role.php?hapus=<?= $row['idrole']; ?>"
                               onclick="return confirm('Yakin ingin menghapus role ini?')">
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
