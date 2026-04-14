<?php
session_start();

// Clear all session variables
$_SESSION = array();

// Destroy the session completely
session_destroy();

// Redirect back to the main login page
header("Location: login.php");
exit;
?>