<?php
// report.php
include('dbconfig/config.php');

// --- 1. INVENTORY METRICS (for Stats Cards) ---
// Count items expiring in 30 days
$expiringSoonResult = $conn->query("SELECT COUNT(*) AS count FROM stock WHERE expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)");
$expiringSoonCount = $expiringSoonResult->fetch_assoc()['count'] ?? 0;

// Count Expired items
$expiredResult = $conn->query("SELECT COUNT(*) AS count FROM stock WHERE expiry_date < CURDATE()");
$expiredCount = $expiredResult->fetch_assoc()['count'] ?? 0;

// Count Low Stock
$lowStockResult = $conn->query("SELECT COUNT(*) AS count FROM stock WHERE quantity <= low_stock_threshold");
$lowStockCount = $lowStockResult->fetch_assoc()['count'] ?? 0;

// --- 2. FETCH URGENT LISTS (For Tables) ---
// Fetch list of expiring drugs
$expiringList = $conn->query("SELECT * FROM stock WHERE expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) ORDER BY expiry_date ASC LIMIT 5");

// Fetch list of low stock items
$lowStockTableList = $conn->query("SELECT * FROM stock WHERE quantity <= low_stock_threshold ORDER BY quantity ASC LIMIT 5");


// --- 3. DATA FOR CHARTS ---
// Data for Low Stock Chart
$lowStockChartData = [];
$lowStockChartLabels = [];
$chartLowStockResult = $conn->query("SELECT drug_name, quantity FROM stock WHERE quantity <= low_stock_threshold ORDER BY quantity ASC LIMIT 10");
if ($chartLowStockResult && $chartLowStockResult->num_rows > 0) {
    while($row = $chartLowStockResult->fetch_assoc()) {
        $lowStockChartLabels[] = htmlspecialchars($row['drug_name']);
        $lowStockChartData[] = $row['quantity'];
    }
}

