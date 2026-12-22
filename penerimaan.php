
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

// Membuat catatan penyesuaian kartu stok
function catatKartuStok($conn, $idbarang, $idpenerimaan, $jumlah, $jenis)
{
    if ($jumlah <= 0) {
        return;
    }

    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(masuk - keluar), 0) AS stok
        FROM kartu_stok
        WHERE idbarang = ?
    ");
    $stmt->bind_param("i", $idbarang);
    $stmt->execute();
    $stok = (int) $stmt->get_result()->fetch_assoc()['stok'];
    $stmt->close();

    $hasil = $conn->query("
        SELECT COALESCE(MAX(idkartu_stok), 0) + 1 AS id_baru
        FROM kartu_stok
    ");

    $idkartu = (int) $hasil->fetch_assoc()['id_baru'];

    if ($jenis === 'M') {
        $masuk = $jumlah;
        $keluar = 0;
        $stok_baru = $stok + $jumlah;
    } else {
        $masuk = 0;
        $keluar = $jumlah;
        $stok_baru = $stok - $jumlah;
    }

    $stmt = $conn->prepare("
        INSERT INTO kartu_stok
        (idkartu_stok, jenis_transaksi, masuk, keluar, stock, idtransaksi, idbarang)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "isiiiii",
        $idkartu,
        $jenis,
        $masuk,
        $keluar,
        $stok_baru,
        $idpenerimaan,
        $idbarang
    );

    $stmt->execute();
    $stmt->close();
}

