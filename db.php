<?php
$host = "localhost";
$user = "root";
$pass = "1234";
$db   = "spikexshop";

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die("Erro: " . $conn->connect_error);
}
?>