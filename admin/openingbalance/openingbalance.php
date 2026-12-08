<?php
session_start();
include "../../includes/auth_check.php";
include "../../config/db.php";
include "../../includes/audit_helper.php";

/* ===============================
   DELETE RECORD
================================ */
if (isset($_GET['delete_id'])) {
    $id = intval($_GET['delete_id']);
    $auditRow = mysqli_fetch_assoc(mysqli_query($conn, "
        SELECT RECORD_ID, ACCOUNT_NO, BALANCE_DATE, DEBIT, CREDIT
        FROM opening_balance
        WHERE RECORD_ID = $id
    "));

    if ($auditRow && mysqli_query($conn, "DELETE FROM opening_balance WHERE RECORD_ID = $id")) {
        audit_log_delete(
            $conn,
            'opening_balance',
            (string) $id,
            'Opening Balance #' . $id,
            [
                'account_no' => $auditRow['ACCOUNT_NO'] ?? '',
                'balance_date' => $auditRow['BALANCE_DATE'] ?? '',
                'debit' => $auditRow['DEBIT'] ?? 0,
                'credit' => $auditRow['CREDIT'] ?? 0
            ]
        );
        header("Location: openingbalance.php");
        exit();
    } else {
        $message = "<div class='alert alert-danger'>Error deleting record.</div>";
    }
}

include "../../includes/header.php";
?>

<link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/jquery.dataTables.min.css">

<div class="container-fluid mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h3 class="mb-0"><i class="bi bi-wallet2 text-primary"></i> Opening Balance — List</h3>
            <div class="text-muted small">View, edit, or delete opening balance entries.</div>
        </div>
        <div class="d-flex gap-2">
            <a href="<?php echo $base_url; ?>admin/openingbalance/openingbalance.php" class="btn btn-sm btn-primary active"><i class="bi bi-list-ul"></i> Opening Balance List</a>
            <a href="<?php echo $base_url; ?>admin/openingbalance/add_opening.php" class="btn btn-sm btn-success"><i class="bi bi-plus-circle"></i> Add Opening Balance</a>
        </div>
    </div>

    <?php if (isset($message)) echo $message; ?>

    <?php
    $totRes = mysqli_query($conn, "SELECT COALESCE(SUM(DEBIT),0) AS total_debit, COALESCE(SUM(CREDIT),0) AS total_credit, COUNT(*) AS total_rows FROM opening_balance");
    $totRow = $totRes ? mysqli_fetch_assoc($totRes) : ['total_debit' => 0, 'total_credit' => 0, 'total_rows' => 0];
    $totalDebit  = floatval($totRow['total_debit'] ?? 0);
    $totalCredit = floatval($totRow['total_credit'] ?? 0);
    $netDiff     = $totalDebit - $totalCredit;
    $totalRows   = intval($totRow['total_rows'] ?? 0);
    ?>
    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card shadow-sm border-start border-4 border-success h-100">
                <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">Debit Total</div>
                        <div class="fs-4 fw-bold text-success"><?php echo number_format($totalDebit, 2); ?></div>
                    </div>
                    <i class="bi bi-arrow-down-left-circle text-success fs-2 opacity-75"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm border-start border-4 border-danger h-100">
                <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">Credit Total</div>
                        <div class="fs-4 fw-bold text-danger"><?php echo number_format($totalCredit, 2); ?></div>
                    </div>
                    <i class="bi bi-arrow-up-right-circle text-danger fs-2 opacity-75"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm border-start border-4 border-primary h-100">
                <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">Difference (Dr - Cr) &bull; <?php echo number_format($totalRows); ?> Entries</div>
                        <div class="fs-4 fw-bold text-primary"><?php echo number_format($netDiff, 2); ?></div>
                    </div>
                    <i class="bi bi-calculator text-primary fs-2 opacity-75"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow">
        <div class="card-header bg-primary text-white">
            <h6 class="mb-0">All Opening Balances</h6>
        </div>
        <div class="card-body p-2">
            <div class="table-responsive">
            <table id="openingTable" class="table table-sm table-striped table-bordered w-100">
                <thead class="table-primary text-white">
                    <tr>
                        <th>Account No</th>
                        <th>Description</th>
                        <th>Class</th>
                        <th>Control Level</th>
                        <th class="text-end">Debit</th>
                        <th class="text-end">Credit</th>
                        <th>Balance Date</th>
                        <th style="min-width:150px">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $rows = mysqli_query($conn, "
                    SELECT ob.RECORD_ID,
                           ob.ACCOUNT_NO,
                           ob.DEBIT,
                           ob.CREDIT,
                           ob.BALANCE_DATE,
                           a.ACCOUNT_DESCRIPTION,
                           a.CLASS,
                           a.CONTROL_LEVEL
                    FROM opening_balance ob
                    LEFT JOIN all_chart_of_accounts a
                        ON ob.ACCOUNT_NO = a.ACCOUNT_NO
                    ORDER BY ob.BALANCE_DATE DESC
                ");

                while ($r = mysqli_fetch_assoc($rows)) {
                    $recId = intval($r['RECORD_ID']);
                    $accNo = htmlspecialchars($r['ACCOUNT_NO']);
                    $accDesc = htmlspecialchars($r['ACCOUNT_DESCRIPTION'] ?? '');
                    $class = htmlspecialchars($r['CLASS'] ?? '');
                    $control = htmlspecialchars($r['CONTROL_LEVEL'] ?? '');
                    $debit = number_format(floatval($r['DEBIT']), 2);
                    $credit = number_format(floatval($r['CREDIT']), 2);
                    $balance_date = htmlspecialchars($r['BALANCE_DATE']);

                    echo "<tr>
                        <td><code>{$accNo}</code></td>
                        <td>{$accDesc}</td>
                        <td><span class='badge bg-info text-dark'>{$class}</span></td>
                        <td>{$control}</td>
                        <td class='text-end'>{$debit}</td>
                        <td class='text-end'>{$credit}</td>
                        <td>{$balance_date}</td>
                        <td style='white-space:nowrap;'>
                            <a href='" . $base_url . "admin/openingbalance/edit_opening.php?record_id={$recId}'
                               class='btn btn-sm btn-primary me-1'><i class='bi bi-pencil-square'></i> Edit</a>
                            <a href='" . $base_url . "admin/openingbalance/openingbalance.php?delete_id={$recId}'
                               class='btn btn-sm btn-danger del-rec'><i class='bi bi-trash'></i> Delete</a>
                        </td>
                    </tr>";
                }
                ?>
                </tbody>
            </table>
            </div>
        </div>
    </div>
</div>

<script src="<?php echo $base_url; ?>assets/js/jquery-3.7.0.min.js"></script>
<script src="<?php echo $base_url; ?>assets/js/jquery.dataTables.min.js"></script>
<script>
$(document).ready(function(){
    $('#openingTable').DataTable({
        pageLength: 15,
        columnDefs: [{ orderable: false, targets: 7 }]
    });

    $(document).on('click', '.del-rec', function(e){
        e.preventDefault();
        if (confirm('Delete this record?')) {
            window.location.href = $(this).attr('href');
        }
    });
});
</script>

<?php include "../../includes/footer.php"; ?>
