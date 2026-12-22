
<?php
session_start();

if (!isset($_SESSION['iduser'])) {
    header("Location: login.php");
    exit;
}

include 'config/database.php';

$pesan = "";
$jenis_pesan = "";
$id_detail = isset($_GET['detail']) ? (int) $_GET['detail'] : 0;

// Mencatat penyesuaian kartu stok
function catatStokPenjualan($conn, $idbarang, $idpenjualan, $jumlah, $jenis)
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

    if ($jenis === 'K' && $jumlah > $stok) {
        throw new Exception("Stok tidak mencukupi. Stok tersedia: " . $stok);
    }

    $hasil = $conn->query("
        SELECT COALESCE(MAX(idkartu_stok), 0) + 1 AS id_baru
        FROM kartu_stok
    ");
    $idkartu = (int) $hasil->fetch_assoc()['id_baru'];

    $masuk = ($jenis === 'M') ? $jumlah : 0;
    $keluar = ($jenis === 'K') ? $jumlah : 0;
    $stok_baru = $stok + $masuk - $keluar;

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
        $idpenjualan,
        $idbarang
    );

    $stmt->execute();
    $stmt->close();
}

// Menghitung ulang total penjualan
function hitungTotalPenjualan($conn, $idpenjualan)
{
    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(subtotal), 0) AS subtotal
        FROM detail_penjualan
        WHERE penjualan_idpenjualan = ?
    ");
    $stmt->bind_param("i", $idpenjualan);
    $stmt->execute();

    $subtotal = (int) $stmt->get_result()->fetch_assoc()['subtotal'];
    $stmt->close();

    // PPN penjualan 11%
    $ppn = (int) round($subtotal * 0.11);
    $total = $subtotal + $ppn;

    $stmt = $conn->prepare("
        UPDATE penjualan
        SET subtotal_nilai = ?, ppn = ?, total_nilai = ?
        WHERE idpenjualan = ?
    ");
    $stmt->bind_param("iiii", $subtotal, $ppn, $total, $idpenjualan);
    $stmt->execute();
    $stmt->close();
}

