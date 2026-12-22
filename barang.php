
<?php
session_start();
include 'config/database.php';

if (!isset($_SESSION['iduser'])) {
    header("Location: login.php");
    exit;
}

$pesan = "";

// PROSES TAMBAH, EDIT, DAN HAPUS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $aksi = $_POST['aksi'] ?? '';

    // TAMBAH BARANG
    if ($aksi === 'tambah') {

        $jenis = trim($_POST['jenis']);
        $nama = trim($_POST['nama']);
        $idsatuan = (int) $_POST['idsatuan'];
        $status = (int) $_POST['status'];
        $harga = (int) $_POST['harga'];

        if ($jenis === '' || $nama === '' || $idsatuan <= 0 || $harga <= 0) {
            $pesan = "Semua data harus diisi dan harga harus lebih dari 0.";
        } else {

            $result_id = mysqli_query($conn, "
                SELECT COALESCE(MAX(idbarang), 0) + 1 AS idbaru
                FROM barang
            ");

            $idbaru = (int) mysqli_fetch_assoc($result_id)['idbaru'];

            $stmt = mysqli_prepare($conn, "
                INSERT INTO barang
                (idbarang, jenis, nama, idsatuan, status, harga)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            mysqli_stmt_bind_param(
                $stmt,
                "issiii",
                $idbaru,
                $jenis,
                $nama,
                $idsatuan,
                $status,
                $harga
            );

            if (mysqli_stmt_execute($stmt)) {
                $pesan = "Barang berhasil ditambahkan!";
            } else {
                $pesan = "Gagal menambahkan barang: " . mysqli_stmt_error($stmt);
            }

            mysqli_stmt_close($stmt);
        }
    }

    // EDIT BARANG
    elseif ($aksi === 'edit') {

        $idbarang = (int) $_POST['idbarang'];
        $jenis = trim($_POST['jenis']);
        $nama = trim($_POST['nama']);
        $idsatuan = (int) $_POST['idsatuan'];
        $status = (int) $_POST['status'];
        $harga = (int) $_POST['harga'];

        if ($idbarang <= 0 || $jenis === '' || $nama === '' || $idsatuan <= 0 || $harga <= 0) {
            $pesan = "Semua data harus diisi dan harga harus lebih dari 0.";
        } else {

            $stmt = mysqli_prepare($conn, "
                UPDATE barang
                SET jenis = ?,
                    nama = ?,
                    idsatuan = ?,
                    status = ?,
                    harga = ?
                WHERE idbarang = ?
            ");

            mysqli_stmt_bind_param(
                $stmt,
                "ssiiii",
                $jenis,
                $nama,
                $idsatuan,
                $status,
                $harga,
                $idbarang
            );

            if (mysqli_stmt_execute($stmt)) {
                $pesan = "Data barang berhasil diperbarui!";
            } else {
                $pesan = "Gagal memperbarui barang: " . mysqli_stmt_error($stmt);
            }

            mysqli_stmt_close($stmt);
        }
    }

    // HAPUS BARANG
    elseif ($aksi === 'hapus') {

        $idbarang = (int) $_POST['idbarang'];

        $stmt = mysqli_prepare($conn, "
            DELETE FROM barang
            WHERE idbarang = ?
        ");

        mysqli_stmt_bind_param($stmt, "i", $idbarang);

        if (mysqli_stmt_execute($stmt)) {
            if (mysqli_stmt_affected_rows($stmt) > 0) {
                $pesan = "Barang berhasil dihapus!";
            } else {
                $pesan = "Data barang tidak ditemukan.";
            }
        } else {
            $pesan = "Barang tidak dapat dihapus karena mungkin sudah digunakan dalam transaksi.";
        }

        mysqli_stmt_close($stmt);
    }
}


// DATA BARANG UNTUK FORM EDIT
$editData = null;

if (isset($_GET['edit'])) {

    $idEdit = (int) $_GET['edit'];

    $stmt = mysqli_prepare($conn, "
        SELECT * FROM barang
        WHERE idbarang = ?
    ");

    mysqli_stmt_bind_param($stmt, "i", $idEdit);
    mysqli_stmt_execute($stmt);

    $hasilEdit = mysqli_stmt_get_result($stmt);
    $editData = mysqli_fetch_assoc($hasilEdit);

    mysqli_stmt_close($stmt);
}

// ===============================
// DATA JENIS BARANG
// ===============================
$jenisResult = mysqli_query($conn, "
    SELECT kode_jenis, nama_jenis
    FROM jenis_barang
    ORDER BY kode_jenis
");

// ===============================
// DATA SATUAN
// ===============================
$satuanResult = mysqli_query($conn, "
    SELECT idsatuan, nama_satuan
    FROM satuan
    ORDER BY nama_satuan
");

// ===============================
// DAFTAR BARANG
// ===============================
$result = mysqli_query($conn, "
    SELECT
        b.idbarang,
        b.jenis,
        jb.nama_jenis,
        b.nama AS nama_barang,
        s.nama_satuan,
        CASE
            WHEN b.status = 1 THEN 'Aktif'
            ELSE 'Tidak Aktif'
        END AS status,
        b.harga
    FROM barang b
    LEFT JOIN jenis_barang jb
        ON b.jenis = jb.kode_jenis
    LEFT JOIN satuan s
        ON b.idsatuan = s.idsatuan
    ORDER BY b.idbarang
");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Barang - TechStore</title>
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
    <a href="vendor.php">Vendor</a>
    <a href="barang.php" class="active">Barang</a>
</div>

<div class="main-content">

    <h1>Data Barang</h1>

    <?php if ($pesan !== '') { ?>
        <div class="content-box">
            <p><?= htmlspecialchars($pesan) ?></p>
        </div>
    <?php } ?>

    <!-- FORM TAMBAH DAN EDIT -->
    <div class="content-box">

        <h2><?= $editData ? 'Edit Barang' : 'Tambah Barang' ?></h2>

        <form method="POST">

            <input type="hidden" name="aksi"
                value="<?= $editData ? 'edit' : 'tambah' ?>">

            <?php if ($editData) { ?>
                <input type="hidden" name="idbarang"
                    value="<?= (int) $editData['idbarang'] ?>">
            <?php } ?>

            <label>Jenis Barang</label>
            <select name="jenis" required>
                <option value="">-- Pilih Jenis Barang --</option>

                <?php
                while ($j = mysqli_fetch_assoc($jenisResult)) {
                ?>
                    <option value="<?= htmlspecialchars($j['kode_jenis']) ?>"
                        <?= ($editData && $editData['jenis'] == $j['kode_jenis']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($j['nama_jenis']) ?>
                    </option>
                <?php } ?>
            </select>

            <label>Nama Barang</label>
            <input type="text" name="nama"
                value="<?= htmlspecialchars($editData['nama'] ?? '') ?>"
                required>

            <label>Satuan</label>
            <select name="idsatuan" required>
                <option value="">-- Pilih Satuan --</option>

                <?php
                while ($s = mysqli_fetch_assoc($satuanResult)) {
                ?>
                    <option value="<?= $s['idsatuan'] ?>"
                        <?= ($editData && $editData['idsatuan'] == $s['idsatuan']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($s['nama_satuan']) ?>
                    </option>
                <?php } ?>
            </select>

            <label>Status</label>
            <select name="status" required>
                <option value="1"
                    <?= (!$editData || $editData['status'] == 1) ? 'selected' : '' ?>>
                    Aktif
                </option>

                <option value="0"
                    <?= ($editData && $editData['status'] == 0) ? 'selected' : '' ?>>
                    Tidak Aktif
                </option>
            </select>

            <label>Harga</label>
            <input type="number" name="harga" min="1"
                value="<?= htmlspecialchars((string)($editData['harga'] ?? '')) ?>"
                required>

            <button type="submit">
                <?= $editData ? 'Simpan Perubahan' : 'Tambah Barang' ?>
            </button>

            <?php if ($editData) { ?>
                <a href="barang.php">Batal Edit</a>
            <?php } ?>

        </form>
    </div>

    <!-- DAFTAR BARANG -->
    <div class="content-box">

        <h2>Daftar Barang</h2>

        <div style="overflow-x:auto;">

            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>ID Barang</th>
                        <th>Jenis Barang</th>
                        <th>Nama Barang</th>
                        <th>Satuan</th>
                        <th>Status</th>
                        <th>Harga</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php
                if ($result && mysqli_num_rows($result) > 0) {

                    $no = 1;

                    while ($row = mysqli_fetch_assoc($result)) {
                ?>

                    <tr>
                        <td><?= $no++ ?></td>

                        <td><?= htmlspecialchars((string)$row['idbarang']) ?></td>

                        <td><?= htmlspecialchars($row['nama_jenis'] ?? '-') ?></td>

                        <td><?= htmlspecialchars($row['nama_barang']) ?></td>

                        <td><?= htmlspecialchars($row['nama_satuan'] ?? '-') ?></td>

                        <td><?= htmlspecialchars($row['status']) ?></td>

                        <td>
                            Rp <?= number_format((float)$row['harga'], 0, ',', '.') ?>
                        </td>

                        <td>
                            <a href="barang.php?edit=<?= (int)$row['idbarang'] ?>">
                                Edit
                            </a>

                            <form method="POST"
                                onsubmit="return confirm('Yakin ingin menghapus barang ini?');"
                                style="display:inline;">

                                <input type="hidden" name="aksi" value="hapus">

                                <input type="hidden" name="idbarang"
                                    value="<?= (int)$row['idbarang'] ?>">

                                <button type="submit">Hapus</button>

                            </form>
                        </td>
                    </tr>

                <?php
                    }

                } else {
                ?>

                    <tr>
                        <td colspan="8">Belum ada data barang.</td>
                    </tr>

                <?php } ?>

                </tbody>
            </table>

        </div>
    </div>

</div>

</body>
</html>
