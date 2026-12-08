<?php
session_start();
include "../../includes/auth_check.php";
include "../../config/db.php";
include "../../includes/audit_helper.php";

$CLASS_MAP = [
    'Assets'        => 1,
    'Expense'       => 2,
    'Expenses'      => 2,
    'Liability'     => 3,
    'Liabilities'   => 3,
    'Income'        => 4,
    'Revenue'       => 4,
    'Owners Equity' => 5,
    'Capital'       => 5,
];

function acc_get_class_code(string $class, array $classMap): int {
    return $classMap[$class] ?? 1;
}

function acc_parse_segments(string $accNo): ?array {
    $parts = explode('-', trim($accNo));
    if (count($parts) === 4 && ctype_digit($parts[0]) && ctype_digit($parts[1]) && ctype_digit($parts[2]) && ctype_digit($parts[3])) {
        return [
            intval($parts[0]),
            intval($parts[1]),
            intval($parts[2]),
            intval($parts[3]),
        ];
    }
    return null;
}

function acc_generate_next_code_by_class_level(mysqli $conn, string $class, int $level, array $classMap): string {
    if ($class === '' || $level < 1 || $level > 4) {
        return '';
    }

    $classNum = acc_get_class_code($class, $classMap);
    $p0 = sprintf('%02d', $classNum);

    if ($level === 1) {
        return sprintf('%02d-00-00-0000', $classNum);
    }

    $like = mysqli_real_escape_string($conn, $p0 . '-%');
    $res = mysqli_query($conn, "SELECT ACCOUNT_NO, CONTROL_LEVEL FROM chart_of_account WHERE ACCOUNT_NO LIKE '$like' ORDER BY ACCOUNT_NO ASC");

    $maxL2 = 0;
    $latestL2 = 1;
    $maxL3ByL2 = [];
    $latestL3 = [1, 1];
    $maxL4ByL2L3 = [];

    while ($r = mysqli_fetch_assoc($res)) {
        $seg = acc_parse_segments($r['ACCOUNT_NO']);
        if ($seg === null || $seg[0] !== $classNum) {
            continue;
        }
        $s2 = $seg[1];
        $s3 = $seg[2];
        $s4 = $seg[3];

        if ($s2 > $maxL2) {
            $maxL2 = $s2;
        }
        if ($s2 > 0 && $s3 === 0 && $s4 === 0) {
            $latestL2 = $s2;
        }
        if ($s2 > 0 && $s3 > 0) {
            if (!isset($maxL3ByL2[$s2]) || $s3 > $maxL3ByL2[$s2]) {
                $maxL3ByL2[$s2] = $s3;
            }
            if ($s4 === 0) {
                $latestL3 = [$s2, $s3];
            }
        }
        if ($s2 > 0 && $s3 > 0 && $s4 > 0) {
            $k = $s2 . '-' . $s3;
            if (!isset($maxL4ByL2L3[$k]) || $s4 > $maxL4ByL2L3[$k]) {
                $maxL4ByL2L3[$k] = $s4;
            }
        }
    }

    if ($level === 2) {
        return sprintf('%02d-%02d-00-0000', $classNum, $maxL2 + 1);
    }

    if ($level === 3) {
        $targetL2 = ($maxL2 > 0) ? $latestL2 : 1;
        $nextL3 = ($maxL3ByL2[$targetL2] ?? 0) + 1;
        return sprintf('%02d-%02d-%02d-0000', $classNum, $targetL2, $nextL3);
    }

    // Level 4
    $targetL2 = $latestL3[0];
    $targetL3 = $latestL3[1];
    if ($maxL2 > 0 && empty($maxL3ByL2)) {
        $targetL2 = $latestL2;
        $targetL3 = 1;
    }
    $k = $targetL2 . '-' . $targetL3;
    $nextL4 = ($maxL4ByL2L3[$k] ?? 0) + 1;
    return sprintf('%02d-%02d-%02d-%04d', $classNum, $targetL2, $targetL3, $nextL4);
}

/* AJAX endpoint for automatic Account No preview */
if (isset($_GET['action']) && $_GET['action'] === 'next_code') {
    header('Content-Type: application/json');
    $class = trim($_GET['class'] ?? '');
    $level = intval($_GET['level'] ?? 0);
    echo json_encode([
        'code' => acc_generate_next_code_by_class_level($conn, $class, $level, $CLASS_MAP),
    ]);
    exit();
}

