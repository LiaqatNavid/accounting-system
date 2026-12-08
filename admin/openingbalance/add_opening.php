<?php
session_start();
include "../../includes/auth_check.php";
include "../../config/db.php";
include "../../includes/header.php";
include "../../includes/account_lookup_helper.php";
include "../../includes/audit_helper.php";

if (isset($_POST['add_opening'])) {
    $account_no   = mysqli_real_escape_string($conn, $_POST['account_no']);
    $debit        = floatval($_POST['debit']);
    $credit       = floatval($_POST['credit']);
    $balance_date = mysqli_real_escape_string($conn, $_POST['balance_date']);
    $record_date  = date('Y-m-d H:i:s');

    $insert = "INSERT INTO opening_balance
              (ACCOUNT_NO, DEBIT, CREDIT, BALANCE_DATE, RECORD_DATE)
               VALUES
              ('$account_no', '$debit', '$credit', '$balance_date', '$record_date')";

    if (mysqli_query($conn, $insert)) {
        $message = "<div class='alert alert-success'>Opening balance added successfully.</div>";
    } else {
        $message = "<div class='alert alert-danger'>Error: " . mysqli_error($conn) . "</div>";
    }
}
?>

<link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/jquery.dataTables.min.css">
<?php $accountLookupRows = get_account_lookup_rows($conn); ?>

<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h3 class="mb-0"><i class="bi bi-plus-circle text-success"></i> Add Opening Balance</h3>
            <div class="text-muted small">Register a new opening balance entry.</div>
        </div>
        <div class="d-flex gap-2">
            <a href="<?php echo $base_url; ?>admin/openingbalance/openingbalance.php" class="btn btn-sm btn-outline-primary"><i class="bi bi-list-ul"></i> Opening Balance List</a>
            <a href="<?php echo $base_url; ?>admin/openingbalance/add_opening.php" class="btn btn-sm btn-success active"><i class="bi bi-plus-circle"></i> Add Opening Balance</a>
        </div>
    </div>

    <?php if (isset($message)) echo $message; ?>

    <div class="card shadow">
        <div class="card-header bg-success text-white">
            <h6 class="mb-0">Opening Balance Form</h6>
        </div>
        <div class="card-body p-4">
            <form method="POST">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold">Account</label>
                        <div class="input-group">
                            <input type="hidden" name="account_no" id="account_no">
                            <input type="text" id="selectedAccount" class="form-control" placeholder="Click Search to choose account" required readonly>
                            <button type="button" class="btn btn-outline-secondary" id="btnSearchAccount">Search</button>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-bold">Debit</label>
                        <input type="number" step="0.01" name="debit" class="form-control" value="0">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-bold">Credit</label>
                        <input type="number" step="0.01" name="credit" class="form-control" value="0">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-bold">Balance Date</label>
                        <input type="date" name="balance_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" name="add_opening" class="btn btn-success px-4"><i class="bi bi-check-lg"></i> Save Opening Balance</button>
                    <a href="<?php echo $base_url; ?>admin/openingbalance/openingbalance.php" class="btn btn-secondary px-4">Back to List</a>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ACCOUNT MODAL -->
<div class="modal fade" id="accountsModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Select Account</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-2">
        <table id="accountsTable" class="table table-sm table-striped table-bordered w-100">
            <thead>
                <tr><th>Account No</th><th>Description</th><th>Last Balance</th><th>Status</th><th>Action</th></tr>
            </thead>
            <tbody>
            <?php
            foreach ($accountLookupRows as $a) {
                $accNo = htmlspecialchars($a['account_no']);
                $accDesc = htmlspecialchars($a['account_description']);
                $lastBalance = number_format((float) $a['last_balance'], 2);
                $statusClass = $a['balance_label'] === 'Payable' ? 'text-danger fw-bold' : ($a['balance_label'] === 'Receivable' ? 'text-success fw-bold' : 'text-muted fw-bold');
                echo "<tr>
                        <td>{$accNo}</td>
                        <td>{$accDesc}</td>
                        <td class='text-end'>{$lastBalance}</td>
                        <td class='{$statusClass}'>" . htmlspecialchars($a['balance_label']) . "</td>
                        <td><button type='button' class='btn btn-sm btn-success select-account' data-no='{$accNo}' data-desc='{$accDesc}'>Select</button></td>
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
    $('#accountsTable').DataTable({ pageLength: 8 });

    $('#btnSearchAccount').on('click', function(){
        new bootstrap.Modal(document.getElementById('accountsModal')).show();
    });

    $(document).on('click', '.select-account', function(){
        var acc = $(this).data('no');
        var desc = $(this).data('desc');
        $('#account_no').val(acc);
        $('#selectedAccount').val(acc + ' - ' + desc);
        bootstrap.Modal.getInstance(document.getElementById('accountsModal')).hide();
    });
});
</script>

<?php include "../../includes/footer.php"; ?>
