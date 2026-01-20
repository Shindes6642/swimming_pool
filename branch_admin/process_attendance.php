<?php
// branch_admin/process_attendance.php
// Enhanced version with proper dual batch support and FIXED role-based access for staff users
// FIXED: Staff users can now access all attendance functions that branch_admin can access

session_start();
header('Content-Type: application/json; charset=utf-8');

// DEBUG toggle: set to false in production
$DEBUG = true;

// include DB; expects $conn as mysqli instance
require_once __DIR__ . '/../includes/db.php';
if (!isset($conn) || !($conn instanceof mysqli)) {
    echo json_encode(['success' => false, 'code' => 'error', 'message' => "DB connection not found. Ensure includes/db.php sets \$conn (mysqli)."]);
    exit;
}

// CSRF token
if (!isset($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
$CSRF_TOKEN = $_SESSION['csrf_token'];

// Helper functions
function json_response($success, $code, $message, $data = [])
{
    echo json_encode(['success' => $success, 'code' => $code, 'message' => $message, 'data' => $data]);
    exit;
}

function req($k, $d = null)
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') return isset($_POST[$k]) ? trim($_POST[$k]) : $d;
    return isset($_REQUEST[$k]) ? trim($_REQUEST[$k]) : $d;
}

function today_date()
{
    return (new DateTime('now'))->format('Y-m-d');
}

// FIXED: Enhanced role validation that properly supports staff users
function require_role($allowed = [])
{
    global $DEBUG; // FIXED: Access global DEBUG variable
    
    $user_role = null;
    
    // Check multiple possible role sources
    if (!empty($_SESSION['role'])) {
        $user_role = $_SESSION['role'];
    } elseif (!empty($_SESSION['user_type'])) {
        $user_role = $_SESSION['user_type'];
    } elseif (!empty($_SESSION['staff_id'])) {
        $user_role = 'staff'; // If staff_id is set, assume staff role
    } elseif (!empty($_SESSION['staff_name'])) {
        $user_role = 'staff'; // If staff_name is set, assume staff role
    }
    
    // Normalize role names
    if ($user_role) {
        $user_role = strtolower(trim($user_role));
        if ($user_role === 'branch-admin') $user_role = 'branch_admin';
    }
    
    // Debug logging
    if ($DEBUG) {
        error_log("Role check - User role: " . ($user_role ?: 'none') . ", Allowed: " . implode(',', $allowed) . ", Session data: " . json_encode([
            'role' => $_SESSION['role'] ?? null,
            'user_type' => $_SESSION['user_type'] ?? null,
            'staff_id' => $_SESSION['staff_id'] ?? null,
            'staff_name' => $_SESSION['staff_name'] ?? null,
            'username' => $_SESSION['username'] ?? null
        ]));
    }
    
    if (!$user_role || !in_array($user_role, $allowed)) {
        json_response(false, 'error', 'Unauthorized access. Required role: ' . implode(' or ', $allowed) . ', your role: ' . ($user_role ?: 'none'));
    }
}

function must_exist($v, $name = 'param')
{
    if ($v === null || $v === '') json_response(false, 'error', "Missing parameter: {$name}");
    return $v;
}

// === CORE: strict lookup by registration number (members.member_id) or barcode
function lookup_member_strict($conn, $input)
{
    // first try exact member_id match (registration number)
    $q = "SELECT id, name, member_id, barcode, status, access_enabled, shift_type, batch_time1_id, batch_time2_id FROM members WHERE member_id = ? LIMIT 1";
    if ($stmt = $conn->prepare($q)) {
        $stmt->bind_param("s", $input);
        $stmt->execute();
        $res = $stmt->get_result();
        $m = $res->fetch_assoc();
        $stmt->close();
        if ($m) return $m;
    }

    // fallback: try barcode match
    $q2 = "SELECT id, name, member_id, barcode, status, access_enabled, shift_type, batch_time1_id, batch_time2_id FROM members WHERE barcode = ? LIMIT 1";
    if ($stmt2 = $conn->prepare($q2)) {
        $stmt2->bind_param("s", $input);
        $stmt2->execute();
        $res2 = $stmt2->get_result();
        $m2 = $res2->fetch_assoc();
        $stmt2->close();
        if ($m2) return $m2;
    }
    return null;
}

// === NEW: Staff lookup function (similar to member lookup)
function lookup_staff_flexible($conn, $input)
{
    // Clean the input
    $input = trim($input);

    // 1. Try exact staff ID match (if input is numeric)
    if (is_numeric($input)) {
        $q = "SELECT id, name, barcode, shift1_in_id, shift1_out_id, shift2_in_id, shift2_out_id FROM staff WHERE id = ? LIMIT 1";
        if ($stmt = $conn->prepare($q)) {
            $stmt->bind_param("i", intval($input));
            $stmt->execute();
            $res = $stmt->get_result();
            $staff = $res->fetch_assoc();
            $stmt->close();
            if ($staff) return $staff;
        }
    }

    // 2. Try barcode match
    $q2 = "SELECT id, name, barcode, shift1_in_id, shift1_out_id, shift2_in_id, shift2_out_id FROM staff WHERE barcode = ? LIMIT 1";
    if ($stmt2 = $conn->prepare($q2)) {
        $stmt2->bind_param("s", $input);
        $stmt2->execute();
        $res2 = $stmt2->get_result();
        $staff2 = $res2->fetch_assoc();
        $stmt2->close();
        if ($staff2) return $staff2;
    }

    // 3. Try name match (partial)
    $q3 = "SELECT id, name, barcode, shift1_in_id, shift1_out_id, shift2_in_id, shift2_out_id FROM staff WHERE name LIKE ? LIMIT 1";
    if ($stmt3 = $conn->prepare($q3)) {
        $search_term = "%{$input}%";
        $stmt3->bind_param("s", $search_term);
        $stmt3->execute();
        $res3 = $stmt3->get_result();
        $staff3 = $res3->fetch_assoc();
        $stmt3->close();
        if ($staff3) return $staff3;
    }

    return null;
}

// === Get staff with shift details
function lookup_staff_with_shifts($conn, $staff_id)
{
    $q = "SELECT s.*, 
                 bt1.time as shift1_in_time, bt1.batch_name as shift1_in_name,
                 bt2.time as shift1_out_time, bt2.batch_name as shift1_out_name,
                 bt3.time as shift2_in_time, bt3.batch_name as shift2_in_name,
                 bt4.time as shift2_out_time, bt4.batch_name as shift2_out_name
          FROM staff s
          LEFT JOIN batch_timings bt1 ON s.shift1_in_id = bt1.id
          LEFT JOIN batch_timings bt2 ON s.shift1_out_id = bt2.id
          LEFT JOIN batch_timings bt3 ON s.shift2_in_id = bt3.id
          LEFT JOIN batch_timings bt4 ON s.shift2_out_id = bt4.id
          WHERE s.id = ? LIMIT 1";
    if ($stmt = $conn->prepare($q)) {
        $stmt->bind_param("i", $staff_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $staff = $res->fetch_assoc();
        $stmt->close();
        return $staff;
    }
    return null;
}

// === Get member batch timing details
function get_member_batch_timings($conn, $batch_time1_id, $batch_time2_id = null)
{
    $batch_info = [];

    if ($batch_time1_id) {
        $q1 = "SELECT id, batch_name, time FROM member_batch_timings WHERE id = ? LIMIT 1";
        if ($stmt = $conn->prepare($q1)) {
            $stmt->bind_param("i", $batch_time1_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $batch_info['batch1'] = $res->fetch_assoc();
            $stmt->close();
        }
    }

    if ($batch_time2_id) {
        $q2 = "SELECT id, batch_name, time FROM member_batch_timings WHERE id = ? LIMIT 1";
        if ($stmt = $conn->prepare($q2)) {
            $stmt->bind_param("i", $batch_time2_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $batch_info['batch2'] = $res->fetch_assoc();
            $stmt->close();
        }
    }

    return $batch_info;
}

// === Determine member's current attendance state and next action
function determine_member_action($conn, $member_reg_no, $today, $member_data)
{
    $hasDualBatch = ($member_data['shift_type'] === '2 Batches' && !empty($member_data['batch_time2_id']));

    // Get today's attendance record using batch columns
    $q = "SELECT batch1_in, batch1_out, batch2_in, batch2_out FROM attendance 
          WHERE member_id = ? AND date = ? 
          ORDER BY id DESC LIMIT 1";

    $attendance = null;
    if ($stmt = $conn->prepare($q)) {
        $stmt->bind_param("ss", $member_reg_no, $today);
        $stmt->execute();
        $res = $stmt->get_result();
        $attendance = $res->fetch_assoc();
        $stmt->close();
    }

    if (!$attendance) {
        return ['action' => 'batch1_in', 'message' => 'Check-in for Batch 1'];
    }

    if ($hasDualBatch) {
        // Dual batch logic
        if (empty($attendance['batch1_in'])) {
            return ['action' => 'batch1_in', 'message' => 'Check-in for Batch 1'];
        } elseif (!empty($attendance['batch1_in']) && empty($attendance['batch1_out'])) {
            return ['action' => 'batch1_out', 'message' => 'Check-out from Batch 1'];
        } elseif (!empty($attendance['batch1_out']) && empty($attendance['batch2_in'])) {
            return ['action' => 'batch2_in', 'message' => 'Check-in for Batch 2'];
        } elseif (!empty($attendance['batch2_in']) && empty($attendance['batch2_out'])) {
            return ['action' => 'batch2_out', 'message' => 'Check-out from Batch 2'];
        } else {
            return ['action' => 'complete', 'message' => 'Both batches completed today'];
        }
    } else {
        // Single batch logic
        if (empty($attendance['batch1_in'])) {
            return ['action' => 'batch1_in', 'message' => 'Check-in for batch'];
        } elseif (!empty($attendance['batch1_in']) && empty($attendance['batch1_out'])) {
            return ['action' => 'batch1_out', 'message' => 'Check-out from batch'];
        } else {
            return ['action' => 'complete', 'message' => 'Batch completed today'];
        }
    }
}

// === Determine current staff shift state and next action
function determine_staff_action($conn, $staff_id, $today, $staff_data)
{
    $hasDualShift = !empty($staff_data['shift2_in_id']) && !empty($staff_data['shift2_out_id']);

    // Get today's attendance record
    $q = "SELECT shift1_in, shift1_out, shift2_in, shift2_out, in_time, out_time FROM staff_attendance 
          WHERE staff_id = ? AND DATE(COALESCE(shift1_in, shift2_in, in_time, created_at)) = ? 
          ORDER BY id DESC LIMIT 1";

    $attendance = null;
    if ($stmt = $conn->prepare($q)) {
        $stmt->bind_param("is", $staff_id, $today);
        $stmt->execute();
        $res = $stmt->get_result();
        $attendance = $res->fetch_assoc();
        $stmt->close();
    }

    if (!$attendance) {
        return ['action' => 'shift1_in', 'message' => 'Check-in for Shift 1'];
    }

    if ($hasDualShift) {
        if (empty($attendance['shift1_in']) && empty($attendance['in_time'])) {
            return ['action' => 'shift1_in', 'message' => 'Check-in for Shift 1'];
        } elseif ((!empty($attendance['shift1_in']) || !empty($attendance['in_time'])) && empty($attendance['shift1_out']) && empty($attendance['out_time'])) {
            return ['action' => 'shift1_out', 'message' => 'Check-out from Shift 1'];
        } elseif ((!empty($attendance['shift1_out']) || !empty($attendance['out_time'])) && empty($attendance['shift2_in'])) {
            return ['action' => 'shift2_in', 'message' => 'Check-in for Shift 2'];
        } elseif (!empty($attendance['shift2_in']) && empty($attendance['shift2_out'])) {
            return ['action' => 'shift2_out', 'message' => 'Check-out from Shift 2'];
        } else {
            return ['action' => 'complete', 'message' => 'All shifts completed today'];
        }
    } else {
        if (empty($attendance['shift1_in']) && empty($attendance['in_time'])) {
            return ['action' => 'shift1_in', 'message' => 'Check-in for shift'];
        } elseif ((!empty($attendance['shift1_in']) || !empty($attendance['in_time'])) && empty($attendance['shift1_out']) && empty($attendance['out_time'])) {
            return ['action' => 'shift1_out', 'message' => 'Check-out from shift'];
        } else {
            return ['action' => 'complete', 'message' => 'Shift completed today'];
        }
    }
}

// === Execute member batch action
function execute_member_action($conn, $member_reg_no, $pool_id, $member_name, $action, $today)
{
    // Get or create today's attendance record
    $att_id = null;
    $q_get = "SELECT id FROM attendance WHERE member_id = ? AND date = ? ORDER BY id DESC LIMIT 1";

    if ($stmt = $conn->prepare($q_get)) {
        $stmt->bind_param("ss", $member_reg_no, $today);
        $stmt->execute();
        $res = $stmt->get_result();
        $existing = $res->fetch_assoc();
        $stmt->close();
        if ($existing) {
            $att_id = $existing['id'];
        }
    }

    // Create new record if none exists for batch1_in or batch2_in
    if (!$att_id && in_array($action, ['batch1_in', 'batch2_in'])) {
        $q_create = "INSERT INTO attendance (pool_id, member_id, date, status, name, created_at) VALUES (?, ?, ?, 'present', ?, NOW())";
        if ($stmt = $conn->prepare($q_create)) {
            $stmt->bind_param("isss", $pool_id, $member_reg_no, $today, $member_name);
            if ($stmt->execute()) {
                $att_id = $stmt->insert_id;
                $stmt->close();
            } else {
                $stmt->close();
                return false;
            }
        }
    }

    if (!$att_id) return false;

    // Execute the specific action
    $update_query = '';
    switch ($action) {
        case 'batch1_in':
            $update_query = "UPDATE attendance SET batch1_in = NOW(), time = NOW() WHERE id = ? LIMIT 1";
            break;
        case 'batch1_out':
            $update_query = "UPDATE attendance SET batch1_out = NOW() WHERE id = ? LIMIT 1";
            break;
        case 'batch2_in':
            $update_query = "UPDATE attendance SET batch2_in = NOW() WHERE id = ? LIMIT 1";
            break;
        case 'batch2_out':
            $update_query = "UPDATE attendance SET batch2_out = NOW() WHERE id = ? LIMIT 1";
            break;
        default:
            return false;
    }

    if ($stmt = $conn->prepare($update_query)) {
        $stmt->bind_param("i", $att_id);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    return false;
}

// === Execute staff action
function execute_staff_action($conn, $staff_id, $pool_id, $action, $today)
{
    // Get or create today's attendance record
    $att_id = null;
    $q_get = "SELECT id FROM staff_attendance 
              WHERE staff_id = ? AND DATE(COALESCE(shift1_in, shift2_in, in_time, created_at)) = ? 
              ORDER BY id DESC LIMIT 1";

    if ($stmt = $conn->prepare($q_get)) {
        $stmt->bind_param("is", $staff_id, $today);
        $stmt->execute();
        $res = $stmt->get_result();
        $existing = $res->fetch_assoc();
        $stmt->close();
        if ($existing) {
            $att_id = $existing['id'];
        }
    }

    // Create new record if none exists
    if (!$att_id && in_array($action, ['shift1_in', 'shift2_in'])) {
        if ($pool_id === null || $pool_id === '') {
            $q_create = "INSERT INTO staff_attendance (staff_id, created_at) VALUES (?, NOW())";
            if ($stmt = $conn->prepare($q_create)) {
                $stmt->bind_param("i", $staff_id);
                if ($stmt->execute()) {
                    $att_id = $stmt->insert_id;
                    $stmt->close();
                } else {
                    $stmt->close();
                    return false;
                }
            }
        } else {
            $q_create = "INSERT INTO staff_attendance (staff_id, pool_id, created_at) VALUES (?, ?, NOW())";
            if ($stmt = $conn->prepare($q_create)) {
                $stmt->bind_param("ii", $staff_id, $pool_id);
                if ($stmt->execute()) {
                    $att_id = $stmt->insert_id;
                    $stmt->close();
                } else {
                    $stmt->close();
                    return false;
                }
            }
        }
    }

    if (!$att_id) return false;

    // Execute the specific action
    $update_query = '';
    switch ($action) {
        case 'shift1_in':
            $update_query = "UPDATE staff_attendance SET shift1_in = NOW(), in_time = NOW() WHERE id = ? LIMIT 1";
            break;
        case 'shift1_out':
            $update_query = "UPDATE staff_attendance SET shift1_out = NOW(), out_time = NOW() WHERE id = ? LIMIT 1";
            break;
        case 'shift2_in':
            $update_query = "UPDATE staff_attendance SET shift2_in = NOW() WHERE id = ? LIMIT 1";
            break;
        case 'shift2_out':
            $update_query = "UPDATE staff_attendance SET shift2_out = NOW() WHERE id = ? LIMIT 1";
            break;
        default:
            return false;
    }

    if ($stmt = $conn->prepare($update_query)) {
        $stmt->bind_param("i", $att_id);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    return false;
}

// === Calculate time difference in minutes
function calculate_time_diff_minutes($actual_time, $expected_time)
{
    if (!$actual_time || !$expected_time) return 0;

    $actual = new DateTime($actual_time);
    $expected = new DateTime();
    $time_parts = explode(':', $expected_time);
    $expected->setTime((int)$time_parts[0], (int)$time_parts[1], 0);

    // Set same date for comparison
    $expected->setDate($actual->format('Y'), $actual->format('m'), $actual->format('d'));

    $diff = $actual->getTimestamp() - $expected->getTimestamp();
    return intval($diff / 60); // Return difference in minutes
}

$action = req('action', '');

switch ($action) {

    // === LOOKUP MEMBER (no insert). Returns matched member info or not_found.
    case 'lookup_member':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_response(false, 'error', 'Invalid request method.');
        require_role(['branch_admin', 'staff']); // FIXED: Added staff role
        $input = must_exist(req('member_input', ''), 'member_input');
        $input = trim($input);
        if ($input === '') json_response(false, 'error', 'Empty input.');

        $member = lookup_member_strict($conn, $input);
        if (!$member) {
            json_response(false, 'not_found', 'Member not found by registration number or barcode.');
        }

        json_response(true, 'success', 'Member found.', [
            'member_pk' => intval($member['id']),
            'member_reg_no' => (string)$member['member_id'],
            'member_name' => $member['name'],
            'member_status' => $member['status'],
            'barcode' => $member['barcode'],
            'access_enabled' => $member['access_enabled'],
            'shift_type' => $member['shift_type'],
            'has_dual_batch' => ($member['shift_type'] === '2 Batches' && $member['batch_time2_id'])
        ]);
        break;

    // === NEW: LOOKUP STAFF (similar to lookup_member)
    case 'lookup_staff':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_response(false, 'error', 'Invalid request method.');
        require_role(['branch_admin', 'staff']); // FIXED: Added staff role
        $input = must_exist(req('staff_input', ''), 'staff_input');
        $input = trim($input);
        if ($input === '') json_response(false, 'error', 'Empty input.');

        $staff = lookup_staff_flexible($conn, $input);
        if (!$staff) {
            json_response(false, 'not_found', 'Staff not found by ID, barcode, or name.');
        }

        json_response(true, 'success', 'Staff found.', [
            'staff_pk' => intval($staff['id']),
            'staff_id' => intval($staff['id']),
            'staff_name' => $staff['name'],
            'barcode' => $staff['barcode'],
            'has_dual_shift' => !empty($staff['shift2_in_id']) && !empty($staff['shift2_out_id'])
        ]);
        break;

    // === MEMBER CHECK-IN: Enhanced with dual batch support
    case 'member_checkin':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_response(false, 'error', 'Invalid request method.');
        $token = req('csrf_token');
        if (!$token || $token !== $CSRF_TOKEN) json_response(false, 'error', 'Invalid CSRF token.');
        require_role(['branch_admin', 'staff']); // FIXED: Added staff role

        $raw = must_exist(req('member_id', ''), 'member_id');
        $raw = trim($raw);

        $member = lookup_member_strict($conn, $raw);
        if (!$member) {
            json_response(false, 'not_found', 'Member not found. Use exact Member ID (registration number) or barcode.');
        }

        $member_reg_no = isset($member['member_id']) && $member['member_id'] !== null && $member['member_id'] !== '' ? (string)$member['member_id'] : null;
        if ($member_reg_no === null) {
            json_response(false, 'error', 'Matched member does not have a registration number. Cannot mark attendance.');
        }

        // Check member status
        if (isset($member['status']) && $member['status'] !== 'active') {
            json_response(true, 'warning', 'Member found but is not active. Contact admin.', ['member' => $member]);
        }
        if (isset($member['access_enabled']) && $member['access_enabled'] == 0) {
            json_response(true, 'warning', 'Member access is disabled. Contact admin.', ['member' => $member]);
        }

        $pool_id = isset($_SESSION['pool_id']) ? intval($_SESSION['pool_id']) : (isset($_POST['pool_id']) ? intval($_POST['pool_id']) : null);
        $today = today_date();

        // Determine what action to take
        $member_action = determine_member_action($conn, $member_reg_no, $today, $member);

        if ($member_action['action'] === 'complete') {
            json_response(true, 'warning', $member_action['message'], ['complete' => true]);
        }

        // Execute the determined action
        $success = execute_member_action($conn, $member_reg_no, $pool_id, $member['name'], $member_action['action'], $today);

        if ($success) {
            $action_messages = [
                'batch1_in' => 'Member checked in for Batch 1',
                'batch1_out' => 'Member checked out from Batch 1',
                'batch2_in' => 'Member checked in for Batch 2',
                'batch2_out' => 'Member checked out from Batch 2'
            ];

            json_response(true, 'success', $action_messages[$member_action['action']] ?? 'Action completed', [
                'member_reg_no' => $member_reg_no,
                'member_name' => $member['name'],
                'action' => $member_action['action'],
                'has_dual_batch' => ($member['shift_type'] === '2 Batches' && $member['batch_time2_id'])
            ]);
        } else {
            if ($DEBUG) json_response(false, 'dberr', 'Failed to execute member action: ' . $member_action['action']);
            json_response(false, 'error', 'Failed to process member attendance.');
        }
        break;

    // === STAFF CHECK-IN: Enhanced with dual shift support
    case 'staff_checkin':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_response(false, 'error', 'Invalid request method.');
        $token = req('csrf_token');
        if (!$token || $token !== $CSRF_TOKEN) json_response(false, 'error', 'Invalid CSRF token.');
        require_role(['branch_admin', 'staff']); // FIXED: Added staff role

        // --- Robust parsing of staff_id: accept numeric or noisy input (e.g. "Staff-21", " 21 ", etc.)
        $raw_staff_id = req('staff_id', '');
        if ($raw_staff_id === null || $raw_staff_id === '') json_response(false, 'error', 'Missing staff_id.');

        $staff_id_clean = null;
        $raw_trim = trim($raw_staff_id);

        // if purely numeric -> use it
        if (ctype_digit($raw_trim)) {
            $staff_id_clean = intval($raw_trim);
        } else {
            // try to extract first numeric substring
            if (preg_match('/(\d+)/', $raw_trim, $m)) {
                $staff_id_clean = intval($m[1]);
            }
        }

        // If still not numeric, try flexible lookup by barcode/name using the provided value
        $pool_id = isset($_SESSION['pool_id']) ? intval($_SESSION['pool_id']) : (isset($_POST['pool_id']) ? intval($_POST['pool_id']) : null);
        $today = today_date();

        $staff = null;
        if ($staff_id_clean !== null) {
            // try to load staff with shifts by numeric id
            $staff = lookup_staff_with_shifts($conn, $staff_id_clean);
        }

        if (!$staff) {
            // fallback: use flexible lookup (barcode / name / raw input)
            $staff_flex = lookup_staff_flexible($conn, $raw_trim);
            if ($staff_flex) {
                $staff = lookup_staff_with_shifts($conn, intval($staff_flex['id']));
                // adopt clean numeric id as well
                $staff_id_clean = intval($staff_flex['id']);
            }
        }

        if (!$staff) {
            json_response(false, 'not_found', 'Staff not found. Provide numeric staff id, barcode or name.');
        }

        // final type check
        if (!is_int($staff_id_clean) || $staff_id_clean <= 0) {
            // ensure we have a usable numeric id
            if (isset($staff['id']) && is_numeric($staff['id'])) {
                $staff_id_clean = intval($staff['id']);
            } else {
                json_response(false, 'error', 'Invalid staff_id. Must be numeric or resolvable to staff record.');
            }
        }

        // Determine what action to take
        $staff_action = determine_staff_action($conn, $staff_id_clean, $today, $staff);

        if ($staff_action['action'] === 'complete') {
            json_response(true, 'warning', $staff_action['message'], ['complete' => true]);
        }

        // Execute the determined action
        $success = execute_staff_action($conn, $staff_id_clean, $pool_id, $staff_action['action'], $today);

        if ($success) {
            $action_messages = [
                'shift1_in' => 'Staff checked in for Shift 1',
                'shift1_out' => 'Staff checked out from Shift 1',
                'shift2_in' => 'Staff checked in for Shift 2',
                'shift2_out' => 'Staff checked out from Shift 2'
            ];

            json_response(true, 'success', $action_messages[$staff_action['action']] ?? 'Action completed', [
                'staff_id' => $staff_id_clean,
                'action' => $staff_action['action'],
                'staff_name' => $staff['name'],
                'has_dual_shift' => !empty($staff['shift2_in_id'])
            ]);
        } else {
            if ($DEBUG) {
                // Try to surface DB error for debugging
                $dberr = isset($conn) && $conn instanceof mysqli ? $conn->error : 'unknown';
                json_response(false, 'dberr', 'Failed to execute staff action: ' . $staff_action['action'] . ' DBERR:' . $dberr);
            }
            json_response(false, 'error', 'Failed to process staff attendance.');
        }
        break;

    // === GET PRESENT MEMBERS: Enhanced with dual batch support and late calculations
    case 'get_present_members':
        require_role(['branch_admin', 'staff']); // FIXED: Added staff role
        $date = req('date', today_date());

        $q = "SELECT
                a.id AS attendance_id,
                a.member_id AS member_reg_no,
                COALESCE(m.name, a.name) AS member_name,
                m.id AS member_pk,
                a.time,
                a.created_at,
                a.date,
                a.batch1_in,
                a.batch1_out,
                a.batch2_in,
                a.batch2_out,
                m.shift_type,
                bt1.time AS batch1_expected_time,
                bt1.batch_name AS batch1_name,
                bt2.time AS batch2_expected_time,
                bt2.batch_name AS batch2_name,
                CASE 
                    WHEN m.shift_type = '2 Batches' AND m.batch_time2_id IS NOT NULL THEN 1
                    ELSE 0
                END AS has_dual_batch
            FROM attendance a
            LEFT JOIN members m ON CAST(m.member_id AS CHAR) = CAST(a.member_id AS CHAR)
            LEFT JOIN member_batch_timings bt1 ON m.batch_time1_id = bt1.id
            LEFT JOIN member_batch_timings bt2 ON m.batch_time2_id = bt2.id
            WHERE a.date = ? OR DATE(a.created_at) = ?
            ORDER BY COALESCE(a.batch1_in, a.time, a.created_at) DESC
            LIMIT 1000";

        if ($stmt = $conn->prepare($q)) {
            $stmt->bind_param("ss", $date, $date);
            $stmt->execute();
            $res = $stmt->get_result();
            $rows = [];

            while ($r = $res->fetch_assoc()) {
                // Calculate late minutes for both batches
                $batch1_late_minutes = 0;
                $batch2_late_minutes = 0;
                $is_late = false;

                if ($r['batch1_in'] && $r['batch1_expected_time']) {
                    $batch1_late_minutes = calculate_time_diff_minutes($r['batch1_in'], $r['batch1_expected_time']);
                    if ($batch1_late_minutes > 0) $is_late = true;
                }

                if ($r['batch2_in'] && $r['batch2_expected_time']) {
                    $batch2_late_minutes = calculate_time_diff_minutes($r['batch2_in'], $r['batch2_expected_time']);
                    if ($batch2_late_minutes > 0) $is_late = true;
                }

                // Determine current status
                $status = 'Present';
                if ($r['has_dual_batch']) {
                    if ($r['batch2_out']) {
                        $status = 'Both Batches Complete';
                    } elseif ($r['batch2_in']) {
                        $status = 'Batch 2 Active';
                    } elseif ($r['batch1_out']) {
                        $status = 'Between Batches';
                    } elseif ($r['batch1_in']) {
                        $status = 'Batch 1 Active';
                    }
                } else {
                    if ($r['batch1_out']) {
                        $status = 'Batch Complete';
                    } elseif ($r['batch1_in']) {
                        $status = 'Batch Active';
                    }
                }

                $rows[] = [
                    'attendance_id' => $r['attendance_id'],
                    'id' => $r['attendance_id'], // For backward compatibility
                    'member_pk' => $r['member_pk'],
                    'member_reg_no' => $r['member_reg_no'],
                    'member_id' => $r['member_reg_no'], // For backward compatibility
                    'member_name' => $r['member_name'],
                    'time' => $r['batch1_in'] ?: $r['time'], // Primary display time
                    'created_at' => $r['created_at'],
                    'date' => $r['date'],
                    'batch1_in' => $r['batch1_in'],
                    'batch1_out' => $r['batch1_out'],
                    'batch2_in' => $r['batch2_in'],
                    'batch2_out' => $r['batch2_out'],
                    'batch1_expected_time' => $r['batch1_expected_time'],
                    'batch2_expected_time' => $r['batch2_expected_time'],
                    'batch1_name' => $r['batch1_name'],
                    'batch2_name' => $r['batch2_name'],
                    'shift_type' => $r['shift_type'],
                    'has_dual_batch' => (bool)$r['has_dual_batch'],
                    'status' => $status,
                    'is_late' => $is_late,
                    'batch1_late_minutes' => $batch1_late_minutes,
                    'batch2_late_minutes' => $batch2_late_minutes
                ];
            }
            $stmt->close();
            json_response(true, 'success', 'Present members retrieved.', ['date' => $date, 'rows' => $rows]);
        } else {
            if ($DEBUG) json_response(false, 'dberr', 'DB prepare failed (get_present_members): ' . $conn->error);
            json_response(false, 'error', 'Database error fetching present members.');
        }
        break;

    // === GET PRESENT STAFF: Enhanced with dual shift support and late calculations
    case 'get_present_staff':
        require_role(['branch_admin', 'staff']); // FIXED: Added staff role
        $date = req('date', today_date());

        $q = "SELECT 
                sa.id as attendance_id, 
                sa.staff_id, 
                s.name as staff_name,
                sa.shift1_in, sa.shift1_out, sa.shift2_in, sa.shift2_out,
                sa.in_time, sa.out_time,
                bt1.time as expected_shift1_in, bt1.batch_name as shift1_in_name,
                bt2.time as expected_shift1_out, bt2.batch_name as shift1_out_name,
                bt3.time as expected_shift2_in, bt3.batch_name as shift2_in_name,
                bt4.time as expected_shift2_out, bt4.batch_name as shift2_out_name,
                CASE 
                    WHEN s.shift2_in_id IS NOT NULL AND s.shift2_out_id IS NOT NULL THEN 1
                    ELSE 0
                END AS has_dual_shift
              FROM staff_attendance sa
              LEFT JOIN staff s ON sa.staff_id = s.id
              LEFT JOIN batch_timings bt1 ON s.shift1_in_id = bt1.id
              LEFT JOIN batch_timings bt2 ON s.shift1_out_id = bt2.id
              LEFT JOIN batch_timings bt3 ON s.shift2_in_id = bt3.id
              LEFT JOIN batch_timings bt4 ON s.shift2_out_id = bt4.id
              WHERE DATE(COALESCE(sa.shift1_in, sa.shift2_in, sa.in_time, sa.created_at)) = ?
              ORDER BY GREATEST(COALESCE(sa.shift1_in, '1900-01-01'), COALESCE(sa.shift2_in, '1900-01-01'), COALESCE(sa.in_time, '1900-01-01')) DESC
              LIMIT 1000";

        if ($stmt = $conn->prepare($q)) {
            $stmt->bind_param("s", $date);
            $stmt->execute();
            $res = $stmt->get_result();
            $rows = [];

            while ($r = $res->fetch_assoc()) {
                // Calculate late minutes for both shifts
                $shift1_in_late_minutes = 0;
                $shift2_in_late_minutes = 0;
                $is_late = false;

                // Check Shift 1 in time
                $shift1_in_time = $r['shift1_in'] ?: $r['in_time'];
                if ($shift1_in_time && $r['expected_shift1_in']) {
                    $shift1_in_late_minutes = calculate_time_diff_minutes($shift1_in_time, $r['expected_shift1_in']);
                    if ($shift1_in_late_minutes > 0) $is_late = true;
                }

                // Check Shift 2 in time
                if ($r['shift2_in'] && $r['expected_shift2_in']) {
                    $shift2_in_late_minutes = calculate_time_diff_minutes($r['shift2_in'], $r['expected_shift2_in']);
                    if ($shift2_in_late_minutes > 0) $is_late = true;
                }

                // Determine current status
                $status = 'Not Started';
                if ($r['has_dual_shift']) {
                    if ($r['shift1_out'] && $r['shift2_out']) {
                        $status = 'Completed Both Shifts';
                    } elseif ($r['shift2_in'] && !$r['shift2_out']) {
                        $status = 'Shift 2 Active';
                    } elseif (($r['shift1_out'] || $r['out_time']) && !$r['shift2_in']) {
                        $status = 'Between Shifts';
                    } elseif (($r['shift1_in'] || $r['in_time']) && !($r['shift1_out'] || $r['out_time'])) {
                        $status = 'Shift 1 Active';
                    } elseif ($r['shift1_in'] || $r['in_time']) {
                        $status = 'Active';
                    }
                } else {
                    if (($r['shift1_in'] || $r['in_time']) && ($r['shift1_out'] || $r['out_time'])) {
                        $status = 'Completed';
                    } elseif ($r['shift1_in'] || $r['in_time']) {
                        $status = 'Active';
                    }
                }

                $rows[] = [
                    'attendance_id' => $r['attendance_id'],
                    'staff_id' => $r['staff_id'],
                    'staff_name' => $r['staff_name'],
                    'shift1_in' => $r['shift1_in'],
                    'shift1_out' => $r['shift1_out'],
                    'shift2_in' => $r['shift2_in'],
                    'shift2_out' => $r['shift2_out'],
                    'in_time' => $r['in_time'],
                    'out_time' => $r['out_time'],
                    'expected_shift1_in' => $r['expected_shift1_in'],
                    'expected_shift1_out' => $r['expected_shift1_out'],
                    'expected_shift2_in' => $r['expected_shift2_in'],
                    'expected_shift2_out' => $r['expected_shift2_out'],
                    'has_dual_shift' => (bool)$r['has_dual_shift'],
                    'status' => $status,
                    'shift1_in_name' => $r['shift1_in_name'],
                    'shift1_out_name' => $r['shift1_out_name'],
                    'shift2_in_name' => $r['shift2_in_name'],
                    'shift2_out_name' => $r['shift2_out_name'],
                    'is_late' => $is_late,
                    'shift1_in_late_minutes' => $shift1_in_late_minutes,
                    'shift2_in_late_minutes' => $shift2_in_late_minutes
                ];
            }
            $stmt->close();
            json_response(true, 'success', 'Present staff retrieved.', ['date' => $date, 'rows' => $rows]);
        } else {
            if ($DEBUG) json_response(false, 'dberr', 'DB prepare failed (get_present_staff): ' . $conn->error);
            json_response(false, 'error', 'Database error fetching present staff.');
        }
        break;

    // === UNDO attendance (admin and staff can undo)
    case 'undo_attendance':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_response(false, 'error', 'Invalid request method.');
        $token = req('csrf_token');
        if (!$token || $token !== $CSRF_TOKEN) json_response(false, 'error', 'Invalid CSRF token.');
        require_role(['branch_admin', 'staff']); // FIXED: Added staff role (staff can also undo attendance)

        $type = req('type');
        $attendance_id = req('attendance_id');
        if ($attendance_id === null || $attendance_id === '' || !ctype_digit(strval($attendance_id))) json_response(false, 'error', 'Invalid attendance_id.');
        $attendance_id = intval($attendance_id);

        if ($type === 'member') $del_q = "DELETE FROM attendance WHERE id = ? LIMIT 1";
        elseif ($type === 'staff') $del_q = "DELETE FROM staff_attendance WHERE id = ? LIMIT 1";
        else json_response(false, 'error', 'Invalid type.');

        if ($stmt = $conn->prepare($del_q)) {
            $stmt->bind_param("i", $attendance_id);
            if ($stmt->execute()) {
                $affected = $stmt->affected_rows;
                $stmt->close();
                if ($affected > 0) json_response(true, 'success', 'Attendance deleted.');
                json_response(false, 'error', 'No record deleted.');
            } else {
                $err = $stmt->error;
                $stmt->close();
                if ($DEBUG) json_response(false, 'dberr', 'DB exec failed (undo): ' . $err);
                json_response(false, 'error', 'Failed to delete.');
            }
        } else {
            if ($DEBUG) json_response(false, 'dberr', 'DB prepare failed (undo): ' . $conn->error);
            json_response(false, 'error', 'Database error deleting attendance.');
        }
        break;

    // === CSRF token return ===
    case 'get_csrf':
        json_response(true, 'success', 'CSRF token', ['csrf_token' => $CSRF_TOKEN]);
        break;

    default:
        json_response(false, 'error', 'Unknown action. Allowed: lookup_member, lookup_staff, member_checkin, staff_checkin, get_present_members, get_present_staff, undo_attendance, get_csrf.');
        break;
}

// Close database connection if it exists
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}