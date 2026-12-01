<?php

session_start();

require_once "config/db.php";

$error = "";

// Registration success message
$success = $_SESSION["registration_success"] ?? "";
unset($_SESSION["registration_success"]);

// Redirect logged-in users to their dashboards
function redirectToDashboard($role) {

    $dashboards = [
        "admin" => "admin/dashboard.php",
        "patient" => "patient/dashboard.php",
        "doctor" => "doctor/dashboard.php",
        "hospital" => "hospital/dashboard.php",
        "medical_shop" => "medical_shop/dashboard.php"
    ];

    if (isset($dashboards[$role])) {
        header("Location: " . $dashboards[$role]);
        exit();
    }

}

// Check existing login session
if (isset($_SESSION["user_id"], $_SESSION["role"])) {
    redirectToDashboard($_SESSION["role"]);
}


// Handle login form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if (empty($email) || empty($password)) {

        $error = "Please enter email and password.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } else {

        // Find user
        $stmt = $conn->prepare(
            "SELECT id, name, email, password, role, status
             FROM users
             WHERE email = ?
             LIMIT 1"
        );

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows === 1) {

            $user = $result->fetch_assoc();

            // Verify password
            if (password_verify($password, $user["password"])) {

                if ($user["status"] !== "active") {

                    $error = "Your account is not active. Please contact support.";

                } else {

                    // Regenerate session ID
                    session_regenerate_id(true);

                    // Store user information in session
                    $_SESSION["user_id"] = $user["id"];
                    $_SESSION["name"] = $user["name"];
                    $_SESSION["email"] = $user["email"];
                    $_SESSION["role"] = $user["role"];

                    // Redirect according to role
                    redirectToDashboard($user["role"]);

                }

            } else {

                $error = "Incorrect email or password.";

            }

        } else {

            $error = "Incorrect email or password.";

        }

        $stmt->close();

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Health.i</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>

        body {
            background: #f4f8f9;
        }

        .login-container {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .login-box {
            background: white;
            width: 100%;
            max-width: 420px;
            padding: 35px;
            border-radius: 14px;
            box-shadow: 0 5px 25px rgba(0,0,0,0.08);
        }

        .login-box h1 {
            text-align: center;
            color: #087f8c;
            margin-bottom: 8px;
        }

        .login-box > p {
            text-align: center;
            color: #777;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .form-group input {
            width: 100%;
            padding: 13px;
            border: 1px solid #ddd;
            border-radius: 7px;
            box-sizing: border-box;
            outline: none;
        }

        .form-group input:focus {
            border-color: #087f8c;
        }

        .login-btn {
            width: 100%;
            padding: 13px;
            background: #087f8c;
            color: white;
            border: none;
            border-radius: 7px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
        }

        .login-btn:hover {
            background: #066a75;
        }

        .error-message {
            background: #ffe8e8;
            color: #c0392b;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 18px;
            font-size: 14px;
        }

        .success-message {
            background: #e4f8ec;
            color: #168344;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 18px;
            font-size: 14px;
        }

        .register-link {
            text-align: center;
            margin-top: 22px;
            font-size: 14px;
        }

        .register-link a {
            color: #087f8c;
            font-weight: 600;
            text-decoration: none;
        }

    </style>

</head>

<body>

<div class="login-container">

    <div class="login-box">

        <h1>Health.i</h1>

        <p>Login to your account</p>


        <?php if (!empty($success)): ?>

            <div class="success-message">
                <?php echo htmlspecialchars($success); ?>
            </div>

        <?php endif; ?>


        <?php if (!empty($error)): ?>

            <div class="error-message">
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>


        <form method="POST" action="">

            <div class="form-group">

                <label>Email Address</label>

                <input
                    type="email"
                    name="email"
                    placeholder="Enter your email"
                    value="<?php echo htmlspecialchars($_POST["email"] ?? ""); ?>"
                    required
                >

            </div>


            <div class="form-group">

                <label>Password</label>

                <input
                    type="password"
                    name="password"
                    placeholder="Enter your password"
                    required
                >

            </div>


            <button type="submit" class="login-btn">
                Login
            </button>

        </form>


        <div class="register-link">

            Don't have an account?

            <a href="register.php">Register Here</a>

        </div>

    </div>

</div>

</body>
</html>