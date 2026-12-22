<?php
session_start();
include 'config/database.php';

if (!isset($_SESSION['iduser'])) {
    header("Location: login.php");
    exit;
}

$pesan = "";
$jenis_pesan = "";

// PROSES TAMBAH RETUR
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah_retur') {

        $idpenerimaan = (int) ($_POST['idpenerimaan'] ?? 0);
        $iduser = (int) $_SESSION['iduser'];

        try {

            // Pastikan penerimaan tersedia
            $stmt = $conn->prepare("
                SELECT idpenerimaan
                FROM penerimaan
                WHERE idpenerimaan = ?
            ");

            $stmt->bind_param("i", $idpenerimaan);
            $stmt->execute();

            if ($stmt->get_result()->num_rows === 0) {
                throw new Exception("Data penerimaan tidak ditemukan.");
            }

            $stmt->close();

            // Buat ID retur
            $resultID = $conn->query("
                SELECT COALESCE(MAX(idretur), 0) + 1 AS idbaru
                FROM retur
            ");

            $idbaru = (int) $resultID->fetch_assoc()['idbaru'];

            // Simpan retur
            $stmt = $conn->prepare("
                INSERT INTO retur (idretur, idpenerimaan, iduser)
                VALUES (?, ?, ?)
            ");

            $stmt->bind_param("iii", $idbaru, $idpenerimaan, $iduser);

            if (!$stmt->execute()) {
                throw new Exception($stmt->error);
            }

            $stmt->close();

            $pesan = "Retur berhasil ditambahkan dengan ID #" . $idbaru;
            $jenis_pesan = "success";

        } catch (Throwable $e) {

            $pesan = "Gagal: " . $e->getMessage();
            $jenis_pesan = "error";
        }
    }
}
// DATA PENERIMAAN UNTUK DROPDOWN
$penerimaanList = mysqli_query($conn, "
    SELECT idpenerimaan
    FROM penerimaan
    ORDER BY idpenerimaan DESC
");
// DATA RETUR
$result = mysqli_query($conn, "
    SELECT *
    FROM view_retur
    ORDER BY idretur DESC
");

if (!$result) {
    die("Gagal mengambil data retur: " . mysqli_error($conn));
}
// DETAIL RETUR BERDASARKAN ID
$idDetail = isset($_GET['detail']) ? (int) $_GET['detail'] : 0;

$detailResult = null;
$dataReturDetail = null;

if ($idDetail > 0) {

    // Pastikan retur tersedia
    $stmt = $conn->prepare("
        SELECT idretur, idpenerimaan
        FROM retur
        WHERE idretur = ?
    ");

    $stmt->bind_param("i", $idDetail);
    $stmt->execute();

    $dataReturDetail = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($dataReturDetail) {

        // Ambil detail retur berdasarkan ID retur
        $stmt = $conn->prepare("
            SELECT *
            FROM view_detail_retur
            WHERE idretur = ?
        ");

        $stmt->bind_param("i", $idDetail);
        $stmt->execute();

        $detailResult = $stmt->get_result();

    } else {

        $idDetail = 0;
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Retur - TechStore</title>
    <link rel="stylesheet" href="assets/style.css">

    <style>
        .retur-layout {
            display: grid;
            grid-template-columns: 1.6fr 1fr;
            gap: 20px;
            align-items: start;
        }

        .retur-layout .card {
            min-width: 0;
        }

        .btn-detail {
            display: inline-block;
            padding: 7px 13px;
            background: #2563eb;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            font-size: 13px;
        }

        .btn-detail:hover {
            background: #1d4ed8;
        }

        .detail-panel {
            min-height: 150px;
        }

        .detail-panel table {
            width: 100%;
        }

        .detail-panel th,
        .detail-panel td {
            padding: 10px;
            text-align: left;
        }

        @media (max-width: 900px) {
            .retur-layout {
                grid-template-columns: 1fr;
            }
        }
    </style>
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
    <a href="penerimaan.php">Penerimaan</a>
    <a href="penjualan.php">Penjualan</a>
    <a href="retur.php" class="active">Retur</a>

</div>

<div class="main-content">

    <h1>Data Retur</h1>

    <?php if ($pesan !== '') { ?>

        <div class="card">
            <p style="color: <?= $jenis_pesan === 'success' ? 'green' : 'red' ?>;">
                <?= htmlspecialchars($pesan) ?>
            </p>
        </div>

    <?php } ?>

    <!-- FORM TAMBAH RETUR -->
    <div class="card">

        <h2>Tambah Retur</h2>

        <form method="POST">

            <input type="hidden" name="aksi" value="tambah_retur">

            <label>ID User</label>
            <input
                type="text"
                value="<?= htmlspecialchars((string) $_SESSION['iduser']) ?>"
                readonly
            >

            <label>Username</label>
            <input
                type="text"
                value="<?= htmlspecialchars($_SESSION['username']) ?>"
                readonly
            >

            <label>Pilih Penerimaan</label>

            <select name="idpenerimaan" required>

                <option value="">-- Pilih Penerimaan --</option>

                <?php while ($p = mysqli_fetch_assoc($penerimaanList)) { ?>

                    <option value="<?= $p['idpenerimaan'] ?>">
                        Penerimaan #<?= $p['idpenerimaan'] ?>
                    </option>

                <?php } ?>

            </select>

            <button type="submit">Tambah Retur</button>

        </form>

    </div>

    <!-- DAFTAR RETUR DAN PANEL DETAIL -->
    <div class="retur-layout">

        <!-- TABEL RETUR -->
        <div class="card">

            <h2>Daftar Retur</h2>

            <div style="overflow-x:auto;">

                <table>

                    <thead>
                        <tr>
                            <th>No</th>
                            <th>ID Retur</th>
                            <th>Tanggal Dibuat</th>
                            <th>ID Penerimaan</th>
                            <th>ID User</th>
                            <th>Detail</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (mysqli_num_rows($result) > 0) { ?>

                            <?php $no = 1; ?>

                            <?php while ($row = mysqli_fetch_assoc($result)) { ?>

                                <tr>

                                    <td><?= $no++ ?></td>

                                    <td>
                                        <?= htmlspecialchars((string) $row['idretur']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars((string) $row['created_at']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars((string) $row['idpenerimaan']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars((string) $row['iduser']) ?>
                                    </td>

                                    <td>
                                        <a
                                            href="retur.php?detail=<?= (int) $row['idretur'] ?>"
                                            class="btn-detail"
                                        >
                                            Detail
                                        </a>
                                    </td>

                                </tr>

                            <?php } ?>

                        <?php } else { ?>

                            <tr>
                                <td colspan="6">Belum ada data retur.</td>
                            </tr>

                        <?php } ?>

                    </tbody>

                </table>

            </div>

        </div>

        <!-- PANEL DETAIL HANYA MUNCUL SETELAH TOMBOL DIKLIK -->
        <?php if ($idDetail > 0 && $dataReturDetail) { ?>

            <div class="card detail-panel">

                <h2>Detail Retur</h2>

                <p>
                    <strong>ID Retur:</strong>
                    <?= htmlspecialchars((string) $dataReturDetail['idretur']) ?>
                </p>

                <p>
                    <strong>ID Penerimaan:</strong>
                    <?= htmlspecialchars((string) $dataReturDetail['idpenerimaan']) ?>
                </p>

                <hr>

                <h3>Barang yang Diretur</h3>

                <div style="overflow-x:auto;">

                    <table>

                        <thead>
                            <tr>
                                <th>ID Detail</th>
                                <th>Jumlah</th>
                                <th>Alasan</th>
                                <th>ID Detail Penerimaan</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if ($detailResult && $detailResult->num_rows > 0) { ?>

                                <?php while ($row = $detailResult->fetch_assoc()) { ?>

                                    <tr>

                                        <td>
                                            <?= htmlspecialchars((string) $row['iddetail_retur']) ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars((string) $row['jumlah']) ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars((string) $row['alasan']) ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars((string) $row['iddetail_penerimaan']) ?>
                                        </td>

                                    </tr>

                                <?php } ?>

                            <?php } else { ?>

                                <tr>
                                    <td colspan="4">Belum ada detail retur.</td>
                                </tr>

                            <?php } ?>

                        </tbody>

                    </table>

                </div>

            </div>

        <?php } ?>

    </div>

</div>

</body>
</html>
