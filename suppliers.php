<?php
// suppliers.php
include('dbconfig/config.php');

// --- PHP LOGIC HANDLERS ---

// Handle Adding New Supplier
if (isset($_POST['add_supplier'])) {
    $supplier_name = $conn->real_escape_string($_POST['supplier_name']);
    $location = $conn->real_escape_string($_POST['location']);
    $contact_person = $conn->real_escape_string($_POST['contact_person']);
    $phone = $conn->real_escape_string($_POST['phone']);

    $stmt = $conn->prepare("INSERT INTO suppliers (supplier_name, location, contact_person, phone) VALUES (?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("ssss", $supplier_name, $location, $contact_person, $phone);
        if ($stmt->execute()) {
            // Success
        } else {
            echo "<script>alert('Error adding supplier: " . $stmt->error . "');</script>";
        }
        $stmt->close();
    } else {
        echo "<script>alert('Database prepare error: " . $conn->error . "');</script>";
    }
    header("Location: suppliers.php");
    exit();
}

// Handle Adding New Order (UPDATED LOGIC)
if (isset($_POST['add_order'])) {
    $supplier_id = (int)$_POST['order_supplier_id'];
    // Get the manual drug name input
    $drug_name_input = trim($_POST['drug_name']);
    $quantity_ordered = (int)$_POST['quantity_ordered'];
    $expected_delivery_date = $_POST['expected_delivery_date'];

    if (!empty($drug_name_input)) {
        // 1. Check if drug exists in stock table to get its ID
        $drug_id = 0;
        $checkStmt = $conn->prepare("SELECT drug_id FROM stock WHERE drug_name = ? LIMIT 1");
        $checkStmt->bind_param("s", $drug_name_input);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        
        if ($row = $checkResult->fetch_assoc()) {
            $drug_id = $row['drug_id'];
        } else {
            // 2. If doesn't exist, insert into stock table first
            $insertStock = $conn->prepare("INSERT INTO stock (drug_name, quantity) VALUES (?, 0)"); // Defaulting qty to 0 until delivered
            $insertStock->bind_param("s", $drug_name_input);
            if ($insertStock->execute()) {
                $drug_id = $insertStock->insert_id;
            }
            $insertStock->close();
        }
        $checkStmt->close();

        // 3. Now create the order using the Drug ID
        if ($drug_id > 0) {
            $stmt = $conn->prepare("INSERT INTO supplier_orders (supplier_id, drug_id, quantity_ordered, expected_delivery_date, status) VALUES (?, ?, ?, ?, 'Pending')");
            if ($stmt) {
                $stmt->bind_param("iiis", $supplier_id, $drug_id, $quantity_ordered, $expected_delivery_date);
                if ($stmt->execute()) {
                    // Success
                } else {
                    echo "<script>alert('Error adding order: " . $stmt->error . "');</script>";
                }
                $stmt->close();
            }
        } else {
             echo "<script>alert('Error processing drug name.');</script>";
        }
    }

    header("Location: suppliers.php");
    exit();
}

// Fetch suppliers for dropdown
$suppliersResult = $conn->query("SELECT * FROM suppliers ORDER BY supplier_name ASC");
$suppliersList = [];
if ($suppliersResult && $suppliersResult->num_rows > 0) {
    $suppliersList = $suppliersResult->fetch_all(MYSQLI_ASSOC);
}

// Fetch pending orders for Table
$query = "
    SELECT s.supplier_id, s.supplier_name, s.location, s.contact_person, s.phone, so.order_id, so.quantity_ordered, so.expected_delivery_date, so.status, st.drug_name
    FROM suppliers s
    LEFT JOIN supplier_orders so ON s.supplier_id = so.supplier_id
    LEFT JOIN stock st ON so.drug_id = st.drug_id
    WHERE so.status = 'Pending' OR so.status IS NULL
    ORDER BY so.expected_delivery_date ASC, s.supplier_name ASC
