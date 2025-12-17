<?php
// =====================================================
// E-CORPORATION IT TICKETING SYSTEM - LANDING PAGE
// =====================================================

session_start();

// If already logged in, redirect to appropriate dashboard
if (isset($_SESSION['user_id'])) {
    switch($_SESSION['role_id']) {
        case 1:
            header("Location: admin/dashboard.php");
            exit();
        case 2:
            header("Location: technician/dashboard.php");
            exit();
        case 3:
            header("Location: employee/dashboard.php");
            exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>E-Corporation IT Ticketing System</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <!-- Alert Container -->
    <div id="alertContainer" class="alert-container"></div>

    <!-- Main Container -->
    <div class="container">
        <!-- Left Section - Branding -->
        <div class="left-section">
            <div class="branding">
                <div class="logo">
                    <i class="fas fa-ticket-alt"></i>
                    <h1>E-Corporation</h1>
                </div>
                <p class="tagline">IT Support Ticketing System</p>
                
                <div class="features">
                    <div class="feature-item">
                        <i class="fas fa-headset"></i>
                        <span>24/7 IT Support Access</span>
                    </div>
                    <div class="feature-item">
                        <i class="fas fa-tasks"></i>
                        <span>Real-time Ticket Tracking</span>
                    </div>
                    <div class="feature-item">
                        <i class="fas fa-chart-line"></i>
                        <span>Performance Analytics</span>
                    </div>
                    <div class="feature-item">
                        <i class="fas fa-shield-alt"></i>
                        <span>Secure & Reliable</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Section - Login Form -->
        <div class="right-section">
            <div class="form-container">
                <div class="form-box" id="loginForm">
                    <h2>Welcome Back</h2>
                    <p class="subtitle">Sign in to access your IT support dashboard</p>
                    
                    <form id="loginFormElement" action="login.php" method="POST">
                        <div class="form-group">
                            <label for="login_username">
                                <i class="fas fa-user"></i> Username
                            </label>
                            <input 
                                type="text" 
                                id="login_username" 
                                name="username" 
                                placeholder="Enter your username"
                                autocomplete="username"
                                required
                            >
                        </div>
                        
                        <div class="form-group">
                            <label for="login_password">
                                <i class="fas fa-lock"></i> Password
                            </label>
                            <div class="password-input">
                                <input 
                                    type="password" 
                                    id="login_password" 
                                    name="password" 
                                    placeholder="Enter your password"
                                    autocomplete="current-password"
                                    required
                                >
                                <span class="toggle-password" onclick="togglePassword('login_password')">
                                    <i class="fas fa-eye"></i>
                                </span>
                            </div>
                        </div>
                        
                        <div class="form-options">
                            <label class="checkbox-container">
                                <input type="checkbox" name="remember_me">
                                <span>Remember me</span>
                            </label>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-sign-in-alt"></i>
                            Sign In
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Custom JavaScript -->
    <script src="assets/js/main.js"></script>
</body>
</html>