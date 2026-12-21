<?php
require_once __DIR__ . '/../includes/functions.php';
start_session();
if (!empty($_SESSION['staff_id'])) set_staff_availability((int)$_SESSION['staff_id'], 0);
session_destroy();
header('Location: ../login.php');
exit;
