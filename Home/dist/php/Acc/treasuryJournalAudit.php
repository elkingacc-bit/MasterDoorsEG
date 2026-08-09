<style>
 h1{font-size: 12px;}
 .bsTitleBar{background-color:#ffd400;text-align:center;font-weight:bold;font-size:1.4em;padding:10px;}
 .statusLinked{background-color:#d4edda;color:#155724;}
 .statusValueMatched{background-color:#fff3cd;color:#856404;}
 .statusOrphan{background-color:#f8d7da;color:#721c24;}
</style>
<?php
 include_once("../authCheck.php");
 date_default_timezone_set("Africa/Cairo");
 include_once("../connection.php");

 $thisYear = (int)date('Y');
 $fromDate = isset($_POST['fromDate']) && $_POST['fromDate'] !== '' ? $_POST['fromDate'] : "$thisYear-01-01";
 $toDate = isset($_POST['toDate']) && $_POST['toDate'] !== '' ? $_POST['toDate'] : date('Y-m-d');
 $treasuryFilter = $_POST['treasury'] ?? '';
 $statusFilter = $_POST['status'] ?? 'not_linked'; // all | not_linked | orphan | linked

 // خرائط أسماء الخزائن/البنوك (تحت 116%) - قايمة صغيرة، أسهل نجيبها مرة واحدة بدل ما نعملها JOIN فى الاستعلام الرئيسى
 $treasuries = [];
 $resT = mysqli_query($link, "SELECT accountCode, accountName FROM accountantcode WHERE accountCode LIKE '116%' AND codeLen = 12 ORDER BY accountName");
 while ($t = mysqli_fetch_assoc($resT)) { $treasuries[$t['accountCode']] = $t['accountName']; }

 // خريطة أسماء الأطراف التانية (عملاء/موردين/حسابات شجرة) عشان نعرض اسم مفهوم بدل الكود بس
 function resolveAccountName($link, $code) {
  static $cache = [];
  if (isset($cache[$code])) { return $cache[$code]; }
  $codeEsc = mysqli_real_escape_string($link, $code);
  $r = mysqli_query($link, "SELECT accountName as n FROM accountantcode WHERE accountCode='$codeEsc'
   UNION SELECT customername as n FROM customers WHERE customercode='$codeEsc'
   UNION SELECT suppliername as n FROM allsuppliers WHERE suppliercode='$codeEsc' LIMIT 1");
  $row = mysqli_fetch_assoc($r);
  $cache[$code] = $row['n'] ?? $code;
  return $cache[$code];
 }

 // كل حركة خزينة/بنك + هل ليها قيد مربوط مباشر (tableName+tableRowId) أو على الأقل قيد بنفس التاريخ والمبلغ
 $stmt = mysqli_prepare($link, "SELECT ct.cash_transaction_id, ct.transactionDate, ct.income, ct.withdrawal, ct.description, ct.statmentRef, ct.account, ct.tableName,
   (SELECT COUNT(*) FROM financialTransactions ft WHERE ft.tableName = ct.tableName AND ft.tableRowId = ct.cash_transaction_id) as directLinkCount,
   (SELECT COUNT(*) FROM financialTransactions ft2 WHERE ft2.transactionCode = ct.statmentRef AND ft2.transactionsDate = ct.transactionDate
     AND ((ct.income > 0 AND ABS(ft2.debtor - ct.income) < 0.01) OR (ct.withdrawal > 0 AND ABS(ft2.creditor - ct.withdrawal) < 0.01))
   ) as valueMatchCount
  FROM `cash_transaction` ct
  WHERE ct.transactionDate BETWEEN ? AND ?" . ($treasuryFilter !== '' ? " AND ct.statmentRef = ?" : "") . "
  ORDER BY ct.transactionDate DESC, ct.cash_transaction_id DESC");
 if ($treasuryFilter !== '') {
  mysqli_stmt_bind_param($stmt, "sss", $fromDate, $toDate, $treasuryFilter);
 } else {
  mysqli_stmt_bind_param($stmt, "ss", $fromDate, $toDate);
 }
 mysqli_stmt_execute($stmt);
 $result = mysqli_stmt_get_result($stmt);

 $rows = [];
 $counts = ['linked' => 0, 'value_matched' => 0, 'orphan' => 0];
 $orphanIncome = 0; $orphanWithdrawal = 0;
 while ($r = mysqli_fetch_assoc($result)) {
  if ((int)$r['directLinkCount'] > 0) { $status = 'linked'; }
  elseif ((int)$r['valueMatchCount'] > 0) { $status = 'value_matched'; }
  else { $status = 'orphan'; }
  $counts[$status]++;
  if ($status === 'orphan') { $orphanIncome += (float)$r['income']; $orphanWithdrawal += (float)$r['withdrawal']; }
  $r['status'] = $status;
  $rows[] = $r;
 }
 mysqli_stmt_close($stmt);

 echo "<input value='Treasury Journal Audit $fromDate to $toDate' class='reportTitel' hidden>";
?>
<div class="table-responsive-lg">
 <center>
  <div class="row justify-content-center mb-3">
   <div class="col-md-2">
    <label>من تاريخ (From)</label>
    <input type="date" id="tjaFromDate" class="form-control" value="<?php echo htmlspecialchars($fromDate); ?>">
   </div>
   <div class="col-md-2">
    <label>إلى تاريخ (To)</label>
    <input type="date" id="tjaToDate" class="form-control" value="<?php echo htmlspecialchars($toDate); ?>">
   </div>
   <div class="col-md-3">
    <label>الخزينة / البنك</label>
    <select id="tjaTreasury" class="form-control">
     <option value="">الكل</option>
     <?php foreach ($treasuries as $code => $name): ?>
      <option value="<?php echo $code; ?>" <?php echo ($code === $treasuryFilter) ? 'selected' : ''; ?>><?php echo htmlspecialchars($name); ?></option>
     <?php endforeach; ?>
    </select>
   </div>
   <div class="col-md-2">
    <label>الحالة</label>
    <select id="tjaStatus" class="form-control">
     <option value="not_linked" <?php echo $statusFilter === 'not_linked' ? 'selected' : ''; ?>>محتاجه مراجعة (كله ماعدا المربوط)</option>
     <option value="orphan" <?php echo $statusFilter === 'orphan' ? 'selected' : ''; ?>>بدون قيد خالص</option>
     <option value="linked" <?php echo $statusFilter === 'linked' ? 'selected' : ''; ?>>مربوط تمامًا</option>
     <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>الكل</option>
    </select>
   </div>
   <div class="col-md-2 d-flex align-items-end">
    <button class="btn btn-info w-100" id="tjaRefresh">تحديث</button>
   </div>
  </div>
 </center>
 <div class="bsTitleBar">Treasury Journal Audit مراجعة قيود الخزينة</div>
 <center class="mb-3">
  <span class="badge badge-success">مربوط: <?php echo $counts['linked']; ?></span>
  <span class="badge badge-warning">مطابق بالقيمة بس مش مربوط: <?php echo $counts['value_matched']; ?></span>
  <span class="badge badge-danger">بدون قيد خالص: <?php echo $counts['orphan']; ?> (إيداع <?php echo number_format($orphanIncome,2); ?> / سحب <?php echo number_format($orphanWithdrawal,2); ?>)</span>
  <br><br>
  <button class="btn btn-danger" id="tjaCreateEntries" <?php echo $counts['orphan'] === 0 ? 'disabled' : ''; ?>>
   إنشاء قيود للبنود اللي بدون قيود فقط (<?php echo $counts['orphan']; ?>)
  </button>
  <div class="alert msg mt-2" role="alert" style="display:none;"></div>
 </center>
 <table class="table table-sm table-bordered table-striped myTableTreasuryAudit w-100 text-center">
  <thead class="bg-primary">
   <th>التاريخ</th>
   <th>الخزينة/البنك</th>
   <th>البيان</th>
   <th>الطرف التاني</th>
   <th>إيداع</th>
   <th>سحب</th>
   <th>مصدر الحركة</th>
   <th>الحالة</th>
  </thead>
  <tbody>
   <?php foreach ($rows as $r):
    if ($statusFilter === 'not_linked' && $r['status'] === 'linked') { continue; }
    if ($statusFilter === 'orphan' && $r['status'] !== 'orphan') { continue; }
    if ($statusFilter === 'linked' && $r['status'] !== 'linked') { continue; }
    $badgeClass = $r['status'] === 'linked' ? 'statusLinked' : ($r['status'] === 'value_matched' ? 'statusValueMatched' : 'statusOrphan');
    $badgeText = $r['status'] === 'linked' ? 'مربوط' : ($r['status'] === 'value_matched' ? 'مطابق بالقيمة' : 'بدون قيد');
   ?>
    <tr>
     <td><?php echo htmlspecialchars($r['transactionDate']); ?></td>
     <td><?php echo htmlspecialchars($treasuries[$r['statmentRef']] ?? $r['statmentRef']); ?></td>
     <td class="text-right"><?php echo htmlspecialchars($r['description']); ?></td>
     <td><?php echo htmlspecialchars(resolveAccountName($link, $r['account'])); ?></td>
     <td><?php echo $r['income'] > 0 ? number_format($r['income'], 2) : ''; ?></td>
     <td><?php echo $r['withdrawal'] > 0 ? number_format($r['withdrawal'], 2) : ''; ?></td>
     <td><?php echo htmlspecialchars($r['tableName'] ?: '-'); ?></td>
     <td class="<?php echo $badgeClass; ?>"><?php echo $badgeText; ?></td>
    </tr>
   <?php endforeach; ?>
  </tbody>
 </table>
</div>
<script type="text/javascript">
 $(document).ready(function(){
  $("#tjaRefresh").click(function(){
   $(".data_display").load("dist/php/Acc/treasuryJournalAudit.php", {
    fromDate: $("#tjaFromDate").val(),
    toDate: $("#tjaToDate").val(),
    treasury: $("#tjaTreasury").val(),
    status: $("#tjaStatus").val()
   });
   return false;
  });

  $("#tjaCreateEntries").click(function(){
   var fromDate = $("#tjaFromDate").val();
   var toDate = $("#tjaToDate").val();
   var treasury = $("#tjaTreasury").val();
   var orphanCount = "<?php echo $counts['orphan']; ?>";
   if(!confirm("هينشئ قيود يومية جديدة لـ " + orphanCount + " حركة (بدون قيد خالص) فى الفترة والفلتر الحاليين بس. الإجراء ده مش سهل التراجع عنه. متأكد؟")){
    return false;
   }
   $("#tjaCreateEntries").prop('disabled', true).text('جاري الإنشاء...');
   $.ajax({
    url:'dist/php/Acc/createMissingTreasuryEntries.php',
    type:"POST",
    data:{fromDate:fromDate, toDate:toDate, treasury:treasury},
    dataType:'json',
    success: function(res){
     $('.msg').removeClass('alert-danger').addClass('alert-success').show()
      .html("تم إنشاء " + res.created + " قيد. اتستبعد " + res.skippedZero + " حركة بمبلغ صفر. إجمالي الإيداع " + res.totalIncome + " / السحب " + res.totalWithdrawal);
     $("#tjaRefresh").click();
    },
    error: function(){
     $("#tjaCreateEntries").prop('disabled', false).text("إنشاء قيود للبنود اللي بدون قيود فقط (" + orphanCount + ")");
     $('.msg').removeClass('alert-success').addClass('alert-danger').show().html('حصل خطأ - راجع الكونسول');
    }
   });
   return false;
  });

  var titleName = $(".reportTitel").val();
  var currentdate = new Date();
  var datetime = currentdate.getDate() + "/"
               + (currentdate.getMonth()+1)  + "/"
               + currentdate.getFullYear() + " @ "
               + currentdate.getHours() + ":"
               + currentdate.getMinutes() + ":"
               + currentdate.getSeconds();
  $('.myTableTreasuryAudit').DataTable({
   fixedHeader: false,
   scrollY:'50vh',
   scrollX: true,
   scrollCollapse: true,
   paging: true,
   pageLength: 50,
   dom: 'Bfrtip',
   buttons:[
    {
     extend: 'excel',
     text: 'Excel',
     extension: '.xlsx',
     title:titleName+datetime,
     filename: function () { return titleName },
     className: 'btn btn-secondary',
     footer: false,
    },
    {
     extend: 'print',
     text: 'Print',
     className: 'btn btn-secondary',
     title:titleName+datetime,
     footer: true,
     customize: function ( win ) {
      $(win.document.body).css( {'font-size':'8pt',  'text-align': 'left'} );
      $(win.document.body).find( 'table' ).addClass( 'compact' ).css( {'font-size' :'inherit',  'text-align': 'left'} );
     },
    }
   ],
  });
 });
</script>
