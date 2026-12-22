
<?php
include 'config/database.php';
session_start();

if (!isset($_SESSION['iduser'])) {
    header("Location: login.php");
    exit;
}

$iduser = (int) $_SESSION['iduser'];
$pesan = "";

// TAMBAH MARGIN
if (isset($_POST['tambah'])) {
    $persen = (float) $_POST['persen'];

    if ($persen <= 0 || $persen > 100) {
        $pesan = "Persentase margin harus lebih dari 0 dan maksimal 100%.";
    } else {
        $query = mysqli_query($conn, "
            SELECT COALESCE(MAX(idmargin_penjualan), 0) + 1 AS idbaru
            FROM margin_penjualan
        ");

        $data = mysqli_fetch_assoc($query);
        $idbaru = (int) $data['idbaru'];

        $stmt = mysqli_prepare($conn, "
            INSERT INTO margin_penjualan
            (idmargin_penjualan, persen, status, iduser)
            VALUES (?, ?, 0, ?)
        ");

        mysqli_stmt_bind_param($stmt, "idi", $idbaru, $persen, $iduser);

        if (mysqli_stmt_execute($stmt)) {
            $pesan = "Margin berhasil ditambahkan.";
        } else {
            $pesan = "Gagal menambahkan margin: " . mysqli_error($conn);
        }
    }
}

// EDIT MARGIN
if (isset($_POST['edit'])) {
    $idmargin = (int) $_POST['idmargin'];
    $persen = (float) $_POST['persen'];

    if ($persen <= 0 || $persen > 100) {
        $pesan = "Persentase margin harus lebih dari 0 dan maksimal 100%.";
    } else {
        $stmt = mysqli_prepare($conn, "
            UPDATE margin_penjualan
            SET persen = ?
            WHERE idmargin_penjualan = ?
        ");

        mysqli_stmt_bind_param($stmt, "di", $persen, $idmargin);

        if (mysqli_stmt_execute($stmt)) {
            $pesan = "Margin berhasil diperbarui.";
        } else {
            $pesan = "Gagal memperbarui margin.";
        }
    }
}

// AKTIFKAN MARGIN
if (isset($_POST['aktifkan'])) {
    $idmargin = (int) $_POST['idmargin'];

    mysqli_begin_transaction($conn);

    try {
        $nonaktif = mysqli_query($conn, "
            UPDATE margin_penjualan SET status = 0
        ");

        if (!$nonaktif) {
            throw new Exception(mysqli_error($conn));
        }

        $aktif = mysqli_prepare($conn, "
            UPDATE margin_penjualan
            SET status = 1
            WHERE idmargin_penjualan = ?
        ");

        mysqli_stmt_bind_param($aktif, "i", $idmargin);

        if (!mysqli_stmt_execute($aktif) || mysqli_stmt_affected_rows($aktif) < 0) {
            throw new Exception(mysqli_error($conn));
        }

        mysqli_commit($conn);
        $pesan = "Margin berhasil diaktifkan.";
    } catch (Exception $e) {
        mysqli_rollback($conn);
        $pesan = "Gagal mengaktifkan margin: " . $e->getMessage();
    }
}

// HAPUS MARGIN (HANYA JIKA BELUM DIGUNAKAN)
if (isset($_POST['hapus'])) {
    $idmargin = (int) $_POST['idmargin'];

    $cek = mysqli_prepare($conn, "
        SELECT COUNT(*) AS jumlah
        FROM penjualan
        WHERE idmargin_penjualan = ?
    ");

    mysqli_stmt_bind_param($cek, "i", $idmargin);
    mysqli_stmt_execute($cek);

    $hasil = mysqli_fetch_assoc(mysqli_stmt_get_result($cek));

    if ($hasil['jumlah'] > 0) {
        $pesan = "Margin tidak dapat dihapus karena sudah digunakan dalam transaksi penjualan.";
    } else {
        $hapus = mysqli_prepare($conn, "
            DELETE FROM margin_penjualan
            WHERE idmargin_penjualan = ?
        ");

        mysqli_stmt_bind_param($hapus, "i", $idmargin);

        if (mysqli_stmt_execute($hapus)) {
            $pesan = "Margin berhasil dihapus.";
        } else {
            $pesan = "Gagal menghapus margin.";
        }
    }
}

// AMBIL DATA MARGIN
$query = "SELECT * FROM view_master_margin";
$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Margin Penjualan - TechStore</title>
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
    <a href="margin.php" class="active">Margin Penjualan</a>
    <a href="satuan.php">Satuan</a>
    <a href="vendor.php">Vendor</a>
    <a href="barang.php">Barang</a>
</div>

<div class="main-content">
    <h1>Data Margin Penjualan</h1>

    <?php if ($pesan != "") { ?>
        <div class="content-box">
            <?= htmlspecialchars($pesan); ?>
        </div>
    <?php } ?>

    <div class="content-box">
        <div class="header-table">
            <h2>Tambah Margin Penjualan</h2>
        </div>

        <form method="POST">
            <label>Persentase Margin (%)</label>
            <input type="number" name="persen"
                   min="0.01" max="100" step="0.01"
                   placeholder="Contoh: 25" required>

            <button type="submit" name="tambah">Tambah Margin</button>
        </form>
    </div>

    <div class="content-box">
        <div class="header-table">
            <h2>Daftar Margin Penjualan</h2>
        </div>

        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>ID Margin</th>
                    <th>Persen</th>
                    <th>Status</th>
                    <th>ID User</th>
                    <th>Tanggal Dibuat</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php
            if ($result && mysqli_num_rows($result) > 0) {
                $no = 1;

                while ($row = mysqli_fetch_assoc($result)) {
                    $id = (int) $row['idmargin_penjualan'];
                    $statusAktif = (
                        strtolower($row['status']) == 'aktif' ||
                        $row['status'] == 1
                    );
            ?>
                <tr>
                    <td><?= $no++; ?></td>
                    <td><?= $id; ?></td>
                    <td><?= htmlspecialchars($row['persen']); ?>%</td>
                    <td><?= $statusAktif ? 'Aktif' : 'Non-Aktif'; ?></td>
                    <td><?= htmlspecialchars($row['iduser']); ?></td>
                    <td><?= htmlspecialchars($row['created_at']); ?></td>
                    <td>
                        <form method="POST">
                            <input type="hidden" name="idmargin"
                                   value="<?= $id; ?>">

                            <input type="number" name="persen"
                                   value="<?= htmlspecialchars($row['persen']); ?>"
                                   min="0.01" max="100" step="0.01" required>

                            <button type="submit" name="edit">Edit</button>

                            <?php if (!$statusAktif) { ?>
                                <button type="submit" name="aktifkan">
                                    Aktifkan
                                </button>
                            <?php } ?>

                            <button type="submit" name="hapus"
                                    onclick="return confirm('Yakin ingin menghapus margin ini?')">
                                Hapus
                            </button>
                        </form>
                    </td>
                </tr>
            <?php
                }
            } else {
            ?>
                <tr>
                    <td colspan="7">Belum ada data margin penjualan.</td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
