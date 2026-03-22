<?php
session_start(); // 1. Start Session to handle alerts across reloads
include('dbconfig/config.php');

// --- HELPER FUNCTION FOR ALERTS ---
function setAlert($title, $text, $icon) {
    $_SESSION['alert'] = [
        'title' => $title,
        'text' => $text,
        'icon' => $icon
    ];
}

// --- 1. DELETE PATIENT LOGIC ---
if (isset($_POST['delete_patient'])) {
    $p_id = (int)$_POST['delete_patient_id'];

    // A. Delete physical prescription files
    $stmtFiles = $conn->prepare("SELECT file_path FROM prescriptions WHERE patient_id = ?");
    if ($stmtFiles) {
        $stmtFiles->bind_param("i", $p_id);
        $stmtFiles->execute();
        $resFiles = $stmtFiles->get_result();
        while ($rowFile = $resFiles->fetch_assoc()) {
            if (file_exists($rowFile['file_path'])) {
                unlink($rowFile['file_path']);
            }
        }
        $stmtFiles->close();
    }

    // B. Delete DB records
    $conn->query("DELETE FROM prescriptions WHERE patient_id = $p_id");
    
    $stmtDelPat = $conn->prepare("DELETE FROM patients WHERE id = ?");
    if ($stmtDelPat) {
        $stmtDelPat->bind_param("i", $p_id);
        if ($stmtDelPat->execute()) {
            setAlert("Deleted!", "Patient and records deleted successfully.", "success");
        } else {
            setAlert("Error!", "Could not delete patient.", "error");
        }
        $stmtDelPat->close();
    }
    header("Location: patients.php");
    exit();
}

// --- 2. UPDATE PATIENT LOGIC ---
if (isset($_POST['update_patient'])) {
    $p_id = (int)$_POST['edit_patient_id'];
    $name = $conn->real_escape_string($_POST['edit_name']);
    $age = (int)$_POST['edit_age'];
    $gender = $conn->real_escape_string($_POST['edit_gender']);
    $contact = $conn->real_escape_string($_POST['edit_contact']);

    $stmt = $conn->prepare("UPDATE patients SET name=?, age=?, gender=?, contact=? WHERE id=?");
    if ($stmt) {
        $stmt->bind_param("sissi", $name, $age, $gender, $contact, $p_id);
        if ($stmt->execute()) {
            setAlert("Updated!", "Patient details updated successfully.", "success");
        } else {
            setAlert("Error!", "Failed to update details.", "error");
        }
        $stmt->close();
    }
    header("Location: patients.php");
    exit();
}

// --- 3. DELETE PRESCRIPTION LOGIC ---
if (isset($_POST['delete_prescription'])) {
    $pres_id = (int)$_POST['pres_id'];
    $stmt = $conn->prepare("SELECT file_path FROM prescriptions WHERE id = ?");
    $stmt->bind_param("i", $pres_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        if (file_exists($row['file_path'])) unlink($row['file_path']);
    }
    $stmt->close();

    $delStmt = $conn->prepare("DELETE FROM prescriptions WHERE id = ?");
    $delStmt->bind_param("i", $pres_id);
    if ($delStmt->execute()) {
        setAlert("File Deleted", "Prescription file removed.", "success");
    } else {
        setAlert("Error", "Could not remove file from database.", "error");
    }
    $delStmt->close();
    header("Location: patients.php");
    exit();
}

// --- 4. UPLOAD PRESCRIPTION LOGIC ---
if (isset($_POST['upload_prescription'])) {
    $patient_id = (int)$_POST['patient_id'];
    $file = $_FILES['prescription'];

    if ($file['error'] == 0) {
        if (!is_dir('uploads')) mkdir('uploads', 0777, true);
        $filename = "uploads/" . time() . "_" . basename($file['name']);
        if (move_uploaded_file($file["tmp_name"], $filename)) {
            $stmt = $conn->prepare("INSERT INTO prescriptions (patient_id, file_name, file_path) VALUES (?, ?, ?)");
            $stmt->bind_param("iss", $patient_id, $file['name'], $filename);
            if ($stmt->execute()) {
                setAlert("Uploaded!", "Prescription uploaded successfully.", "success");
            } else {
                setAlert("Error!", "Database error.", "error");
            }
            $stmt->close();
        } else {
            setAlert("Error!", "Failed to move uploaded file.", "error");
        }
    } else {
        setAlert("Error!", "File upload error.", "error");
    }
    header("Location: patients.php");
    exit();
}