if (isset($_POST['add_account'])) {
    $class         = trim($_POST['class'] ?? '');
    $control_level = intval($_POST['control_level'] ?? 0);
    $account_desc  = mysqli_real_escape_string($conn, trim($_POST['account_description'] ?? ''));
    $acc_status    = mysqli_real_escape_string($conn, trim($_POST['acc_status'] ?? 'ACTIVE'));
    $recorddate    = date('Y-m-d');

    $class_code = acc_get_class_code($class, $CLASS_MAP);
    $status     = ($control_level === 4) ? 'Detail' : 'Control';
    $account_no = acc_generate_next_code_by_class_level($conn, $class, $control_level, $CLASS_MAP);

    if ($account_no === '' || $account_desc === '' || $class === '' || $control_level < 1 || $control_level > 4) {
        $message = "<div class='alert alert-danger'>Please select Class, Control Level, and enter Description.</div>";
    } else {
        $safe_acc_no = mysqli_real_escape_string($conn, $account_no);
        $safe_class  = mysqli_real_escape_string($conn, $class);
        $safe_status = mysqli_real_escape_string($conn, $status);

        $check = mysqli_query($conn, "SELECT ACCOUNT_NO FROM chart_of_account WHERE ACCOUNT_NO='$safe_acc_no'");
        if (mysqli_num_rows($check) > 0) {
            $message = "<div class='alert alert-danger'>Account Number <strong>" . htmlspecialchars($account_no) . "</strong> already exists!</div>";
        } else {
            $max_id_res = mysqli_query($conn, "SELECT MAX(RECORD_ID) AS max_id FROM chart_of_account");
            $max_id_row = mysqli_fetch_assoc($max_id_res);
            $next_record_id = intval($max_id_row['max_id'] ?? 0) + 1;

            $insert = "INSERT INTO chart_of_account
                       (RECORD_ID, ACCOUNT_NO, ACCOUNT_DESCRIPTION, CLASS, STATUS,
                        RECORDDATE, CLASS_CODE, CONTROL_LEVEL, ACC_STATUS)
                       VALUES
                       ('$next_record_id', '$safe_acc_no', '$account_desc', '$safe_class', '$safe_status',
                        '$recorddate', '$class_code', '$control_level', '$acc_status')";

            if (mysqli_query($conn, $insert)) {
                $message = "<div class='alert alert-success alert-dismissible fade show'>
                    <i class='bi bi-check-circle-fill'></i> Account <strong>" . htmlspecialchars($account_no) . "</strong> (" . htmlspecialchars($_POST['account_description']) . ") Registered Successfully!
                    <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                </div>";
            } else {
                $message = "<div class='alert alert-danger'>Error: " . mysqli_error($conn) . "</div>";
            }
        }
    }
}

include "../../includes/header.php";
?>

<div class="container mt-4">
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h3 class="mb-1"><i class="bi bi-plus-circle text-success"></i> New Account Registration</h3>
        <div class="text-muted small">Select Class and Control Level — Account No (<code>00-00-00-0000</code>) is automatically assigned by the system.</div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?php echo $base_url; ?>admin/chartofaccount/chartofaccount.php" class="btn btn-sm btn-outline-primary"><i class="bi bi-list-ul"></i> Account List</a>
        <a href="<?php echo $base_url; ?>admin/chartofaccount/add_account.php" class="btn btn-sm btn-success active"><i class="bi bi-plus-circle"></i> New Account Registration</a>
        <a href="<?php echo $base_url; ?>admin/chartofaccount/status_manager.php" class="btn btn-sm btn-warning text-dark fw-semibold"><i class="bi bi-toggle-on"></i> Active / Passive &amp; Edit</a>
    </div>
</div>

<?php if (isset($message)) echo $message; ?>

<div class="card shadow">
<div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
    <h5 class="mb-0"><i class="bi bi-journal-plus"></i> Account Registration Form</h5>
    <span class="badge bg-light text-success">Code Format: 00-00-00-0000</span>
</div>
<div class="card-body p-4">
<form method="POST" id="addAccountForm">
    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <label class="form-label fw-bold">Class</label>
            <select name="class" id="classSelect" class="form-select" required>
                <option value="">Select Class</option>
                <option value="Assets">1. Assets (01)</option>
                <option value="Expenses">2. Expenses (02)</option>
                <option value="Liabilities">3. Liabilities (03)</option>
                <option value="Income">4. Income (04)</option>
                <option value="Owners Equity">5. Owners Equity (05)</option>
            </select>
        </div>

        <div class="col-md-4">
            <label class="form-label fw-bold">Control Level</label>
            <select name="control_level" id="controlLevelSelect" class="form-select" required>
                <option value="">Select Control Level</option>
                <option value="1">Level I — Account Heads (00-00-00-0000)</option>
                <option value="2">Level II — Head Type (00-00-00-0000)</option>
                <option value="3">Level III — Sub Heads (00-00-00-0000)</option>
                <option value="4">Level IV — Sub Heads Details (00-00-00-0000)</option>
            </select>
        </div>

        <div class="col-md-4">
            <label class="form-label fw-bold">Account No</label>
            <input type="text" name="account_no" id="accountNoInput" class="form-control bg-light fw-bold text-primary" placeholder="00-00-00-0000" readonly required>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-8">
            <label class="form-label fw-bold">Description</label>
            <input type="text" name="account_description" class="form-control" placeholder="Account Description" required>
        </div>
        <div class="col-md-4">
            <label class="form-label fw-bold">Account Status</label>
            <div class="btn-group w-100" role="group">
                <input type="radio" class="btn-check" name="acc_status" id="add_status_active" value="ACTIVE" checked>
                <label class="btn btn-outline-success" for="add_status_active"><i class="bi bi-check-circle"></i> Active</label>
                <input type="radio" class="btn-check" name="acc_status" id="add_status_passive" value="PASSIVE">
                <label class="btn btn-outline-warning text-dark" for="add_status_passive"><i class="bi bi-pause-circle"></i> Passive</label>
            </div>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button type="submit" name="add_account" class="btn btn-success px-4"><i class="bi bi-check-lg"></i> Register Account</button>
        <a href="<?php echo $base_url; ?>admin/chartofaccount/chartofaccount.php" class="btn btn-secondary px-4">Back to List</a>
    </div>
</form>
</div>
</div>
</div>

<script src="<?php echo $base_url; ?>assets/js/jquery-3.7.0.min.js"></script>
<script>
$(document).ready(function() {
    function refreshNextCode() {
        var cls = $('#classSelect').val() || '';
        var level = $('#controlLevelSelect').val() || '';
        if (!cls || !level) {
            $('#accountNoInput').val('');
            return;
        }
        $.getJSON('add_account.php', { action: 'next_code', class: cls, level: level }, function(resp) {
            if (resp && resp.code) {
                $('#accountNoInput').val(resp.code);
            }
        });
    }

    $('#classSelect, #controlLevelSelect').on('change', refreshNextCode);
});
</script>

<?php include "../../includes/footer.php"; ?>
