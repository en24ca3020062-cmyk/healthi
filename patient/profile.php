<?php
require_once "../includes/auth.php";
requireRole("patient");
require_once "../config/db.php";

$user_id = $_SESSION["user_id"];

$message = "";
$error = "";

// CSRF Token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Update Profile
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_profile"])) {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        $error = "Invalid request. Please try again.";
    } else {

        $name = trim($_POST["name"] ?? "");
        $phone = trim($_POST["phone"] ?? "");

        if ($name === "" || $phone === "") {
            $error = "Please fill in all required fields.";
        } elseif (strlen($name) > 100) {
            $error = "Name cannot exceed 100 characters.";
        } elseif (strlen($phone) > 20) {
            $error = "Phone number is too long.";
        } else {

            $stmt = $conn->prepare("
                UPDATE users
                SET name = ?, phone = ?
                WHERE id = ? AND role = 'patient'
            ");

            $stmt->bind_param("ssi", $name, $phone, $user_id);

            if ($stmt->execute()) {

                $_SESSION["name"] = $name;

                $message = "Profile updated successfully!";

            } else {
                $error = "Unable to update profile.";
            }

            $stmt->close();
        }
    }
}

// Fetch Patient Profile
$stmt = $conn->prepare("
    SELECT
        id,
        name,
        email,
        phone,
        role,
        status,
        created_at
    FROM users
    WHERE id = ? AND role = 'patient'
    LIMIT 1
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();
$user = $result->fetch_assoc();

$stmt->close();

if (!$user) {
    die("Patient profile not found.");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Profile | Health.i</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .profile-container {
            max-width: 950px;
            margin: 30px auto;
            padding: 20px;
        }

        .profile-heading {
            margin-bottom: 25px;
        }

        .profile-heading h1 {
            margin-bottom: 8px;
        }

        .profile-card {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.07);
        }

        .profile-header {
            display: flex;
            align-items: center;
            gap: 20px;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid #eee;
        }

        .profile-avatar {
            width: 75px;
            height: 75px;
            background: #087f8c;
            color: white;
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 30px;
            font-weight: bold;
        }

        .profile-header h2 {
            margin-bottom: 5px;
        }

        .profile-header p {
            color: #777;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
        }

        .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
        }

        .form-group input:disabled {
            background: #f2f2f2;
            color: #777;
            cursor: not-allowed;
        }

        .save-btn {
            background: #087f8c;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 15px;
        }

        .save-btn:hover {
            background: #066b76;
        }

        .account-info {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px solid #eee;
            gap: 15px;
        }

        .info-label {
            color: #666;
        }

        .status-badge {
            background: #d4edda;
            color: #155724;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            text-transform: capitalize;
        }

        .alert {
            padding: 13px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .success {
            background: #d4edda;
            color: #155724;
        }

        .danger {
            background: #f8d7da;
            color: #721c24;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            text-decoration: none;
        }

        @media(max-width: 650px) {
            .form-grid {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .profile-card {
                padding: 20px;
            }

            .info-row {
                flex-direction: column;
                gap: 5px;
            }
        }
    </style>

</head>

<body>

<div class="profile-container">

    <a href="dashboard.php" class="back-link">
        ← Back to Dashboard
    </a>

    <div class="profile-heading">

        <h1>My Profile</h1>

        <p>View and manage your personal information.</p>

    </div>

    <?php if ($message): ?>

        <div class="alert success">
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>

    <?php if ($error): ?>

        <div class="alert danger">
            <?= htmlspecialchars($error) ?>
        </div>

    <?php endif; ?>

    <div class="profile-card">

        <!-- Profile Header -->

        <div class="profile-header">

            <div class="profile-avatar">

                <?= strtoupper(substr($user["name"], 0, 1)) ?>

            </div>

            <div>

                <h2>
                    <?= htmlspecialchars($user["name"]) ?>
                </h2>

                <p>
                    Patient Account
                </p>

            </div>

        </div>

        <!-- Update Profile Form -->

        <h3>Edit Personal Information</h3>

        <br>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
            >

            <div class="form-grid">

                <div class="form-group">

                    <label>Full Name</label>

                    <input
                        type="text"
                        name="name"
                        maxlength="100"
                        value="<?= htmlspecialchars($user["name"]) ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Phone Number</label>

                    <input
                        type="text"
                        name="phone"
                        maxlength="20"
                        value="<?= htmlspecialchars($user["phone"] ?? "") ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Email Address</label>

                    <input
                        type="email"
                        value="<?= htmlspecialchars($user["email"]) ?>"
                        disabled
                    >

                    <small>Email cannot be changed here.</small>

                </div>

                <div class="form-group">

                    <label>Account Role</label>

                    <input
                        type="text"
                        value="<?= htmlspecialchars(ucfirst($user["role"])) ?>"
                        disabled
                    >

                </div>

            </div>

            <button
                type="submit"
                name="update_profile"
                class="save-btn"
            >
                Save Changes
            </button>

        </form>

        <!-- Account Information -->

        <div class="account-info">

            <h3>Account Information</h3>

            <div class="info-row">

                <span class="info-label">User ID</span>

                <strong>
                    #<?= (int)$user["id"] ?>
                </strong>

            </div>

            <div class="info-row">

                <span class="info-label">Account Status</span>

                <span class="status-badge">
                    <?= htmlspecialchars($user["status"]) ?>
                </span>

            </div>

            <div class="info-row">

                <span class="info-label">Registration Date</span>

                <strong>
                    <?= htmlspecialchars($user["created_at"]) ?>
                </strong>

            </div>

        </div>

    </div>

</div>

</body>
</html>

<?php
$conn->close();
?>