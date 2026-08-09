<?php
/**
 * بيعمل قيود يومية (financialTransactions) للحركات اللي فى cash_transaction ومعندهاش
 * أي قيد خالص (حالة "orphan" فى treasuryJournalAudit.php) - بنفس منطق الطرفين
 * (الخزينة/البنك مقابل الطرف التانى) المستخدم فى كل شاشات الصرف/التحصيل العادية.
 * بيتجاهل الحركات اللي ليها قيد بالفعل (مربوط أو مطابق بالقيمة) عمدًا - عشان محدش يتسجل مرتين.
 */
include_once("../authCheck.php");
date_default_timezone_set("Africa/Cairo");
include_once("../connection.php");

$thisYear = (int)date('Y');
$fromDate = isset($_POST['fromDate']) && $_POST['fromDate'] !== '' ? $_POST['fromDate'] : "$thisYear-01-01";
$toDate = isset($_POST['toDate']) && $_POST['toDate'] !== '' ? $_POST['toDate'] : date('Y-m-d');
$treasuryFilter = $_POST['treasury'] ?? '';
$respons = $_SESSION['username'] ?? '';

// نفس استعلام كشف الحالة الموجود فى treasuryJournalAudit.php - بنعيد حسابه هنا من السيرفر
// عشان محدش يقدر يبعت صفوف مش orphan فعلاً من الفرونت إند.
$sql = "SELECT ct.cash_transaction_id, ct.transactionDate, ct.income, ct.withdrawal, ct.description, ct.statmentRef, ct.account, ct.tableName,
  (SELECT COUNT(*) FROM financialTransactions ft WHERE ft.tableName = ct.tableName AND ft.tableRowId = ct.cash_transaction_id) as directLinkCount,
  (SELECT COUNT(*) FROM financialTransactions ft2 WHERE ft2.transactionCode = ct.statmentRef AND ft2.transactionsDate = ct.transactionDate
    AND ((ct.income > 0 AND ABS(ft2.debtor - ct.income) < 0.01) OR (ct.withdrawal > 0 AND ABS(ft2.creditor - ct.withdrawal) < 0.01))
  ) as valueMatchCount
 FROM `cash_transaction` ct
 WHERE ct.transactionDate BETWEEN ? AND ?" . ($treasuryFilter !== '' ? " AND ct.statmentRef = ?" : "");
$stmt = mysqli_prepare($link, $sql);
if ($treasuryFilter !== '') {
 mysqli_stmt_bind_param($stmt, "sss", $fromDate, $toDate, $treasuryFilter);
} else {
 mysqli_stmt_bind_param($stmt, "ss", $fromDate, $toDate);
}
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$created = 0;
$skippedZero = 0;
$skippedInvalid = 0;
$skippedError = 0;
$totalIncome = 0;
$totalWithdrawal = 0;
$financialRef = 'Retroactive Entry - Treasury Audit';
$errorMessages = [];

