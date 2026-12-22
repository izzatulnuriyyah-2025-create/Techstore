<?php
include 'config/database.php';

$pesan = '';
$edit_data = null;

// PROSES TAMBAH, EDIT, DAN HAPUS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah') {
        $harga_satuan = (float) $_POST['harga_satuan'];
        $jumlah = (int) $_POST['jumlah'];
        $idbarang = (int) $_POST['idbarang'];
        $idpengadaan = (int) $_POST['idpengadaan'];

        $stmt = mysqli_prepare($conn, "
            INSERT INTO detail_pengadaan
            (harga_satuan, jumlah, sub_total, idbarang, idpengadaan)
            VALUES (?, ?, 0, ?, ?)
        ");

        mysqli_stmt_bind_param(
            $stmt, "diii",
            $harga_satuan, $jumlah, $idbarang, $idpengadaan
        );

        if (mysqli_stmt_execute($stmt)) {
            $pesan = "Detail pengadaan berhasil ditambahkan!";
        } else {
            $pesan = "Gagal menambahkan data: " . mysqli_stmt_error($stmt);
        }
        mysqli_stmt_close($stmt);
    }

    elseif ($aksi === 'edit') {
        $id = (int) $_POST['iddetail_pengadaan'];
        $harga_satuan = (float) $_POST['harga_satuan'];
        $jumlah = (int) $_POST['jumlah'];
        $idbarang = (int) $_POST['idbarang'];
        $idpengadaan = (int) $_POST['idpengadaan'];
        $sub_total = $harga_satuan * $jumlah;

        $stmt = mysqli_prepare($conn, "
            UPDATE detail_pengadaan
            SET harga_satuan = ?, jumlah = ?, sub_total = ?,
                idbarang = ?, idpengadaan = ?
            WHERE iddetail_pengadaan = ?
        ");

        mysqli_stmt_bind_param(
            $stmt, "didiii",
            $harga_satuan, $jumlah, $sub_total,
            $idbarang, $idpengadaan, $id
        );

        if (mysqli_stmt_execute($stmt)) {
            $pesan = "Detail pengadaan berhasil diperbarui!";
        } else {
            $pesan = "Gagal mengedit data: " . mysqli_stmt_error($stmt);
        }
        mysqli_stmt_close($stmt);
    }

    elseif ($aksi === 'hapus') {
        $id = (int) $_POST['iddetail_pengadaan'];

        $stmt = mysqli_prepare($conn, "
            DELETE FROM detail_pengadaan
            WHERE iddetail_pengadaan = ?
        ");

        mysqli_stmt_bind_param($stmt, "i", $id);

        if (mysqli_stmt_execute($stmt)) {
            $pesan = "Detail pengadaan berhasil dihapus!";
        } else {
            $pesan = "Gagal menghapus data: " . mysqli_stmt_error($stmt);
        }
        mysqli_stmt_close($stmt);
    }
}

// AMBIL DATA UNTUK FORM EDIT
if (isset($_GET['edit'])) {
    $id_edit = (int) $_GET['edit'];

    $stmt = mysqli_prepare($conn, "
        SELECT * FROM detail_pengadaan
        WHERE iddetail_pengadaan = ?
    ");
    mysqli_stmt_bind_param($stmt, "i", $id_edit);
    mysqli_stmt_execute($stmt);
    $hasil_edit = mysqli_stmt_get_result($stmt);
    $edit_data = mysqli_fetch_assoc($hasil_edit);
    mysqli_stmt_close($stmt);
}

// DATA DROPDOWN
$barang_result = mysqli_query($conn, "
    SELECT idbarang, nama FROM barang
");

$pengadaan_result = mysqli_query($conn, "
    SELECT idpengadaan FROM pengadaan
");

$daftar_barang = [];
while ($b = mysqli_fetch_assoc($barang_result)) {
    $daftar_barang[] = $b;
}

$daftar_pengadaan = [];
while ($p = mysqli_fetch_assoc($pengadaan_result)) {
    $daftar_pengadaan[] = $p;
}

// TAMPILKAN DAFTAR DETAIL
$result = mysqli_query($conn, "
    SELECT * FROM view_detail_pengadaan
");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pengadaan - TechStore</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>

<div class="sidebar">
    <h2>TECHSTORE</h2>

    <p>MENU UTAMA</p>
    <a href="index.php">Dashboard</a>

    <p>DATA MASTER</p>
    <a href="role.php">Role</a>
    <a href="user.php">User</a>
    <a href="margin.php">Margin Penjualan</a>
    <a href="satuan.php">Satuan</a>
    <a href="vendor.php">Vendor</a>
    <a href="barang.php">Barang</a>

    <p>TRANSAKSI</p>
    <a href="kartu_stok.php">Kartu Stok</a>
    <a href="pengadaan.php">Pengadaan</a>
    <a href="detail_pengadaan.php">Detail Pengadaan</a>
    <a href="penerimaan.php">Penerimaan</a>
    <a href="detail_penerimaan.php">Detail Penerimaan</a>
    <a href="penjualan.php">Penjualan</a>
    <a href="detail_penjualan.php">Detail Penjualan</a>
    <a href="retur.php">Retur</a>
    <a href="detail_retur.php">Detail Retur</a>
</div>

<div class="main-content">
    <h1>Detail Pengadaan</h1>

    <div class="card">
        <h2>
            <?= $edit_data ? 'Edit Detail Pengadaan' : 'Tambah Detail Pengadaan' ?>
        </h2>

        <?php if ($pesan !== '') { ?>
            <p><?= htmlspecialchars($pesan) ?></p>
        <?php } ?>

        <?php if (isset($_GET['edit']) && !$edit_data) { ?>
            <p>Data detail pengadaan tidak ditemukan.</p>
        <?php } else { ?>

        <form method="POST">
            <input type="hidden" name="aksi"
                   value="<?= $edit_data ? 'edit' : 'tambah' ?>">

            <?php if ($edit_data) { ?>
                <input type="hidden" name="iddetail_pengadaan"
                       value="<?= $edit_data['iddetail_pengadaan'] ?>">
            <?php } ?>

            <label>Harga Satuan</label>
            <input type="number" name="harga_satuan" min="0" required
                   value="<?= $edit_data ? htmlspecialchars($edit_data['harga_satuan']) : '' ?>">

            <label>Jumlah</label>
            <input type="number" name="jumlah" min="1" required
                   value="<?= $edit_data ? htmlspecialchars($edit_data['jumlah']) : '' ?>">

            <label>Barang</label>
            <select name="idbarang" required>
                <option value="">-- Pilih Barang --</option>
                <?php foreach ($daftar_barang as $barang) { ?>
                    <option value="<?= $barang['idbarang'] ?>"
                        <?= ($edit_data && $edit_data['idbarang'] == $barang['idbarang']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($barang['nama']) ?>
                        (ID: <?= $barang['idbarang'] ?>)
                    </option>
                <?php } ?>
            </select>

            <label>Pengadaan</label>
            <select name="idpengadaan" required>
                <option value="">-- Pilih Pengadaan --</option>
                <?php foreach ($daftar_pengadaan as $pengadaan) { ?>
                    <option value="<?= $pengadaan['idpengadaan'] ?>"
                        <?= ($edit_data && $edit_data['idpengadaan'] == $pengadaan['idpengadaan']) ? 'selected' : '' ?>>
                        Pengadaan #<?= $pengadaan['idpengadaan'] ?>
                    </option>
                <?php } ?>
            </select>

            <button type="submit">
                <?= $edit_data ? 'Simpan Perubahan' : 'Simpan' ?>
            </button>

            <?php if ($edit_data) { ?>
                <a href="detail_pengadaan.php">Batal</a>
            <?php } ?>
        </form>

        <?php } ?>
    </div>

    <div class="card">
        <h2>Daftar Detail Pengadaan</h2>

        <div style="overflow-x:auto;">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>ID Detail Pengadaan</th>
                        <th>Harga Satuan</th>
                        <th>Jumlah</th>
                        <th>Subtotal</th>
                        <th>ID Barang</th>
                        <th>ID Pengadaan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $no = 1;
                while ($row = mysqli_fetch_assoc($result)) {
                ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td><?= htmlspecialchars($row['iddetail_pengadaan']) ?></td>
                        <td>Rp <?= number_format($row['harga_satuan'], 0, ',', '.') ?></td>
                        <td><?= htmlspecialchars($row['jumlah']) ?></td>
                        <td>Rp <?= number_format($row['sub_total'], 0, ',', '.') ?></td>
                        <td><?= htmlspecialchars($row['idbarang']) ?></td>
                        <td><?= htmlspecialchars($row['idpengadaan']) ?></td>
                        <td>
                            <a href="detail_pengadaan.php?edit=<?= $row['iddetail_pengadaan'] ?>">
                                Edit
                            </a>

                            <form method="POST" style="display:inline;"
                                  onsubmit="return confirm('Yakin ingin menghapus detail ini?')">
                                <input type="hidden" name="aksi" value="hapus">
                                <input type="hidden" name="iddetail_pengadaan"
                                       value="<?= $row['iddetail_pengadaan'] ?>">
                                <button type="submit">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php } ?>

                <?php if (mysqli_num_rows($result) == 0) { ?>
                    <tr>
                        <td colspan="8">Belum ada detail pengadaan.</td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</body>
</html>
