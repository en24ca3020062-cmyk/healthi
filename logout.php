<?php

session_start();

// Remove all session variables
$_SESSION = [];

// Destroy session
session_destroy();

// Redirect to homepage
header("Location: index.php");
exit();

?>