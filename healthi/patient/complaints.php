<?php
require_once "../includes/auth.php";
requireRole("patient");
require_once "../config/db.php";

$user_id = $_SESSION["user_id"];

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

// Submit Complaint
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["submit_complaint"])) {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        $error = "Invalid request. Please try again.";
    } else {

        $category = trim($_POST["category"] ?? "");
        $subject = trim($_POST["subject"] ?? "");
        $complaint_message = trim($_POST["message"] ?? "");

        $allowed_categories = [
            "General",
            "Appointment",
            "Doctor",
            "Medical Shop",
            "Order",
            "Technical",
            "Other"
        ];

        if (!in_array($category, $allowed_categories, true)) {
            $error = "Please select a valid category.";
        } elseif (empty($subject) || empty($complaint_message)) {
            $error = "Please fill in all required fields.";
        } elseif (strlen($subject) > 255) {
            $error = "Subject cannot exceed 255 characters.";
        } else {

            $stmt = $conn->prepare("
                INSERT INTO complaints
                (user_id, category, subject, message, status)
                VALUES (?, ?, ?, ?, 'pending')
            ");

            $stmt->bind_param(
                "isss",
                $user_id,
                $category,
                $subject,
                $complaint_message
            );

            if ($stmt->execute()) {
                $message = "Your complaint has been submitted successfully!";
            } else {
                $error = "Unable to submit complaint. Please try again.";
            }

            $stmt->close();
        }
    }
}

// Complaint Statistics
$count_stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'pending') AS pending,
        SUM(status = 'in_progress') AS in_progress,
        SUM(status = 'resolved') AS resolved
    FROM complaints
    WHERE user_id = ?
");

$count_stmt->bind_param("i", $user_id);
$count_stmt->execute();

$counts = $count_stmt->get_result()->fetch_assoc();

$count_stmt->close();

