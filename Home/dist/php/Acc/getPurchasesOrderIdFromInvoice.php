<?php
 // ob_start/ob_end_clean عشان الendpoint ده بيرجع رقم مجرد يتستخدم مباشرة فى بناء رابط JS -
 // بعض الملفات المشتركة (زى connection.php) بتسيب سطور فاضية بعد وسم إغلاق PHP بتاعتها فتوصل قبل الرقم.
 ob_start();
 include_once("../authCheck.php");
 include_once("../connection.php");
 $invoiceId=(int)($_POST['invoiceId'] ?? 0);

 $stmt = mysqli_prepare($link, "SELECT po.`purchasesorderid` FROM `supplierInvoice` si
  JOIN `purchasesorder` po ON po.`purchasesOrderNum` = si.`supplierOrderNum`
  WHERE si.`suppliersInvoiceId` = ?");
 mysqli_stmt_bind_param($stmt, "i", $invoiceId);
 mysqli_stmt_execute($stmt);
 $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
 mysqli_stmt_close($stmt);

 ob_end_clean();
 echo $row ? (int)$row['purchasesorderid'] : 0;
?>
