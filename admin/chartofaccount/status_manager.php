<?php
session_start();
include "../../includes/auth_check.php";
include "../../config/db.php";
include "../../includes/audit_helper.php";

if (isset($_GET['toggle_status'])) {
    $id = intval($_GET['id'] ?? 0);
    $acc_no = isset($_GET['account_no']) ? mysqli_real_escape_string($conn, trim($_GET['account_no'])) : '';
    $new_status = (isset($_GET['new_status']) && strtoupper($_GET['new_status']) === 'PASSIVE') ? 'PASSIVE' : 'ACTIVE';

    $whereClause = ($id > 0) ? "RECORD_ID = $id" : "ACCOUNT_NO = '$acc_no'";
    if ($id > 0 || $acc_no !== '') {
        $update = mysqli_query($conn, "UPDATE chart_of_account SET ACC_STATUS='$new_status' WHERE $whereClause");
        if ($update) {
            $statusBadge = ($new_status === 'ACTIVE') ? 'Active' : 'Passive';
            $msgType = ($new_status === 'ACTIVE') ? 'success' : 'warning';
            $message = "<div class='alert alert-{$msgType} alert-dismissible fade show d-flex align-items-center gap-2'>
                <i class='bi bi-info-circle-fill'></i> Account <strong>" . htmlspecialchars($acc_no ?: $id) . "</strong> is now <strong>{$statusBadge}</strong>.
                <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
            </div>";
        } else {
            $message = "<div class='alert alert-danger'>Error: " . mysqli_error($conn) . "</div>";
        }
    }
}

$statsRes = mysqli_query($conn, "SELECT 
    COUNT(*) AS total,
    SUM(CASE WHEN UPPER(ACC_STATUS) = 'ACTIVE' THEN 1 ELSE 0 END) AS active_count,
    SUM(CASE WHEN UPPER(ACC_STATUS) = 'PASSIVE' THEN 1 ELSE 0 END) AS passive_count
    FROM chart_of_account");
$stats = mysqli_fetch_assoc($statsRes);
$totalCount = intval($stats['total'] ?? 0);
$activeCount = intval($stats['active_count'] ?? 0);
$passiveCount = intval($stats['passive_count'] ?? 0);

include "../../includes/header.php";
?>

<link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/jquery.dataTables.min.css">

<div class="container-fluid mt-4">
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h3 class="mb-1"><i class="bi bi-toggle-on text-warning"></i> Chart of Accounts — Active / Passive &amp; Edit</h3>
        <div class="text-muted small">Change any account from Active to Passive or Passive to Active, or open Edit.</div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?php echo $base_url; ?>admin/chartofaccount/chartofaccount.php" class="btn btn-sm btn-outline-primary"><i class="bi bi-list-ul"></i> Account List</a>
        <a href="<?php echo $base_url; ?>admin/chartofaccount/add_account.php" class="btn btn-sm btn-success"><i class="bi bi-plus-circle"></i> New Account Registration</a>
        <a href="<?php echo $base_url; ?>admin/chartofaccount/status_manager.php" class="btn btn-sm btn-warning text-dark fw-semibold active"><i class="bi bi-toggle-on"></i> Active / Passive &amp; Edit</a>
    </div>
</div>

<?php if (isset($message)) echo $message; ?>

<div class="card shadow">
<div class="card-header bg-primary text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h5 class="mb-0"><i class="bi bi-sliders"></i> Manage Account Status &amp; Edit</h5>
    <div class="btn-group btn-group-sm" role="group">
        <button type="button" class="btn btn-light active fw-semibold status-filter-btn" data-filter="">All <span class="badge bg-secondary ms-1"><?php echo $totalCount; ?></span></button>
        <button type="button" class="btn btn-outline-light fw-semibold status-filter-btn" data-filter="ACTIVE">Active <span class="badge bg-success ms-1"><?php echo $activeCount; ?></span></button>
        <button type="button" class="btn btn-outline-light fw-semibold status-filter-btn" data-filter="PASSIVE">Passive <span class="badge bg-warning text-dark ms-1"><?php echo $passiveCount; ?></span></button>
    </div>
</div>
<div class="card-body p-2">
<table id="statusManagerTable" class="table table-striped table-hover table-sm table-bordered">
<thead class="table-primary text-white">
<tr>
<th>ID</th><th>Account No</th><th>Description</th><th>Class</th><th>Type</th><th>Level</th><th>Current Status</th><th style="min-width:210px;">Change Status / Edit</th>
</tr>
</thead>
<tbody>
<?php
$result = mysqli_query($conn, "SELECT * FROM chart_of_account ORDER BY ACCOUNT_NO ASC");
while ($row = mysqli_fetch_assoc($result)) {
    $id = intval($row['RECORD_ID']);
    $acc_no = htmlspecialchars($row['ACCOUNT_NO']);
    $acc_desc = htmlspecialchars($row['ACCOUNT_DESCRIPTION']);
    $class = htmlspecialchars($row['CLASS']);
    $status = htmlspecialchars($row['STATUS']);
    $control = htmlspecialchars($row['CONTROL_LEVEL']);
    $acc_status = strtoupper(trim($row['ACC_STATUS'] ?? 'ACTIVE'));
    $isActive = ($acc_status === 'ACTIVE');
    $badgeClass = $isActive ? 'bg-success' : 'bg-warning text-dark';

    if ($isActive) {
        $toggleBtn = "<a href='?toggle_status=1&id={$id}&account_no=" . urlencode($row['ACCOUNT_NO']) . "&new_status=PASSIVE' class='btn btn-sm btn-warning text-dark me-1' onclick=\"return confirm('Change {$acc_no} from ACTIVE to PASSIVE?')\"><i class='bi bi-pause-circle'></i> Make Passive</a>";
    } else {
        $toggleBtn = "<a href='?toggle_status=1&id={$id}&account_no=" . urlencode($row['ACCOUNT_NO']) . "&new_status=ACTIVE' class='btn btn-sm btn-success me-1' onclick=\"return confirm('Change {$acc_no} from PASSIVE to ACTIVE?')\"><i class='bi bi-play-circle'></i> Make Active</a>";
    }

    echo "<tr>
        <td>{$id}</td>
        <td><code>{$acc_no}</code></td>
        <td>{$acc_desc}</td>
        <td><span class='badge bg-info text-dark'>{$class}</span></td>
        <td><span class='badge bg-primary'>{$status}</span></td>
        <td>{$control}</td>
        <td><span class='badge {$badgeClass}'>{$acc_status}</span></td>
        <td style='white-space:nowrap;'>
            {$toggleBtn}
            <a href='{$base_url}admin/chartofaccount/edit_account.php?id={$id}&account_no=" . urlencode($row['ACCOUNT_NO']) . "' class='btn btn-sm btn-primary'><i class='bi bi-pencil-square'></i> Edit</a>
        </td>
    </tr>";
}
?>
</tbody>
</table>
</div>
</div>
</div>

<script src="<?php echo $base_url; ?>assets/js/jquery-3.7.0.min.js"></script>
<script src="<?php echo $base_url; ?>assets/js/jquery.dataTables.min.js"></script>
<script>
$(document).ready(function() {
    var table = $('#statusManagerTable').DataTable({ pageLength: 25, columnDefs: [{ orderable: false, targets: 7 }] });
    $('.status-filter-btn').on('click', function() {
        $('.status-filter-btn').removeClass('btn-light active').addClass('btn-outline-light');
        $(this).removeClass('btn-outline-light').addClass('btn-light active');
        table.column(6).search($(this).data('filter') || '').draw();
    });
});
</script>

<?php include "../../includes/footer.php"; ?>
