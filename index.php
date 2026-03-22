<?php
// 1. START SESSION (This was missing and causing the loop!)
session_start();

// 2. NOW INCLUDE CONFIG
include('dbconfig/config.php');

// 3. CHECK LOGIN
// If the user is NOT logged in, redirect them to login page
if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: login.php");
    exit;
}

// --- 4. FETCH DATA ---

// SECTION A: EXPIRY MONITOR (FEFO)
$expiryQuery = "SELECT drug_name, quantity, expiry_date, DATEDIFF(expiry_date, CURDATE()) as days_remaining 
                FROM stock 
                WHERE expiry_date <= DATE_ADD(CURDATE(), INTERVAL 90 DAY) 
                ORDER BY expiry_date ASC";
$expiryStmt = $conn->prepare($expiryQuery);
$expiryStmt->execute();
$expiryItems = $expiryStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// SECTION B: LOW STOCK
$lowStockQuery = "SELECT drug_name, quantity, low_stock_threshold FROM stock WHERE quantity <= low_stock_threshold";
$lowStockStmt = $conn->prepare($lowStockQuery);
$lowStockStmt->execute();
$lowStockItems = $lowStockStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// SECTION C: INCOMING
$incomingQuery = "SELECT so.order_id, s.supplier_name, so.expected_delivery_date, st.drug_name, so.quantity_ordered
                  FROM supplier_orders so 
                  JOIN suppliers s ON so.supplier_id = s.supplier_id
                  LEFT JOIN stock st ON so.drug_id = st.drug_id
                  WHERE so.status = 'Pending'
                  ORDER BY so.expected_delivery_date ASC";
$incomingStmt = $conn->prepare($incomingQuery);
$incomingStmt->execute();
$incomingOrders = $incomingStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// --- ALERT LOGIC ---
$alertData = [
    'hasAlerts' => false,
    'title' => '',
    'message' => '',
    'type' => 'success'
];

