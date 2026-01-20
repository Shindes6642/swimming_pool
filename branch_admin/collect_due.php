<?php
session_start();
include("../includes/db.php");
include("../includes/navbar.php");
include("../includes/sidebar_branch.php");

if (!isset($_SESSION['username']) || $_SESSION['role'] != 'branch_admin') {
    header("Location: ../index.php");
    exit();
}

// Get pool_id
$get_pool_id = mysqli_fetch_assoc(mysqli_query($conn, "SELECT pool_id FROM branch_admins WHERE username = '{$_SESSION['username']}'"));
$pool_id = $get_pool_id['pool_id'];

// Initialize variables
$success_msg = "";
$errors = [];

function getNextReceiptNo($conn, $pool_id)
{
    $res = mysqli_query($conn, "SELECT MAX(id) as max_id FROM receipts WHERE pool_id = $pool_id");
    $row = mysqli_fetch_assoc($res);
    return 'RCPT-' . ($row['max_id'] + 1);
}

$receipt_no = getNextReceiptNo($conn, $pool_id);

if (isset($_POST['submit'])) {
    $member_id = mysqli_real_escape_string($conn, $_POST['member_id']);
    $payment_method = mysqli_real_escape_string($conn, $_POST['payment_method']);
    $paid_cash = isset($_POST['paid_cash']) && $_POST['paid_cash'] !== '' ? (int)$_POST['paid_cash'] : 0;
    $paid_online = isset($_POST['paid_online']) && $_POST['paid_online'] !== '' ? (int)$_POST['paid_online'] : 0;
    $total_paid_now = $paid_cash + $paid_online;

    // Validation
    if (empty($member_id)) {
        $errors[] = "Please select a member.";
    }
    if ($total_paid_now <= 0) {
        $errors[] = "Payment amount must be greater than 0.";
    }

    if (empty($errors)) {
        mysqli_begin_transaction($conn);

        try {
            // Get current member values
            $member_query = "SELECT id, member_id, paid_fee, remaining_fee, paid_cash, paid_online FROM members WHERE member_id='$member_id' AND pool_id=$pool_id";
            $member_result = mysqli_query($conn, $member_query);

            if (mysqli_num_rows($member_result) == 0) {
                throw new Exception("Member not found.");
            }

            $member = mysqli_fetch_assoc($member_result);

            // Check if payment exceeds remaining fee
            if ($total_paid_now > $member['remaining_fee']) {
                throw new Exception("Payment amount cannot exceed remaining fee of ₹" . number_format($member['remaining_fee']));
            }

            // Calculate new values
            $new_paid_total = $member['paid_fee'] + $total_paid_now;
            $new_remaining = $member['remaining_fee'] - $total_paid_now;
            if ($new_remaining < 0) $new_remaining = 0;

            $new_paid_cash = $member['paid_cash'] + $paid_cash;
            $new_paid_online = $member['paid_online'] + $paid_online;

            // Update member fees
            $update_query = "UPDATE members SET 
                           paid_fee = $new_paid_total, 
                           remaining_fee = $new_remaining,
                           paid_cash = $new_paid_cash,
                           paid_online = $new_paid_online
                           WHERE member_id='$member_id' AND pool_id=$pool_id";

            if (!mysqli_query($conn, $update_query)) {
                throw new Exception("Failed to update member record.");
            }

            // Insert into receipts with new fields
            $receipt_no = getNextReceiptNo($conn, $pool_id);
            $insert_receipt = "INSERT INTO receipts (member_id, pool_id, receipt_no, type, paid_fee, plan, payment_method, paid_cash, paid_online, date) 
                             VALUES ('$member_id', '$pool_id', '$receipt_no', 'due_payment', '$total_paid_now', 'Due Payment', '$payment_method', '$paid_cash', '$paid_online', NOW())";

            if (!mysqli_query($conn, $insert_receipt)) {
                throw new Exception("Failed to create receipt record.");
            }

            // Insert into payment_history table for audit
            $member_pk_id_for_ph = isset($member['id']) ? (int)$member['id'] : 0;
            $ph_member_id_str = isset($member['member_id']) ? $member['member_id'] : $member_id;
            $ph_description = 'Collected via due collection form';
            $ph_sql = "INSERT INTO payment_history (pool_id, member_pk_id, member_id, payment_type, amount_paid, payment_method, paid_cash, paid_online, description, receipt_no, payment_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
            $ph_stmt = $conn->prepare($ph_sql);
            if ($ph_stmt) {
                $ph_payment_type = 'Due Payment';
                $ph_receipt_no = isset($receipt_no) ? $receipt_no : NULL;
                $ph_amount_paid = (int)$total_paid_now;
                $ph_paid_cash = (int)$paid_cash;
                $ph_paid_online = (int)$paid_online;
                $ph_stmt->bind_param("iissisiiss", $pool_id, $member_pk_id_for_ph, $ph_member_id_str, $ph_payment_type, $ph_amount_paid, $payment_method, $ph_paid_cash, $ph_paid_online, $ph_description, $ph_receipt_no);
                if (!$ph_stmt->execute()) {
                    throw new Exception('Failed to insert into payment_history: ' . $ph_stmt->error);
                }
                $ph_stmt->close();
            } else {
                throw new Exception('Failed to prepare payment_history insert: ' . $conn->error);
            }

            mysqli_commit($conn);
            $success_msg = "Payment of ₹" . number_format($total_paid_now) . " collected successfully! Receipt No: " . $receipt_no;

            // Reset form values
            $_POST = array();
            $receipt_no = getNextReceiptNo($conn, $pool_id);
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $errors[] = $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>Collect Due Fee</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .container {
            margin-left: 240px;
            margin-top: 70px;
        }

        .collect-due-card {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border-radius: 0.50rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }

        .collect-due-card .form-control {
            border-radius: 0.5rem;
            border: 1px solid rgba(255, 255, 255, 0.3);
            background: rgba(255, 255, 255, 0.9);
            color: #333;
        }

        .collect-due-card .form-control:focus {
            background: white;
            border-color: rgba(255, 255, 255, 0.8);
            box-shadow: 0 0 0 0.2rem rgba(255, 255, 255, 0.25);
        }

        .collect-due-card .form-select {
            background: rgba(255, 255, 255, 0.9);
            color: #333;
        }

        #total_paid_display {
            font-weight: bold;
            font-size: 1.2rem;
            color: #fff;
            background: rgba(255, 255, 255, 0.2);
            padding: 0.75rem;
            border-radius: 0.5rem;
            text-align: center;
            margin-top: 1.8rem;
        }

        .member-info-card {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 0.5rem;
            padding: 1rem;
            margin-top: 1rem;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <div class="card collect-due-card">
                    <div class="card-header border-0">
                        <h3 class="card-title mb-0">
                            <i class="fas fa-money-bill-wave me-2"></i>Collect Due Fee Payment
                        </h3>
                    </div>

                    <!-- Success and Error Messages -->
                    <?php if (!empty($success_msg)): ?>
                        <div class="alert alert-success alert-dismissible fade show mx-3" role="alert">
                            <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success_msg); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger alert-dismissible fade show mx-3" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i><strong>Error!</strong> Please fix the following:
                            <ul class="mb-0 mt-2">
                                <?php foreach ($errors as $error) echo "<li>" . htmlspecialchars($error) . "</li>"; ?>
                            </ul>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label text-white">
                                        <i class="fas fa-user me-1"></i>Select Member
                                    </label>
                                    <select name="member_id" id="member_id" class="form-select" required>
                                        <option value="">Choose a member...</option>
                                        <?php
                                        $members = mysqli_query($conn, "SELECT member_id, name, remaining_fee FROM members WHERE pool_id = $pool_id AND remaining_fee > 0 ORDER BY member_id");
                                        while ($m = mysqli_fetch_assoc($members)) {
                                            $selected = (isset($_POST['member_id']) && $_POST['member_id'] == $m['member_id']) ? 'selected' : '';
                                            echo "<option value='{$m['member_id']}' $selected>{$m['member_id']} - {$m['name']} (Due: ₹" . number_format($m['remaining_fee']) . ")</option>";
                                        }
                                        ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label text-white">
                                        <i class="fas fa-receipt me-1"></i>Receipt Number
                                    </label>
                                    <input type="text" class="form-control" value="<?= $receipt_no ?>" readonly>
                                </div>
                            </div>

                            <!-- Member Info Display -->
                            <div id="member_info" class="member-info-card" style="display: none;">
                                <div class="row">
                                    <div class="col-md-4">
                                        <strong>Remaining Fee:</strong>
                                        <div id="remaining_fee_display" class="fs-5">₹0</div>
                                    </div>
                                    <div class="col-md-4">
                                        <strong>Member Name:</strong>
                                        <div id="member_name_display">-</div>
                                    </div>
                                    <div class="col-md-4">
                                        <strong>Contact:</strong>
                                        <div id="member_contact_display">-</div>
                                    </div>
                                </div>
                            </div>

                            <div class="row g-3 mt-3">
                                <div class="col-md-6">
                                    <label class="form-label text-white">
                                        <i class="fas fa-credit-card me-1"></i>Payment Method
                                    </label>
                                    <select id="payment_method" name="payment_method" class="form-select" required>
                                        <option value="cash" <?php echo (isset($_POST['payment_method']) && $_POST['payment_method'] == 'cash') ? 'selected' : ''; ?>>Cash Only</option>
                                        <option value="online" <?php echo (isset($_POST['payment_method']) && $_POST['payment_method'] == 'online') ? 'selected' : ''; ?>>Online Only</option>
                                        <option value="cash+online" <?php echo (isset($_POST['payment_method']) && $_POST['payment_method'] == 'cash+online') ? 'selected' : ''; ?>>Cash + Online</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <div id="total_paid_display">₹0</div>
                                </div>
                            </div>

                            <div class="row g-3 mt-2">
                                <div class="col-md-6" id="paid_cash_div">
                                    <label class="form-label text-white">
                                        <i class="fas fa-money-bill me-1"></i>Cash Amount (₹)
                                    </label>
                                    <input type="number" name="paid_cash" id="paid_cash" class="form-control payment-input"
                                        placeholder="Enter cash amount" min="0" value="0"
                                        value="<?php echo isset($_POST['paid_cash']) ? $_POST['paid_cash'] : '0'; ?>">
                                </div>
                                <div class="col-md-6" id="paid_online_div" style="display: none;">
                                    <label class="form-label text-white">
                                        <i class="fas fa-credit-card me-1"></i>Online Amount (₹)
                                    </label>
                                    <input type="number" name="paid_online" id="paid_online" class="form-control payment-input"
                                        placeholder="Enter online amount" min="0" value="0"
                                        value="<?php echo isset($_POST['paid_online']) ? $_POST['paid_online'] : '0'; ?>">
                                </div>
                            </div>
                        </div>

                        <div class="card-footer bg-transparent border-0 text-center">
                            <button type="submit" name="submit" class="btn btn-light btn-lg px-5">
                                <i class="fas fa-check-circle me-2"></i>Submit Payment
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function() {
            let remainingAmount = 0;

            // Member selection change
            $('#member_id').on('change', function() {
                const memberId = $(this).val();
                if (memberId) {
                    // Get member details from the option text
                    const selectedOption = $(this).find('option:selected');
                    const optionText = selectedOption.text();
                    const memberName = optionText.split(' - ')[1].split(' (Due:')[0];
                    const dueAmount = optionText.match(/Due: ₹([\d,]+)/);

                    if (dueAmount) {
                        remainingAmount = parseInt(dueAmount[1].replace(/,/g, ''));
                        $('#remaining_fee_display').text('₹' + remainingAmount.toLocaleString());
                        $('#member_name_display').text(memberName);
                        $('#member_info').show();

                        // Update max values for inputs
                        $('#paid_cash').attr('max', remainingAmount);
                        $('#paid_online').attr('max', remainingAmount);
                    }

                    // Fetch additional member details via AJAX
                    $.ajax({
                        url: 'fetch_member_details.php',
                        type: 'POST',
                        data: {
                            member_id: memberId
                        },
                        dataType: 'json',
                        success: function(data) {
                            if (data.success) {
                                $('#member_contact_display').text(data.contact || 'N/A');
                            }
                        },
                        error: function() {
                            $('#member_contact_display').text('N/A');
                        }
                    });
                } else {
                    $('#member_info').hide();
                    remainingAmount = 0;
                }
                updateTotalPaid();
            });

            // Payment method logic
            $('#payment_method').on('change', function() {
                const method = $(this).val();
                $('#paid_cash_div').hide();
                $('#paid_online_div').hide();

                if (method === 'cash') {
                    $('#paid_cash_div').show();
                    $('#paid_online').val('0');
                } else if (method === 'online') {
                    $('#paid_online_div').show();
                    $('#paid_cash').val('0');
                } else if (method === 'cash+online') {
                    $('#paid_cash_div').show();
                    $('#paid_online_div').show();
                }
                updateTotalPaid();
            });

            // Payment input changes
            $('.payment-input').on('input', updateTotalPaid);

            function updateTotalPaid() {
                const cash = parseInt($('#paid_cash').val()) || 0;
                const online = parseInt($('#paid_online').val()) || 0;
                const total = cash + online;

                let displayText = '₹' + total.toLocaleString();
                let bgColor = 'rgba(255,255,255,0.2)';

                if (total > remainingAmount && remainingAmount > 0) {
                    displayText += ' <small>(Exceeds remaining)</small>';
                    bgColor = 'rgba(220, 53, 69, 0.3)';
                } else if (total > 0 && remainingAmount > 0) {
                    bgColor = 'rgba(40, 167, 69, 0.3)';
                }

                $('#total_paid_display').html(displayText).css('background-color', bgColor);
            }

            // Initialize on page load
            $('#payment_method').trigger('change');
            $('#member_id').trigger('change');
        });
    </script>
</body>

</html>