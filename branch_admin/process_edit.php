<?php
// session_start();
// include("../includes/db.php");

// if (!isset($_SESSION['username']) || $_SESSION['role'] != 'branch_admin') {
//     header("Location: ../index.php");
//     exit();
// }

// if ($_SERVER['REQUEST_METHOD'] == 'POST') {
//     $member_id = $_POST['member_id'];
//     $name = $_POST['name'];
//     $contact = $_POST['contact'];
//     $gender = $_POST['gender'];
//     $profession = $_POST['profession'];
//     $address = $_POST['address'];
//     $course_type = $_POST['course_type'];
//     $plan = $_POST['plan'];
//     $total_fee = $_POST['total_fee'];
//     $paid_fee = $_POST['paid_fee'];
//     $remaining_fee = $_POST['remaining_fee'];

    // Optional: Photo update
    // $photo_filename = '';
    // if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
    //     $photo_tmp = $_FILES['photo']['tmp_name'];
    //     $photo_filename = basename($_FILES['photo']['name']);
    //     $target_dir = "../uploads/";
    //     $target_file = $target_dir . $photo_filename;
    //     move_uploaded_file($photo_tmp, $target_file);
    // }

    // Update query
    // $update_query = "UPDATE members SET
    //     name = '$name',
    //     contact = '$contact',
    //     gender = '$gender',
    //     profession = '$profession',
    //     address = '$address',
    //     course_type = '$course_type',
    //     plan = '$plan',
    //     total_fee = '$total_fee',
    //     paid_fee = '$paid_fee',
    //     remaining_fee = '$remaining_fee'";

    // if (!empty($photo_filename)) {
    //     $update_query .= ", photo = '$photo_filename'";
    // }

    // $update_query .= " WHERE member_id = $member_id";

    // if (mysqli_query($conn, $update_query)) {
    //     echo "<script>alert('Member updated successfully'); window.location.href='renew_member.php';</script>";
    // } else {
    //     echo "<script>alert('Update failed'); window.history.back();</script>";
    // }
// }
?>

<?php
session_start();
include("../includes/db.php");

if (!isset($_SESSION['username']) || $_SESSION['role'] != 'branch_admin') {
    header("Location: ../index.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Logged-in branch_admin चे pool_id
    $pool_id = $_SESSION['pool_id'];

    // member_id fetched from form (because it's an update)
    $member_id = $_POST['member_id'];

    $name = $_POST['name'];
    $contact = $_POST['contact'];
    $gender = $_POST['gender'];
    $profession = $_POST['profession'];
    $address = $_POST['address'];
    $course_type = $_POST['course_type'];
    $plan = $_POST['plan'];
    $total_fee = $_POST['total_fee'];
    $paid_fee = $_POST['paid_fee'];
    $remaining_fee = $_POST['remaining_fee'];

    // Optional: Photo update
    $photo_filename = '';
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $photo_tmp = $_FILES['photo']['tmp_name'];
        $photo_filename = basename($_FILES['photo']['name']);
        $target_dir = "../uploads/";
        $target_file = $target_dir . $photo_filename;
        move_uploaded_file($photo_tmp, $target_file);
    }

    // Update query - pool_id check added to scope the update within the branch
    $update_query = "UPDATE members SET
        name = '$name',
        contact = '$contact',
        gender = '$gender',
        profession = '$profession',
        address = '$address',
        course_type = '$course_type',
        plan = '$plan',
        total_fee = '$total_fee',
        paid_fee = '$paid_fee',
        remaining_fee = '$remaining_fee'";

    if (!empty($photo_filename)) {
        $update_query .= ", photo = '$photo_filename'";
    }

    $update_query .= " WHERE member_id = $member_id AND pool_id = $pool_id";

    if (mysqli_query($conn, $update_query)) {
        echo "<script>alert('Member updated successfully'); window.location.href='renew_member.php';</script>";
    } else {
        echo "<script>alert('Update failed'); window.history.back();</script>";
    }
}
?>