while ($ct = mysqli_fetch_assoc($result)) {
 // بس البنود اللي "بدون قيد خالص" - نفس تعريف orphan فى صفحة المراجعة
 if ((int)$ct['directLinkCount'] > 0 || (int)$ct['valueMatchCount'] > 0) { continue; }

 $income = (float)$ct['income'];
 $withdrawal = (float)$ct['withdrawal'];
 if ($income <= 0 && $withdrawal <= 0) { $skippedZero++; continue; }

 // كود خزينة/بنك غير صحيح (زى 0 أو فاضى) - مش قيد مفقود، ده خلل فى تسجيل الحركة الأصلية نفسها،
 // محتاج مراجعة يدوية مش إنشاء قيد تلقائي بحساب "0" وهمي.
 if (empty($ct['statmentRef']) || empty($ct['account'])) {
  $skippedInvalid++;
  continue;
 }

 $transactionsDate = $ct['transactionDate'];
 $transactionsYear = (int)date('Y', strtotime($transactionsDate));
 $transactionsMonth = (int)date('m', strtotime($transactionsDate));
 $treasuryCode = $ct['statmentRef'];
 $counterCode = $ct['account'];
 $description = $ct['description'];
 // نفس القيمة الموجودة أصلاً لو فيها حاجة (ملحوظة: ممكن تيجي NULL مش بس '' فارغة)، وإلا "Cash"
 // كافتراضى - وده اللي هيتسجل فى القيد الجديد وفى تحديث cash_transaction كمان عشان "الربط
 // المباشر" يشتغل صح فى أي مراجعة تانية. عمود financialTransactions.tableName مايقبلش NULL.
 $linkTableName = !empty($ct['tableName']) ? $ct['tableName'] : 'Cash';

 if ($income > 0) {
  // الخزينة مدين (دخل فلوس) / الطرف التانى دائن
  $treasuryDebtor = $income; $treasuryCreditor = 0;
  $counterDebtor = 0; $counterCreditor = $income;
 } else {
  // الطرف التانى مدين / الخزينة دائن (خرجت فلوس)
  $treasuryDebtor = 0; $treasuryCreditor = $withdrawal;
  $counterDebtor = $withdrawal; $counterCreditor = 0;
 }

 // كل صف بمعاملة منفصلة - لو حصل أي خطأ غير متوقع لصف معين بيتراجع عن كتابته هو بس
 // (مايفضلش نص قيد معلق)، وباقي الصفوف فى الدفعة بيكملوا عادي بدل ما السكريبت كله يقف.
 mysqli_begin_transaction($link);
 try {
  $sqlFt = "SELECT `transactionNumber` FROM `financialTransactions`
   WHERE `transactionsYear` = ? AND `transactionsMonth` = ? ORDER BY `transactionNumber` DESC LIMIT 1";
  $stmtFt = mysqli_prepare($link, $sqlFt);
  mysqli_stmt_bind_param($stmtFt, "ii", $transactionsYear, $transactionsMonth);
  mysqli_stmt_execute($stmtFt);
  $last = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtFt));
  mysqli_stmt_close($stmtFt);
  $nextNumber = $last ? ((int)$last['transactionNumber'] + 1) : 1;

  $stmt1 = mysqli_prepare($link, "INSERT INTO `financialTransactions` (`transactionsYear`,`transactionsMonth`,`transactionNumber`,`transactionsDate`,`debtor`,`creditor`,`description`,`transactionCode`,`entryRef`,`tableName`,`tableRowId`) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
  mysqli_stmt_bind_param($stmt1, "iiisddssssi", $transactionsYear, $transactionsMonth, $nextNumber, $transactionsDate, $treasuryDebtor, $treasuryCreditor, $description, $treasuryCode, $financialRef, $linkTableName, $ct['cash_transaction_id']);
  mysqli_stmt_execute($stmt1);
  mysqli_stmt_close($stmt1);

  $stmt2 = mysqli_prepare($link, "INSERT INTO `financialTransactions` (`transactionsYear`,`transactionsMonth`,`transactionNumber`,`transactionsDate`,`debtor`,`creditor`,`description`,`transactionCode`,`entryRef`,`tableName`,`tableRowId`) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
  mysqli_stmt_bind_param($stmt2, "iiisddssssi", $transactionsYear, $transactionsMonth, $nextNumber, $transactionsDate, $counterDebtor, $counterCreditor, $description, $counterCode, $financialRef, $linkTableName, $ct['cash_transaction_id']);
  mysqli_stmt_execute($stmt2);
  mysqli_stmt_close($stmt2);

  $stmt3 = mysqli_prepare($link, "UPDATE `cash_transaction` SET `tableName` = ?, `tableRowId` = ? WHERE `cash_transaction_id` = ?");
  mysqli_stmt_bind_param($stmt3, "sii", $linkTableName, $ct['cash_transaction_id'], $ct['cash_transaction_id']);
  mysqli_stmt_execute($stmt3);
  mysqli_stmt_close($stmt3);

  mysqli_commit($link);
  $created++;
  $totalIncome += $income;
  $totalWithdrawal += $withdrawal;
 } catch (mysqli_sql_exception $e) {
  mysqli_rollback($link);
  $skippedError++;
  $errorMessages[] = "cash_transaction_id={$ct['cash_transaction_id']}: " . $e->getMessage();
 }
}
mysqli_stmt_close($stmt);

if ($created > 0) {
 $action = "[Treasury Audit] Created $created retroactive journal entries ($fromDate to $toDate" . ($treasuryFilter !== '' ? ", treasury=$treasuryFilter" : "") . "), income=" . number_format($totalIncome, 2) . " withdrawal=" . number_format($totalWithdrawal, 2);
 $stmtLog = mysqli_prepare($link, "INSERT INTO `logreport` (`datetime`,`action`,`responsibility`,`logref`) VALUES (NOW(),?,?,?)");
 $logRef = 111;
 mysqli_stmt_bind_param($stmtLog, "ssi", $action, $respons, $logRef);
 mysqli_stmt_execute($stmtLog);
 mysqli_stmt_close($stmtLog);
}

echo json_encode([
 'created' => $created,
 'skippedZero' => $skippedZero,
 'skippedInvalid' => $skippedInvalid,
 'skippedError' => $skippedError,
 'errorMessages' => array_slice($errorMessages, 0, 10),
 'totalIncome' => $totalIncome,
 'totalWithdrawal' => $totalWithdrawal,
]);
