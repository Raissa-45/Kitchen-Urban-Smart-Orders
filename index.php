<?php

date_default_timezone_set('Asia/Jakarta');

/*
|--------------------------------------------------------------------------
| ERROR REPORTING
|--------------------------------------------------------------------------
*/

error_reporting(E_ALL);
ini_set('display_errors', 1);

/*
|--------------------------------------------------------------------------
| KONEKSI DATABASE
|--------------------------------------------------------------------------
*/

$host = 'localhost';
$user = 'root';
$pass = '';
$db   = 'smart_orders';

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die('Koneksi database gagal');
}

/*
|--------------------------------------------------------------------------
| SECRET KEY
|--------------------------------------------------------------------------
*/

$secretKey = 'coffee123';

/*
|--------------------------------------------------------------------------
| VALIDASI KEY
|--------------------------------------------------------------------------
*/

$key = isset($_GET['key'])
    ? $_GET['key']
    : '';

if ($key !== $secretKey) {
    die('Akses ditolak');
}

/*
|--------------------------------------------------------------------------
| TANGGAL HARI INI
|--------------------------------------------------------------------------
*/

$today = date('Y-m-d');

/*
|--------------------------------------------------------------------------
| FILTER TANGGAL
|--------------------------------------------------------------------------
*/

$selectedDate = isset($_GET['date'])
    ? $_GET['date']
    : $today;

$message = '';
$editMode = false;
$editData = null;

/*
|--------------------------------------------------------------------------
| NOTIFIKASI
|--------------------------------------------------------------------------
*/

if (isset($_GET['success'])) {
    $message = 'Pesanan berhasil disimpan';
}

/*
|--------------------------------------------------------------------------
| HAPUS DATA
|--------------------------------------------------------------------------
*/