if (count($expiryItems) > 0) {
    $alertData['hasAlerts'] = true;
    $alertData['type'] = 'warning';
    $alertData['title'] = 'Expiry Alert';
    $alertData['message'] = count($expiryItems) . " batches require FEFO attention.";
} elseif (count($lowStockItems) > 0) {
    $alertData['hasAlerts'] = true;
    $alertData['type'] = 'error';
    $alertData['title'] = 'Low Stock Alert';
    $alertData['message'] = count($lowStockItems) . " items are below threshold.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - PharmaCare</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <style>
        /* General Reset */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            
            /* --- BACKGROUND IMAGE SETTINGS --- */
            background: linear-gradient(rgba(0, 51, 32, 0.85), rgba(21, 36, 7, 0.75)), 
                        url('download (2).jpg');
            
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            background-repeat: no-repeat;
            
            display: flex; 
            min-height: 100vh;
            overflow: hidden;
        }

        /* --- SIDEBAR --- */
        .sidebar {
            width: 240px;
            background: rgba(0, 40, 20, 0.8); 
            backdrop-filter: blur(15px);
            -webkit-backdrop-filter: blur(15px);
            padding: 20px;
            height: 100vh;
            flex-shrink: 0;
            position: sticky; top: 0;
            z-index: 100;
            border-right: 1px solid rgba(255,255,255,0.1);
        }
        .sidebar-header {
            font-size: 1.5rem; font-weight: 700; color: #39FF14; 
            margin-bottom: 30px; text-align: center; text-shadow: 0 0 15px rgba(57, 255, 20, 0.5);
        }
        .sidebar-nav { list-style: none; }
        .sidebar-nav-link {
            display: flex; align-items: center; padding: 12px 20px;
            text-decoration: none; color: rgba(255, 255, 255, 0.8); 
            margin-bottom: 10px; border-radius: 50px; transition: all 0.3s;
            border: 1px solid rgba(255,255,255,0.05);
        }
        .sidebar-nav-link:hover, .sidebar-nav-link.active {
            background: rgba(255, 255, 255, 0.15); color: #fff; border-color: #39FF14;
            box-shadow: 0 0 15px rgba(57, 255, 20, 0.2);
        }
        .icon { width: 25px; margin-right: 10px; text-align: center; color: #39FF14; }

        /* --- MAIN CONTENT --- */
        .main-content { 
            flex-grow: 1; 
            padding: 30px; 
            height: 100vh;
            overflow-y: auto;
            display: flex;         
            flex-direction: column; 
            justify-content: center; 
            align-items: center;     
        }

        .content-header { 
            font-size: 28px; margin-bottom: 30px; color: white; font-weight: 700; 
            text-align: center; width: 100%; 
            text-shadow: 0 4px 10px rgba(0,0,0,0.5);
        }

        /* --- GRID LAYOUT --- */
        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 30px;
            width: 100%;
            max-width: 1200px;
        }

        /* --- GLASSMORPHISM CARDS --- */
        .glass-panel {
            background: rgba(255, 255, 255, 0.12); 
            backdrop-filter: blur(20px) saturate(180%); 
            -webkit-backdrop-filter: blur(20px) saturate(180%);
            
            border: 1px solid rgba(255, 255, 255, 0.3); 
            border-top: 1px solid rgba(255, 255, 255, 0.5); 
            border-left: 1px solid rgba(255, 255, 255, 0.5); 
            
            box-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.5);
            border-radius: 20px;
            padding: 25px;
            color: white;
            height: 450px;
            display: flex;
            flex-direction: column;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .glass-panel:hover { 
            transform: translateY(-5px); 
            box-shadow: 0 12px 40px 0 rgba(0, 0, 0, 0.6);
            background: rgba(255, 255, 255, 0.18); 
        }

        .panel-header {
            display: flex; align-items: center; justify-content: space-between;
            border-bottom: 1px solid rgba(255,255,255,0.2);
            padding-bottom: 15px; margin-bottom: 15px;
        }

        .panel-title { font-size: 1.1rem; font-weight: 600; display: flex; align-items: center; gap: 10px; }
        .panel-icon { font-size: 1.4rem; color: #39FF14; filter: drop-shadow(0 0 8px rgba(57,255,20,0.8)); }

        /* Scrollable List */
        .panel-list { overflow-y: auto; padding-right: 5px; flex-grow: 1; }
        .panel-list::-webkit-scrollbar { width: 5px; }
        .panel-list::-webkit-scrollbar-track { background: rgba(0,0,0,0.2); border-radius: 3px; }
        .panel-list::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.5); border-radius: 3px; }

        /* List Items */
        .list-item {
            background: rgba(0, 0, 0, 0.3); 
            border-radius: 12px;
            padding: 12px;
            margin-bottom: 12px;
            border-left: 4px solid transparent;
            transition: background 0.2s;
        }
        .list-item:hover { background: rgba(0, 0, 0, 0.5); }

        .border-red { border-left-color: #ff5252; }
        .border-yellow { border-left-color: #ffeb3b; }
        .border-blue { border-left-color: #40c4ff; }

        .item-top { display: flex; justify-content: space-between; font-weight: 600; margin-bottom: 6px; font-size: 0.95rem; }
        .item-bottom { font-size: 0.85rem; color: rgba(255,255,255,0.8); display: flex; justify-content: space-between; }
        
        .badge { 
            padding: 4px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: bold;
            background: rgba(255,255,255,0.25); box-shadow: 0 2px 5px rgba(0,0,0,0.2);
        }

        /* --- SWEETALERT CUSTOMIZATION --- */
        .rounded-toast {
            border-radius: 50px !important;
            background: rgba(255, 255, 255, 0.95) !important;
            backdrop-filter: blur(10px) !important;
            box-shadow: 0 10px 30px rgba(0,0,0,0.4) !important;
            padding: 15px 25px !important;
        }
    </style>
</head>
<body>

    <nav class="sidebar">
        <div class="sidebar-header">PharmaCare</div>
        <ul class="sidebar-nav">
            <li class="sidebar-nav-item"><a href="index.php" class="sidebar-nav-link active"><i class="icon fas fa-tachometer-alt"></i><span>Dashboard</span></a></li>
            <li class="sidebar-nav-item"><a href="report.php" class="sidebar-nav-link"><i class="icon fas fa-chart-bar"></i><span>Reports</span></a></li>
            <li class="sidebar-nav-item"><a href="patients.php" class="sidebar-nav-link"><i class="icon fas fa-users"></i><span>Patients</span></a></li>
            <li class="sidebar-nav-item"><a href="stock.php" class="sidebar-nav-link"><i class="icon fas fa-box-archive"></i><span>Stock</span></a></li>
            <li class="sidebar-nav-item"><a href="suppliers.php" class="sidebar-nav-link"><i class="icon fas fa-truck-fast"></i><span>Suppliers</span></a></li>
        </ul>
    </nav>

    <main class="main-content">
        <h1 class="content-header">Pharmacy Overview</h1>

        <div class="dashboard-grid">
            
            <div class="glass-panel">
                <div class="panel-header">
                    <div class="panel-title">
                        <i class="panel-icon fas fa-hourglass-half"></i> 
                        Expiry Monitor
                    </div>
                    <span class="badge"><?= count($expiryItems) ?> Items</span>
                </div>
                <div class="panel-list">
                    <?php if ($expiryItems): ?>
                        <?php foreach ($expiryItems as $item): ?>
                            <?php $borderColor = ($item['days_remaining'] < 0) ? 'border-red' : 'border-yellow'; ?>
                            <div class="list-item <?= $borderColor ?>">
                                <div class="item-top">
                                    <span><?= htmlspecialchars($item['drug_name']) ?></span>
                                    <span><?= $item['quantity'] ?> units</span>
                                </div>
                                <div class="item-bottom">
                                    <span><?= $item['expiry_date'] ?></span>
                                    <span style="<?= ($item['days_remaining'] < 0) ? 'color:#ff5252; font-weight:bold;' : '' ?>">
                                        <?php echo ($item['days_remaining'] < 0) ? "EXPIRED" : $item['days_remaining'] . " days left"; ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="text-align:center; padding:40px; opacity:0.7;">
                            <i class="fas fa-check-circle" style="font-size:2rem; margin-bottom:10px;"></i><br>No expiry risks.
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="glass-panel">
                <div class="panel-header">
                    <div class="panel-title">
                        <i class="panel-icon fas fa-exclamation-triangle"></i> 
                        Low Stock
                    </div>
                    <span class="badge"><?= count($lowStockItems) ?> Items</span>
                </div>
                <div class="panel-list">
                    <?php if ($lowStockItems): ?>
                        <?php foreach ($lowStockItems as $item): ?>
                            <div class="list-item border-red">
                                <div class="item-top">
                                    <span><?= htmlspecialchars($item['drug_name']) ?></span>
                                    <span style="color:#ff5252"><?= $item['quantity'] ?> Left</span>
                                </div>
                                <div class="item-bottom">
                                    <span>Min: <?= $item['low_stock_threshold'] ?></span>
                                    <a href="stock.php" style="color:#39FF14; text-decoration:none; font-weight:bold;">Restock ></a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="text-align:center; padding:40px; opacity:0.7;">
                            <i class="fas fa-thumbs-up" style="font-size:2rem; margin-bottom:10px;"></i><br>Stock levels healthy.
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="glass-panel">
                <div class="panel-header">
                    <div class="panel-title">
                        <i class="panel-icon fas fa-truck-fast"></i> 
                        Incoming
                    </div>
                    <span class="badge"><?= count($incomingOrders) ?> Orders</span>
                </div>
                <div class="panel-list">
                    <?php if ($incomingOrders): ?>
                        <?php foreach ($incomingOrders as $order): ?>
                            <div class="list-item border-blue">
                                <div class="item-top">
                                    <span><?= htmlspecialchars($order['drug_name'] ?? 'Bulk Order') ?></span>
                                    <span>Qty: <?= $order['quantity_ordered'] ?></span>
                                </div>
                                <div class="item-bottom">
                                    <span><?= htmlspecialchars($order['supplier_name']) ?></span>
                                    <span><?= date('M d', strtotime($order['expected_delivery_date'])) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="text-align:center; padding:40px; opacity:0.7;">
                            <i class="fas fa-clipboard-check" style="font-size:2rem; margin-bottom:10px;"></i><br>No pending orders.
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </main>

    <script>
        const alertData = <?= json_encode($alertData) ?>;

        document.addEventListener('DOMContentLoaded', function() {
            if (alertData.hasAlerts) {
                const Toast = Swal.mixin({
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 6000,
                    timerProgressBar: true,
                    customClass: {
                        popup: 'rounded-toast'
                    },
                    didOpen: (toast) => {
                        toast.addEventListener('mouseenter', Swal.stopTimer)
                        toast.addEventListener('mouseleave', Swal.resumeTimer)
                    }
                });

                Toast.fire({
                    icon: alertData.type,
                    title: alertData.title,
                    text: alertData.message
                });
            }
        });
    </script>

</body>
</html>