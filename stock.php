<?php
// stock.php
include('dbconfig/config.php');

// --- PHP LOGIC ---

// 1. Handle Adding New Drug
if (isset($_POST['add_drug'])) {
    $drug_name = $conn->real_escape_string($_POST['drug_name']);
    $description = $conn->real_escape_string($_POST['description']);
    $quantity = (int)$_POST['quantity'];
    $low_stock_threshold = (int)$_POST['low_stock_threshold'];
    $expiry_date = $_POST['expiry_date'];
    $supplier_id = (int)$_POST['supplier_id'];

    $stmt = $conn->prepare("INSERT INTO stock (drug_name, description, quantity, low_stock_threshold, expiry_date, supplier_id) VALUES (?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("ssisss", $drug_name, $description, $quantity, $low_stock_threshold, $expiry_date, $supplier_id);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: stock.php?msg=added");
    exit();
}

// 2. Handle Updating Drug Quantity (Quick Update)
if (isset($_POST['update_quantity'])) {
    $drug_id = (int)$_POST['drug_id'];
    $new_quantity = (int)$_POST['new_quantity'];

    $stmt = $conn->prepare("UPDATE stock SET quantity=? WHERE drug_id=?");
    if ($stmt) {
        $stmt->bind_param("ii", $new_quantity, $drug_id);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: stock.php?msg=qty_updated");
    exit();
}

// 3. Handle Deleting Drug
if (isset($_GET['delete_drug_id'])) {
    $id_to_delete = (int)$_GET['delete_drug_id'];
    $stmt = $conn->prepare("DELETE FROM stock WHERE drug_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $id_to_delete);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: stock.php?msg=deleted");
    exit();
}

// 4. Handle Editing Drug Details
if (isset($_POST['edit_drug_save'])) {
    $edit_id = (int)$_POST['edit_drug_id'];
    $edit_name = $conn->real_escape_string($_POST['edit_name']);
    $edit_desc = $conn->real_escape_string($_POST['edit_desc']);
    $edit_thresh = (int)$_POST['edit_threshold'];
    $edit_expiry = $_POST['edit_expiry'];
    
    $stmt = $conn->prepare("UPDATE stock SET drug_name=?, description=?, low_stock_threshold=?, expiry_date=? WHERE drug_id=?");
    if($stmt){
        $stmt->bind_param("ssisi", $edit_name, $edit_desc, $edit_thresh, $edit_expiry, $edit_id);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: stock.php?msg=edited");
    exit();
}

// 5. Handle Marking Order as Received
if (isset($_GET['receive_order_id'])) {
    $order_id = (int)$_GET['receive_order_id'];
    // Fetch order details
    $order_query = $conn->prepare("SELECT drug_id, quantity_ordered FROM supplier_orders WHERE order_id = ?");
    $order_query->bind_param("i", $order_id);
    $order_query->execute();
    $order_result = $order_query->get_result();
    $order = $order_result->fetch_assoc();
    $order_query->close();

    if ($order && $order['drug_id'] && $order['quantity_ordered'] > 0) {
        $drug_id = $order['drug_id'];
        $quantity_to_add = $order['quantity_ordered'];
        // Update stock quantity
        $update_stock_stmt = $conn->prepare("UPDATE stock SET quantity = quantity + ? WHERE drug_id = ?");
        $update_stock_stmt->bind_param("ii", $quantity_to_add, $drug_id);
        if ($update_stock_stmt->execute()) {
            if ($update_stock_stmt->affected_rows > 0) {
                // Update order status
                $update_order_stmt = $conn->prepare("UPDATE supplier_orders SET status = 'Received' WHERE order_id = ?");
                $update_order_stmt->bind_param("i", $order_id);
                $update_order_stmt->execute();
                $update_order_stmt->close();
            }
        }
        $update_stock_stmt->close();
    }
    header("Location: stock.php?msg=received");
    exit();
}

// 6. Handle Cancelling Order (NEW)
if (isset($_GET['cancel_order_id'])) {
    $order_id = (int)$_GET['cancel_order_id'];
    $stmt = $conn->prepare("UPDATE supplier_orders SET status = 'Cancelled' WHERE order_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: stock.php?msg=cancelled");
    exit();
}

// 7. Handle Returning Order (NEW)
if (isset($_GET['return_order_id'])) {
    $order_id = (int)$_GET['return_order_id'];
    $stmt = $conn->prepare("UPDATE supplier_orders SET status = 'Returned' WHERE order_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: stock.php?msg=returned");
    exit();
}

// --- FETCH DATA ---
$stockResult = $conn->query("SELECT * FROM stock ORDER BY drug_name ASC");
$stockItems = ($stockResult && $stockResult->num_rows > 0) ? $stockResult->fetch_all(MYSQLI_ASSOC) : [];

$suppliersResult = $conn->query("SELECT supplier_id, supplier_name FROM suppliers ORDER BY supplier_name ASC");
$suppliers = ($suppliersResult && $suppliersResult->num_rows > 0) ? $suppliersResult->fetch_all(MYSQLI_ASSOC) : [];

$pendingOrdersResult = $conn->query("
    SELECT so.order_id, so.drug_id, so.quantity_ordered, so.expected_delivery_date, so.status, s.supplier_name, st.drug_name
    FROM supplier_orders so
    JOIN suppliers s ON so.supplier_id = s.supplier_id
    LEFT JOIN stock st ON so.drug_id = st.drug_id 
    WHERE so.status = 'Pending'
    ORDER BY so.expected_delivery_date ASC
");
$pendingOrders = ($pendingOrdersResult && $pendingOrdersResult->num_rows > 0) ? $pendingOrdersResult->fetch_all(MYSQLI_ASSOC) : [];

// --- STATS ---
$availableResult = $conn->query("SELECT SUM(quantity) AS total_units FROM stock");
$availableUnits = $availableResult->fetch_assoc()['total_units'] ?? 0;

$lowStockResult = $conn->query("SELECT COUNT(*) AS low_items FROM stock WHERE quantity <= low_stock_threshold");
$lowStockCount = $lowStockResult->fetch_assoc()['low_items'] ?? 0;

$incomingResult = $conn->query("SELECT COUNT(*) AS incoming_orders FROM supplier_orders WHERE status='Pending'");
$incomingCount = $incomingResult->fetch_assoc()['incoming_orders'] ?? 0;

$expiredResult = $conn->query("SELECT SUM(quantity) AS expired_units FROM stock WHERE expiry_date < CURDATE()");
$expiredUnits = $expiredResult->fetch_assoc()['expired_units'] ?? 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stock - PharmaCare</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        /* General Reset */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f4f6f8; display: flex; }

        /* --- SIDEBAR (Glassmorphism - UNTOUCHED) --- */
        .sidebar {
            width: 240px;
            background-color: #003320; /* Dark Green */
            padding: 20px;
            height: 100vh;
            flex-shrink: 0;
            background-image: linear-gradient(to bottom, #003320, #001a10);
            position: sticky; top: 0;
        }
        .sidebar-header {
            font-size: 1.5rem; font-weight: 700; color: #39FF14; /* Neon Green */
            margin-bottom: 30px; text-align: center; text-shadow: 0 0 10px rgba(57, 255, 20, 0.3);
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
            background: rgba(255, 255, 255, 0.15); transform: translateY(-2px); color: #ffffff;
        }
        .sidebar-nav-link.active {
            background: rgba(57, 255, 20, 0.15); border: 1px solid #39FF14;
            color: #ffffff; box-shadow: 0 0 15px rgba(57, 255, 20, 0.2);
        }
        .sidebar-nav-link.active .icon { color: #39FF14; filter: drop-shadow(0 0 5px #39FF14); }

        /* --- MAIN CONTENT --- */
        .main-content { flex-grow: 1; padding: 30px; overflow-y: auto; height: 100vh; }
        .content-header { font-size: 28px; margin-bottom: 25px; color: #333; font-weight: 600; }

        /* --- SUMMARY CARDS --- */
        .card-container {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px; margin-bottom: 30px;
        }
        .stats-card {
            background: white; padding: 20px; border-radius: 15px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.05);
            display: flex; flex-direction: column; align-items: center;
            text-align: center; border-bottom: 5px solid #eee; transition: transform 0.3s ease;
        }
        .stats-card:hover { transform: translateY(-5px); }
        .stats-title { font-size: 0.9rem; color: #666; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 10px; font-weight: 600; }
        .stats-number { font-size: 1.8rem; font-weight: 700; color: #333; }
        
        /* --- COLOR VARIANTS --- */
        .stats-card.green { border-bottom-color: #28a745; }
        .stats-card.green .stats-number { color: #28a745; }
        .stats-card.green .icon { color: #28a745; font-size: 2rem; margin-bottom: 10px; }

        .stats-card.yellow { border-bottom-color: #E3A419; }
        .stats-card.yellow .stats-number { color: #E3A419; }
        .stats-card.yellow .icon { color: #E3A419; font-size: 2rem; margin-bottom: 10px; }

        .stats-card.blue { border-bottom-color: #007bff; }
        .stats-card.blue .stats-number { color: #007bff; }
        .stats-card.blue .icon { color: #007bff; font-size: 2rem; margin-bottom: 10px; }

        .stats-card.red { border-bottom-color: #820000; }
        .stats-card.red .stats-number { color: #820000; }
        .stats-card.red .icon { color: #820000; font-size: 2rem; margin-bottom: 10px; }

        /* --- FORMS & CARDS --- */
        .section { margin-bottom: 30px; }
        .section-title { font-size: 1.3rem; margin-bottom: 15px; color: #003320; border-left: 5px solid #39FF14; padding-left: 10px; }
        
        .card { background: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        @media(max-width: 768px) { .form-grid { grid-template-columns: 1fr; } }

        input, select, textarea {
            width: 100%; padding: 12px; margin-top: 5px;
            border: 1px solid #ddd; border-radius: 8px; font-size: 1rem; transition: border-color 0.3s;
        }
        input:focus, select:focus, textarea:focus { border-color: #39FF14; outline: none; }
        label { font-weight: 500; color: #444; }

        /* --- TABLES --- */
        .table-container { overflow-x: auto; background: white; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); padding: 10px; }
        table { width: 100%; border-collapse: collapse; min-width: 800px; }
        th { background: #003320; color: #39FF14; padding: 15px; text-align: left; font-weight: 600; }
        td { padding: 12px 15px; border-bottom: 1px solid #eee; color: #444; vertical-align: middle; }
        tr:hover { background-color: #f9f9f9; }

        /* Badges */
        .badge { padding: 5px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: 700; }
        .badge-red { background: #ffe6e6; color: #dc3545; }
        .badge-green { background: #e6ffed; color: #28a745; }
        .badge-gray { background: #e2e3e5; color: #383d41; }

        /* Update form inside table */
        .update-form { display: flex; gap: 5px; align-items: center; }
        .update-form input { margin: 0; width: 70px; padding: 5px; text-align: center; }
        .update-form button { margin: 0; }

        /* Shared Button Styles (Base) */
        .btn {
            padding: 10px 20px; border: none; border-radius: 50px; cursor: pointer;
            font-weight: 600; color: white; transition: transform 0.2s; margin-top: 10px;
        }
        .btn:hover { transform: translateY(-2px); }
        
        .btn-primary { background: #28a745; width: 100%; }

        /* Table Buttons (Small) */
        .btn-sm { padding: 6px 12px; font-size: 0.85rem; margin: 0; border-radius: 8px; }
        
        /* Button Colors */
        .btn-info { background: #17a2b8; color: white; }
        .btn-danger { background: #dc3545; color: white; }
        .btn-warning { background: #ffc107; color: #333; }
        .btn-success { background: #28a745; color: white; }

        /* Flex container for action buttons */
        .action-buttons { display: flex; gap: 5px; flex-wrap: wrap; }
    </style>
</head>
<body>

    <nav class="sidebar">
        <div class="sidebar-header">PharmaCare</div>
        <ul class="sidebar-nav">
            <li class="sidebar-nav-item"><a href="index.php" class="sidebar-nav-link"><i class="icon fas fa-tachometer-alt"></i><span>Dashboard</span></a></li>
            <li class="sidebar-nav-item"><a href="report.php" class="sidebar-nav-link"><i class="icon fas fa-chart-bar"></i><span>Reports</span></a></li>
            <li class="sidebar-nav-item"><a href="patients.php" class="sidebar-nav-link"><i class="icon fas fa-users"></i><span>Patients</span></a></li>
            <li class="sidebar-nav-item"><a href="stock.php" class="sidebar-nav-link active"><i class="icon fas fa-box-archive"></i><span>Stock</span></a></li>
            <li class="sidebar-nav-item"><a href="suppliers.php" class="sidebar-nav-link"><i class="icon fas fa-truck-fast"></i><span>Suppliers</span></a></li>
        </ul>
    </nav>

    <main class="main-content">
        <h1 class="content-header">Stock Management</h1>

        <div class="card-container">
            <div class="stats-card green">
                <i class="icon fas fa-boxes-stacked"></i>
                <div class="stats-title">Available Stock</div>
                <div class="stats-number"><?= number_format($availableUnits); ?></div>
            </div>
            <div class="stats-card yellow">
                <i class="icon fas fa-exclamation-triangle"></i>
                <div class="stats-title">Low Stock Items</div>
                <div class="stats-number"><?= $lowStockCount; ?></div>
            </div>
            <div class="stats-card blue">
                <i class="icon fas fa-truck-fast"></i>
                <div class="stats-title">Incoming Orders</div>
                <div class="stats-number"><?= $incomingCount; ?></div>
            </div>
            <div class="stats-card red">
                <i class="icon fas fa-ban"></i>
                <div class="stats-title">Expired Stock</div>
                <div class="stats-number"><?= $expiredUnits; ?></div>
            </div>
        </div>

        <div class="section">
            <h2 class="section-title">Add New Drug</h2>
            <div class="card">
                <form method="POST">
                    <div class="form-grid">
                        <div><label for="drug_name">Drug Name</label><input type="text" id="drug_name" name="drug_name" placeholder="e.g. Paracetamol 500mg" required></div>
                        <div>
                            <label for="supplier_id">Supplier</label>
                            <select id="supplier_id" name="supplier_id" required>
                                <option value="">Select Supplier</option>
                                <?php foreach ($suppliers as $supplier): ?>
                                    <option value="<?= $supplier['supplier_id'] ?>"><?= htmlspecialchars($supplier['supplier_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div><label for="quantity">Quantity</label><input type="number" id="quantity" name="quantity" min="0" placeholder="0" required></div>
                        <div><label for="low_stock_threshold">Low Stock Threshold</label><input type="number" id="low_stock_threshold" name="low_stock_threshold" min="0" placeholder="e.g. 50" required></div>
                        <div><label for="expiry_date">Expiry Date</label><input type="date" id="expiry_date" name="expiry_date" required></div>
                        <div><label for="description">Description</label><input type="text" id="description" name="description" placeholder="Optional details..."></div>
                    </div>
                    <button type="submit" name="add_drug" class="btn btn-primary">Add Drug to Stock</button>
                </form>
            </div>
        </div>

        <div class="section">
            <h2 class="section-title">Current Inventory</h2>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th><th>Drug Name</th><th>Supplier</th><th>Qty</th><th>Expiry</th><th>Threshold</th><th>Status</th><th>Update Stock</th><th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stockItems as $item): ?>
                            <tr>
                                <td><?= $item['drug_id'] ?></td>
                                <td><strong><?= htmlspecialchars($item['drug_name']) ?></strong><br><small style="color:#888"><?= htmlspecialchars($item['description']) ?></small></td>
                                <td><?php $supName="Unknown"; foreach($suppliers as $s){if($s['supplier_id']==$item['supplier_id'])$supName=$s['supplier_name'];} echo htmlspecialchars($supName); ?></td>
                                <td><?= $item['quantity'] ?></td>
                                <td><?= $item['expiry_date'] ?></td>
                                <td><?= $item['low_stock_threshold'] ?></td>
                                <td>
                                    <?php if ($item['quantity'] <= $item['low_stock_threshold']): ?><span class="badge badge-red">Low Stock</span>
                                    <?php elseif ($item['expiry_date'] < date('Y-m-d')): ?><span class="badge badge-red">Expired</span>
                                    <?php else: ?><span class="badge badge-green">In Stock</span><?php endif; ?>
                                </td>
                                <td>
                                    <form method="POST" class="update-form">
                                        <input type="hidden" name="drug_id" value="<?= $item['drug_id'] ?>">
                                        <input type="number" name="new_quantity" value="<?= $item['quantity'] ?>" min="0">
                                        <button type="submit" name="update_quantity" class="btn btn-warning btn-sm"><i class="fas fa-save"></i></button>
                                    </form>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button type="button" class="btn btn-info btn-sm" onclick="openEditModal(this)"
                                            data-id="<?= $item['drug_id'] ?>"
                                            data-name="<?= htmlspecialchars($item['drug_name'], ENT_QUOTES) ?>"
                                            data-desc="<?= htmlspecialchars($item['description'], ENT_QUOTES) ?>"
                                            data-threshold="<?= $item['low_stock_threshold'] ?>"
                                            data-expiry="<?= $item['expiry_date'] ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button type="button" class="btn btn-danger btn-sm" onclick="confirmDelete(<?= $item['drug_id'] ?>)"><i class="fas fa-trash-alt"></i></button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="section">
            <h2 class="section-title">Incoming Supplier Orders</h2>
            <div class="table-container">
                <table>
                    <thead><tr><th>ID</th><th>Drug</th><th>Supplier</th><th>Qty Ordered</th><th>Exp. Delivery</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                        <?php if (!empty($pendingOrders)): ?>
                            <?php foreach ($pendingOrders as $order): ?>
                                <tr>
                                    <td>#<?= $order['order_id'] ?></td>
                                    <td><?= htmlspecialchars($order['drug_name'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($order['supplier_name']) ?></td>
                                    <td><?= $order['quantity_ordered'] ?></td>
                                    <td><?= $order['expected_delivery_date'] ?></td>
                                    <td><span class="badge badge-gray"><?= htmlspecialchars($order['status']) ?></span></td>
                                    <td>
                                        <div class="action-buttons">
                                            <button onclick="confirmReceive(<?= $order['order_id'] ?>)" class="btn btn-success btn-sm" title="Receive Stock"><i class="fas fa-check-circle"></i></button>
                                            <button onclick="confirmReturn(<?= $order['order_id'] ?>)" class="btn btn-warning btn-sm" title="Return Order"><i class="fas fa-undo"></i></button>
                                            <button onclick="confirmCancel(<?= $order['order_id'] ?>)" class="btn btn-danger btn-sm" title="Cancel Order"><i class="fas fa-times-circle"></i></button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="7" style="text-align: center; padding: 20px;">No pending orders.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <script>
        const urlParams = new URLSearchParams(window.location.search);
        const msg = urlParams.get('msg');
        if (msg) {
            let title = '', icon = 'success';
            switch(msg) {
                case 'added': title = 'Drug Added Successfully'; break;
                case 'qty_updated': title = 'Stock Quantity Updated'; break;
                case 'deleted': title = 'Drug Deleted'; icon = 'info'; break;
                case 'edited': title = 'Drug Details Updated'; break;
                case 'received': title = 'Order Received & Stock Updated'; break;
                case 'cancelled': title = 'Order Cancelled Successfully'; icon = 'warning'; break;
                case 'returned': title = 'Order Marked as Returned'; icon = 'info'; break;
            }
            if(title) {
                Swal.fire({ icon: icon, title: title, toast: true, position: 'top-end', showConfirmButton: false, timer: 3000, timerProgressBar: true });
                window.history.replaceState(null, null, window.location.pathname);
            }
        }

        function confirmReceive(orderId) {
            Swal.fire({
                title: 'Receive Order?', text: "This will add stock to your inventory.", icon: 'question', showCancelButton: true,
                confirmButtonColor: '#28a745', cancelButtonColor: '#d33', confirmButtonText: 'Yes, Receive it!'
            }).then((result) => { if (result.isConfirmed) window.location.href = 'stock.php?receive_order_id=' + orderId; })
        }

        function confirmCancel(orderId) {
            Swal.fire({
                title: 'Cancel Order?', text: "This will remove the order from the pending list.", icon: 'warning', showCancelButton: true,
                confirmButtonColor: '#dc3545', cancelButtonColor: '#6c757d', confirmButtonText: 'Yes, Cancel Order'
            }).then((result) => { if (result.isConfirmed) window.location.href = 'stock.php?cancel_order_id=' + orderId; })
        }

        function confirmReturn(orderId) {
            Swal.fire({
                title: 'Return Order?', text: "Mark this order as returned to supplier?", icon: 'info', showCancelButton: true,
                confirmButtonColor: '#ffc107', cancelButtonColor: '#6c757d', confirmButtonText: 'Yes, Return Order'
            }).then((result) => { if (result.isConfirmed) window.location.href = 'stock.php?return_order_id=' + orderId; })
        }

        function confirmDelete(drugId) {
            Swal.fire({
                title: 'Are you sure?', text: "This cannot be undone!", icon: 'warning', showCancelButton: true,
                confirmButtonColor: '#d33', cancelButtonColor: '#3085d6', confirmButtonText: 'Yes, delete it!'
            }).then((result) => { if (result.isConfirmed) window.location.href = 'stock.php?delete_drug_id=' + drugId; })
        }

        function openEditModal(button) {
            const id = button.getAttribute('data-id');
            const name = button.getAttribute('data-name');
            const desc = button.getAttribute('data-desc');
            const threshold = button.getAttribute('data-threshold');
            const expiry = button.getAttribute('data-expiry');

            Swal.fire({
                title: 'Edit Drug Details',
                html: `
                    <form id="editForm" action="stock.php" method="POST" style="text-align:left;">
                        <input type="hidden" name="edit_drug_id" value="${id}">
                        <label style="display:block;margin-top:10px;">Name</label><input type="text" name="edit_name" class="swal2-input" value="${name}" required style="width:80%;margin:5px auto;">
                        <label style="display:block;margin-top:10px;">Description</label><input type="text" name="edit_desc" class="swal2-input" value="${desc}" style="width:80%;margin:5px auto;">
                        <label style="display:block;margin-top:10px;">Low Stock Threshold</label><input type="number" name="edit_threshold" class="swal2-input" value="${threshold}" required style="width:80%;margin:5px auto;">
                        <label style="display:block;margin-top:10px;">Expiry Date</label><input type="date" name="edit_expiry" class="swal2-input" value="${expiry}" required style="width:80%;margin:5px auto;">
                        <input type="hidden" name="edit_drug_save" value="1">
                    </form>`,
                showCancelButton: true, confirmButtonText: 'Save Changes', confirmButtonColor: '#17a2b8',
                preConfirm: () => { document.getElementById('editForm').submit(); }
            });
        }
    </script>
</body>
</html>