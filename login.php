<?php
session_start();

// DATABASE CONNECTION CONFIGURATION
$servername = "localhost";
$db_username = "root";
$db_password = "";
$dbname = "pharmacare"; 

// Create connection
$conn = new mysqli($servername, $db_username, $db_password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// CHECK IF FORM IS SUBMITTED
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // Sanitize input
    $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'];

    // PREPARE SQL STATEMENT
    $stmt = $conn->prepare("SELECT id, username, password FROM users WHERE email = ?");
    
    if ($stmt) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();
        
        if ($stmt->num_rows > 0) {
            $stmt->bind_result($id, $username, $hashed_password);
            $stmt->fetch();

            // VERIFY PASSWORD
            if (password_verify($password, $hashed_password)) {
                
                // SECURITY: Prevent Session Fixation
                session_regenerate_id(true);

                // SUCCESS: Create Session Variables
                $_SESSION['loggedin'] = true;
                $_SESSION['id'] = $id;
                $_SESSION['username'] = $username;
                $_SESSION['email'] = $email;

                // IMPORTANT: Force session to write to disk BEFORE redirecting
                // This fixes the issue where the dashboard thinks you aren't logged in
                session_write_close();

                // Redirect to Dashboard
                header("Location: index.php");
                exit();

            } else {
                echo "<script>alert('Invalid Password. Please try again.'); window.location.href='login.php';</script>";
            }
        } else {
            echo "<script>alert('No account found with that email.'); window.location.href='login.php';</script>";
        }

        $stmt->close();
    } else {
        echo "Error preparing statement: " . $conn->error;
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pharmacare Login</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Outfit', sans-serif; }

        body {
            /* Ensure 'lush.jpg' is in the same folder */
            background: url('lush.jpg') no-repeat center center/cover;
            height: 100vh;
            display: flex;
            justify-content: flex-end;
            align-items: center;
            position: relative;
            overflow: hidden;
        }

        body::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0, 0, 0, 0.3); z-index: 0;
        }

        .logo {
            position: absolute; left: 5vw; top: 50%; transform: translateY(-50%); z-index: 1;
        }
        .logo img { width: 500px; height: auto; filter: drop-shadow(0 5px 15px rgba(0,0,0,0.4)); }

        .container { position: relative; z-index: 1; height: 100vh; }

        .glass-card {
            height: 100%; width: 500px;
            background: rgba(255, 255, 255, 0.1); 
            backdrop-filter: blur(30px); -webkit-backdrop-filter: blur(30px);
            border-left: 1px solid rgba(255, 255, 255, 0.2);
            padding: 0 50px; display: flex; flex-direction: column; justify-content: center;
            box-shadow: -10px 0 50px rgba(0, 0, 0, 0.5); color: #fff; position: relative;
        }

        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 40px; width: 100%; }
        .header h1 { font-size: 42px; font-weight: 400; letter-spacing: -1px; }
        .header .signup-link { text-decoration: none; color: #fff; font-size: 16px; font-weight: 500; opacity: 0.8; transition: opacity 0.3s; }
        .header .signup-link:hover { opacity: 1; }

        .brand-pill {
            position: absolute; top: 40px; right: 40px;
            background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.2);
            padding: 8px 16px; border-radius: 30px; font-size: 12px;
            display: flex; align-items: center; gap: 8px; color: white; backdrop-filter: blur(5px);
        }

        form { width: 100%; }
        .input-group { position: relative; margin-bottom: 25px; }
        .input-group input {
            width: 100%; background: rgba(255, 255, 255, 0.85); border: none;
            padding: 20px 20px 20px 55px; border-radius: 12px; font-size: 16px;
            color: #1a1a1a; outline: none; transition: all 0.3s;
        }
        .input-group input:focus { background: #ffffff; box-shadow: 0 0 15px rgba(255,255,255,0.2); }
        .input-group i { position: absolute; left: 22px; top: 50%; transform: translateY(-50%); color: #444; font-size: 18px; }

        .forgot-btn {
            position: absolute; right: 10px; top: 10px; bottom: 10px;
            background: #fff; border: none; border-radius: 8px; padding: 0 15px;
            font-size: 13px; font-weight: 600; color: #0b2522; cursor: pointer; transition: background 0.2s;
        }
        .forgot-btn:hover { background: #f0f0f0; }

        .disclaimer { font-size: 13px; line-height: 1.6; margin-top: 40px; opacity: 0.6; color: #e0e0e0; max-width: 80%; }

        .action-btn {
            width: 70px; height: 70px; background: #0b2522; border-radius: 50%;
            display: flex; align-items: center; justify-content: center; color: white;
            border: 1px solid rgba(255,255,255,0.1); cursor: pointer; position: absolute;
            right: 50px; bottom: 50px; transition: transform 0.2s ease, background 0.2s;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2); font-size: 24px;
        }
        .action-btn:hover { transform: scale(1.1); background: #000; }
    </style>
</head>
<body>

    <div class="logo">
        <img src="logo.png" alt="Pharmacare Logo">
    </div>

    <div class="container">
        <div class="glass-card">
            <div class="brand-pill">
                <i class="fa-solid fa-prescription-bottle-medical"></i> Pharmacare
            </div>

            <div class="header">
                <h1>Log in</h1>
                <a href="registration.php" class="signup-link">Sign up</a>
            </div>

            <form action="login.php" method="POST">
                <div class="input-group">
                    <i class="fa-regular fa-envelope"></i>
                    <input type="email" name="email" placeholder="e-mail address" required>
                </div>

                <div class="input-group">
                    <i class="fa-solid fa-key"></i>
                    <input type="password" name="password" placeholder="password" required>
                    <button type="button" class="forgot-btn">I forgot</button>
                </div>

                <p class="disclaimer">
                    Access restricted.<br>Authorized Pharmacare personnel only.
                </p>
    
                <button type="submit" class="action-btn">
                    <i class="fa-solid fa-chevron-right"></i>
                </button>
            </form>
        </div>
    </div>

</body>
</html>