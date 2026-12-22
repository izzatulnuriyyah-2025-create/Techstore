
<?php
include 'config/database.php';

$pesan = '';
$editData = null;

// PROSES TAMBAH, EDIT, HAPUS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $aksi = $_POST['aksi'] ?? '';

    // TAMBAH SATUAN
    if ($aksi === 'tambah') {
        $nama = trim($_POST['nama_satuan']);
        $status = (int) $_POST['status'];

        $query = "SELECT MAX(idsatuan) AS id_terbesar FROM satuan";
        $hasil = mysqli_query($conn, $query);
        $data = mysqli_fetch_assoc($hasil);
        $id = ($data['id_terbesar'] ?? 0) + 1;

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO satuan (idsatuan, nama_satuan, status)
             VALUES (?, ?, ?)"
        );

        mysqli_stmt_bind_param($stmt, "isi", $id, $nama, $status);

        if (mysqli_stmt_execute($stmt)) {
            $pesan = "Data satuan berhasil ditambahkan.";
        } else {
            $pesan = "Gagal menambahkan satuan: " . mysqli_stmt_error($stmt);
        }

        mysqli_stmt_close($stmt);
    }

    // EDIT SATUAN
    elseif ($aksi === 'edit') {
        $id = (int) $_POST['idsatuan'];
        $nama = trim($_POST['nama_satuan']);
        $status = (int) $_POST['status'];

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE satuan
             SET nama_satuan = ?, status = ?
             WHERE idsatuan = ?"
        );

        mysqli_stmt_bind_param($stmt, "sii", $nama, $status, $id);

        if (mysqli_stmt_execute($stmt)) {
            $pesan = "Data satuan berhasil diperbarui.";
        } else {
            $pesan = "Gagal memperbarui satuan: " . mysqli_stmt_error($stmt);
        }

        mysqli_stmt_close($stmt);
    }

    // HAPUS SATUAN
    elseif ($aksi === 'hapus') {
        $id = (int) $_POST['idsatuan'];

        $stmt = mysqli_prepare(
            $conn,
            "DELETE FROM satuan WHERE idsatuan = ?"
        );

        mysqli_stmt_bind_param($stmt, "i", $id);

        if (mysqli_stmt_execute($stmt)) {
            $pesan = mysqli_stmt_affected_rows($stmt) > 0
                ? "Data satuan berhasil dihapus."
                : "Data satuan tidak ditemukan.";
        } else {
            $pesan = "Gagal menghapus satuan. Satuan mungkin masih digunakan oleh data barang.";
        }

        mysqli_stmt_close($stmt);
    }
}

// AMBIL DATA UNTUK FORM EDIT
if (isset($_GET['edit'])) {
    $idEdit = (int) $_GET['edit'];

    $stmt = mysqli_prepare(
        $conn,
        "SELECT * FROM satuan WHERE idsatuan = ?"
    );

    mysqli_stmt_bind_param($stmt, "i", $idEdit);
    mysqli_stmt_execute($stmt);

    $hasilEdit = mysqli_stmt_get_result($stmt);
    $editData = mysqli_fetch_assoc($hasilEdit);

    mysqli_stmt_close($stmt);
}

// TAMPILKAN DATA DARI VIEW
$query = "SELECT * FROM view_master_satuan ORDER BY idsatuan ASC";
$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Satuan - TechStore</title>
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
    <a href="satuan.php" class="active">Satuan</a>
    <a href="vendor.php">Vendor</a>
    <a href="barang.php">Barang</a>
</div>

<div class="main-content">
    <h1>Data Satuan</h1>

    <?php if ($pesan !== '') { ?>
        <div class="content-box">
            <?= htmlspecialchars($pesan); ?>
        </div>
    <?php } ?>

    <div class="content-box">
        <div class="header-table">
            <h2><?= $editData ? 'Edit Satuan' : 'Tambah Satuan'; ?></h2>
        </div>

        <form method="POST">
            <input type="hidden" name="aksi"
                   value="<?= $editData ? 'edit' : 'tambah'; ?>">

            <?php if ($editData) { ?>
                <input type="hidden" name="idsatuan"
                       value="<?= htmlspecialchars($editData['idsatuan']); ?>">
            <?php } ?>

            <label>Nama Satuan</label>
            <input type="text" name="nama_satuan"
                   maxlength="45" required
                   value="<?= htmlspecialchars($editData['nama_satuan'] ?? ''); ?>"
                   placeholder="Masukkan nama satuan">

            <label>Status</label>
            <select name="status" required>
                <option value="1"
                    <?= ($editData && $editData['status'] == 1) ? 'selected' : ''; ?>>
                    Aktif
                </option>
                <option value="0"
                    <?= ($editData && $editData['status'] == 0) ? 'selected' : ''; ?>>
                    Tidak Aktif
                </option>
            </select>

            <br><br>

            <button type="submit">
                <?= $editData ? 'Simpan Perubahan' : 'Tambah Satuan'; ?>
            </button>

            <?php if ($editData) { ?>
                <a href="satuan.php">Batal</a>
            <?php } ?>
        </form>
    </div>

    <div class="content-box">
        <div class="header-table">
            <h2>Daftar Satuan</h2>
        </div>

        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>ID Satuan</th>
                    <th>Nama Satuan</th>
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
                        <td><?= htmlspecialchars($row['idsatuan']); ?></td>
                        <td><?= htmlspecialchars($row['nama_satuan']); ?></td>
                        <td>
                            <?= htmlspecialchars($row['status']); ?>
                        </td>
                        <td>
                            <a href="satuan.php?edit=<?= $row['idsatuan']; ?>">
                                Edit
                            </a>

                            <form method="POST" style="display:inline;"
                                  onsubmit="return confirm('Yakin ingin menghapus satuan ini?');">
                                <input type="hidden" name="aksi" value="hapus">
                                <input type="hidden" name="idsatuan"
                                       value="<?= $row['idsatuan']; ?>">
                                <button type="submit">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php
                    }
                } else {
                ?>
                    <tr>
                        <td colspan="5">Belum ada data satuan.</td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
