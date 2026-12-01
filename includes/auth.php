<?php

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


// Check whether user is logged in
function requireLogin() {

    if (!isset($_SESSION["user_id"])) {

        header("Location: ../login.php");
        exit();

    }

}


// Check user role
function requireRole($allowedRole) {

    requireLogin();

    // Check whether logged-in user has permission
    if ($_SESSION["role"] !== $allowedRole) {

        // Redirect user to their own dashboard
        $dashboards = [

            "admin" => "../admin/dashboard.php",

            "patient" => "../patient/dashboard.php",

            "doctor" => "../doctor/dashboard.php",

            "hospital" => "../hospital/dashboard.php",

            "medical_shop" => "../medical_shop/dashboard.php"

        ];

        if (isset($dashboards[$_SESSION["role"]])) {

            header("Location: " . $dashboards[$_SESSION["role"]]);
            exit();

        }

        // Unknown role
        session_destroy();

        header("Location: ../login.php");
        exit();

    }

}

?>