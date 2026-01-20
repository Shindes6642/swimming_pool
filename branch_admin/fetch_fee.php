<?php
include("../includes/db.php");
session_start();

$course = $_POST['course_type'];
$plan = $_POST['plan'];

$get_pool_id = mysqli_fetch_assoc(mysqli_query($conn, "SELECT pool_id FROM branch_admins WHERE username = '{$_SESSION['username']}'"));
$pool_id = $get_pool_id['pool_id'];

$query = "SELECT normal_fee FROM course_fees WHERE pool_id='$pool_id' AND course_type='$course' AND plan='$plan'";
$res = mysqli_query($conn, $query);
$data = mysqli_fetch_assoc($res);

echo $data ? $data['normal_fee'] : 0;
?>
