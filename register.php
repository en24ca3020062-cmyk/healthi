<?php

session_start();

require_once "config/db.php";

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Get form data
    $name = trim($_POST["name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";
    $role = $_POST["role"] ?? "";

    // Allowed registration roles
    $allowed_roles = [
        "patient",
        "doctor",
        "hospital",
        "medical_shop"
    ];

    // Validation

    if (
        empty($name) ||
        empty($email) ||
        empty($phone) ||
        empty($password) ||
        empty($confirm_password) ||
        empty($role)
    ) {

        $error = "All fields are required.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } elseif (!in_array($role, $allowed_roles, true)) {

        $error = "Invalid account type selected.";

    } elseif (strlen($password) < 8) {

        $error = "Password must contain at least 8 characters.";

    } elseif ($password !== $confirm_password) {

        $error = "Passwords do not match.";

    } else {

        // Check whether email already exists

        $check = $conn->prepare(
            "SELECT id FROM users WHERE email = ?"
        );

        $check->bind_param("s", $email);
        $check->execute();

        $result = $check->get_result();

        if ($result->num_rows > 0) {

            $error = "This email is already registered.";

        } else {

            // Hash password
            $hashed_password = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Insert user into database
            $stmt = $conn->prepare(
                "INSERT INTO users
                (name, email, phone, password, role, status)
                VALUES (?, ?, ?, ?, ?, 'active')"
            );

            $stmt->bind_param(
                "sssss",
                $name,
                $email,
                $phone,
                $hashed_password,
                $role
            );

            if ($stmt->execute()) {

                $_SESSION["registration_success"] =
                    "Account created successfully! Please login.";

                header("Location: login.php");
                exit();

            } else {

                $error = "Registration failed. Please try again.";

            }

            $stmt->close();

        }

        $check->close();

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Register | Health.i</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>

        body {
            background: #f4f8f9;
        }

        .register-container {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 30px 15px;
        }

        .register-box {
            background: white;
            width: 100%;
            max-width: 480px;
            padding: 35px;
            border-radius: 14px;
            box-shadow: 0 5px 25px rgba(0,0,0,0.08);
        }

        .register-box h1 {
            text-align: center;
            margin-bottom: 8px;
            color: #087f8c;
        }

        .register-box p {
            text-align: center;
            color: #777;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 17px;
        }

        .form-group label {
            display: block;
            margin-bottom: 7px;
            font-weight: 600;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 7px;
            box-sizing: border-box;
            outline: none;
        }

        .form-group input:focus,
        .form-group select:focus {
            border-color: #087f8c;
        }

        .register-btn {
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

        .register-btn:hover {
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

        .login-link {
            text-align: center;
            margin-top: 20px;
            font-size: 14px;
        }

        .login-link a {
            color: #087f8c;
            text-decoration: none;
            font-weight: 600;
        }

    </style>

</head>

<body>

<div class="register-container">

    <div class="register-box">

        <h1>Health.i</h1>

        <p>Create your Health.i account</p>

        <?php if (!empty($error)): ?>

            <div class="error-message">
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>


        <form method="POST" action="">

            <!-- Full Name -->

            <div class="form-group">

                <label>Full Name</label>

                <input
                    type="text"
                    name="name"
                    placeholder="Enter your full name"
                    value="<?php echo htmlspecialchars($_POST["name"] ?? ""); ?>"
                    maxlength="100"
                    required
                >

            </div>


            <!-- Email -->

            <div class="form-group">

                <label>Email Address</label>

                <input
                    type="email"
                    name="email"
                    placeholder="Enter your email"
                    value="<?php echo htmlspecialchars($_POST["email"] ?? ""); ?>"
                    maxlength="150"
                    required
                >

            </div>


            <!-- Phone -->

            <div class="form-group">

                <label>Phone Number</label>

                <input
                    type="tel"
                    name="phone"
                    placeholder="Enter your phone number"
                    value="<?php echo htmlspecialchars($_POST["phone"] ?? ""); ?>"
                    maxlength="20"
                    required
                >

            </div>


            <!-- Role -->

            <div class="form-group">

                <label>Register As</label>

                <select name="role" required>

                    <option value="">Select Account Type</option>

                    <option value="patient"
                        <?php echo (($_POST["role"] ?? "") === "patient") ? "selected" : ""; ?>>
                        Patient
                    </option>

                    <option value="doctor"
                        <?php echo (($_POST["role"] ?? "") === "doctor") ? "selected" : ""; ?>>
                        Doctor
                    </option>

                    <option value="hospital"
                        <?php echo (($_POST["role"] ?? "") === "hospital") ? "selected" : ""; ?>>
                        Hospital
                    </option>

                    <option value="medical_shop"
                        <?php echo (($_POST["role"] ?? "") === "medical_shop") ? "selected" : ""; ?>>
                        Medical Shop
                    </option>

                </select>

            </div>


            <!-- Password -->

            <div class="form-group">

                <label>Password</label>

                <input
                    type="password"
                    name="password"
                    placeholder="Create password"
                    minlength="8"
                    required
                >

            </div>


            <!-- Confirm Password -->

            <div class="form-group">

                <label>Confirm Password</label>

                <input
                    type="password"
                    name="confirm_password"
                    placeholder="Confirm your password"
                    minlength="8"
                    required
                >

            </div>


            <button type="submit" class="register-btn">
                Create Account
            </button>

        </form>


        <div class="login-link">

            Already have an account?

            <a href="login.php">Login Here</a>

        </div>

    </div>

</div>

</body>
</html>