// PROSES POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $aksi = $_POST['aksi'] ?? '';
    $id_detail = (int) ($_POST['idpenerimaan'] ?? 0);

    try {

        // TAMBAH PENERIMAAN
        if ($aksi === 'tambah_penerimaan') {

            $idpengadaan = (int) ($_POST['idpengadaan'] ?? 0);
            $iduser = (int) $_SESSION['iduser'];

            $stmt = $conn->prepare("
                SELECT idpengadaan
                FROM pengadaan
                WHERE idpengadaan = ? AND status = 'P'
            ");
            $stmt->bind_param("i", $idpengadaan);
            $stmt->execute();

            if ($stmt->get_result()->num_rows === 0) {
                throw new Exception("Pengadaan tidak ditemukan atau sudah selesai.");
            }
            $stmt->close();

            $stmt = $conn->prepare("
                SELECT COUNT(*) AS total
                FROM detail_pengadaan
                WHERE idpengadaan = ?
            ");
            $stmt->bind_param("i", $idpengadaan);
            $stmt->execute();
            $total_barang = (int) $stmt->get_result()->fetch_assoc()['total'];
            $stmt->close();

            if ($total_barang === 0) {
                throw new Exception("Pengadaan belum memiliki detail barang.");
            }

            $hasil = $conn->query("
                SELECT COALESCE(MAX(idpenerimaan), 0) + 1 AS id_baru
                FROM penerimaan
            ");
            $idpenerimaan = (int) $hasil->fetch_assoc()['id_baru'];

            $stmt = $conn->prepare("
                INSERT INTO penerimaan
                (idpenerimaan, status, idpengadaan, iduser)
                VALUES (?, 'P', ?, ?)
            ");

            $stmt->bind_param("iii", $idpenerimaan, $idpengadaan, $iduser);
            $stmt->execute();
            $stmt->close();

            $pesan = "Penerimaan berhasil ditambahkan!";
            $jenis_pesan = "success";
            $id_detail = $idpenerimaan;
        }

        // TAMBAH DETAIL BARANG
        elseif ($aksi === 'tambah_detail') {

            $idbarang = (int) ($_POST['barang_idbarang'] ?? 0);
            $jumlah = (int) ($_POST['jumlah_terima'] ?? 0);

            if ($id_detail <= 0 || $idbarang <= 0 || $jumlah <= 0) {
                throw new Exception("Barang dan jumlah harus diisi dengan benar.");
            }

            $conn->begin_transaction();

            $stmt = $conn->prepare("
                SELECT p.idpengadaan, p.status
                FROM penerimaan r
                JOIN pengadaan p ON p.idpengadaan = r.idpengadaan
                WHERE r.idpenerimaan = ?
                FOR UPDATE
            ");
            $stmt->bind_param("i", $id_detail);
            $stmt->execute();
            $info = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$info || $info['status'] !== 'P') {
                throw new Exception("Penerimaan atau pengadaan tidak ditemukan atau sudah selesai.");
            }

            $idpengadaan = (int) $info['idpengadaan'];

            // Cek barang dan harga pada pengadaan
            $stmt = $conn->prepare("
                SELECT
                    SUM(jumlah) AS jumlah_pesan,
                    MAX(harga_satuan) AS harga_satuan
                FROM detail_pengadaan
                WHERE idpengadaan = ? AND idbarang = ?
            ");
            $stmt->bind_param("ii", $idpengadaan, $idbarang);
            $stmt->execute();
            $barang = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$barang || $barang['jumlah_pesan'] === null) {
                throw new Exception("Barang tidak terdaftar pada pengadaan ini.");
            }

            // Cek jumlah yang sudah diterima
            $stmt = $conn->prepare("
                SELECT COALESCE(SUM(dp.jumlah_terima), 0) AS sudah
                FROM detail_penerimaan dp
                JOIN penerimaan r ON r.idpenerimaan = dp.idpenerimaan
                WHERE r.idpengadaan = ? AND dp.barang_idbarang = ?
            ");
            $stmt->bind_param("ii", $idpengadaan, $idbarang);
            $stmt->execute();
            $sudah = (int) $stmt->get_result()->fetch_assoc()['sudah'];
            $stmt->close();

            if ($sudah + $jumlah > (int) $barang['jumlah_pesan']) {
                throw new Exception("Jumlah diterima melebihi jumlah barang yang dipesan.");
            }

            $harga = (int) $barang['harga_satuan'];
            $subtotal = $harga * $jumlah;

            $hasil = $conn->query("
                SELECT COALESCE(MAX(iddetail_penerimaan), 0) + 1 AS id_baru
                FROM detail_penerimaan
            ");
            $iddetail = (int) $hasil->fetch_assoc()['id_baru'];

            $stmt = $conn->prepare("
                INSERT INTO detail_penerimaan
                (iddetail_penerimaan, idpenerimaan, barang_idbarang,
                 jumlah_terima, harga_satuan_terima, sub_total_terima)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                "iiiiii",
                $iddetail,
                $id_detail,
                $idbarang,
                $jumlah,
                $harga,
                $subtotal
            );

            $stmt->execute();
            $stmt->close();

            // Trigger otomatis mencatat barang masuk ke kartu_stok
            $conn->commit();

            $pesan = "Barang berhasil ditambahkan dan stok diperbarui!";
            $jenis_pesan = "success";
        }

        // EDIT JUMLAH DETAIL
        elseif ($aksi === 'edit_detail') {

            $iddetail = (int) ($_POST['iddetail_penerimaan'] ?? 0);
            $jumlah_baru = (int) ($_POST['jumlah_terima'] ?? 0);

            if ($iddetail <= 0 || $jumlah_baru <= 0) {
                throw new Exception("Jumlah barang harus lebih dari nol.");
            }

            $conn->begin_transaction();

            $stmt = $conn->prepare("
                SELECT dp.*, r.idpengadaan, r.status
                FROM detail_penerimaan dp
                JOIN penerimaan r ON r.idpenerimaan = dp.idpenerimaan
                JOIN pengadaan p ON p.idpengadaan = r.idpengadaan
                WHERE dp.iddetail_penerimaan = ?
                  AND dp.idpenerimaan = ?
                  AND r.status = 'P'
                  AND p.status = 'P'
                FOR UPDATE
            ");

            $stmt->bind_param("ii", $iddetail, $id_detail);
            $stmt->execute();
            $detail = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$detail) {
                throw new Exception("Detail tidak ditemukan atau transaksi sudah selesai.");
            }

            $idbarang = (int) $detail['barang_idbarang'];
            $jumlah_lama = (int) $detail['jumlah_terima'];
            $idpengadaan = (int) $detail['idpengadaan'];

            $stmt = $conn->prepare("
                SELECT COALESCE(SUM(dp.jumlah_terima), 0) AS sudah
                FROM detail_penerimaan dp
                JOIN penerimaan r ON r.idpenerimaan = dp.idpenerimaan
                WHERE r.idpengadaan = ?
                  AND dp.barang_idbarang = ?
                  AND dp.iddetail_penerimaan <> ?
            ");
            $stmt->bind_param("iii", $idpengadaan, $idbarang, $iddetail);
            $stmt->execute();
            $jumlah_lain = (int) $stmt->get_result()->fetch_assoc()['sudah'];
            $stmt->close();

            $stmt = $conn->prepare("
                SELECT COALESCE(SUM(jumlah), 0) AS dipesan
                FROM detail_pengadaan
                WHERE idpengadaan = ? AND idbarang = ?
            ");
            $stmt->bind_param("ii", $idpengadaan, $idbarang);
            $stmt->execute();
            $dipesan = (int) $stmt->get_result()->fetch_assoc()['dipesan'];
            $stmt->close();

            if ($jumlah_lain + $jumlah_baru > $dipesan) {
                throw new Exception("Jumlah diterima melebihi jumlah pesanan.");
            }

            $selisih = $jumlah_baru - $jumlah_lama;

            // Koreksi kartu stok berdasarkan selisih
            if ($selisih > 0) {
                catatKartuStok($conn, $idbarang, $id_detail, $selisih, 'M');
            } elseif ($selisih < 0) {
                catatKartuStok($conn, $idbarang, $id_detail, abs($selisih), 'K');
            }

            $harga = (int) $detail['harga_satuan_terima'];
            $subtotal = $harga * $jumlah_baru;

            $stmt = $conn->prepare("
                UPDATE detail_penerimaan
                SET jumlah_terima = ?, sub_total_terima = ?
                WHERE iddetail_penerimaan = ? AND idpenerimaan = ?
            ");
            $stmt->bind_param("iiii", $jumlah_baru, $subtotal, $iddetail, $id_detail);
            $stmt->execute();
            $stmt->close();

            $conn->commit();

            $pesan = "Detail penerimaan berhasil diperbarui!";
            $jenis_pesan = "success";
        }

        // HAPUS DETAIL
        elseif ($aksi === 'hapus_detail') {

            $iddetail = (int) ($_POST['iddetail_penerimaan'] ?? 0);

            $conn->begin_transaction();

            $stmt = $conn->prepare("
                SELECT dp.*, r.status, p.status AS status_pengadaan
                FROM detail_penerimaan dp
                JOIN penerimaan r ON r.idpenerimaan = dp.idpenerimaan
                JOIN pengadaan p ON p.idpengadaan = r.idpengadaan
                WHERE dp.iddetail_penerimaan = ?
                  AND dp.idpenerimaan = ?
                FOR UPDATE
            ");
            $stmt->bind_param("ii", $iddetail, $id_detail);
            $stmt->execute();
            $detail = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (
                !$detail ||
                $detail['status'] !== 'P' ||
                $detail['status_pengadaan'] !== 'P'
            ) {
                throw new Exception("Detail tidak ditemukan atau transaksi sudah selesai.");
            }

            // Catat barang keluar sebagai pembatalan barang masuk
            catatKartuStok(
                $conn,
                (int) $detail['barang_idbarang'],
                $id_detail,
                (int) $detail['jumlah_terima'],
                'K'
            );

            $stmt = $conn->prepare("
                DELETE FROM detail_penerimaan
                WHERE iddetail_penerimaan = ? AND idpenerimaan = ?
            ");
            $stmt->bind_param("ii", $iddetail, $id_detail);
            $stmt->execute();
            $stmt->close();

            $conn->commit();

            $pesan = "Detail berhasil dihapus dan stok sudah disesuaikan!";
            $jenis_pesan = "success";
        }

    } catch (Throwable $e) {

        try {
            $conn->rollback();
        } catch (Throwable $ignored) {
        }

        $pesan = "Gagal: " . $e->getMessage();
        $jenis_pesan = "error";
    }
}

// DROPDOWN PENGADAAN
$pengadaan_result = mysqli_query($conn, "
    SELECT idpengadaan
    FROM pengadaan
    WHERE status = 'P'
    ORDER BY idpengadaan DESC
");

// DAFTAR PENERIMAAN
$result = mysqli_query($conn, "
    SELECT *
    FROM view_penerimaan
    ORDER BY idpenerimaan DESC
");

// INFORMASI DAN DETAIL PENERIMAAN
$info_penerimaan = null;
$detailResult = null;
$barang_pengadaan = [];

if ($id_detail > 0) {

    $stmt = $conn->prepare("
        SELECT r.idpenerimaan, r.idpengadaan, r.status,
               p.status AS status_pengadaan
        FROM penerimaan r
        JOIN pengadaan p ON p.idpengadaan = r.idpengadaan
        WHERE r.idpenerimaan = ?
    ");
    $stmt->bind_param("i", $id_detail);
    $stmt->execute();
    $info_penerimaan = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($info_penerimaan) {

        $stmt = $conn->prepare("
            SELECT dp.*, b.nama AS nama_barang
            FROM detail_penerimaan dp
            JOIN barang b ON b.idbarang = dp.barang_idbarang
            WHERE dp.idpenerimaan = ?
            ORDER BY dp.iddetail_penerimaan DESC
        ");
        $stmt->bind_param("i", $id_detail);
        $stmt->execute();
        $detailResult = $stmt->get_result();

        // Barang yang berasal dari pengadaan terkait
        $stmt = $conn->prepare("
            SELECT
                dp.idbarang,
                b.nama,
                SUM(dp.jumlah) AS jumlah_pesan,
                MAX(dp.harga_satuan) AS harga_satuan
            FROM detail_pengadaan dp
            JOIN barang b ON b.idbarang = dp.idbarang
            WHERE dp.idpengadaan = ?
            GROUP BY dp.idbarang, b.nama
            ORDER BY b.nama
        ");
        $stmt->bind_param("i", $info_penerimaan['idpengadaan']);
        $stmt->execute();
        $barang_pengadaan = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Penerimaan - TechStore</title>
    <link rel="stylesheet" href="assets/style.css">

    <style>
        .penerimaan-layout {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
            align-items: start;
        }

        .penerimaan-layout.ada-detail {
            grid-template-columns: minmax(0, 1.6fr) minmax(300px, 1fr);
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

        .btn-tutup {
            color: #dc2626;
            text-decoration: none;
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

        .form-detail {
            background: #f9fafb;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .form-detail input,
        .form-detail select {
            width: 100%;
            margin-bottom: 10px;
        }

        .btn-edit,
        .btn-hapus {
            padding: 6px 9px;
            border: none;
            border-radius: 5px;
            color: white;
            cursor: pointer;
        }

        .btn-edit {
            background: #2563eb;
        }

        .btn-hapus {
            background: #dc2626;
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
            text-align: center;
            color: #777;
            padding: 20px;
        }

        @media (max-width: 900px) {
            .penerimaan-layout,
            .penerimaan-layout.ada-detail {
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
    <a href="pengadaan.php">Pengadaan</a>
    <a href="penerimaan.php" class="active">Penerimaan</a>
    <a href="penjualan.php">Penjualan</a>
    <a href="retur.php">Retur</a>
</div>

<div class="main-content">

    <h1>Data Penerimaan</h1>

    <?php if ($pesan !== '') { ?>
        <div class="card">
            <p style="color: <?= $jenis_pesan === 'success' ? 'green' : 'red' ?>;">
                <?= htmlspecialchars($pesan) ?>
            </p>
        </div>
    <?php } ?>

    <div class="card">
        <h2>Tambah Penerimaan</h2>

        <form method="POST">
            <input type="hidden" name="aksi" value="tambah_penerimaan">

            <label>ID User</label>
            <input type="text"
                   value="<?= htmlspecialchars((string) $_SESSION['iduser']) ?>"
                   readonly>

            <label>Username</label>
            <input type="text"
                   value="<?= htmlspecialchars($_SESSION['username']) ?>"
                   readonly>

            <label>Pengadaan</label>
            <select name="idpengadaan" required>
                <option value="">-- Pilih Pengadaan --</option>

                <?php while ($pengadaan = mysqli_fetch_assoc($pengadaan_result)) { ?>
                    <option value="<?= $pengadaan['idpengadaan'] ?>">
                        Pengadaan #<?= $pengadaan['idpengadaan'] ?>
                    </option>
                <?php } ?>
            </select>

            <button type="submit">Simpan Penerimaan</button>
        </form>

        <p>Status awal: <strong>Dalam Proses</strong></p>
    </div>

    <div class="penerimaan-layout <?= $id_detail > 0 ? 'ada-detail' : '' ?>">

        <div class="card">
            <h2>Daftar Penerimaan</h2>

            <div style="overflow-x:auto;">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>ID Penerimaan</th>
                            <th>Tanggal Dibuat</th>
                            <th>Status</th>
                            <th>ID Pengadaan</th>
                            <th>ID User</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if ($result && mysqli_num_rows($result) > 0) { ?>

                        <?php $no = 1; ?>

                        <?php while ($row = mysqli_fetch_assoc($result)) { ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><?= htmlspecialchars((string) $row['idpenerimaan']) ?></td>
                                <td><?= htmlspecialchars((string) $row['created_at']) ?></td>

                                <td>
                                    <?php if ($row['status'] === 'P') { ?>
                                        <span class="status-proses">Dalam Proses</span>
                                    <?php } elseif ($row['status'] === 'S') { ?>
                                        <span class="status-selesai">Selesai</span>
                                    <?php } else { ?>
                                        <?= htmlspecialchars((string) $row['status']) ?>
                                    <?php } ?>
                                </td>

                                <td><?= htmlspecialchars((string) $row['idpengadaan']) ?></td>
                                <td><?= htmlspecialchars((string) $row['iduser']) ?></td>

                                <td>
                                    <a class="btn-detail"
                                       href="penerimaan.php?detail=<?= (int) $row['idpenerimaan'] ?>">
                                        Detail
                                    </a>
                                </td>
                            </tr>
                        <?php } ?>

                    <?php } else { ?>
                        <tr>
                            <td colspan="7">Belum ada data penerimaan.</td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($id_detail > 0) { ?>
            <div class="card detail-panel">

                <?php if ($info_penerimaan) { ?>

                    <div class="detail-header">
                        <h2>Detail Penerimaan #<?= $id_detail ?></h2>
                        <a href="penerimaan.php" class="btn-tutup">Tutup</a>
                    </div>

                    <?php
                    $bisa_edit = (
                        $info_penerimaan['status'] === 'P' &&
                        $info_penerimaan['status_pengadaan'] === 'P'
                    );
                    ?>

                    <?php if ($bisa_edit) { ?>
                        <div class="form-detail">
                            <h3>Tambah Barang Diterima</h3>

                            <form method="POST">
                                <input type="hidden" name="aksi" value="tambah_detail">
                                <input type="hidden" name="idpenerimaan" value="<?= $id_detail ?>">

                                <label>Barang dari Pengadaan</label>
                                <select name="barang_idbarang" required>
                                    <option value="">-- Pilih Barang --</option>

                                    <?php foreach ($barang_pengadaan as $barang) { ?>
                                        <option value="<?= $barang['idbarang'] ?>">
                                            <?= htmlspecialchars($barang['nama']) ?>
                                            (Pesanan: <?= $barang['jumlah_pesan'] ?>)
                                        </option>
                                    <?php } ?>
                                </select>

                                <label>Jumlah Diterima</label>
                                <input type="number"
                                       name="jumlah_terima"
                                       min="1"
                                       required
                                       placeholder="Masukkan jumlah barang">

                                <button type="submit">+ Tambah Barang</button>
                            </form>
                        </div>
                    <?php } else { ?>
                        <p class="status-selesai">
                            Penerimaan atau pengadaan sudah selesai. Detail hanya dapat dilihat.
                        </p>
                    <?php } ?>

                    <h3>Daftar Barang Diterima</h3>

                    <?php if ($detailResult && $detailResult->num_rows > 0) { ?>

                        <div style="overflow-x:auto;">
                            <table class="detail-table">
                                <thead>
                                    <tr>
                                        <th>Barang</th>
                                        <th>Jumlah</th>
                                        <th>Harga</th>
                                        <th>Subtotal</th>
                                        <?php if ($bisa_edit) { ?>
                                            <th>Aksi</th>
                                        <?php } ?>
                                    </tr>
                                </thead>

                                <tbody>
                                <?php
                                $total_jumlah = 0;
                                $total_nilai = 0;

                                while ($detail = $detailResult->fetch_assoc()) {
                                    $total_jumlah += (int) $detail['jumlah_terima'];
                                    $total_nilai += (float) $detail['sub_total_terima'];
                                ?>
                                    <tr>
                                        <td><?= htmlspecialchars($detail['nama_barang']) ?></td>
                                        <td><?= (int) $detail['jumlah_terima'] ?></td>
                                        <td>
                                            Rp <?= number_format((float) $detail['harga_satuan_terima'], 0, ',', '.') ?>
                                        </td>
                                        <td>
                                            Rp <?= number_format((float) $detail['sub_total_terima'], 0, ',', '.') ?>
                                        </td>

                                        <?php if ($bisa_edit) { ?>
                                            <td>
                                                <details>
                                                    <summary class="btn-edit">Edit</summary>

                                                    <form method="POST">
                                                        <input type="hidden" name="aksi" value="edit_detail">
                                                        <input type="hidden" name="idpenerimaan" value="<?= $id_detail ?>">
                                                        <input type="hidden" name="iddetail_penerimaan"
                                                               value="<?= $detail['iddetail_penerimaan'] ?>">

                                                        <label>Jumlah Diterima</label>
                                                        <input type="number"
                                                               name="jumlah_terima"
                                                               min="1"
                                                               value="<?= (int) $detail['jumlah_terima'] ?>"
                                                               required>

                                                        <button type="submit">Simpan Edit</button>
                                                    </form>
                                                </details>

                                                <form method="POST"
                                                      onsubmit="return confirm('Yakin ingin menghapus detail barang ini?');">

                                                    <input type="hidden" name="aksi" value="hapus_detail">
                                                    <input type="hidden" name="idpenerimaan" value="<?= $id_detail ?>">
                                                    <input type="hidden" name="iddetail_penerimaan"
                                                           value="<?= $detail['iddetail_penerimaan'] ?>">

                                                    <button type="submit" class="btn-hapus">
                                                        Hapus
                                                    </button>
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
                            <strong>Total Barang:</strong>
                            <?= number_format($total_jumlah, 0, ',', '.') ?> unit
                        </p>

                        <p>
                            <strong>Total Nilai:</strong>
                            Rp <?= number_format($total_nilai, 0, ',', '.') ?>
                        </p>

                    <?php } else { ?>
                        <div class="kosong">
                            Belum ada detail barang pada penerimaan ini.
                        </div>
                    <?php } ?>

                <?php } else { ?>
                    <div class="detail-header">
                        <h2>Detail Penerimaan</h2>
                        <a href="penerimaan.php" class="btn-tutup">Tutup</a>
                    </div>

                    <div class="kosong">
                        Data penerimaan tidak ditemukan.
                    </div>
                <?php } ?>

            </div>
        <?php } ?>

    </div>
</div>

</body>
</html>