// --- 5. ADD PATIENT LOGIC ---
if (isset($_POST['add_patient'])) {
    $name = $conn->real_escape_string($_POST['name']);
    $age = (int)$_POST['age'];
    $gender = $conn->real_escape_string($_POST['gender']);
    $contact = $conn->real_escape_string($_POST['contact']);

    $stmt = $conn->prepare("INSERT INTO patients (name, age, gender, contact) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("siss", $name, $age, $gender, $contact);
    if ($stmt->execute()) {
        setAlert("Success!", "New patient added successfully.", "success");
    } else {
        setAlert("Error!", "Could not add patient.", "error");
    }
    $stmt->close();
    header("Location: patients.php");
    exit();
}

// --- FETCH DATA ---
$patients = $conn->query("
    SELECT p.id, p.name, p.age, p.gender, p.contact, p.created_at,
    GROUP_CONCAT(CONCAT(pr.id, '|', pr.file_name, '|', pr.file_path, '|', pr.upload_date) ORDER BY pr.upload_date DESC SEPARATOR '|||') AS prescriptions_data
    FROM patients p
    LEFT JOIN prescriptions pr ON p.id = pr.patient_id
    GROUP BY p.id ORDER BY p.id DESC
");

$patients_with_prescriptions = [];
if ($patients && $patients->num_rows > 0) {
    while ($row = $patients->fetch_assoc()) {
        $prescriptions_list = [];
        if (!empty($row['prescriptions_data'])) {
            $prescriptions_raw = explode('|||', $row['prescriptions_data']);
            foreach ($prescriptions_raw as $prescription_raw) {
                if (!empty($prescription_raw)) {
                    $pres_parts = explode('|', $prescription_raw, 4);
                    if (count($pres_parts) == 4) {
                        $prescriptions_list[] = [
                            'id' => $pres_parts[0],
                            'file_name' => $pres_parts[1],
                            'file_path' => $pres_parts[2],
                            'upload_date' => $pres_parts[3]
                        ];
                    }
                }
            }
        }
        $row['prescriptions'] = $prescriptions_list;
        $patients_with_prescriptions[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Patients - PharmaCare</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        /* General Reset */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f4f6f8; display: flex; }

        /* --- SIDEBAR --- */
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
        .sidebar-nav-link .icon { width: 20px; margin-right: 15px; text-align: center; color: #39FF14; }
        .sidebar-nav-link.active .icon { color: #39FF14; filter: drop-shadow(0 0 5px #39FF14); }

        /* --- MAIN CONTENT --- */
        .main-content { flex-grow: 1; padding: 30px; overflow-y: auto; height: 100vh; }
        .content-header { font-size: 28px; margin-bottom: 25px; color: #333; font-weight: 600; }

        .top-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 25px; margin-bottom: 30px; }
        @media(max-width: 768px) { .top-grid { grid-template-columns: 1fr; } }

        .card { background: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .card h3 { margin-bottom: 20px; color: #003320; border-bottom: 2px solid #f0f0f0; padding-bottom: 10px; }

        input, select {
            width: 100%; padding: 12px; margin-bottom: 15px;
            border: 1px solid #ddd; border-radius: 8px;
            font-size: 1rem; transition: border-color 0.3s;
        }
        input:focus, select:focus { border-color: #39FF14; outline: none; }

        .btn {
            width: 100%; padding: 12px; border: none; border-radius: 50px;
            cursor: pointer; color: #fff; font-weight: bold; font-size: 1rem; transition: transform 0.2s;
        }
        .btn:hover { transform: translateY(-2px); }
        .btn-add { background: #28a745; }
        .btn-upload { background: #28a745; }
        
        /* Actions & Table */
        .btn-action { border: none; cursor: pointer; padding: 8px 12px; border-radius: 6px; color: white; margin-right: 5px; }
        .btn-edit { background-color: #007bff; }
        .btn-delete { background-color: #dc3545; }

        .btn-icon-delete {
            background: none; border: none; color: #dc3545; cursor: pointer;
            padding: 5px; font-size: 1.1rem; margin-left: 10px; transition: color 0.2s;
        }
        .btn-icon-delete:hover { color: #a71d2a; transform: scale(1.1); }

        /* Frosted Glass Email Button */
        .btn-email {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            color: #000000; /* Black icon */
            background: rgba(255, 255, 255, 0.3); /* Semi-transparent background */
            backdrop-filter: blur(8px); /* The frosted glass effect */
            -webkit-backdrop-filter: blur(8px); /* Safari support */
            border: 1px solid rgba(0, 0, 0, 0.1); /* Subtle border */
            border-radius: 15px; /* Rounded edges */
            padding: 8px 12px;
            margin-right: 5px;
            transition: all 0.3s ease;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }

        .btn-email:hover {
            background: rgba(0, 0, 0, 0.1); /* Slightly darker on hover */
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
            color: #000;
        }

        .table-container { overflow-x: auto; background: white; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); padding: 10px; }
        table { width: 100%; border-collapse: collapse; min-width: 800px; }
        th { background: #003320; color: #39FF14; padding: 15px; text-align: left; font-weight: 600; }
        td { padding: 12px 15px; border-bottom: 1px solid #eee; color: #444; vertical-align: top; }
        tr:hover { background-color: #f9f9f9; }

        .prescription-list .prescription-item {
            display: flex; align-items: center; justify-content: space-between;
            background: #f9f9f9; padding: 8px; margin-bottom: 5px; border-radius: 6px; border: 1px solid #eee;
        }
        .pres-info { display: flex; flex-direction: column; }
        .prescription-list a { color: #003320; text-decoration: none; font-weight: 600; }
        .prescription-list a:hover { color: #28a745; text-decoration: underline; }

        /* Modal */
        .modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); backdrop-filter: blur(3px); }
        .modal-content { background-color: #fefefe; margin: 10% auto; padding: 25px; border: 1px solid #888; width: 90%; max-width: 500px; border-radius: 12px; animation: slideDown 0.3s ease; }
        @keyframes slideDown { from {margin-top: -50px; opacity: 0;} to {margin-top: 10%; opacity: 1;} }
        .close { color: #aaa; float: right; font-size: 28px; font-weight: bold; cursor: pointer; }
    </style>
</head>

<body>
    <nav class="sidebar">
        <div class="sidebar-header">PharmaCare</div>
        <ul class="sidebar-nav">
            <li class="sidebar-nav-item"><a href="index.php" class="sidebar-nav-link"><i class="icon fas fa-tachometer-alt"></i><span>Dashboard</span></a></li>
            <li class="sidebar-nav-item"><a href="report.php" class="sidebar-nav-link"><i class="icon fas fa-chart-bar"></i><span>Reports</span></a></li>
            <li class="sidebar-nav-item"><a href="patients.php" class="sidebar-nav-link active"><i class="icon fas fa-users"></i><span>Patients</span></a></li>
            <li class="sidebar-nav-item"><a href="stock.php" class="sidebar-nav-link"><i class="icon fas fa-box-archive"></i><span>Stock</span></a></li>
            <li class="sidebar-nav-item"><a href="suppliers.php" class="sidebar-nav-link"><i class="icon fas fa-truck-fast"></i><span>Suppliers</span></a></li>
        </ul>
    </nav>

    <main class="main-content">
        <h1 class="content-header">Patients Management</h1>

        <div class="top-grid">
            <div class="card">
                <h3><i class="fas fa-user-plus"></i> Add Patient</h3>
                <form method="POST">
                    <input type="text" name="name" placeholder="Full Name" required>
                    <input type="number" name="age" placeholder="Age" required>
                    <select name="gender" required>
                        <option disabled selected>Select Gender</option>
                        <option value="Male">Male</option>
                        <option value="Female">Female</option>
                        <option value="Other">Other</option>
                    </select>
                    <input type="text" name="contact" placeholder="Contact Number" required>
                    <button type="submit" name="add_patient" class="btn btn-add">Add Patient</button>
                </form>
            </div>

            <div class="card">
                <h3><i class="fas fa-file-upload"></i> Upload Prescription</h3>
                <form method="POST" enctype="multipart/form-data">
                    <select name="patient_id" required>
                        <option disabled selected>Select Patient</option>
                        <?php foreach ($patients_with_prescriptions as $p): ?>
                            <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="file" name="prescription" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" required style="padding: 9px;">
                    <button type="submit" name="upload_prescription" class="btn btn-upload">Upload File</button>
                </form>
            </div>
        </div>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Name</th>
                        <th>Age</th>
                        <th>Gender</th>
                        <th>Contact</th>
                        <th>Prescription(s)</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
    <?php foreach ($patients_with_prescriptions as $row): ?>
        
        <?php 
            $subject = "Patient Details: " . $row['name'];
            $body = "Patient Information:\n\n";
            $body .= "Name: " . $row['name'] . "\n";
            $body .= "Age: " . $row['age'] . "\n";
            $body .= "Gender: " . $row['gender'] . "\n";
            $body .= "Contact: " . $row['contact'] . "\n";
            
            // FIX: Use a Direct Gmail URL instead of 'mailto:'
            // view=cm (Compose Mode), fs=1 (FullScreen), su=Subject, body=Body
            $gmail_link = "https://mail.google.com/mail/?view=cm&fs=1&su=" . rawurlencode($subject) . "&body=" . rawurlencode($body);
        ?>

        <tr>
            <td><?= $row['id'] ?></td>
            <td><strong><?= htmlspecialchars($row['name']) ?></strong></td>
            <td><?= $row['age'] ?></td>
            <td><?= htmlspecialchars($row['gender']) ?></td>
            <td><?= htmlspecialchars($row['contact']) ?></td>
            <td>
                <?php if (!empty($row['prescriptions'])): ?>
                    <div class="prescription-list">
                        <?php foreach ($row['prescriptions'] as $pres): ?>
                            <div class="prescription-item">
                                <div class="pres-info">
                                    <a href="<?= htmlspecialchars($pres['file_path']) ?>" target="_blank" title="<?= htmlspecialchars($pres['file_name']) ?>">
                                        <i class="fas fa-file-alt" style="margin-right:5px;"></i><?= htmlspecialchars($pres['file_name']) ?>
                                    </a>
                                    <small style="color: #999; font-size: 0.8rem;">
                                        <?= date('M j, Y', strtotime($pres['upload_date'])) ?>
                                    </small>
                                </div>
                                <form method="POST" class="delete-form">
                                    <input type="hidden" name="pres_id" value="<?= $pres['id']; ?>">
                                    <input type="hidden" name="delete_prescription" value="1">
                                    <button type="button" class="btn-icon-delete" onclick="confirmDelete(this.form, 'Are you sure you want to delete this file?')">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <span style="color: #aaa; font-style: italic;">No files</span>
                <?php endif; ?>
            </td>
            <td style="min-width: 160px;">
                <div style="display: flex; align-items: center; gap: 5px;">
                    
                    <a href="<?= $gmail_link ?>" target="_blank" class="btn-email" title="Send via Gmail">
                        <i class="fas fa-paper-plane"></i>
                    </a>

                    <button type="button" class="btn-action btn-edit" 
                            onclick="openEditModal(<?= $row['id'] ?>, '<?= addslashes($row['name']) ?>', <?= $row['age'] ?>, '<?= $row['gender'] ?>', '<?= addslashes($row['contact']) ?>')">
                        <i class="fas fa-edit"></i>
                    </button>

                    <form method="POST" class="delete-form" style="display:inline;">
                        <input type="hidden" name="delete_patient_id" value="<?= $row['id'] ?>">
                        <input type="hidden" name="delete_patient" value="1">
                        <button type="button" class="btn-action btn-delete" onclick="confirmDelete(this.form, 'This will delete the patient and all their prescriptions!')">
                            <i class="fas fa-trash"></i>
                        </button>
                    </form>
                </div>
            </td>
        </tr>
    <?php endforeach; ?>
</tbody>
            </table>
        </div>
    </main>

    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeEditModal()">&times;</span>
            <h3 style="color: #003320; margin-bottom: 20px; border-bottom: 2px solid #eee; padding-bottom: 10px;">Edit Patient Details</h3>
            <form method="POST">
                <input type="hidden" id="edit_patient_id" name="edit_patient_id">
                <label>Name</label>
                <input type="text" id="edit_name" name="edit_name" required>
                <label>Age</label>
                <input type="number" id="edit_age" name="edit_age" required>
                <label>Gender</label>
                <select id="edit_gender" name="edit_gender" required>
                    <option value="Male">Male</option>
                    <option value="Female">Female</option>
                    <option value="Other">Other</option>
                </select>
                <label>Contact</label>
                <input type="text" id="edit_contact" name="edit_contact" required>
                <button type="submit" name="update_patient" class="btn btn-add" style="margin-top: 10px;">Update Details</button>
            </form>
        </div>
    </div>

    <script>
        // 1. Handle Success/Error Alerts from PHP Session
        document.addEventListener('DOMContentLoaded', function() {
            <?php if (isset($_SESSION['alert'])): ?>
                Swal.fire({
                    icon: '<?= $_SESSION['alert']['icon'] ?>',
                    title: '<?= $_SESSION['alert']['title'] ?>',
                    text: '<?= $_SESSION['alert']['text'] ?>',
                    confirmButtonColor: '#003320'
                });
                <?php unset($_SESSION['alert']); ?>
            <?php endif; ?>
        });

        // 2. Modern Delete Confirmation
        function confirmDelete(form, message) {
            Swal.fire({
                title: 'Are you sure?',
                text: message,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#003320',
                confirmButtonText: 'Yes, delete it!'
            }).then((result) => {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        }

        // 3. Modal Logic
        var modal = document.getElementById("editModal");
        function openEditModal(id, name, age, gender, contact) {
            document.getElementById("edit_patient_id").value = id;
            document.getElementById("edit_name").value = name;
            document.getElementById("edit_age").value = age;
            document.getElementById("edit_gender").value = gender;
            document.getElementById("edit_contact").value = contact;
            modal.style.display = "block";
        }
        function closeEditModal() { modal.style.display = "none"; }
        window.onclick = function(event) {
            if (event.target == modal) { modal.style.display = "none"; }
        }
    </script>

</body>
</html>