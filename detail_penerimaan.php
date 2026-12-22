
<?php
session_start();
include 'config/database.php';

if (!isset($_SESSION['iduser'])) {
    header("Location: login.php");
    exit;
}

$pesan = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idpenerimaan = (int) $_POST['idpenerimaan'];
    $idbarang = (int) $_POST['idbarang'];
    $jumlah = (int) $_POST['jumlah_terima'];
    $harga = (float) $_POST['harga_satuan_terima'];

    try {
        if ($jumlah <= 0 || $harga <= 0) {
            throw new Exception("Jumlah dan harga harus lebih dari 0.");
        }

        $conn->begin_transaction();

        // Ambil ID pengadaan dari penerimaan
        $stmt = $conn->prepare("
            SELECT idpengadaan
            FROM penerimaan
            WHERE idpenerimaan = ?
        ");
        $stmt->bind_param("i", $idpenerimaan);
        $stmt->execute();
        $penerimaan = $stmt->get_result()->fetch_assoc();

        if (!$penerimaan) {
            throw new Exception("Data penerimaan tidak ditemukan.");
        }

        $idpengadaan = (int) $penerimaan['idpengadaan'];

        // Hitung jumlah barang yang dipesan
        $stmt = $conn->prepare("
            SELECT COALESCE(SUM(jumlah), 0) AS total_pesan
            FROM detail_pengadaan
            WHERE idpengadaan = ? AND barang_idbarang = ?
        ");
        $stmt->bind_param("ii", $idpengadaan, $idbarang);
        $stmt->execute();
        $pesanan = $stmt->get_result()->fetch_assoc();

        // Hitung jumlah barang yang sudah diterima
        $stmt = $conn->prepare("
            SELECT COALESCE(SUM(dp.jumlah_terima), 0) AS total_terima
            FROM detail_penerimaan dp
            JOIN penerimaan p ON dp.idpenerimaan = p.idpenerimaan
            WHERE p.idpengadaan = ?
            AND dp.barang_idbarang = ?
        ");
        $stmt->bind_param("ii", $idpengadaan, $idbarang);
        $stmt->execute();
        $diterima = $stmt->get_result()->fetch_assoc();

        $sisa = (int) $pesanan['total_pesan'] - (int) $diterima['total_terima'];

        if ($jumlah > $sisa) {
            throw new Exception("Jumlah penerimaan melebihi sisa pesanan. Sisa: " . $sisa);
        }

        $subtotal = $jumlah * $harga;

        // Buat ID detail penerimaan
        $result = $conn->query("
            SELECT COALESCE(MAX(iddetail_penerimaan), 0) + 1 AS idbaru
            FROM detail_penerimaan
        ");
        $idbaru = (int) $result->fetch_assoc()['idbaru'];

        // Simpan detail penerimaan
        $stmt = $conn->prepare("
            INSERT INTO detail_penerimaan
            (iddetail_penerimaan, idpenerimaan, barang_idbarang,
             jumlah_terima, harga_satuan_terima, sub_total_terima)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param(
            "iiiidd",
            $idbaru,
            $idpenerimaan,
            $idbarang,
            $jumlah,
            $harga,
            $subtotal
        );
        $stmt->execute();

        // Perbarui harga barang sesuai harga penerimaan
        $stmt = $conn->prepare("
            UPDATE barang SET harga = ? WHERE idbarang = ?
        ");
        $stmt->bind_param("di", $harga, $idbarang);
        $stmt->execute();

        // Hitung total pesanan dan penerimaan untuk pengadaan
        $stmt = $conn->prepare("
            SELECT
                COALESCE(SUM(dp.jumlah), 0) AS total_pesan,
                (
                    SELECT COALESCE(SUM(dpr.jumlah_terima), 0)
                    FROM detail_penerimaan dpr
                    JOIN penerimaan p ON dpr.idpenerimaan = p.idpenerimaan
                    WHERE p.idpengadaan = ?
                ) AS total_terima
            FROM detail_pengadaan dp
            WHERE dp.idpengadaan = ?
        ");
        $stmt->bind_param("ii", $idpengadaan, $idpengadaan);
        $stmt->execute();
        $data = $stmt->get_result()->fetch_assoc();

        if (
            $data['total_pesan'] > 0 &&
            $data['total_terima'] >= $data['total_pesan']
        ) {
            $status = 'S';
        } else {
            $status = 'P';
        }

        // Sinkronisasi status penerimaan
        $stmt = $conn->prepare("
            UPDATE penerimaan SET status = ? WHERE idpengadaan = ?
        ");
        $stmt->bind_param("si", $status, $idpengadaan);
        $stmt->execute();

        // Sinkronisasi status pengadaan
        $stmt = $conn->prepare("
            UPDATE pengadaan SET status = ? WHERE idpengadaan = ?
        ");
        $stmt->bind_param("si", $status, $idpengadaan);
        $stmt->execute();

        $conn->commit();
        $pesan = "Detail penerimaan berhasil ditambahkan.";

    } catch (Exception $e) {
        $conn->rollback();
        $pesan = "Gagal: " . $e->getMessage();
    }
}

// Dropdown penerimaan
$penerimaanList = $conn->query("
    SELECT idpenerimaan, idpengadaan
    FROM penerimaan
    ORDER BY idpenerimaan DESC
");

// Dropdown barang
$barangList = $conn->query("
    SELECT idbarang, nama
    FROM barang
    ORDER BY nama
");

// Tampilkan detail penerimaan
$query = "SELECT * FROM view_detail_penerimaan";
$result = $conn->query($query);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Penerimaan - TechStore</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>

<h2>Detail Penerimaan</h2>

<?php if ($pesan): ?>
    <p><?= htmlspecialchars($pesan) ?></p>
<?php endif; ?>

<h3>Tambah Detail Penerimaan</h3>

<form method="POST">

    <label>Penerimaan</label>
    <select name="idpenerimaan" required>
        <option value="">-- Pilih Penerimaan --</option>
        <?php while ($p = $penerimaanList->fetch_assoc()): ?>
            <option value="<?= $p['idpenerimaan'] ?>">
                Penerimaan #<?= $p['idpenerimaan'] ?>
                - Pengadaan #<?= $p['idpengadaan'] ?>
            </option>
        <?php endwhile; ?>
    </select>

    <label>Barang</label>
    <select name="idbarang" required>
        <option value="">-- Pilih Barang --</option>
        <?php while ($b = $barangList->fetch_assoc()): ?>
            <option value="<?= $b['idbarang'] ?>">
                <?= htmlspecialchars($b['nama']) ?>
                (ID: <?= $b['idbarang'] ?>)
            </option>
        <?php endwhile; ?>
    </select>

    <label>Jumlah Diterima</label>
    <input type="number" name="jumlah_terima" min="1" required>

    <label>Harga Satuan Diterima</label>
    <input type="number" name="harga_satuan_terima" min="1" required>

    <button type="submit">Tambah Detail</button>
</form>

<hr>

<h3>Daftar Detail Penerimaan</h3>

<table border="1" cellpadding="8" cellspacing="0">
    <thead>
        <tr>
            <?php
            if ($result && $result->num_rows > 0):
                $fields = $result->fetch_fields();
                foreach ($fields as $field):
            ?>
                <th><?= htmlspecialchars($field->name) ?></th>
            <?php
                endforeach;
            endif;
            ?>
        </tr>
    </thead>
    <tbody>
        <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
                <tr>
                    <?php foreach ($row as $value): ?>
                        <td><?= htmlspecialchars((string) $value) ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr>
                <td colspan="10">Belum ada detail penerimaan.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>

<br>
<a href="penerimaan.php">Kembali ke Penerimaan</a>

</body>
</html>
