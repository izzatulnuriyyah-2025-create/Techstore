
<?php
session_start();
include 'config/database.php';

if (!isset($_SESSION['iduser'])) {
    header("Location: login.php");
    exit;
}

$pesan = "";

// Tambah detail retur
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idretur = (int) $_POST['idretur'];
    $iddetail_penerimaan = (int) $_POST['iddetail_penerimaan'];
    $jumlah = (int) $_POST['jumlah'];
    $alasan = trim($_POST['alasan']);

    try {
        if ($jumlah <= 0) {
            throw new Exception("Jumlah retur harus lebih dari 0.");
        }

        if ($alasan === "") {
            throw new Exception("Alasan retur harus diisi.");
        }

        $conn->begin_transaction();

        // Pastikan detail penerimaan sesuai dengan retur
        $stmt = $conn->prepare("
            SELECT
                dp.jumlah_terima,
                p.idpenerimaan
            FROM detail_penerimaan dp
            JOIN penerimaan p
                ON dp.idpenerimaan = p.idpenerimaan
            JOIN retur r
                ON r.idpenerimaan = p.idpenerimaan
            WHERE r.idretur = ?
              AND dp.iddetail_penerimaan = ?
        ");

        $stmt->bind_param("ii", $idretur, $iddetail_penerimaan);
        $stmt->execute();

        $detail = $stmt->get_result()->fetch_assoc();

        if (!$detail) {
            throw new Exception("Detail penerimaan tidak sesuai dengan retur.");
        }

        // Hitung jumlah yang sudah pernah diretur
        $stmt = $conn->prepare("
            SELECT COALESCE(SUM(jumlah), 0) AS total_retur
            FROM detail_retur
            WHERE iddetail_penerimaan = ?
        ");

        $stmt->bind_param("i", $iddetail_penerimaan);
        $stmt->execute();

        $data = $stmt->get_result()->fetch_assoc();

        $sisa = (int) $detail['jumlah_terima'] - (int) $data['total_retur'];

        if ($jumlah > $sisa) {
            throw new Exception(
                "Jumlah retur melebihi sisa barang. Sisa yang dapat diretur: " . $sisa
            );
        }

        // Buat ID detail retur
        $resultID = $conn->query("
            SELECT COALESCE(MAX(iddetail_retur), 0) + 1 AS idbaru
            FROM detail_retur
        ");

        $idbaru = (int) $resultID->fetch_assoc()['idbaru'];

        // Simpan detail retur
        $stmt = $conn->prepare("
            INSERT INTO detail_retur
            (
                iddetail_retur,
                jumlah,
                alasan,
                idretur,
                iddetail_penerimaan
            )
            VALUES (?, ?, ?, ?, ?)
        ");

        $stmt->bind_param(
            "iisii",
            $idbaru,
            $jumlah,
            $alasan,
            $idretur,
            $iddetail_penerimaan
        );

        $stmt->execute();

        $conn->commit();

        $pesan = "Detail retur berhasil ditambahkan.";

    } catch (Exception $e) {
        $conn->rollback();
        $pesan = "Gagal: " . $e->getMessage();
    }
}

// Dropdown retur
$returList = mysqli_query($conn, "
    SELECT idretur, idpenerimaan
    FROM retur
    ORDER BY idretur DESC
");

// Dropdown detail penerimaan
$detailPenerimaanList = mysqli_query($conn, "
    SELECT
        dp.iddetail_penerimaan,
        dp.idpenerimaan,
        dp.barang_idbarang,
        b.nama,
        dp.jumlah_terima
    FROM detail_penerimaan dp
    JOIN barang b
        ON dp.barang_idbarang = b.idbarang
    ORDER BY dp.iddetail_penerimaan DESC
");

// Daftar detail retur
$result = mysqli_query($conn, "
    SELECT * FROM view_detail_retur
");

if (!$result) {
    die("Gagal mengambil data: " . mysqli_error($conn));
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Retur - TechStore</title>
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
    <h1>Detail Retur</h1>

    <?php if ($pesan): ?>
        <div class="card">
            <?= htmlspecialchars($pesan) ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <h2>Tambah Detail Retur</h2>

        <form method="POST">

            <label>Retur</label>
            <select name="idretur" required>
                <option value="">-- Pilih Retur --</option>

                <?php while ($r = mysqli_fetch_assoc($returList)): ?>
                    <option value="<?= $r['idretur'] ?>">
                        Retur #<?= $r['idretur'] ?>
                        - Penerimaan #<?= $r['idpenerimaan'] ?>
                    </option>
                <?php endwhile; ?>
            </select>

            <label>Detail Penerimaan</label>
            <select name="iddetail_penerimaan" required>
                <option value="">-- Pilih Barang yang Diterima --</option>

                <?php while ($d = mysqli_fetch_assoc($detailPenerimaanList)): ?>
                    <option value="<?= $d['iddetail_penerimaan'] ?>">
                        Detail #<?= $d['iddetail_penerimaan'] ?>
                        - <?= htmlspecialchars($d['nama']) ?>
                        - Diterima: <?= $d['jumlah_terima'] ?>
                    </option>
                <?php endwhile; ?>
            </select>

            <label>Jumlah Retur</label>
            <input type="number" name="jumlah" min="1" required>

            <label>Alasan Retur</label>
            <textarea name="alasan" required></textarea>

            <button type="submit">Tambah Detail Retur</button>
        </form>
    </div>

    <div class="card">
        <h2>Daftar Detail Retur</h2>

        <div style="overflow-x:auto;">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>ID Detail Retur</th>
                        <th>Jumlah</th>
                        <th>Alasan</th>
                        <th>ID Retur</th>
                        <th>ID Detail Penerimaan</th>
                    </tr>
                </thead>

                <tbody>
                    <?php $no = 1; ?>

                    <?php while ($row = mysqli_fetch_assoc($result)): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><?= htmlspecialchars((string)$row['iddetail_retur']) ?></td>
                            <td><?= htmlspecialchars((string)$row['jumlah']) ?></td>
                            <td><?= htmlspecialchars((string)$row['alasan']) ?></td>
                            <td><?= htmlspecialchars((string)$row['idretur']) ?></td>
                            <td><?= htmlspecialchars((string)$row['iddetail_penerimaan']) ?></td>
                        </tr>
                    <?php endwhile; ?>

                    <?php if (mysqli_num_rows($result) == 0): ?>
                        <tr>
                            <td colspan="6">Belum ada detail retur.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</body>
</html>
