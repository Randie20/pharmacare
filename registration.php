<?php
// register.php
include 'dbconfig/config.php'; // Uses the connection file we created earlier

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // 1. Sanitize Inputs
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    // 2. Check if email already exists
    $checkStmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $checkStmt->bind_param("s", $email);
    $checkStmt->execute();
    $checkStmt->store_result();

    if ($checkStmt->num_rows > 0) {
        echo "<script>alert('Email already registered!'); window.location.href='login.php';</script>";
    } else {
        // 3. Hash the password (SECURITY CRITICAL)
        // Never store passwords in plain text
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        // 4. Insert new user
        $stmt = $conn->prepare("INSERT INTO users (username, email, password) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $username, $email, $hashed_password);

        if ($stmt->execute()) {
            // Success! Redirect to login page
            echo "<script>alert('Registration Successful! Please Login.'); window.location.href='login.php';</script>";
        } else {
            echo "Error: " . $stmt->error;
        }
        $stmt->close();
    }
    $checkStmt->close();
    $conn->close();
}
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pharmacare Registration</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Outfit', sans-serif;
        }

        body {
            /* Keeping consistency with your login page */
            background: url('lush.jpg') no-repeat center center/cover;
            height: 100vh;
            display: flex;
            justify-content: flex-end; 
            align-items: center;
            position: relative;
            overflow: hidden;
        }

        body::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0, 0, 0, 0.3);
            z-index: 0;
        }

        /* Logo Positioning */
        .logo {
            position: absolute;
            left: 5vw;
            top: 50%;
            transform: translateY(-50%);
            z-index: 1;
        }

        .logo img {
            width: 500px;
            height: auto;
            filter: drop-shadow(0 5px 15px rgba(0,0,0,0.4));
        }

        .container {
            position: relative;
            z-index: 1;
            height: 100vh;
        }

        /* SIDEBAR CARD */
        .glass-card {
            height: 100%;
            width: 500px;
            background: rgba(255, 255, 255, 0.1); 
            backdrop-filter: blur(30px);
            -webkit-backdrop-filter: blur(30px);
            border-left: 1px solid rgba(255, 255, 255, 0.2);
            padding: 0 50px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            box-shadow: -10px 0 50px rgba(0, 0, 0, 0.5);
            color: #fff;
            position: relative;
        }

        /* Header Section */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px; /* Slightly less margin to fit more inputs */
            width: 100%;
        }

        .header h1 {
            font-size: 42px;
            font-weight: 400;
            letter-spacing: -1px;
        }

        .header .login-link {
            text-decoration: none;
            color: #fff;
            font-size: 16px;
            font-weight: 500;
            opacity: 0.8;
            transition: opacity 0.3s;
        }
        
        .header .login-link:hover {
            opacity: 1;
        }

        .brand-pill {
            position: absolute;
            top: 40px;
            right: 40px;
            background: rgba(255,255,255,0.15);
            border: 1px solid rgba(255,255,255,0.2);
            padding: 8px 16px;
            border-radius: 30px;
            font-size: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
            color: white;
            backdrop-filter: blur(5px);
        }

        /* Form Inputs */
        form { width: 100%; }

        .input-group {
            position: relative;
            margin-bottom: 20px; /* Tightened slightly to fit 3 inputs comfortably */
        }

        .input-group input {
            width: 100%;
            background: rgba(255, 255, 255, 0.85); 
            border: none;
            padding: 20px 20px 20px 55px;
            border-radius: 12px; 
            font-size: 16px;
            color: #1a1a1a;
            outline: none;
            transition: all 0.3s;
        }

        .input-group input:focus {
            background: #ffffff;
            box-shadow: 0 0 15px rgba(255,255,255,0.2);
        }

        .input-group i {
            position: absolute;
            left: 22px;
            top: 50%;
            transform: translateY(-50%);
            color: #444;
            font-size: 18px;
        }

        .disclaimer {
            font-size: 13px;
            line-height: 1.6;
            margin-top: 30px;
            opacity: 0.6;
            color: #e0e0e0;
            margin-bottom: 0;
            max-width: 80%;
        }

        .action-btn {
            width: 70px; 
            height: 70px; 
            background: #0b2522; 
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            border: 1px solid rgba(255,255,255,0.1);
            cursor: pointer;
            position: absolute;
            right: 50px;
            bottom: 50px;
            transition: transform 0.2s ease, background 0.2s;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
            font-size: 24px;
        }

        .action-btn:hover {
            transform: scale(1.1);
            background: #000;
        }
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
                <h1>Sign up</h1>
                <a href="login.php" class="login-link">Log in</a>
            </div>

            <form action="registration.php" method="POST">
                
                <div class="input-group">
                    <i class="fa-regular fa-user"></i>
                    <input type="text" name="username" placeholder="Full Name" required>
                </div>

                <div class="input-group">
                    <i class="fa-regular fa-envelope"></i>
                    <input type="email" name="email" placeholder="e-mail address" required>
                </div>

                <div class="input-group">
                    <i class="fa-solid fa-key"></i>
                    <input type="password" name="password" placeholder="create password" required>
                </div>

                <p class="disclaimer">
                    By signing up, you agree to the <br>Pharmacare Terms of Service.
                </p>
    
                <button type="submit" class="action-btn">
                    <i class="fa-solid fa-chevron-right"></i>
                </button>
            </form>

        </div>

    </div>

</body>
</html>