// Fetch Patient Complaints
$stmt = $conn->prepare("
    SELECT
        id,
        category,
        subject,
        message,
        admin_reply,
        status,
        created_at
    FROM complaints
    WHERE user_id = ?
    ORDER BY created_at DESC
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$complaints_result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Complaints | Health.i</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .complaint-container {
            max-width: 1200px;
            margin: auto;
            padding: 25px;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading h1 {
            margin-bottom: 8px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
        }

        .stat-card h3 {
            color: #666;
            font-size: 14px;
            margin-bottom: 10px;
        }

        .stat-card p {
            font-size: 26px;
            font-weight: bold;
        }

        .form-card,
        .complaints-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
        }

        .form-group textarea {
            min-height: 120px;
            resize: vertical;
        }

        .submit-btn {
            background: #087f8c;
            color: white;
            padding: 12px 22px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 15px;
        }

        .submit-btn:hover {
            background: #066b76;
        }

        .complaint-item {
            border: 1px solid #eee;
            border-radius: 9px;
            padding: 20px;
            margin-bottom: 18px;
        }

        .complaint-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 12px;
        }

        .status {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .pending {
            background: #fff3cd;
            color: #856404;
        }

        .in_progress {
            background: #cce5ff;
            color: #004085;
        }

        .resolved {
            background: #d4edda;
            color: #155724;
        }

        .complaint-message {
            background: #f8f9fa;
            padding: 13px;
            border-radius: 6px;
            margin: 12px 0;
            overflow-wrap: anywhere;
        }

        .admin-reply {
            background: #e8f5f5;
            border-left: 4px solid #087f8c;
            padding: 14px;
            margin-top: 15px;
            border-radius: 5px;
            overflow-wrap: anywhere;
        }

        .admin-reply h4 {
            margin-bottom: 8px;
            color: #087f8c;
        }

        .alert {
            padding: 13px;
            border-radius: 6px;
            margin-bottom: 18px;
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
            margin-bottom: 18px;
            text-decoration: none;
        }

        .empty-state {
            text-align: center;
            padding: 30px;
            color: #777;
        }
    </style>
</head>

<body>

<div class="complaint-container">

    <a href="dashboard.php" class="back-link">
        ← Back to Dashboard
    </a>

    <div class="page-heading">
        <h1>Complaints & Support</h1>
        <p>Submit your concerns and track their resolution.</p>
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

    <!-- Statistics -->

    <div class="stats-grid">

        <div class="stat-card">
            <h3>Total Complaints</h3>
            <p><?= (int)$counts["total"] ?></p>
        </div>

        <div class="stat-card">
            <h3>Pending</h3>
            <p><?= (int)$counts["pending"] ?></p>
        </div>

        <div class="stat-card">
            <h3>In Progress</h3>
            <p><?= (int)$counts["in_progress"] ?></p>
        </div>

        <div class="stat-card">
            <h3>Resolved</h3>
            <p><?= (int)$counts["resolved"] ?></p>
        </div>

    </div>

    <!-- Submit Complaint Form -->

    <div class="form-card">

        <h2>Submit a Complaint</h2>

        <br>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
            >

            <div class="form-group">

                <label>Select Category</label>

                <select name="category" required>

                    <option value="">Choose Category</option>
                    <option value="General">General</option>
                    <option value="Appointment">Appointment</option>
                    <option value="Doctor">Doctor</option>
                    <option value="Medical Shop">Medical Shop</option>
                    <option value="Order">Order</option>
                    <option value="Technical">Technical</option>
                    <option value="Other">Other</option>

                </select>

            </div>

            <div class="form-group">

                <label>Complaint Subject</label>

                <input
                    type="text"
                    name="subject"
                    maxlength="255"
                    placeholder="Enter complaint subject"
                    required
                >

            </div>

            <div class="form-group">

                <label>Describe Your Complaint</label>

                <textarea
                    name="message"
                    placeholder="Explain your problem..."
                    required
                ></textarea>

            </div>

            <button
                type="submit"
                name="submit_complaint"
                class="submit-btn"
            >
                Submit Complaint
            </button>

        </form>

    </div>

    <!-- Complaint History -->

    <div class="complaints-card">

        <h2>My Complaint History</h2>

        <br>

        <?php if ($complaints_result->num_rows > 0): ?>

            <?php while ($complaint = $complaints_result->fetch_assoc()): ?>

                <div class="complaint-item">

                    <div class="complaint-header">

                        <div>
                            <h3>
                                <?= htmlspecialchars($complaint["subject"]) ?>
                            </h3>

                            <small>
                                Complaint ID: #<?= (int)$complaint["id"] ?>
                            </small>
                        </div>

                        <span class="status <?= htmlspecialchars($complaint["status"]) ?>">
                            <?= htmlspecialchars(str_replace("_", " ", $complaint["status"])) ?>
                        </span>

                    </div>

                    <p>
                        <strong>Category:</strong>
                        <?= htmlspecialchars($complaint["category"]) ?>
                    </p>

                    <p>
                        <strong>Submitted:</strong>
                        <?= htmlspecialchars($complaint["created_at"]) ?>
                    </p>

                    <div class="complaint-message">

                        <strong>Your Complaint:</strong>

                        <p>
                            <?= nl2br(htmlspecialchars($complaint["message"])) ?>
                        </p>

                    </div>

                    <?php if (!empty($complaint["admin_reply"])): ?>

                        <div class="admin-reply">

                            <h4>Admin Response</h4>

                            <p>
                                <?= nl2br(htmlspecialchars($complaint["admin_reply"])) ?>
                            </p>

                        </div>

                    <?php else: ?>

                        <p>
                            <small>
                                Waiting for admin response.
                            </small>
                        </p>

                    <?php endif; ?>

                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <div class="empty-state">
                <h3>No Complaints Yet</h3>
                <p>Your submitted complaints will appear here.</p>
            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>

<?php
$stmt->close();
$conn->close();
?>