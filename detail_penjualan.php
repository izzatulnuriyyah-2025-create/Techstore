
<?php
session_start();
include 'config/database.php';

if (!isset($_SESSION['iduser'])) {
    header("Location: login.php");
    exit;
}

$pesan = "";

// Tambah detail penjualan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idpenjualan = (int) $_POST['penjualan_idpenjualan'];
    $idbarang = (int) $_POST['idbarang'];
    $jumlah = (int) $_POST['jumlah'];

    try {
        if ($jumlah <= 0) {
            throw new Exception("Jumlah barang harus lebih dari 0.");
        }

        $conn->begin_transaction();

        // Ambil margin dari transaksi penjualan
        $stmt = $conn->prepare("
            SELECT m.persentase
            FROM penjualan p
            JOIN margin_penjualan m
                ON p.idmargin_penjualan = m.idmargin_penjualan
            WHERE p.idpenjualan = ?
        ");
        $stmt->bind_param("i", $idpenjualan);
        $stmt->execute();

        $margin = $stmt->get_result()->fetch_assoc();

        if (!$margin) {
            throw new Exception("Data penjualan atau margin tidak ditemukan.");
        }

        // Ambil harga barang
        $stmt = $conn->prepare("
            SELECT harga
            FROM barang
            WHERE idbarang = ?
        ");
        $stmt->bind_param("i", $idbarang);
        $stmt->execute();

        $barang = $stmt->get_result()->fetch_assoc();

        if (!$barang) {
            throw new Exception("Barang tidak ditemukan.");
        }

        // Hitung harga jual berdasarkan margin
        $harga_modal = (float) $barang['harga'];
        $persentase = (float) $margin['persentase'];

        $harga_satuan = $harga_modal + ($harga_modal * $persentase / 100);

        // Hitung subtotal
        $subtotal = $harga_satuan * $jumlah;

        // Buat ID detail penjualan
        $result = $conn->query("
            SELECT COALESCE(MAX(iddetail_penjualan), 0) + 1 AS idbaru
            FROM detail_penjualan
        ");

        $idbaru = (int) $result->fetch_assoc()['idbaru'];

        // Simpan detail penjualan
        $stmt = $conn->prepare("
            INSERT INTO detail_penjualan
            (
                iddetail_penjualan,
                harga_satuan,
                jumlah,
                subtotal,
                penjualan_idpenjualan,
                idbarang
            )
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->bind_param(
            "ididii",
            $idbaru,
            $harga_satuan,
            $jumlah,
            $subtotal,
            $idpenjualan,
            $idbarang
        );

        $stmt->execute();

        // Hitung ulang subtotal seluruh detail penjualan
        $stmt = $conn->prepare("
            SELECT COALESCE(SUM(subtotal), 0) AS total_subtotal
            FROM detail_penjualan
            WHERE penjualan_idpenjualan = ?
        ");
        $stmt->bind_param("i", $idpenjualan);
        $stmt->execute();

        $data = $stmt->get_result()->fetch_assoc();

        $total_subtotal = (float) $data['total_subtotal'];

        // Hitung PPN 11%
        $ppn = round($total_subtotal * 0.11, 2);

        // Hitung total menggunakan function
        $stmt = $conn->prepare("
            SELECT fn_total_nilai(?, ?) AS total_nilai
        ");
        $stmt->bind_param("dd", $total_subtotal, $ppn);
        $stmt->execute();

        $total = $stmt->get_result()->fetch_assoc();
        $total_nilai = (float) $total['total_nilai'];

        // Perbarui transaksi penjualan
        $stmt = $conn->prepare("
            UPDATE penjualan
            SET subtotal_nilai = ?,
                ppn = ?,
                total_nilai = ?
            WHERE idpenjualan = ?
        ");

        $stmt->bind_param(
            "dddi",
            $total_subtotal,
            $ppn,
            $total_nilai,
            $idpenjualan
        );

        $stmt->execute();

        $conn->commit();

        $pesan = "Detail penjualan berhasil ditambahkan.";

    } catch (Exception $e) {
        $conn->rollback();
        $pesan = "Gagal: " . $e->getMessage();
    }
}

// Dropdown transaksi penjualan
$penjualanList = mysqli_query($conn, "
    SELECT idpenjualan
    FROM penjualan
    ORDER BY idpenjualan DESC
");

// Dropdown barang
$barangList = mysqli_query($conn, "
    SELECT idbarang, nama, harga
    FROM barang
    ORDER BY nama
");

// Daftar detail penjualan
$result = mysqli_query($conn, "
    SELECT *
    FROM view_detail_penjualan
");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Penjualan - TechStore</title>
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
    <h1>Detail Penjualan</h1>

    <?php if ($pesan): ?>
        <div class="card">
            <?= htmlspecialchars($pesan) ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <h2>Tambah Detail Penjualan</h2>

        <form method="POST">

            <label>Penjualan</label>
            <select name="penjualan_idpenjualan" required>
                <option value="">-- Pilih Penjualan --</option>

                <?php while ($p = mysqli_fetch_assoc($penjualanList)): ?>
                    <option value="<?= $p['idpenjualan'] ?>">
                        Penjualan #<?= $p['idpenjualan'] ?>
                    </option>
                <?php endwhile; ?>
            </select>

            <label>Barang</label>
            <select name="idbarang" required>
                <option value="">-- Pilih Barang --</option>

                <?php while ($b = mysqli_fetch_assoc($barangList)): ?>
                    <option value="<?= $b['idbarang'] ?>">
                        <?= htmlspecialchars($b['nama']) ?>
                        (ID: <?= $b['idbarang'] ?>)
                    </option>
                <?php endwhile; ?>
            </select>

            <label>Jumlah</label>
            <input type="number" name="jumlah" min="1" required>

            <button type="submit">Tambah Detail</button>
        </form>
    </div>

    <div class="card">
        <h2>Daftar Detail Penjualan</h2>

        <div style="overflow-x:auto;">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>ID Detail Penjualan</th>
                        <th>Harga Satuan</th>
                        <th>Jumlah</th>
                        <th>Subtotal</th>
                        <th>ID Penjualan</th>
                        <th>ID Barang</th>
                    </tr>
                </thead>

                <tbody>
                    <?php $no = 1; ?>

                    <?php while ($row = mysqli_fetch_assoc($result)): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><?= htmlspecialchars((string)$row['iddetail_penjualan']) ?></td>
                            <td>Rp <?= number_format((float)$row['harga_satuan'], 0, ',', '.') ?></td>
                            <td><?= htmlspecialchars((string)$row['jumlah']) ?></td>
                            <td>Rp <?= number_format((float)$row['subtotal'], 0, ',', '.') ?></td>
                            <td><?= htmlspecialchars((string)$row['penjualan_idpenjualan']) ?></td>
                            <td><?= htmlspecialchars((string)$row['idbarang']) ?></td>
                        </tr>
                    <?php endwhile; ?>

                    <?php if (mysqli_num_rows($result) == 0): ?>
                        <tr>
                            <td colspan="7">Belum ada detail penjualan.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</body>
</html>
