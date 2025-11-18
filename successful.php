<?php
session_start();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration Successful</title>
    <link rel="stylesheet" href="sign.css">
    <style>
        .success-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 60vh;
            text-align: center;
            padding: 2rem;
        }

        .success-icon {
            width: 100px;
            height: 100px;
            background-color: #4CAF50;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 2rem;
            animation: scaleIn 0.5s ease-out;
        }

        .success-icon::before {
            content: "✓";
            color: white;
            font-size: 60px;
            font-weight: bold;
        }

        @keyframes scaleIn {
            0% {
                transform: scale(0);
            }
            50% {
                transform: scale(1.1);
            }
            100% {
                transform: scale(1);
            }
        }

        .success-message {
            margin-bottom: 1.5rem;
        }

        .success-message h1 {
            color: #333;
            font-size: 2rem;
            margin-bottom: 1rem;
        }

        .success-message p {
            color: #666;
            font-size: 1.1rem;
            line-height: 1.6;
        }

        .login-button {
            display: inline-block;
            padding: 12px 40px;
            background-color: #4CAF50;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            font-size: 1rem;
            font-weight: 500;
            transition: background-color 0.3s ease;
            margin-top: 1rem;
        }

        .login-button:hover {
            background-color: #45a049;
        }
    </style>
</head>
<body>
    <header>
        <div class="secondary-header">
            <a href="login.php">
                <img src="PEN-White.png" alt="Araullo University Logo" style="height: 78px; width: 248px;">
            </a>
        </div>
    </header>

    <div class="main-container">
        <div class="success-container">
            <div class="success-icon"></div>
            <div class="success-message">
                <h1>Registration Successful!</h1>
                <p>Your account has been created successfully.</p>
                <p>You can now log in to access your account.</p>
            </div>
            <a href="login.php" class="login-button">Go to Login Page</a>
        </div>
    </div>
</body>
</html>