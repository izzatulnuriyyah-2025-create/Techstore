
<?php
session_start();

if (!isset($_SESSION['iduser'])) {
    header("Location: login.php");
    exit;
}

include 'config/database.php';

$pesan = '';
$jenis_pesan = '';
$id_detail = isset($_GET['detail']) ? (int) $_GET['detail'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $aksi = $_POST['aksi'] ?? '';
    $id_detail = (int) ($_POST['idpengadaan'] ?? 0);

    try {

        // TAMBAH PENGADAAN
        if ($aksi === 'tambah_pengadaan') {

            $iduser = (int) $_SESSION['iduser'];
            $idvendor = (int) ($_POST['vendor_idvendor'] ?? 0);

            $cek = $conn->prepare("
                SELECT idvendor FROM vendor
                WHERE idvendor = ? AND status = 'A'
            ");
            $cek->bind_param("i", $idvendor);
            $cek->execute();

            if ($cek->get_result()->num_rows === 0) {
                throw new Exception("Vendor tidak ditemukan atau tidak aktif!");
            }
            $cek->close();

            $stmt = $conn->prepare("
                INSERT INTO pengadaan
                (user_iduser, status, vendor_idvendor,
                 subtotal_nilai, ppn, total_nilai)
                VALUES (?, 'P', ?, 0, 0, 0)
            ");
            $stmt->bind_param("ii", $iduser, $idvendor);
            $stmt->execute();
            $stmt->close();

            $pesan = "Pengadaan berhasil ditambahkan!";
            $jenis_pesan = "success";
            $id_detail = 0;
        }

        // TAMBAH BARANG KE PENGADAAN
        elseif ($aksi === 'tambah_detail') {

            $idbarang = (int) ($_POST['idbarang'] ?? 0);
            $harga = (int) ($_POST['harga_satuan'] ?? 0);
            $jumlah = (int) ($_POST['jumlah'] ?? 0);

            if ($id_detail <= 0 || $idbarang <= 0 || $harga <= 0 || $jumlah <= 0) {
                throw new Exception("Data barang, harga, dan jumlah harus valid!");
            }

            $cek = $conn->prepare("
                SELECT idpengadaan FROM pengadaan
                WHERE idpengadaan = ? AND status = 'P'
            ");
            $cek->bind_param("i", $id_detail);
            $cek->execute();

            if ($cek->get_result()->num_rows === 0) {
                throw new Exception("Pengadaan tidak ditemukan atau sudah selesai!");
            }
            $cek->close();

            $cek = $conn->prepare("
                SELECT idbarang FROM barang
                WHERE idbarang = ? AND status = 1
            ");
            $cek->bind_param("i", $idbarang);
            $cek->execute();

            if ($cek->get_result()->num_rows === 0) {
                throw new Exception("Barang tidak ditemukan atau tidak aktif!");
            }
            $cek->close();

            $subtotal = $harga * $jumlah;

            $stmt = $conn->prepare("
                INSERT INTO detail_pengadaan
                (harga_satuan, jumlah, sub_total, idbarang, idpengadaan)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->bind_param(
                "iiiii",
                $harga,
                $jumlah,
                $subtotal,
                $idbarang,
                $id_detail
            );
            $stmt->execute();
            $stmt->close();

            $pesan = "Barang berhasil ditambahkan ke pengadaan!";
            $jenis_pesan = "success";
        }

        // EDIT DETAIL BARANG
        elseif ($aksi === 'edit_detail') {

            $iddetail = (int) ($_POST['iddetail_pengadaan'] ?? 0);
            $harga = (int) ($_POST['harga_satuan'] ?? 0);
            $jumlah = (int) ($_POST['jumlah'] ?? 0);

            if ($iddetail <= 0 || $harga <= 0 || $jumlah <= 0) {
                throw new Exception("Harga dan jumlah harus lebih dari nol!");
            }

            $cek = $conn->prepare("
                SELECT idpengadaan FROM pengadaan
                WHERE idpengadaan = ? AND status = 'P'
            ");
            $cek->bind_param("i", $id_detail);
            $cek->execute();

            if ($cek->get_result()->num_rows === 0) {
                throw new Exception("Pengadaan tidak ditemukan atau sudah selesai!");
            }
            $cek->close();

            $subtotal = $harga * $jumlah;

            $stmt = $conn->prepare("
                UPDATE detail_pengadaan
                SET harga_satuan = ?, jumlah = ?, sub_total = ?
                WHERE iddetail_pengadaan = ? AND idpengadaan = ?
            ");
            $stmt->bind_param(
                "iiiii",
                $harga,
                $jumlah,
                $subtotal,
                $iddetail,
                $id_detail
            );
            $stmt->execute();

            if ($stmt->affected_rows === 0) {
                $cek = $conn->prepare("
                    SELECT iddetail_pengadaan
                    FROM detail_pengadaan
                    WHERE iddetail_pengadaan = ? AND idpengadaan = ?
                ");
                $cek->bind_param("ii", $iddetail, $id_detail);
                $cek->execute();

                if ($cek->get_result()->num_rows === 0) {
                    throw new Exception("Detail barang tidak ditemukan!");
                }
                $cek->close();
            }

            $stmt->close();

            $pesan = "Detail barang berhasil diperbarui!";
            $jenis_pesan = "success";
        }

        // HAPUS DETAIL BARANG
        elseif ($aksi === 'hapus_detail') {

            $iddetail = (int) ($_POST['iddetail_pengadaan'] ?? 0);

            $cek = $conn->prepare("
                SELECT idpengadaan FROM pengadaan
                WHERE idpengadaan = ? AND status = 'P'
            ");
            $cek->bind_param("i", $id_detail);
            $cek->execute();

            if ($cek->get_result()->num_rows === 0) {
                throw new Exception("Pengadaan tidak ditemukan atau sudah selesai!");
            }
            $cek->close();

            $stmt = $conn->prepare("
                DELETE FROM detail_pengadaan
                WHERE iddetail_pengadaan = ? AND idpengadaan = ?
            ");
            $stmt->bind_param("ii", $iddetail, $id_detail);
            $stmt->execute();

            if ($stmt->affected_rows === 0) {
                throw new Exception("Detail barang tidak ditemukan!");
            }

            $stmt->close();

            $pesan = "Detail barang berhasil dihapus!";
            $jenis_pesan = "success";
        }

    } catch (Throwable $e) {
        $pesan = "Gagal: " . $e->getMessage();
        $jenis_pesan = "error";
    }
}

// DROPDOWN VENDOR
$vendor_result = mysqli_query($conn, "
    SELECT idvendor, nama_vendor
    FROM vendor
    WHERE status = 'A'
    ORDER BY idvendor
");

// DROPDOWN BARANG
$barang_result = mysqli_query($conn, "
    SELECT idbarang, nama, harga
    FROM barang
    WHERE status = 1
    ORDER BY nama
");

$data_barang = [];

while ($barang = mysqli_fetch_assoc($barang_result)) {
    $data_barang[] = $barang;
}

// STORED PROCEDURE DATA PENGADAAN
$result = mysqli_query($conn, "CALL sp_tampil_pengadaan()");

$data_pengadaan = [];

if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $data_pengadaan[] = $row;
    }

    mysqli_free_result($result);

    while (mysqli_more_results($conn)) {
        mysqli_next_result($conn);
        $tambahan = mysqli_store_result($conn);

        if ($tambahan instanceof mysqli_result) {
            mysqli_free_result($tambahan);
        }
    }
}

// DATA DETAIL PENGADAAN
$detail_result = null;
$info_pengadaan = null;

if ($id_detail > 0) {

    $stmt = $conn->prepare("
        SELECT idpengadaan, status
        FROM pengadaan
        WHERE idpengadaan = ?
    ");
    $stmt->bind_param("i", $id_detail);
    $stmt->execute();

    $info_pengadaan = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($info_pengadaan) {

        $stmt = $conn->prepare("
            SELECT d.*, b.nama AS nama_barang
            FROM detail_pengadaan d
            JOIN barang b ON b.idbarang = d.idbarang
            WHERE d.idpengadaan = ?
            ORDER BY d.iddetail_pengadaan DESC
        ");

        $stmt->bind_param("i", $id_detail);
        $stmt->execute();

        $detail_result = $stmt->get_result();
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Data Pengadaan - TechStore</title>

    <link rel="stylesheet" href="assets/style.css">

    <style>
        .pengadaan-layout {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
            align-items: start;
        }

        .pengadaan-layout.ada-detail {
            grid-template-columns: minmax(0, 1.6fr) minmax(280px, 1fr);
        }

        .detail-panel {
            position: sticky;
            top: 20px;
            min-width: 0;
        }

        .detail-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
        }

        .btn-detail {
            display: inline-block;
            padding: 7px 12px;
            background: #2563eb;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-size: 13px;
        }

        .btn-detail:hover {
            background: #1d4ed8;
        }

        .btn-tutup {
            text-decoration: none;
            color: #dc2626;
            font-size: 13px;
        }

        .detail-table {
            width: 100%;
            border-collapse: collapse;
        }

        .detail-table th,
        .detail-table td {
            padding: 9px;
            text-align: left;
            border-bottom: 1px solid #ddd;
            font-size: 13px;
        }

        .detail-table th {
            background: #f3f4f6;
        }

        .status-proses {
            color: #d97706;
            font-weight: bold;
        }

        .status-selesai {
            color: #16a34a;
            font-weight: bold;
        }

        .kosong {
            color: #777;
            text-align: center;
            padding: 20px;
        }

        .form-detail {
            margin-bottom: 20px;
            padding: 15px;
            background: #f9fafb;
            border-radius: 8px;
        }

        .form-detail input,
        .form-detail select {
            width: 100%;
            margin-bottom: 10px;
        }

        .btn-edit {
            background: #2563eb;
            color: white;
            border: none;
            padding: 6px 9px;
            border-radius: 5px;
            cursor: pointer;
        }

        .btn-hapus {
            background: #dc2626;
            color: white;
            border: none;
            padding: 6px 9px;
            border-radius: 5px;
            cursor: pointer;
        }

        @media (max-width: 900px) {
            .pengadaan-layout,
            .pengadaan-layout.ada-detail {
                grid-template-columns: 1fr;
            }

            .detail-panel {
                position: static;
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
    <a href="pengadaan.php" class="active">Pengadaan</a>
    <a href="penerimaan.php">Penerimaan</a>
    <a href="penjualan.php">Penjualan</a>
    <a href="retur.php">Retur</a>

</div>

<div class="main-content">

    <h1>Data Pengadaan</h1>

    <?php if ($pesan !== '') { ?>
        <div class="card">
            <p style="color: <?= $jenis_pesan === 'success' ? 'green' : 'red' ?>;">
                <?= htmlspecialchars($pesan) ?>
            </p>
        </div>
    <?php } ?>

    <!-- FORM TAMBAH PENGADAAN -->
    <div class="card">

        <h2>Tambah Pengadaan</h2>

        <form method="POST">

            <input type="hidden" name="aksi" value="tambah_pengadaan">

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

            <label>Vendor</label>
            <select name="vendor_idvendor" required>
                <option value="">-- Pilih Vendor --</option>

                <?php foreach ($vendor_result as $vendor) { ?>
                    <option value="<?= $vendor['idvendor'] ?>">
                        <?= htmlspecialchars($vendor['nama_vendor']) ?>
                        (ID: <?= $vendor['idvendor'] ?>)
                    </option>
                <?php } ?>

            </select>

            <button type="submit">Simpan Pengadaan</button>

        </form>

        <p>Status awal: <strong>Dalam Proses</strong></p>

    </div>

    <!-- DAFTAR PENGADAAN -->
    <div class="pengadaan-layout <?= $id_detail > 0 ? 'ada-detail' : '' ?>">

        <div class="card">

            <h2>Daftar Pengadaan</h2>

            <div style="overflow-x:auto;">

                <table>

                    <thead>
                        <tr>
                            <th>No</th>
                            <th>ID Pengadaan</th>
                            <th>Tanggal</th>
                            <th>ID User</th>
                            <th>Status</th>
                            <th>ID Vendor</th>
                            <th>Subtotal</th>
                            <th>PPN</th>
                            <th>Total Nilai</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (count($data_pengadaan) > 0) { ?>

                            <?php $no = 1; ?>

                            <?php foreach ($data_pengadaan as $row) { ?>

                                <tr>
                                    <td><?= $no++ ?></td>
                                    <td><?= htmlspecialchars((string) $row['idpengadaan']) ?></td>
                                    <td><?= htmlspecialchars((string) $row['timestamp']) ?></td>
                                    <td><?= htmlspecialchars((string) $row['user_iduser']) ?></td>

                                    <td>
                                        <?php if ($row['status'] === 'P') { ?>
                                            <span class="status-proses">Dalam Proses</span>
                                        <?php } elseif ($row['status'] === 'S') { ?>
                                            <span class="status-selesai">Selesai</span>
                                        <?php } else { ?>
                                            <?= htmlspecialchars((string) $row['status']) ?>
                                        <?php } ?>
                                    </td>

                                    <td><?= htmlspecialchars((string) $row['vendor_idvendor']) ?></td>
                                    <td>Rp <?= number_format((float) $row['subtotal_nilai'], 0, ',', '.') ?></td>
                                    <td>Rp <?= number_format((float) $row['ppn'], 0, ',', '.') ?></td>
                                    <td>Rp <?= number_format((float) $row['total_nilai'], 0, ',', '.') ?></td>

                                    <td>
                                        <a
                                            class="btn-detail"
                                            href="pengadaan.php?detail=<?= (int) $row['idpengadaan'] ?>"
                                        >
                                            Detail
                                        </a>
                                    </td>
                                </tr>

                            <?php } ?>

                        <?php } else { ?>

                            <tr>
                                <td colspan="10">Belum ada data pengadaan.</td>
                            </tr>

                        <?php } ?>

                    </tbody>

                </table>

            </div>

        </div>

        <!-- PANEL DETAIL -->
        <?php if ($id_detail > 0) { ?>

            <div class="card detail-panel">

                <?php if ($info_pengadaan) { ?>

                    <div class="detail-header">
                        <h2>Detail Pengadaan #<?= $id_detail ?></h2>
                        <a href="pengadaan.php" class="btn-tutup">Tutup</a>
                    </div>

                    <?php if ($info_pengadaan['status'] === 'P') { ?>

                        <!-- FORM TAMBAH BARANG -->
                        <div class="form-detail">

                            <h3>Tambah Barang</h3>

                            <form method="POST">

                                <input type="hidden" name="aksi" value="tambah_detail">
                                <input type="hidden" name="idpengadaan" value="<?= $id_detail ?>">

                                <label>Barang</label>

                                <select name="idbarang" required>
                                    <option value="">-- Pilih Barang --</option>

                                    <?php foreach ($data_barang as $barang) { ?>
                                        <option value="<?= $barang['idbarang'] ?>">
                                            <?= htmlspecialchars($barang['nama']) ?>
                                            (ID: <?= $barang['idbarang'] ?>)
                                        </option>
                                    <?php } ?>

                                </select>

                                <label>Harga Satuan</label>
                                <input
                                    type="number"
                                    name="harga_satuan"
                                    min="1"
                                    required
                                    placeholder="Masukkan harga satuan"
                                >

                                <label>Jumlah</label>
                                <input
                                    type="number"
                                    name="jumlah"
                                    min="1"
                                    required
                                    placeholder="Masukkan jumlah barang"
                                >

                                <button type="submit">+ Tambah Barang</button>

                            </form>

                        </div>

                    <?php } else { ?>

                        <p style="color: #d97706;">
                            Pengadaan sudah selesai. Detail hanya dapat dilihat.
                        </p>

                    <?php } ?>

                    <!-- TABEL DETAIL BARANG -->
                    <h3>Daftar Barang</h3>

                    <?php if ($detail_result && $detail_result->num_rows > 0) { ?>

                        <div style="overflow-x:auto;">

                            <table class="detail-table">

                                <thead>
                                    <tr>
                                        <th>Barang</th>
                                        <th>Harga</th>
                                        <th>Jumlah</th>
                                        <th>Subtotal</th>
                                        <?php if ($info_pengadaan['status'] === 'P') { ?>
                                            <th>Aksi</th>
                                        <?php } ?>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php
                                    $total_detail = 0;

                                    while ($detail = $detail_result->fetch_assoc()) {

                                        $total_detail += (float) $detail['sub_total'];
                                    ?>

                                        <tr>

                                            <td>
                                                <?= htmlspecialchars($detail['nama_barang']) ?>
                                            </td>

                                            <td>
                                                Rp <?= number_format((float) $detail['harga_satuan'], 0, ',', '.') ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars((string) $detail['jumlah']) ?>
                                            </td>

                                            <td>
                                                Rp <?= number_format((float) $detail['sub_total'], 0, ',', '.') ?>
                                            </td>

                                            <?php if ($info_pengadaan['status'] === 'P') { ?>

                                                <td>

                                                    <details>
                                                        <summary class="btn-edit">Edit</summary>

                                                        <form method="POST" style="min-width:150px;">

                                                            <input type="hidden" name="aksi" value="edit_detail">
                                                            <input type="hidden" name="idpengadaan" value="<?= $id_detail ?>">
                                                            <input type="hidden" name="iddetail_pengadaan" value="<?= $detail['iddetail_pengadaan'] ?>">

                                                            <label>Harga</label>
                                                            <input
                                                                type="number"
                                                                name="harga_satuan"
                                                                min="1"
                                                                value="<?= $detail['harga_satuan'] ?>"
                                                                required
                                                            >

                                                            <label>Jumlah</label>
                                                            <input
                                                                type="number"
                                                                name="jumlah"
                                                                min="1"
                                                                value="<?= $detail['jumlah'] ?>"
                                                                required
                                                            >

                                                            <button type="submit">Simpan Edit</button>

                                                        </form>
                                                    </details>

                                                    <form method="POST" onsubmit="return confirm('Yakin ingin menghapus barang ini?');">

                                                        <input type="hidden" name="aksi" value="hapus_detail">
                                                        <input type="hidden" name="idpengadaan" value="<?= $id_detail ?>">
                                                        <input type="hidden" name="iddetail_pengadaan" value="<?= $detail['iddetail_pengadaan'] ?>">

                                                        <button type="submit" class="btn-hapus">Hapus</button>

                                                    </form>

                                                </td>

                                            <?php } ?>

                                        </tr>

                                    <?php } ?>

                                </tbody>

                            </table>

                        </div>

                        <hr>

                        <p>
                            <strong>Total Subtotal Barang:</strong><br>
                            Rp <?= number_format($total_detail, 0, ',', '.') ?>
                        </p>

                    <?php } else { ?>

                        <div class="kosong">
                            Belum ada detail barang pada pengadaan ini.
                        </div>

                    <?php } ?>

                <?php } else { ?>

                    <div class="detail-header">
                        <h2>Detail Pengadaan</h2>
                        <a href="pengadaan.php" class="btn-tutup">Tutup</a>
                    </div>

                    <div class="kosong">
                        Data pengadaan tidak ditemukan.
                    </div>

                <?php } ?>

            </div>

        <?php } ?>

    </div>

</div>

</body>
</html>
