<?php
session_start();
unset($_SESSION['id_repartidor']);
unset($_SESSION['rep_nombre']);
header("Location: loginRepart.php");
exit;