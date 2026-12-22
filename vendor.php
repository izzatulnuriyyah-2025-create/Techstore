
<?php
include 'config/database.php';

$pesan = '';
$editData = null;

// PROSES TAMBAH, EDIT, HAPUS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $aksi = $_POST['aksi'] ?? '';

    // TAMBAH VENDOR
    if ($aksi === 'tambah') {
        $nama = trim($_POST['nama_vendor']);
        $badanHukum = $_POST['badan_hukum'];
        $status = $_POST['status'];

        $query = "SELECT MAX(idvendor) AS id_terbesar FROM vendor";
        $hasil = mysqli_query($conn, $query);
        $data = mysqli_fetch_assoc($hasil);
        $id = ($data['id_terbesar'] ?? 0) + 1;

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO vendor (idvendor, nama_vendor, badan_hukum, status)
             VALUES (?, ?, ?, ?)"
        );

        mysqli_stmt_bind_param($stmt, "isss", $id, $nama, $badanHukum, $status);

        if (mysqli_stmt_execute($stmt)) {
            $pesan = "Data vendor berhasil ditambahkan.";
        } else {
            $pesan = "Gagal menambahkan vendor: " . mysqli_stmt_error($stmt);
        }

        mysqli_stmt_close($stmt);
    }

    // EDIT VENDOR
    elseif ($aksi === 'edit') {
        $id = (int) $_POST['idvendor'];
        $nama = trim($_POST['nama_vendor']);
        $badanHukum = $_POST['badan_hukum'];
        $status = $_POST['status'];

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE vendor
             SET nama_vendor = ?, badan_hukum = ?, status = ?
             WHERE idvendor = ?"
        );

        mysqli_stmt_bind_param($stmt, "sssi", $nama, $badanHukum, $status, $id);

        if (mysqli_stmt_execute($stmt)) {
            $pesan = "Data vendor berhasil diperbarui.";
        } else {
            $pesan = "Gagal memperbarui vendor: " . mysqli_stmt_error($stmt);
        }

        mysqli_stmt_close($stmt);
    }

    // HAPUS VENDOR
    elseif ($aksi === 'hapus') {
        $id = (int) $_POST['idvendor'];

        $stmt = mysqli_prepare(
            $conn,
            "DELETE FROM vendor WHERE idvendor = ?"
        );

        mysqli_stmt_bind_param($stmt, "i", $id);

        if (mysqli_stmt_execute($stmt)) {
            $pesan = mysqli_stmt_affected_rows($stmt) > 0
                ? "Data vendor berhasil dihapus."
                : "Data vendor tidak ditemukan.";
        } else {
            $pesan = "Gagal menghapus vendor. Vendor mungkin masih digunakan oleh data pengadaan.";
        }

        mysqli_stmt_close($stmt);
    }
}

// AMBIL DATA UNTUK FORM EDIT
if (isset($_GET['edit'])) {
    $idEdit = (int) $_GET['edit'];

    $stmt = mysqli_prepare(
        $conn,
        "SELECT * FROM vendor WHERE idvendor = ?"
    );

    mysqli_stmt_bind_param($stmt, "i", $idEdit);
    mysqli_stmt_execute($stmt);

    $hasilEdit = mysqli_stmt_get_result($stmt);
    $editData = mysqli_fetch_assoc($hasilEdit);

    mysqli_stmt_close($stmt);
}

// TAMPILKAN DATA DARI VIEW
$query = "SELECT * FROM view_master_vendor ORDER BY idvendor ASC";
$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Vendor - TechStore</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>

<div class="sidebar">
    <h2>TECHSTORE</h2>
    <p class="menu-title">MENU UTAMA</p>
    <a href="index.php">Dashboard</a>

    <p class="menu-title">DATA MASTER</p>
    <a href="role.php">Role</a>
    <a href="user.php">User</a>
    <a href="margin.php">Margin Penjualan</a>
    <a href="satuan.php">Satuan</a>
    <a href="vendor.php" class="active">Vendor</a>
    <a href="barang.php">Barang</a>
</div>

<div class="main-content">
    <h1>Data Vendor</h1>

    <?php if ($pesan !== '') { ?>
        <div class="content-box">
            <?= htmlspecialchars($pesan); ?>
        </div>
    <?php } ?>

    <div class="content-box">
        <div class="header-table">
            <h2><?= $editData ? 'Edit Vendor' : 'Tambah Vendor'; ?></h2>
        </div>

        <form method="POST">
            <input type="hidden" name="aksi"
                   value="<?= $editData ? 'edit' : 'tambah'; ?>">

            <?php if ($editData) { ?>
                <input type="hidden" name="idvendor"
                       value="<?= htmlspecialchars($editData['idvendor']); ?>">
            <?php } ?>

            <label>Nama Vendor</label>
            <input type="text" name="nama_vendor"
                   maxlength="100" required
                   value="<?= htmlspecialchars($editData['nama_vendor'] ?? ''); ?>"
                   placeholder="Masukkan nama vendor">

            <label>Badan Hukum</label>
            <select name="badan_hukum" required>
                <option value="">-- Pilih Badan Hukum --</option>
                <option value="P"
                    <?= ($editData && $editData['badan_hukum'] == 'P') ? 'selected' : ''; ?>>
                    PT
                </option>
                <option value="C"
                    <?= ($editData && $editData['badan_hukum'] == 'C') ? 'selected' : ''; ?>>
                    CV
                </option>
                <option value="U"
                    <?= ($editData && $editData['badan_hukum'] == 'U') ? 'selected' : ''; ?>>
                    Usaha Perseorangan
                </option>
            </select>

            <label>Status</label>
            <select name="status" required>
                <option value="A"
                    <?= (!$editData || $editData['status'] == 'A') ? 'selected' : ''; ?>>
                    Aktif
                </option>
                <option value="N"
                    <?= ($editData && $editData['status'] == 'N') ? 'selected' : ''; ?>>
                    Tidak Aktif
                </option>
            </select>

            <br><br>

            <button type="submit">
                <?= $editData ? 'Simpan Perubahan' : 'Tambah Vendor'; ?>
            </button>

            <?php if ($editData) { ?>
                <a href="vendor.php">Batal</a>
            <?php } ?>
        </form>
    </div>

    <div class="content-box">
        <div class="header-table">
            <h2>Daftar Vendor</h2>
        </div>

        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>ID Vendor</th>
                    <th>Nama Vendor</th>
                    <th>Badan Hukum</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>
                <?php if ($result && mysqli_num_rows($result) > 0) {
                    $no = 1;
                    while ($row = mysqli_fetch_assoc($result)) {
                ?>
                    <tr>
                        <td><?= $no++; ?></td>
                        <td><?= htmlspecialchars($row['idvendor']); ?></td>
                        <td><?= htmlspecialchars($row['nama_vendor']); ?></td>
                        <td><?= htmlspecialchars($row['badan_hukum']); ?></td>
                        <td><?= htmlspecialchars($row['status']); ?></td>
                        <td>
                            <a href="vendor.php?edit=<?= $row['idvendor']; ?>">
                                Edit
                            </a>

                            <form method="POST" style="display:inline;"
                                  onsubmit="return confirm('Yakin ingin menghapus vendor ini?');">
                                <input type="hidden" name="aksi" value="hapus">
                                <input type="hidden" name="idvendor"
                                       value="<?= $row['idvendor']; ?>">
                                <button type="submit">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php
                    }
                } else {
                ?>
                    <tr>
                        <td colspan="6">Belum ada data vendor.</td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