// Data for Available Stock Chart (Top 5/10)
$availableStockChartData = [];
$availableStockChartLabels = [];
$chartAvailableStockResult = $conn->query("SELECT drug_name, quantity FROM stock WHERE quantity > low_stock_threshold ORDER BY quantity DESC LIMIT 10");
if ($chartAvailableStockResult && $chartAvailableStockResult->num_rows > 0) {
    while($row = $chartAvailableStockResult->fetch_assoc()) {
        $availableStockChartLabels[] = htmlspecialchars($row['drug_name']);
        $availableStockChartData[] = $row['quantity'];
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Reports - PharmaCare</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script> <style>
        /* General Reset */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f4f6f8; display: flex; }

        /* --- SIDEBAR (Glassmorphism Match) --- */
        .sidebar {
            width: 240px; background-color: #003320; padding: 20px; height: 100vh; flex-shrink: 0;
            background-image: linear-gradient(to bottom, #003320, #001a10); position: sticky; top: 0;
        }
        .sidebar-header {
            font-size: 1.5rem; font-weight: 700; color: #39FF14; margin-bottom: 30px;
            text-align: center; text-shadow: 0 0 10px rgba(57, 255, 20, 0.3);
        }
        .sidebar-nav { list-style: none; padding: 0 10px; }
        .sidebar-nav-item { margin-bottom: 15px; }
        
        .sidebar-nav-link {
            display: flex; align-items: center; padding: 12px 20px;
            text-decoration: none; font-weight: 500; transition: all 0.3s ease;
            border-radius: 50px; background: rgba(255, 255, 255, 0.05); 
            backdrop-filter: blur(5px); -webkit-backdrop-filter: blur(5px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-top: 1px solid rgba(255, 255, 255, 0.2);
            border-left: 1px solid rgba(255, 255, 255, 0.2);
            color: rgba(255, 255, 255, 0.8); 
        }
        .sidebar-nav-link:hover { background: rgba(255, 255, 255, 0.15); transform: translateY(-2px); color: #ffffff; }
        .sidebar-nav-link.active { background: rgba(57, 255, 20, 0.15); border: 1px solid #39FF14; color: #ffffff; box-shadow: 0 0 15px rgba(57, 255, 20, 0.2); }
        .sidebar-nav-link.active .icon { color: #39FF14; filter: drop-shadow(0 0 5px #39FF14); }
        .sidebar-nav-link .icon { width: 20px; margin-right: 15px; text-align: center; color: #39FF14; }

        /* --- MAIN CONTENT --- */
        .main-content { flex-grow: 1; padding: 30px; overflow-y: auto; height: 100vh; }
        
        .header-flex { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }
        .content-header { font-size: 28px; color: #333; font-weight: 600; margin: 0; }
        
        .btn-print {
            background: #003320; color: white; padding: 10px 20px; border-radius: 50px;
            text-decoration: none; font-weight: 600; display: flex; align-items: center; gap: 8px;
            transition: transform 0.2s;
        }
        .btn-print:hover { transform: translateY(-2px); box-shadow: 0 4px 10px rgba(0,51,32,0.3); }

        /* --- STATS CARDS --- */
        .card-container { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stats-card {
            background: white; padding: 20px; border-radius: 15px; box-shadow: 0 4px 10px rgba(0,0,0,0.05);
            display: flex; flex-direction: column; align-items: center; text-align: center;
            border-bottom: 5px solid #eee; transition: transform 0.3s ease;
        }
        .stats-card:hover { transform: translateY(-5px); }
        .stats-title { font-size: 0.9rem; color: #666; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 10px; font-weight: 600; }
        .stats-number { font-size: 1.8rem; font-weight: 700; color: #333; }
        .icon-large { font-size: 2rem; margin-bottom: 10px; }

        /* Stats Colors */
        .stats-card.orange { border-bottom-color: #fd7e14; }
        .stats-card.orange .stats-number, .stats-card.orange .icon-large { color: #fd7e14; }

        .stats-card.red { border-bottom-color: #dc3545; }
        .stats-card.red .stats-number, .stats-card.red .icon-large { color: #dc3545; }

        .stats-card.yellow { border-bottom-color: #ffc107; }
        .stats-card.yellow .stats-number, .stats-card.yellow .icon-large { color: #ffc107; }

        /* --- REPORT SECTIONS (Tables & Charts) --- */
        .section-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 25px; margin-bottom: 30px; }
        @media(max-width: 1000px) { .section-grid { grid-template-columns: 1fr; } }

        .report-card { background: white; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); overflow: hidden; }
        .report-header { 
            background: #003320; color: white; padding: 15px 20px; 
            font-weight: 600; display: flex; justify-content: space-between; align-items: center;
        }
        .report-content-padding { padding: 20px; } /* Added for chart padding */
        
        .table-container { padding: 0; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #f8f9fa; color: #555; padding: 12px 15px; text-align: left; font-size: 0.85rem; text-transform: uppercase; }
        td { padding: 12px 15px; border-bottom: 1px solid #eee; color: #444; font-size: 0.9rem; }
        tr:last-child td { border-bottom: none; }
        
        /* Badges */
        .badge { padding: 4px 10px; border-radius: 50px; font-size: 0.75rem; font-weight: 700; }
        .badge-green { background: #e6ffed; color: #28a745; border: 1px solid #b7eb8f; }
        .badge-red { background: #ffe6e6; color: #dc3545; border: 1px solid #ffccc7; }
        .badge-warning { background: #fff3cd; color: #856404; border: 1px solid #ffeeba; }

        /* Print specific styles */
        @media print {
            .sidebar, .btn-print { display: none; }
            .main-content { padding: 0; width: 100%; }
            .section-grid { grid-template-columns: 1fr; page-break-inside: avoid; }
            .report-card { break-inside: avoid; margin-bottom: 20px; } /* Ensure cards don't break across pages */
        }

    </style>
</head>
<body>

    <nav class="sidebar">
        <div class="sidebar-header">PharmaCare</div>
        <ul class="sidebar-nav">
            <li class="sidebar-nav-item"><a href="index.php" class="sidebar-nav-link"><i class="icon fas fa-tachometer-alt"></i><span>Dashboard</span></a></li>
            <li class="sidebar-nav-item"><a href="report.php" class="sidebar-nav-link active"><i class="icon fas fa-chart-bar"></i><span>Reports</span></a></li>
            <li class="sidebar-nav-item"><a href="patients.php" class="sidebar-nav-link"><i class="icon fas fa-users"></i><span>Patients</span></a></li>
            <li class="sidebar-nav-item"><a href="stock.php" class="sidebar-nav-link"><i class="icon fas fa-box-archive"></i><span>Stock</span></a></li>
            <li class="sidebar-nav-item"><a href="suppliers.php" class="sidebar-nav-link"><i class="icon fas fa-truck-fast"></i><span>Suppliers</span></a></li>
        </ul>
    </nav>

    <main class="main-content">
        <div class="header-flex">
            <h1 class="content-header">System Reports</h1>
            <a href="javascript:window.print()" class="btn-print"><i class="fas fa-print"></i> Print Report</a>
        </div>

        <div class="card-container">
            <div class="stats-card orange">
                <i class="icon-large fas fa-hourglass-half"></i>
                <div class="stats-title">Expiring Soon (30 Days)</div>
                <div class="stats-number"><?= $expiringSoonCount; ?> Items</div>
            </div>

            <div class="stats-card red">
                <i class="icon-large fas fa-biohazard"></i>
                <div class="stats-title">Expired Stock</div>
                <div class="stats-number"><?= $expiredCount; ?> Items</div>
            </div>

            <div class="stats-card yellow">
                <i class="icon-large fas fa-arrow-trend-down"></i>
                <div class="stats-title">Low Stock Alerts</div>
                <div class="stats-number"><?= $lowStockCount; ?> Items</div>
            </div>
        </div>

        <div class="section-grid">
            
            <div class="report-card">
                <div class="report-header">
                    <span><i class="fas fa-calendar-xmark"></i> Drugs Expiring Soon</span>
                </div>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Drug Name</th>
                                <th>Qty</th>
                                <th>Expiry Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($expiringList && $expiringList->num_rows > 0): ?>
                                <?php while($row = $expiringList->fetch_assoc()): ?>
                                    <tr>
                                        <td style="font-weight: 600; color: #d9534f;"><?= htmlspecialchars($row['drug_name']); ?></td>
                                        <td><?= $row['quantity']; ?></td>
                                        <td><?= $row['expiry_date']; ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="3" style="text-align:center; padding: 20px;">No immediate expiry risks.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="report-card">
                <div class="report-header">
                    <span><i class="fas fa-cart-arrow-down"></i> Reorder List (Low Stock)</span>
                </div>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Drug Name</th>
                                <th>Current Qty</th>
                                <th>Threshold</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($lowStockTableList && $lowStockTableList->num_rows > 0): ?>
                                <?php while($row = $lowStockTableList->fetch_assoc()): ?>
                                    <tr>
                                        <td style="font-weight: 600; color: #856404;"><?= htmlspecialchars($row['drug_name']); ?></td>
                                        <td><?= $row['quantity']; ?></td>
                                        <td><?= $row['low_stock_threshold']; ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="3" style="text-align:center; padding: 20px;">Stock levels are healthy.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <div class="section-grid">
            
            <div class="report-card">
                <div class="report-header">
                    <span><i class="fas fa-chart-bar"></i> Low Stock Overview</span>
                </div>
                <div class="report-content-padding">
                    <canvas id="lowStockChart"></canvas>
                </div>
            </div>

            <div class="report-card">
                <div class="report-header">
                    <span><i class="fas fa-boxes-stacked"></i> Top Available Stock</span>
                </div>
                <div class="report-content-padding">
                    <canvas id="availableStockChart"></canvas>
                </div>
            </div>

        </div>

    </main>

    <script>
        // Data passed from PHP for Low Stock Chart
        const lowStockLabels = <?= json_encode($lowStockChartLabels); ?>;
        const lowStockData = <?= json_encode($lowStockChartData); ?>;

        // Data passed from PHP for Available Stock Chart
        const availableStockLabels = <?= json_encode($availableStockChartLabels); ?>;
        const availableStockData = <?= json_encode($availableStockChartData); ?>;

        document.addEventListener('DOMContentLoaded', function() {
            // Low Stock Bar Chart
            const lowStockCtx = document.getElementById('lowStockChart').getContext('2d');
            new Chart(lowStockCtx, {
                type: 'bar',
                data: {
                    labels: lowStockLabels,
                    datasets: [{
                        label: 'Quantity in Stock',
                        data: lowStockData,
                        backgroundColor: 'rgba(255, 159, 64, 0.7)', // Orange/Yellow
                        borderColor: 'rgba(255, 159, 64, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'Quantity'
                            }
                        },
                        x: {
                            title: {
                                display: true,
                                text: 'Drug Name'
                            }
                        }
                    },
                    plugins: {
                        legend: {
                            display: false // No need for legend on single dataset
                        },
                        title: {
                            display: true,
                            text: 'Drugs Currently Low in Stock'
                        }
                    }
                }
            });

            // Available Stock Bar Chart
            const availableStockCtx = document.getElementById('availableStockChart').getContext('2d');
            new Chart(availableStockCtx, {
                type: 'bar',
                data: {
                    labels: availableStockLabels,
                    datasets: [{
                        label: 'Quantity in Stock',
                        data: availableStockData,
                        backgroundColor: 'rgba(75, 192, 192, 0.7)', // Teal
                        borderColor: 'rgba(75, 192, 192, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'Quantity'
                            }
                        },
                        x: {
                            title: {
                                display: true,
                                text: 'Drug Name'
                            }
                        }
                    },
                    plugins: {
                        legend: {
                            display: false // No need for legend on single dataset
                        },
                        title: {
                            display: true,
                            text: 'Highest Quantity Available Drugs'
                        }
                    }
                }
            });
        });
    </script>

</body>
</html>