";
$stmt = $conn->prepare($query);
$stmt->execute();
$result = $stmt->get_result();
$suppliers = $result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suppliers - PharmaCare</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        /* General Reset & Body */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #f4f6f8; display: flex; }

        /* --- SIDEBAR STYLES (Glassmorphism) --- */
        .sidebar {
            width: 240px;
            background-color: #003320; /* Dark Green Background */
            padding: 20px;
            height: 100vh;
            flex-shrink: 0;
            transition: width 0.3s ease;
            background-image: linear-gradient(to bottom, #003320, #001a10);
        }
        .sidebar-header {
            font-size: 1.5rem;
            font-weight: 700;
            color: #39FF14; /* Neon Green Logo */
            margin-bottom: 30px;
            text-align: center;
            text-shadow: 0 0 10px rgba(57, 255, 20, 0.3);
        }
        .sidebar-nav { list-style: none; padding: 0 10px; }
        .sidebar-nav-item { margin-bottom: 15px; }
        
        .sidebar-nav-link {
            display: flex; align-items: center; padding: 12px 20px;
            text-decoration: none; font-weight: 500; transition: all 0.3s ease;
            border-radius: 50px; /* Pill Shape */
            background: rgba(255, 255, 255, 0.05); 
            backdrop-filter: blur(5px); -webkit-backdrop-filter: blur(5px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-top: 1px solid rgba(255, 255, 255, 0.2);
            border-left: 1px solid rgba(255, 255, 255, 0.2);
            color: rgba(255, 255, 255, 0.8); 
        }
        .sidebar-nav-link .icon { width: 20px; margin-right: 15px; text-align: center; color: #39FF14; }
        .sidebar-nav-link:hover {
            background: rgba(255, 255, 255, 0.15); box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
            transform: translateY(-2px); color: #ffffff;
        }
        .sidebar-nav-link.active {
            background: rgba(57, 255, 20, 0.15); border: 1px solid #39FF14;
            color: #ffffff; box-shadow: 0 0 15px rgba(57, 255, 20, 0.2);
        }
        .sidebar-nav-link.active .icon { color: #39FF14; filter: drop-shadow(0 0 5px #39FF14); }

        /* --- MAIN CONTENT STYLES --- */
        .main-content {
            margin-left: 0;
            flex-grow: 1;
            padding: 20px;
            min-height: 100vh;
            background: #f4f6f8;
            overflow-y: auto;
        }
        .content-header { font-size: 28px; margin-bottom: 20px; color: #333; }

        /* --- GRID LAYOUT --- */
        .top-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            margin-bottom: 25px;
        }
        .card {
            background: white; padding: 20px; border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
        }
        .card h3 { margin-bottom: 15px; color: #003320; border-bottom: 2px solid #f0f0f0; padding-bottom: 10px; }

        /* --- FORM STYLES --- */
        input, select {
            width: 100%; padding: 10px; margin: 8px 0 15px 0;
            border: 1px solid #ddd; border-radius: 6px; outline: none;
            transition: border 0.3s;
        }
        input:focus, select:focus { border-color: #39FF14; }
        label { font-weight: bold; font-size: 0.9rem; color: #555; }
        
        .btn {
            width: 100%; padding: 12px; border: none; border-radius: 50px;
            cursor: pointer; color: #fff; font-weight: bold; font-size: 1rem;
            transition: transform 0.2s;
        }
        .btn:hover { transform: translateY(-2px); }
        .btn-primary { background: #28a745; }
        .btn-success { background: #28a745; }
        .btn-google { background: #28a745; width: auto; display: inline-block; padding: 10px 20px; text-decoration: none; border-radius: 6px; margin-bottom: 15px; }

        /* --- TABLE STYLES --- */
        .table-container { overflow-x: auto; background: white; padding: 20px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        table { width: 100%; border-collapse: collapse; }
        th {
            background: #003320;
            color: #39FF14;
            padding: 15px; text-align: left;
        }
        td { padding: 12px 15px; border-bottom: 1px solid #eee; color: #333; }
        tr:hover { background: #f9f9f9; }

        .badge { padding: 5px 10px; border-radius: 12px; font-size: 0.8rem; font-weight: bold; }
        .badge-gray { background: #e2e3e5; color: #383d41; }
        .badge-blue { background: #cce5ff; color: #004085; }
        .badge-green { background: #d4edda; color: #155724; }

    </style>
</head>
<body>

    <nav class="sidebar">
        <div class="sidebar-header">PharmaCare</div>
        <ul class="sidebar-nav">
            <li class="sidebar-nav-item"><a href="index.php" class="sidebar-nav-link"><i class="icon fas fa-tachometer-alt"></i><span>Dashboard</span></a></li>
            <li class="sidebar-nav-item"><a href="report.php" class="sidebar-nav-link"><i class="icon fas fa-chart-bar"></i><span>Reports</span></a></li>
            <li class="sidebar-nav-item"><a href="patients.php" class="sidebar-nav-link"><i class="icon fas fa-users"></i><span>Patients</span></a></li>
            <li class="sidebar-nav-item"><a href="stock.php" class="sidebar-nav-link"><i class="icon fas fa-box-archive"></i><span>Stock</span></a></li>
            <li class="sidebar-nav-item"><a href="suppliers.php" class="sidebar-nav-link active"><i class="icon fas fa-truck-fast"></i><span>Suppliers</span></a></li>
        </ul>
    </nav>

    <main class="main-content">
        <h1 class="content-header">Suppliers Management</h1>

        <div class="top-grid">
            
            <!-- Add Supplier Card -->
            <div class="card">
                <h3><i class="fas fa-user-plus"></i> Add New Supplier</h3>
                <form method="POST">
                    <label>Supplier Name</label>
                    <input type="text" name="supplier_name" placeholder="e.g. MedSource Ltd" required>
                    
                    <label>Location</label>
                    <input type="text" name="location" placeholder="e.g. Nairobi" required>
                    
                    <label>Contact Person</label>
                    <input type="text" name="contact_person" placeholder="e.g. John Doe" required>
                    
                    <label>Phone</label>
                    <input type="text" name="phone" placeholder="e.g. 0712..." required>
                    
                    <button type="submit" name="add_supplier" class="btn btn-primary">Add Supplier</button>
                </form>
            </div>

            <!-- Place New Order Card (UPDATED) -->
            <div class="card">
                <h3><i class="fas fa-cart-plus"></i> Place New Order</h3>
                <form method="POST">
                    <label>Select Supplier</label>
                    <select name="order_supplier_id" required>
                        <option value="">-- Choose Supplier --</option>
                        <?php foreach ($suppliersList as $supplier): ?>
                            <option value="<?= $supplier['supplier_id'] ?>"><?= htmlspecialchars($supplier['supplier_name']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <!-- CHANGED FROM DROPDOWN TO TEXT INPUT -->
                    <label>Drug Name</label>
                    <input type="text" name="drug_name" placeholder="Enter Drug Name" required>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                        <div>
                            <label>Quantity</label>
                            <input type="number" name="quantity_ordered" min="1" required>
                        </div>
                        <div>
                            <label>Expected Date</label>
                            <input type="date" name="expected_delivery_date" required>
                        </div>
                    </div>

                    <button type="submit" name="add_order" class="btn btn-success">Place Order</button>
                </form>
            </div>
        </div>

        <a href="https://www.google.com/search?q=quality+drug+suppliers" target="_blank" class="btn btn-google">
            <i class="fab fa-google"></i> Find Quality Suppliers Online
        </a>

        <div class="table-container" style="margin-top: 20px;">
            <h3 style="margin-bottom: 15px; color: #333;">Pending Orders</h3>
            <table>
                <thead>
                    <tr>
                        <th>Supplier</th>
                        <th>Location</th>
                        <th>Contact</th>
                        <th>Phone</th>
                        <th>Drug</th>
                        <th>Qty</th>
                        <th>Delivery Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($suppliers): ?>
                        <?php foreach ($suppliers as $sup): ?>
                            <tr>
                                <td><?= htmlspecialchars($sup['supplier_name']); ?></td>
                                <td><?= htmlspecialchars($sup['location']); ?></td>
                                <td><?= htmlspecialchars($sup['contact_person']); ?></td>
                                <td><?= htmlspecialchars($sup['phone']); ?></td>
                                <td><?= htmlspecialchars($sup['drug_name'] ?? 'N/A'); ?></td>
                                <td><?= $sup['quantity_ordered'] ?? '-'; ?></td>
                                <td><?= $sup['expected_delivery_date'] ?? '-'; ?></td>
                                <td>
                                    <?php
                                    $status = $sup['status'] ?? 'N/A';
                                    $badgeClass = 'badge-gray';
                                    if ($status === 'Pending') $badgeClass = 'badge-gray';
                                    elseif ($status === 'Shipped') $badgeClass = 'badge-blue';
                                    elseif ($status === 'Received') $badgeClass = 'badge-green';
                                    ?>
                                    <span class="badge <?= $badgeClass; ?>"><?= htmlspecialchars($status); ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="8" style="text-align:center;">No pending orders found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </main>

</body>
</html>