// PROSES POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah_penjualan') {

        $iduser = (int) $_SESSION['iduser'];
        $idmargin = (int) ($_POST['idmargin_penjualan'] ?? 0);

        try {
            $stmt = $conn->prepare("
                SELECT idmargin_penjualan
                FROM margin_penjualan
                WHERE idmargin_penjualan = ? AND status = 1
            ");
            $stmt->bind_param("i", $idmargin);
            $stmt->execute();

            if ($stmt->get_result()->num_rows === 0) {
                throw new Exception("Margin tidak aktif atau tidak ditemukan.");
            }
            $stmt->close();

            $stmt = $conn->prepare("
                INSERT INTO penjualan
                (subtotal_nilai, ppn, total_nilai, iduser, idmargin_penjualan)
                VALUES (0, 0, 0, ?, ?)
            ");
            $stmt->bind_param("ii", $iduser, $idmargin);
            $stmt->execute();

            $idbaru = $conn->insert_id;
            $stmt->close();

            $id_detail = $idbaru;
            $pesan = "Penjualan berhasil dibuat. Silakan tambahkan barang.";
            $jenis_pesan = "success";

        } catch (Throwable $e) {
            $pesan = "Gagal: " . $e->getMessage();
            $jenis_pesan = "error";
        }
    }

    elseif ($aksi === 'tambah_detail') {

        $id_detail = (int) ($_POST['idpenjualan'] ?? 0);
        $idbarang = (int) ($_POST['idbarang'] ?? 0);
        $jumlah = (int) ($_POST['jumlah'] ?? 0);

        try {
            if ($id_detail <= 0 || $idbarang <= 0 || $jumlah <= 0) {
                throw new Exception("Barang dan jumlah wajib diisi dengan benar.");
            }

            $conn->begin_transaction();

            // Pastikan penjualan ditemukan
            $stmt = $conn->prepare("
                SELECT idpenjualan
                FROM penjualan
                WHERE idpenjualan = ?
                FOR UPDATE
            ");
            $stmt->bind_param("i", $id_detail);
            $stmt->execute();

            if ($stmt->get_result()->num_rows === 0) {
                throw new Exception("Data penjualan tidak ditemukan.");
            }
            $stmt->close();

            // Ambil harga dan status barang
            $stmt = $conn->prepare("
                SELECT nama, harga
                FROM barang
                WHERE idbarang = ? AND status = 1
            ");
            $stmt->bind_param("i", $idbarang);
            $stmt->execute();
            $barang = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$barang) {
                throw new Exception("Barang tidak ditemukan atau tidak aktif.");
            }

            $harga = (int) $barang['harga'];
            $subtotal = $harga * $jumlah;

            // Buat ID detail berikutnya
            $hasil = $conn->query("
                SELECT COALESCE(MAX(iddetail_penjualan), 0) + 1 AS id_baru
                FROM detail_penjualan
            ");
            $iddetail = (int) $hasil->fetch_assoc()['id_baru'];

            // Trigger otomatis mengurangi stok
            $stmt = $conn->prepare("
                INSERT INTO detail_penjualan
                (iddetail_penjualan, harga_satuan, jumlah, subtotal,
                 penjualan_idpenjualan, idbarang)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                "iiiiii",
                $iddetail,
                $harga,
                $jumlah,
                $subtotal,
                $id_detail,
                $idbarang
            );

            $stmt->execute();
            $stmt->close();

            hitungTotalPenjualan($conn, $id_detail);

            $conn->commit();

            $pesan = "Barang berhasil ditambahkan dan stok berkurang!";
            $jenis_pesan = "success";

        } catch (Throwable $e) {
            $conn->rollback();
            $pesan = "Gagal: " . $e->getMessage();
            $jenis_pesan = "error";
        }
    }

    elseif ($aksi === 'edit_detail') {

        $id_detail = (int) ($_POST['idpenjualan'] ?? 0);
        $iddetail = (int) ($_POST['iddetail_penjualan'] ?? 0);
        $jumlah_baru = (int) ($_POST['jumlah'] ?? 0);

        try {
            if ($jumlah_baru <= 0) {
                throw new Exception("Jumlah harus lebih dari nol.");
            }

            $conn->begin_transaction();

            $stmt = $conn->prepare("
                SELECT *
                FROM detail_penjualan
                WHERE iddetail_penjualan = ?
                  AND penjualan_idpenjualan = ?
                FOR UPDATE
            ");
            $stmt->bind_param("ii", $iddetail, $id_detail);
            $stmt->execute();
            $detail = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$detail) {
                throw new Exception("Detail penjualan tidak ditemukan.");
            }

            $jumlah_lama = (int) $detail['jumlah'];
            $idbarang = (int) $detail['idbarang'];
            $selisih = $jumlah_baru - $jumlah_lama;

            // Tambahan penjualan: stok keluar
            // Pengurangan penjualan: stok masuk kembali
            if ($selisih > 0) {
                catatStokPenjualan(
                    $conn,
                    $idbarang,
                    $id_detail,
                    $selisih,
                    'K'
                );
            } elseif ($selisih < 0) {
                catatStokPenjualan(
                    $conn,
                    $idbarang,
                    $id_detail,
                    abs($selisih),
                    'M'
                );
            }

            $harga = (int) $detail['harga_satuan'];
            $subtotal = $harga * $jumlah_baru;

            $stmt = $conn->prepare("
                UPDATE detail_penjualan
                SET jumlah = ?, subtotal = ?
                WHERE iddetail_penjualan = ?
                  AND penjualan_idpenjualan = ?
            ");
            $stmt->bind_param(
                "iiii",
                $jumlah_baru,
                $subtotal,
                $iddetail,
                $id_detail
            );
            $stmt->execute();
            $stmt->close();

            hitungTotalPenjualan($conn, $id_detail);

            $conn->commit();

            $pesan = "Detail penjualan berhasil diperbarui!";
            $jenis_pesan = "success";

        } catch (Throwable $e) {
            $conn->rollback();
            $pesan = "Gagal: " . $e->getMessage();
            $jenis_pesan = "error";
        }
    }

    elseif ($aksi === 'hapus_detail') {

        $id_detail = (int) ($_POST['idpenjualan'] ?? 0);
        $iddetail = (int) ($_POST['iddetail_penjualan'] ?? 0);

        try {
            $conn->begin_transaction();

            $stmt = $conn->prepare("
                SELECT *
                FROM detail_penjualan
                WHERE iddetail_penjualan = ?
                  AND penjualan_idpenjualan = ?
                FOR UPDATE
            ");
            $stmt->bind_param("ii", $iddetail, $id_detail);
            $stmt->execute();
            $detail = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$detail) {
                throw new Exception("Detail penjualan tidak ditemukan.");
            }

            // Barang dikembalikan ke stok
            catatStokPenjualan(
                $conn,
                (int) $detail['idbarang'],
                $id_detail,
                (int) $detail['jumlah'],
                'M'
            );

            $stmt = $conn->prepare("
                DELETE FROM detail_penjualan
                WHERE iddetail_penjualan = ?
                  AND penjualan_idpenjualan = ?
            ");
            $stmt->bind_param("ii", $iddetail, $id_detail);
            $stmt->execute();
            $stmt->close();

            hitungTotalPenjualan($conn, $id_detail);

            $conn->commit();

            $pesan = "Detail berhasil dihapus dan stok dikembalikan!";
            $jenis_pesan = "success";

        } catch (Throwable $e) {
            $conn->rollback();
            $pesan = "Gagal: " . $e->getMessage();
            $jenis_pesan = "error";
        }
    }
}

// DROPDOWN MARGIN AKTIF
$marginList = mysqli_query($conn, "
    SELECT idmargin_penjualan, persen
    FROM margin_penjualan
    WHERE status = 1
    ORDER BY persen
");

if (!$marginList) {
    die("Gagal mengambil data margin: " . mysqli_error($conn));
}

// DATA PENJUALAN
$result = mysqli_query($conn, "
    SELECT
        idpenjualan,
        created_at,
        subtotal_nilai,
        ppn,
        fn_total_nilai(subtotal_nilai, ppn) AS total_nilai,
        iduser,
        idmargin_penjualan
    FROM view_penjualan
    ORDER BY idpenjualan DESC
");

if (!$result) {
    die("Gagal mengambil data penjualan: " . mysqli_error($conn));
}

// DATA DETAIL
$info_penjualan = null;
$detailResult = null;
$barangList = [];

if ($id_detail > 0) {

    $stmt = $conn->prepare("
        SELECT idpenjualan
        FROM penjualan
        WHERE idpenjualan = ?
    ");
    $stmt->bind_param("i", $id_detail);
    $stmt->execute();
    $info_penjualan = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($info_penjualan) {

        $stmt = $conn->prepare("
            SELECT
                dp.*,
                b.nama AS nama_barang
            FROM detail_penjualan dp
            JOIN barang b ON b.idbarang = dp.idbarang
            WHERE dp.penjualan_idpenjualan = ?
            ORDER BY dp.iddetail_penjualan DESC
        ");
        $stmt->bind_param("i", $id_detail);
        $stmt->execute();
        $detailResult = $stmt->get_result();

        // Barang aktif untuk dropdown
        $barangList = mysqli_query($conn, "
            SELECT
                b.idbarang,
                b.nama,
                b.harga,
                COALESCE(SUM(ks.masuk - ks.keluar), 0) AS stok
            FROM barang b
            LEFT JOIN kartu_stok ks ON ks.idbarang = b.idbarang
            WHERE b.status = 1
            GROUP BY b.idbarang, b.nama, b.harga
            HAVING stok > 0
            ORDER BY b.nama
        ");
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Penjualan - TechStore</title>
    <link rel="stylesheet" href="assets/style.css">

    <style>
        .penjualan-layout {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
            align-items: start;
        }

        .penjualan-layout.ada-detail {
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
            margin-bottom: 5px;
        }

        .btn-edit {
            background: #2563eb;
        }

        .btn-hapus {
            background: #dc2626;
        }

        .kosong {
            color: #777;
            text-align: center;
            padding: 20px;
        }

        @media (max-width: 900px) {
            .penjualan-layout,
            .penjualan-layout.ada-detail {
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
    <a href="penerimaan.php">Penerimaan</a>
    <a href="penjualan.php" class="active">Penjualan</a>
    <a href="retur.php">Retur</a>
</div>

<div class="main-content">

    <h1>Data Penjualan</h1>

    <?php if ($pesan !== '') { ?>
        <div class="card">
            <p style="color: <?= $jenis_pesan === 'success' ? 'green' : 'red' ?>;">
                <?= htmlspecialchars($pesan) ?>
            </p>
        </div>
    <?php } ?>

    <div class="card">
        <h2>Tambah Penjualan</h2>

        <form method="POST">
            <input type="hidden" name="aksi" value="tambah_penjualan">

            <label>ID User</label>
            <input type="text"
                   value="<?= htmlspecialchars((string) $_SESSION['iduser']) ?>"
                   readonly>

            <label>Username</label>
            <input type="text"
                   value="<?= htmlspecialchars($_SESSION['username']) ?>"
                   readonly>

            <label>Margin Penjualan</label>
            <select name="idmargin_penjualan" required>
                <option value="">-- Pilih Margin Aktif --</option>

                <?php while ($m = mysqli_fetch_assoc($marginList)) { ?>
                    <option value="<?= $m['idmargin_penjualan'] ?>">
                        Margin <?= htmlspecialchars((string) $m['persen']) ?>%
                    </option>
                <?php } ?>
            </select>

            <button type="submit">Tambah Penjualan</button>
        </form>
    </div>

    <div class="penjualan-layout <?= $id_detail > 0 ? 'ada-detail' : '' ?>">

        <div class="card">
            <h2>Daftar Penjualan</h2>

            <div style="overflow-x:auto;">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>ID Penjualan</th>
                            <th>Tanggal Dibuat</th>
                            <th>Subtotal</th>
                            <th>PPN</th>
                            <th>Total Nilai</th>
                            <th>ID User</th>
                            <th>ID Margin</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if (mysqli_num_rows($result) > 0) { ?>
                        <?php $no = 1; ?>

                        <?php while ($row = mysqli_fetch_assoc($result)) { ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><?= htmlspecialchars((string) $row['idpenjualan']) ?></td>
                                <td><?= htmlspecialchars((string) $row['created_at']) ?></td>
                                <td>Rp <?= number_format((float) $row['subtotal_nilai'], 0, ',', '.') ?></td>
                                <td>Rp <?= number_format((float) $row['ppn'], 0, ',', '.') ?></td>
                                <td>Rp <?= number_format((float) $row['total_nilai'], 0, ',', '.') ?></td>
                                <td><?= htmlspecialchars((string) $row['iduser']) ?></td>
                                <td><?= htmlspecialchars((string) $row['idmargin_penjualan']) ?></td>
                                <td>
                                    <a href="penjualan.php?detail=<?= (int) $row['idpenjualan'] ?>"
                                       class="btn-detail">
                                        Detail
                                    </a>
                                </td>
                            </tr>
                        <?php } ?>

                    <?php } else { ?>
                        <tr>
                            <td colspan="9">Belum ada data penjualan.</td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($id_detail > 0) { ?>
            <div class="card detail-panel">

                <?php if ($info_penjualan) { ?>

                    <div class="detail-header">
                        <h2>Detail Penjualan #<?= $id_detail ?></h2>
                        <a href="penjualan.php" class="btn-tutup">Tutup</a>
                    </div>

                    <div class="form-detail">
                        <h3>Tambah Barang Penjualan</h3>

                        <form method="POST">
                            <input type="hidden" name="aksi" value="tambah_detail">
                            <input type="hidden" name="idpenjualan" value="<?= $id_detail ?>">

                            <label>Barang</label>
                            <select name="idbarang" required>
                                <option value="">-- Pilih Barang --</option>

                                <?php if ($barangList && mysqli_num_rows($barangList) > 0) { ?>
                                    <?php while ($barang = mysqli_fetch_assoc($barangList)) { ?>
                                        <option value="<?= $barang['idbarang'] ?>">
                                            <?= htmlspecialchars($barang['nama']) ?>
                                            - Rp <?= number_format((float) $barang['harga'], 0, ',', '.') ?>
                                            (Stok: <?= (int) $barang['stok'] ?>)
                                        </option>
                                    <?php } ?>
                                <?php } ?>
                            </select>

                            <label>Jumlah</label>
                            <input type="number"
                                   name="jumlah"
                                   min="1"
                                   required
                                   placeholder="Masukkan jumlah barang">

                            <button type="submit">+ Tambah Barang</button>
                        </form>
                    </div>

                    <h3>Daftar Barang Penjualan</h3>

                    <?php if ($detailResult && $detailResult->num_rows > 0) { ?>

                        <div style="overflow-x:auto;">
                            <table class="detail-table">
                                <thead>
                                    <tr>
                                        <th>Barang</th>
                                        <th>Harga Satuan</th>
                                        <th>Jumlah</th>
                                        <th>Subtotal</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>

                                <tbody>
                                <?php
                                $total_detail = 0;

                                while ($detail = $detailResult->fetch_assoc()) {
                                    $total_detail += (float) $detail['subtotal'];
                                ?>
                                    <tr>
                                        <td><?= htmlspecialchars($detail['nama_barang']) ?></td>
                                        <td>Rp <?= number_format((float) $detail['harga_satuan'], 0, ',', '.') ?></td>
                                        <td><?= (int) $detail['jumlah'] ?></td>
                                        <td>Rp <?= number_format((float) $detail['subtotal'], 0, ',', '.') ?></td>

                                        <td>
                                            <details>
                                                <summary class="btn-edit">Edit</summary>

                                                <form method="POST">
                                                    <input type="hidden" name="aksi" value="edit_detail">
                                                    <input type="hidden" name="idpenjualan" value="<?= $id_detail ?>">
                                                    <input type="hidden" name="iddetail_penjualan"
                                                           value="<?= $detail['iddetail_penjualan'] ?>">

                                                    <label>Jumlah Baru</label>
                                                    <input type="number"
                                                           name="jumlah"
                                                           min="1"
                                                           value="<?= (int) $detail['jumlah'] ?>"
                                                           required>

                                                    <button type="submit">Simpan Edit</button>
                                                </form>
                                            </details>

                                            <form method="POST"
                                                  onsubmit="return confirm('Yakin ingin menghapus barang ini?');">
                                                <input type="hidden" name="aksi" value="hapus_detail">
                                                <input type="hidden" name="idpenjualan" value="<?= $id_detail ?>">
                                                <input type="hidden" name="iddetail_penjualan"
                                                       value="<?= $detail['iddetail_penjualan'] ?>">

                                                <button type="submit" class="btn-hapus">
                                                    Hapus
                                                </button>
                                            </form>
                                        </td>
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

                        <p>
                            <strong>PPN 11%:</strong><br>
                            Rp <?= number_format(round($total_detail * 0.11), 0, ',', '.') ?>
                        </p>

                        <p>
                            <strong>Total Penjualan:</strong><br>
                            Rp <?= number_format($total_detail + round($total_detail * 0.11), 0, ',', '.') ?>
                        </p>

                    <?php } else { ?>
                        <div class="kosong">
                            Belum ada detail barang pada penjualan ini.
                        </div>
                    <?php } ?>

                <?php } else { ?>
                    <div class="detail-header">
                        <h2>Detail Penjualan</h2>
                        <a href="penjualan.php" class="btn-tutup">Tutup</a>
                    </div>

                    <div class="kosong">
                        Data penjualan tidak ditemukan.
                    </div>
                <?php } ?>

            </div>
        <?php } ?>

    </div>
</div>

</body>
</html>
