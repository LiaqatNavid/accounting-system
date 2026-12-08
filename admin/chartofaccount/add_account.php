<?php
session_start();
include "../../includes/auth_check.php";
include "../../config/db.php";
include "../../includes/audit_helper.php";

$CLASS_MAP = [
    'Assets'    => 1,
    'Liability' => 2,
    'Capital'   => 3,
    'Income'    => 4,
    'Revenue'   => 4,
    'Expense'   => 5,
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
            strlen($parts[3]),
        ];
    }
    return null;
}

function acc_generate_next_code(mysqli $conn, int $level, string $parentNo, string $class, array $classMap): string {
    if ($level < 1 || $level > 4) {
        return '';
    }

    if ($level === 1) {
        $preferred = acc_get_class_code($class, $classMap);
        $used = [];
        $res = mysqli_query($conn, "SELECT ACCOUNT_NO FROM chart_of_account WHERE CONTROL_LEVEL = 1");
        while ($r = mysqli_fetch_assoc($res)) {
            $seg = acc_parse_segments($r['ACCOUNT_NO']);
            if ($seg !== null) {
                $used[$seg[0]] = true;
            }
        }
        $nextSeg = $preferred;
        if (isset($used[$nextSeg])) {
            $nextSeg = 1;
            while (isset($used[$nextSeg]) && $nextSeg < 99) {
                $nextSeg++;
            }
        }
        return sprintf('%02d-00-00-000', $nextSeg);
    }

    $parentSeg = acc_parse_segments($parentNo);
    if ($parentSeg === null) {
        return '';
    }

    $p0 = sprintf('%02d', $parentSeg[0]);
    $p1 = sprintf('%02d', $parentSeg[1]);
    $p2 = sprintf('%02d', $parentSeg[2]);
    $suffixLen = ($parentSeg[4] >= 4) ? 4 : 3;

    if ($level === 2) {
        $like = mysqli_real_escape_string($conn, $p0 . '-%');
        $res = mysqli_query($conn, "SELECT ACCOUNT_NO FROM chart_of_account WHERE ACCOUNT_NO LIKE '$like'");
        $max = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $seg = acc_parse_segments($r['ACCOUNT_NO']);
            if ($seg !== null && $seg[0] === $parentSeg[0] && $seg[1] > $max) {
                $max = $seg[1];
            }
        }
        return sprintf('%02d-%02d-00-%0' . $suffixLen . 'd', $parentSeg[0], $max + 1, 0);
    }

    if ($level === 3) {
        $like = mysqli_real_escape_string($conn, $p0 . '-' . $p1 . '-%');
        $res = mysqli_query($conn, "SELECT ACCOUNT_NO FROM chart_of_account WHERE ACCOUNT_NO LIKE '$like'");
        $max = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $seg = acc_parse_segments($r['ACCOUNT_NO']);
            if ($seg !== null && $seg[0] === $parentSeg[0] && $seg[1] === $parentSeg[1] && $seg[2] > $max) {
                $max = $seg[2];
            }
        }
        return sprintf('%02d-%02d-%02d-%0' . $suffixLen . 'd', $parentSeg[0], $parentSeg[1], $max + 1, 0);
    }

    $like = mysqli_real_escape_string($conn, $p0 . '-' . $p1 . '-' . $p2 . '-%');
    $res = mysqli_query($conn, "SELECT ACCOUNT_NO FROM chart_of_account WHERE ACCOUNT_NO LIKE '$like'");
    $max = 0;
    while ($r = mysqli_fetch_assoc($res)) {
        $seg = acc_parse_segments($r['ACCOUNT_NO']);
        if ($seg !== null && $seg[0] === $parentSeg[0] && $seg[1] === $parentSeg[1] && $seg[2] === $parentSeg[2] && $seg[3] > $max) {
            $max = $seg[3];
        }
    }
    return sprintf('%02d-%02d-%02d-%0' . $suffixLen . 'd', $parentSeg[0], $parentSeg[1], $parentSeg[2], $max + 1);
}

/* AJAX endpoint for automatic Account No preview */
if (isset($_GET['action']) && $_GET['action'] === 'next_code') {
    header('Content-Type: application/json');
    $level  = intval($_GET['level'] ?? 0);
    $parent = trim($_GET['parent'] ?? '');
    $class  = trim($_GET['class'] ?? 'Assets');

    $parentClass = $class;
    $parentClassCode = acc_get_class_code($class, $CLASS_MAP);
    if ($level > 1 && $parent !== '') {
        $safeParent = mysqli_real_escape_string($conn, $parent);
        $pRes = mysqli_query($conn, "SELECT CLASS, CLASS_CODE FROM chart_of_account WHERE ACCOUNT_NO='$safeParent' LIMIT 1");
        if ($pRow = mysqli_fetch_assoc($pRes)) {
            $parentClass = $pRow['CLASS'] ?: $class;
            $parentClassCode = intval($pRow['CLASS_CODE'] ?: acc_get_class_code($parentClass, $CLASS_MAP));
        }
    }

    echo json_encode([
        'code'       => acc_generate_next_code($conn, $level, $parent, $parentClass, $CLASS_MAP),
        'class'      => $parentClass,
        'class_code' => $parentClassCode,
        'status'     => ($level === 4) ? 'Detail' : 'Control',
    ]);
    exit();
}