if (isset($_GET['delete'])) {

    $id = (int) $_GET['delete'];

    $conn->query("DELETE FROM orders WHERE id=$id");

    /*
    |--------------------------------------------------------------------------
    | UPDATE LAPORAN HARIAN
    |--------------------------------------------------------------------------
    */

    $conn->query("

        INSERT INTO laporan_harian
        (
            tanggal,
            total_pesanan,
            total_produk,
            total_pendapatan
        )

        SELECT

            CURDATE(),

            COUNT(id),

            SUM(qty),

            SUM(total)

        FROM orders

        WHERE DATE(created_at) = CURDATE()

        ON DUPLICATE KEY UPDATE

            total_pesanan = (
                SELECT COUNT(id)
                FROM orders
                WHERE DATE(created_at) = CURDATE()
            ),

            total_produk = (
                SELECT SUM(qty)
                FROM orders
                WHERE DATE(created_at) = CURDATE()
            ),

            total_pendapatan = (
                SELECT SUM(total)
                FROM orders
                WHERE DATE(created_at) = CURDATE()
            )

    ");

    header("Location: index.php?key=$secretKey&date=$selectedDate");
    exit;
}

/*
|--------------------------------------------------------------------------
| EDIT DATA
|--------------------------------------------------------------------------
*/

if (isset($_GET['edit'])) {

    $editMode = true;

    $id = (int) $_GET['edit'];

    $editQuery = $conn->query("
        SELECT * FROM orders
        WHERE id=$id
    ");

    $editData = $editQuery->fetch_assoc();
}

/*
|--------------------------------------------------------------------------
| SIMPAN DATA
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $customer = trim($_POST['customer']);
    $product  = trim($_POST['product']);
    $qty      = (int) $_POST['qty'];
    $price    = (int) $_POST['price'];

    $total = $qty * $price;

    $customer = $conn->real_escape_string($customer);
    $product  = $conn->real_escape_string($product);

    if (isset($_POST['update_id'])) {

        $id = (int) $_POST['update_id'];

        $sql = "
            UPDATE orders
            SET
                customer='$customer',
                product='$product',
                qty=$qty,
                price=$price,
                total=$total
            WHERE id=$id
        ";

    } else {

        $sql = "
            INSERT INTO orders
            (customer, product, qty, price, total)
            VALUES
            ('$customer','$product',$qty,$price,$total)
        ";
    }

    if ($conn->query($sql) === TRUE) {

        /*
        |--------------------------------------------------------------------------
        | UPDATE LAPORAN HARIAN
        |--------------------------------------------------------------------------
        */

        $conn->query("

            INSERT INTO laporan_harian
            (
                tanggal,
                total_pesanan,
                total_produk,
                total_pendapatan
            )

            SELECT

                CURDATE(),

                COUNT(id),

                SUM(qty),

                SUM(total)

            FROM orders

            WHERE DATE(created_at) = CURDATE()

            ON DUPLICATE KEY UPDATE

                total_pesanan = (
                    SELECT COUNT(id)
                    FROM orders
                    WHERE DATE(created_at) = CURDATE()
                ),

                total_produk = (
                    SELECT SUM(qty)
                    FROM orders
                    WHERE DATE(created_at) = CURDATE()
                ),

                total_pendapatan = (
                    SELECT SUM(total)
                    FROM orders
                    WHERE DATE(created_at) = CURDATE()
                )

        ");

        header("Location: index.php?key=$secretKey&date=$selectedDate&success=1");
        exit;

    } else {

        $message = 'Gagal menyimpan data';
    }
}

/*
|--------------------------------------------------------------------------
| AMBIL DATA BERDASARKAN TANGGAL
|--------------------------------------------------------------------------
*/

$query = "
    SELECT *
    FROM orders
    WHERE DATE(created_at) = '$selectedDate'
    ORDER BY id DESC
";

$result = $conn->query($query);

$totalRevenue = 0;
$totalOrders = 0;
$dataProduk = [];
$orders = [];

while ($row = $result->fetch_assoc()) {

    $orders[] = $row;

    $totalRevenue += $row['total'];
    $totalOrders++;

    if (!isset($dataProduk[$row['product']])) {
        $dataProduk[$row['product']] = 0;
    }

    $dataProduk[$row['product']] += $row['total'];
}

/*
|--------------------------------------------------------------------------
| GRAFIK 7 HARI TERAKHIR
|--------------------------------------------------------------------------
*/

$weeklyLabels = [];
$weeklyTotals = [];

for ($i = 6; $i >= 0; $i--) {

    $date = date('Y-m-d', strtotime("-$i days"));
    $dayName = date('D', strtotime($date));

    $weeklyLabels[] = $dayName;
    $weeklyTotals[$date] = 0;
}

$weeklyQuery = "
    SELECT DATE(created_at) as order_date,
           COUNT(*) as total_order
    FROM orders
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY DATE(created_at)
";

$weeklyResult = $conn->query($weeklyQuery);

if ($weeklyResult && $weeklyResult->num_rows > 0) {

    while ($row = $weeklyResult->fetch_assoc()) {

        $weeklyTotals[$row['order_date']] =
            (int)$row['total_order'];
    }
}

$weeklyData = array_values($weeklyTotals);

?>

<!DOCTYPE html>
<html lang="id">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Kitchen Urban Smart Order</title>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>

*{
    margin:0;
    padding:0;
    box-sizing:border-box;
}

body{
    font-family:Arial,sans-serif;
    background:#0f0f0f;
    padding:20px;
    color:white;
}

.container{
    max-width:1200px;
    margin:auto;
}

.card{
    background:#181818;
    padding:20px;
    border-radius:22px;
    margin-bottom:20px;
    border:1px solid rgba(255,255,255,0.06);
    box-shadow:0 8px 25px rgba(0,0,0,0.35);
}

h1{
    color:#fff;
    margin-bottom:15px;
    font-size:32px;
}

h2{
    color:#ddd;
    margin-bottom:15px;
}

h3{
    margin-bottom:10px;
}

form{
    display:flex;
    flex-wrap:wrap;
    gap:12px;
}

input{
    flex:1;
    min-width:180px;
    padding:14px;
    border:1px solid rgba(255,255,255,0.1);
    border-radius:14px;
    background:#111;
    color:white;
    font-size:15px;
}

input:focus{
    outline:none;
    border-color:#fff;
}

button{
    padding:14px 22px;
    border:none;
    background:white;
    color:black;
    border-radius:14px;
    cursor:pointer;
    font-weight:bold;
    transition:0.3s;
}

button:hover{
    transform:translateY(-2px);
    opacity:0.9;
}

.stats{
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(250px,1fr));
    gap:15px;
}

