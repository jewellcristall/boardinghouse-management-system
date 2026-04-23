<?php 
session_start();
if (!isset($_SESSION['username'])) {
    header("Location: landing.php");
    exit();
}
require_once 'connection.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <link rel="stylesheet" href="dashboard.css" />
  <link rel="stylesheet" href="tenants.css" />
  <link rel="stylesheet" href="success.css" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body class="dark-mode">

  <?php include 'sidebar.php'; ?>

  <div class="main-content">