if (isset($_POST['add_account'])) {
    $control_level = intval($_POST['control_level'] ?? 0);
    $parent_no     = trim($_POST['parent_account'] ?? '');
    $account_desc  = mysqli_real_escape_string($conn, trim($_POST['account_description'] ?? ''));
    $class         = trim($_POST['class'] ?? '');
    $acc_status    = mysqli_real_escape_string($conn, trim($_POST['acc_status'] ?? 'ACTIVE'));
    $recorddate    = date('Y-m-d');

    if ($control_level > 1 && $parent_no !== '') {
        $safeParent = mysqli_real_escape_string($conn, $parent_no);
        $pRes = mysqli_query($conn, "SELECT CLASS, CLASS_CODE FROM chart_of_account WHERE ACCOUNT_NO='$safeParent' LIMIT 1");
        if ($pRow = mysqli_fetch_assoc($pRes)) {
            if ($class === '' && !empty($pRow['CLASS'])) {
                $class = $pRow['CLASS'];
            }
            $class_code = intval($pRow['CLASS_CODE'] ?: acc_get_class_code($class, $CLASS_MAP));
        } else {
            $class_code = acc_get_class_code($class, $CLASS_MAP);
        }
    } else {
        $class_code = intval($_POST['class_code'] ?? 0);
        if ($class_code <= 0) {
            $class_code = acc_get_class_code($class, $CLASS_MAP);
        }
    }

    $status     = ($control_level === 4) ? 'Detail' : 'Control';
    $account_no = acc_generate_next_code($conn, $control_level, $parent_no, $class, $CLASS_MAP);

    if ($account_no === '' || $account_desc === '' || $class === '' || $control_level < 1 || $control_level > 4) {
        $message = "<div class='alert alert-danger'>Please select Class, Status, Control Level, Parent Account (for levels 2-4), and Description.</div>";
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

// Load parent accounts by control level (1, 2, 3)
$parentsByLevel = [1 => [], 2 => [], 3 => []];
$pRes = mysqli_query($conn, "SELECT ACCOUNT_NO, ACCOUNT_DESCRIPTION, CLASS, CLASS_CODE, CONTROL_LEVEL FROM chart_of_account WHERE CONTROL_LEVEL IN (1,2,3) ORDER BY ACCOUNT_NO ASC");
while ($pRow = mysqli_fetch_assoc($pRes)) {
    $lvl = intval($pRow['CONTROL_LEVEL']);
    $parentsByLevel[$lvl][] = [
        'account_no'  => $pRow['ACCOUNT_NO'],
        'description' => $pRow['ACCOUNT_DESCRIPTION'],
        'class'       => $pRow['CLASS'],
        'class_code'  => intval($pRow['CLASS_CODE'] ?: acc_get_class_code((string) $pRow['CLASS'], $CLASS_MAP)),
    ];
}

include "../../includes/header.php";
?>

<div class="container mt-4">
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h3 class="mb-1"><i class="bi bi-plus-circle text-success"></i> New Account Registration</h3>
        <div class="text-muted small">Account No is automatically assigned by the system based on Class, Status, Control Level, and Parent Account.</div>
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
    <span class="badge bg-light text-success">Account No: Auto-Assigned by Level</span>
</div>
<div class="card-body p-4">
<form method="POST" id="addAccountForm">
    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <label class="form-label fw-bold">1. Class</label>
            <select name="class" id="classSelect" class="form-select" required>
                <option value="">Select Class</option>
                <option value="Assets">Assets</option>
                <option value="Liability">Liability</option>
                <option value="Capital">Capital</option>
                <option value="Income">Income</option>
                <option value="Revenue">Revenue</option>
                <option value="Expense">Expense</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label fw-bold">2. Status</label>
            <select name="status" id="statusSelect" class="form-select" required>
                <option value="">Select Status</option>
                <option value="Control">Control</option>
                <option value="Detail">Detail</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label fw-bold">3. Control Level</label>
            <select name="control_level" id="controlLevelSelect" class="form-select" required>
                <option value="">Select Level</option>
                <option value="1">Level 1 (Main)</option>
                <option value="2">Level 2 (Group)</option>
                <option value="3">Level 3 (Control)</option>
                <option value="4">Level 4 (Detail)</option>
            </select>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-6" id="parentAccountWrap" style="display:none;">
            <label class="form-label fw-bold">4. Parent Account</label>
            <select name="parent_account" id="parentAccountSelect" class="form-select">
                <option value="">Select Parent Account</option>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label fw-bold">Account No (System Assigned)</label>
            <input type="text" name="account_no" id="accountNoInput" class="form-control bg-light fw-bold text-primary" placeholder="Auto-generated" readonly required>
        </div>
        <div class="col-md-3">
            <label class="form-label fw-bold">Class Code</label>
            <input type="text" name="class_code" id="classCodeInput" class="form-control bg-light" placeholder="1-5" readonly required>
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
const parentsByLevel = <?php echo json_encode($parentsByLevel); ?>;
const classCodeMap = { 'Assets': 1, 'Liability': 2, 'Capital': 3, 'Income': 4, 'Revenue': 4, 'Expense': 5 };

$(document).ready(function() {
    function syncLevelOptionsByStatus(statusVal) {
        var $lvl = $('#controlLevelSelect');
        if (statusVal === 'Detail') {
            $lvl.find('option[value="1"], option[value="2"], option[value="3"]').prop('disabled', true);
            $lvl.find('option[value="4"]').prop('disabled', false);
            $lvl.val('4');
        } else if (statusVal === 'Control') {
            $lvl.find('option[value="1"], option[value="2"], option[value="3"]').prop('disabled', false);
            $lvl.find('option[value="4"]').prop('disabled', true);
            if ($lvl.val() === '4' || !$lvl.val()) $lvl.val('1');
        } else {
            $lvl.find('option').prop('disabled', false);
        }
    }

    function populateParents(level) {
        var $parent = $('#parentAccountSelect').empty();
        if (!level || level <= 1) {
            $('#parentAccountWrap').hide();
            $parent.prop('required', false).append('<option value="">None (Top-Level Account)</option>');
            return;
        }
        $('#parentAccountWrap').show();
        $parent.prop('required', true);
        var neededParentLevel = level - 1;
        var selectedClass = $('#classSelect').val() || '';
        var rawList = parentsByLevel[neededParentLevel] || [];
        var list = rawList.filter(function(item) {
            if (!selectedClass) return true;
            if ((selectedClass === 'Income' || selectedClass === 'Revenue') && (item.class === 'Income' || item.class === 'Revenue')) return true;
            return item.class === selectedClass;
        });
        if (list.length === 0) list = rawList;

        $parent.append('<option value="">Select Level ' + neededParentLevel + ' Parent...</option>');
        list.forEach(function(item) {
            $parent.append('<option value="' + $('<div>').text(item.account_no).html() + '">' + $('<div>').text(item.account_no + ' - ' + item.description).html() + '</option>');
        });
    }

    function refreshNextCode() {
        var cls = $('#classSelect').val() || '';
        var statusVal = $('#statusSelect').val() || '';
        var level = parseInt($('#controlLevelSelect').val() || '0', 10);
        var parent = $('#parentAccountSelect').val() || '';

        $('#classCodeInput').val(cls ? (classCodeMap[cls] || 1) : '');

        if (!cls || !statusVal || !level || (level > 1 && !parent)) {
            $('#accountNoInput').val('');
            return;
        }

        $.getJSON('add_account.php', { action: 'next_code', level: level, parent: parent, class: cls }, function(resp) {
            if (resp && resp.code) {
                $('#accountNoInput').val(resp.code);
                if (resp.class_code) $('#classCodeInput').val(resp.class_code);
            }
        });
    }

    $('#classSelect').on('change', function() {
        populateParents(parseInt($('#controlLevelSelect').val() || '0', 10));
        refreshNextCode();
    });
    $('#statusSelect').on('change', function() {
        syncLevelOptionsByStatus($(this).val());
        populateParents(parseInt($('#controlLevelSelect').val() || '0', 10));
        refreshNextCode();
    });
    $('#controlLevelSelect').on('change', function() {
        var lvl = parseInt($(this).val() || '0', 10);
        if (lvl === 4) { $('#statusSelect').val('Detail'); syncLevelOptionsByStatus('Detail'); }
        else if (lvl >= 1 && lvl <= 3) { $('#statusSelect').val('Control'); syncLevelOptionsByStatus('Control'); }
        populateParents(lvl);
        refreshNextCode();
    });
    $('#parentAccountSelect').on('change', refreshNextCode);
});
</script>

<?php include "../../includes/footer.php"; ?>