.stat-box{
    background:linear-gradient(135deg,#1a1a1a,#242424);
    padding:22px;
    border-radius:20px;
    border:1px solid rgba(255,255,255,0.05);
}

.table-wrapper{
    overflow-x:auto;
}

table{
    width:100%;
    border-collapse:collapse;
    min-width:850px;
    overflow:hidden;
    border-radius:16px;
}

th,td{
    padding:14px;
    text-align:center;
    border-bottom:1px solid rgba(255,255,255,0.08);
}

th{
    background:#fff;
    color:black;
}

tr{
    background:rgba(255,255,255,0.02);
}

tr:hover{
    background:rgba(255,255,255,0.05);
}

.alert{
    background:white;
    color:black;
    padding:14px;
    border-radius:12px;
    margin-bottom:15px;
    font-weight:bold;
}

.action-btn{
    text-decoration:none;
    padding:8px 12px;
    border-radius:10px;
    color:white;
    margin:2px;
    display:inline-block;
    font-size:14px;
}

.edit{
    background:#666;
}

.delete{
    background:#d11a2a;
}

canvas{
    background:#121212;
    border-radius:20px;
    padding:15px;
}

.info-date{
    margin-top:10px;
    color:#aaa;
    font-size:14px;
}

@media (max-width:768px){

    body{
        padding:10px;
    }

    .card{
        padding:15px;
    }

    h1{
        font-size:24px;
    }

    form{
        flex-direction:column;
    }

    input,
    button{
        width:100%;
    }

    .stats{
        grid-template-columns:1fr;
    }

    canvas{
        max-height:300px;
    }
}

</style>

</head>
<body>

<div class="container">

<div class="card">

<h1>KITCHEN URBAN SMART ORDER</h1>

<div class="info-date">
Tanggal Dashboard:
<b>
<?php echo date('d F Y', strtotime($selectedDate)); ?>
</b>
</div>

<br>

<form method="GET">

<input
type="hidden"
name="key"
value="<?php echo $secretKey; ?>"
>

<input
type="date"
name="date"
value="<?php echo $selectedDate; ?>"
>

<button type="submit">
Lihat Laporan
</button>

</form>

<br>

<?php if($message != ''): ?>

<div class="alert">
    <?php echo $message; ?>
</div>

<?php endif; ?>

<form method="POST">

<?php if($editMode): ?>

<input
type="hidden"
name="update_id"
value="<?php echo $editData['id']; ?>"
>

<?php endif; ?>

<input
type="text"
name="customer"
placeholder="Nama Customer"
required
value="<?php echo $editMode ? $editData['customer'] : ''; ?>"
>

<input
type="text"
name="product"
placeholder="Nama Produk"
required
value="<?php echo $editMode ? $editData['product'] : ''; ?>"
>

<input
type="number"
name="qty"
placeholder="Qty"
required
value="<?php echo $editMode ? $editData['qty'] : ''; ?>"
>

<input
type="number"
name="price"
placeholder="Harga"
required
value="<?php echo $editMode ? $editData['price'] : ''; ?>"
>

<button type="submit">

<?php echo $editMode ? 'Update Pesanan' : 'Simpan Pesanan'; ?>

</button>

</form>

</div>

<div class="stats">

<div class="stat-box">
<h3>Total Pesanan</h3>
<h1><?php echo $totalOrders; ?></h1>
</div>

<div class="stat-box">
<h3>Total Revenue</h3>
<h1>
Rp <?php echo number_format($totalRevenue,0,',','.'); ?>
</h1>
</div>

</div>

<div class="card">

<h2>Laporan Harian</h2>

<div class="table-wrapper">

<table>

<thead>
<tr>
<th>Tanggal</th>
<th>Total Pesanan</th>
<th>Total Produk</th>
<th>Total Pendapatan</th>
</tr>
</thead>

<tbody>

<?php

$laporan = $conn->query("
SELECT *
FROM laporan_harian
ORDER BY tanggal DESC
");

while($lap = $laporan->fetch_assoc()):

?>

<tr>

<td>
<?php echo $lap['tanggal']; ?>
</td>

<td>
<?php echo $lap['total_pesanan']; ?>
</td>

<td>
<?php echo $lap['total_produk']; ?>
</td>

<td>
Rp <?php echo number_format($lap['total_pendapatan'],0,',','.'); ?>
</td>

</tr>

<?php endwhile; ?>

</tbody>

</table>

</div>

</div>

<div class="card">

<h2>Grafik Penjualan Produk</h2>

<canvas id="salesChart"></canvas>

</div>

<div class="card">

<h2>Grafik Pemesanan 7 Hari</h2>

<canvas id="weeklyChart"></canvas>

</div>

<div class="card">

<h2>Data Pesanan</h2>

<div class="table-wrapper">

<table>

<thead>
<tr>
<th>No</th>
<th>Customer</th>
<th>Produk</th>
<th>Qty</th>
<th>Harga</th>
<th>Total</th>
<th>Jam</th>
<th>Aksi</th>
</tr>
</thead>

<tbody>

<?php $no=1; ?>

<?php foreach($orders as $row): ?>

<tr>

<td><?php echo $no++; ?></td>

<td><?php echo htmlspecialchars($row['customer']); ?></td>

<td><?php echo htmlspecialchars($row['product']); ?></td>

<td><?php echo $row['qty']; ?></td>

<td>
Rp <?php echo number_format($row['price'],0,',','.'); ?>
</td>

<td>
Rp <?php echo number_format($row['total'],0,',','.'); ?>
</td>

<td>
<?php echo date('H:i:s', strtotime($row['created_at'])); ?>
</td>

<td>

<a
class="action-btn edit"
href="?key=<?php echo $secretKey; ?>&date=<?php echo $selectedDate; ?>&edit=<?php echo $row['id']; ?>"
>
Edit
</a>

<a
class="action-btn delete"
href="?key=<?php echo $secretKey; ?>&date=<?php echo $selectedDate; ?>&delete=<?php echo $row['id']; ?>"
onclick="return confirm('Hapus data ini?')"
>
Hapus
</a>

</td>

</tr>

<?php endforeach; ?>

</tbody>

</table>

</div>

</div>

</div>

<script>

const labels =
<?php echo json_encode(array_keys($dataProduk)); ?>;

const values =
<?php echo json_encode(array_values($dataProduk)); ?>;

new Chart(document.getElementById('salesChart'), {

type:'bar',

data:{
    labels:labels,

    datasets:[{
        label:'Total Penjualan',
        data:values,
        borderRadius:12,
        borderSkipped:false,
        backgroundColor:[
            '#ffffff',
            '#d9d9d9',
            '#bfbfbf',
            '#8c8c8c',
            '#595959'
        ]
    }]
},

options:{
    responsive:true,

    plugins:{
        legend:{
            labels:{
                color:'#fff'
            }
        }
    },

    scales:{

        x:{
            ticks:{
                color:'#fff'
            },
            grid:{
                color:'rgba(255,255,255,0.08)'
            }
        },

        y:{
            beginAtZero:true,
            ticks:{
                color:'#fff'
            },
            grid:{
                color:'rgba(255,255,255,0.08)'
            }
        }
    }
}

});

const weeklyLabels =
<?php echo json_encode($weeklyLabels); ?>;

const weeklyData =
<?php echo json_encode($weeklyData); ?>;

new Chart(document.getElementById('weeklyChart'), {

type:'line',

data:{
    labels:weeklyLabels,

    datasets:[{
        label:'Jumlah Pesanan',
        data:weeklyData,
        borderColor:'#ffffff',
        backgroundColor:'rgba(255,255,255,0.1)',
        pointBackgroundColor:'#ffffff',
        pointRadius:5,
        tension:0.4,
        fill:true
    }]
},

options:{
    responsive:true,

    plugins:{
        legend:{
            labels:{
                color:'#fff'
            }
        }
    },

    scales:{

        x:{
            ticks:{
                color:'#fff'
            },
            grid:{
                color:'rgba(255,255,255,0.08)'
            }
        },

        y:{
            beginAtZero:true,
            ticks:{
                color:'#fff'
            },
            grid:{
                color:'rgba(255,255,255,0.08)'
            }
        }
    }
}

});

</script>

</body>
</html>