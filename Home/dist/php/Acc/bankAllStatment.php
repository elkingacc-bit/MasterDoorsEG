<style>
 h1{font-size: 12px;}
</style>
<?php
 include_once("../authCheck.php");
 date_default_timezone_set("Africa/Cairo");
 include_once("../connection.php");
 $myBank=(int)$_POST['bank'];
 $stmt = mysqli_prepare($link, "SELECT `accountName` FROM `accountantcode` WHERE `accountCode` = ?");
 mysqli_stmt_bind_param($stmt, 'i', $myBank);
 mysqli_stmt_execute($stmt);
 $firstLevel = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
 mysqli_stmt_close($stmt);
 $bankName = $firstLevel['accountName'] ?? '';
 echo"
  <input value='".htmlspecialchars($bankName)." Statement' class='reportTitel' hidden>
  <h3 class='text-center text-body'>".htmlspecialchars($bankName)." Statement</h3>
 ";
?>
<div class="table-responsive-lg">
 <table class="table table-sm table-bordered table-striped myTableBankB w-100">
  <thead  class="bg-primary text-center">
   <th class="col-1">SN</th>
   <th>Date</th>
   <th>Income</th>  
   <th>Withdrawal</th>
   <th>Balance</th>
   <th>Description</th>
   <th>Account</th>
   <th>Number</th>
  </thead>
  <tbody>
   <?php
    // المصدر بقى financialTransactions - نفس مصدر "All Bank Balance" و"Bank Statement" -
    // بدل cash_transaction القديم. cash_transaction سجل خزينة خام بينقصه قيود موجودة فعلاً
    // فى الدفتر الرئيسى (زى قيود فواتير الموردين والتسويات)، فكانت صفحة "All Transaction"
    // بتوري رصيد مختلف تمامًا عن باقى تقارير نفس البنك.
    $stmt = mysqli_prepare($link, "SELECT `transactionsYear`,`transactionsMonth`,`transactionNumber`,`transactionsDate`,
      `debtor`,`creditor`,`description`,`tableName`,`tableRowId`
      FROM `financialTransactions` WHERE `transactionCode` = ?
      ORDER BY `transactionsDate` ASC, `transactionsYear` ASC, `transactionsMonth` ASC, `transactionNumber` ASC");
    mysqli_stmt_bind_param($stmt, 'i', $myBank);
    mysqli_stmt_execute($stmt);
    $queryStatment = mysqli_stmt_get_result($stmt);

    $sn=0;
    $accountBalance=0;
    while($statment=mysqli_fetch_assoc($queryStatment)){
     $sn++;

     // الطرف التانى لنفس القيد (نفس سنة/شهر/رقم قيد بكود حساب مختلف) عشان نعرف اسم الجهة
     $stmtCounter = mysqli_prepare($link, "SELECT `transactionCode` FROM `financialTransactions`
       WHERE `transactionsYear`=? AND `transactionsMonth`=? AND `transactionNumber`=? AND `transactionCode` != ? LIMIT 1");
     mysqli_stmt_bind_param($stmtCounter, 'iiii', $statment['transactionsYear'], $statment['transactionsMonth'], $statment['transactionNumber'], $myBank);
     mysqli_stmt_execute($stmtCounter);
     $counterRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCounter));
     mysqli_stmt_close($stmtCounter);
     $getCode = $counterRow['transactionCode'] ?? null;

     $account='';
     if($getCode !== null){
      $stmtC = mysqli_prepare($link, "SELECT `customername` FROM `customers` WHERE `customercode` = ?");
      mysqli_stmt_bind_param($stmtC, 'i', $getCode);
      mysqli_stmt_execute($stmtC);
      $resCheckAccount = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtC));
      mysqli_stmt_close($stmtC);
      if($resCheckAccount){
       $account=$resCheckAccount['customername'];
      }
      else{
       $stmtS = mysqli_prepare($link, "SELECT `suppliername` FROM `allsuppliers` WHERE `suppliercode` = ?");
       mysqli_stmt_bind_param($stmtS, 'i', $getCode);
       mysqli_stmt_execute($stmtS);
       $resGetSupplier = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtS));
       mysqli_stmt_close($stmtS);
       if($resGetSupplier){
        $account=$resGetSupplier['suppliername'];
       }
       else{
        $stmtA = mysqli_prepare($link, "SELECT `accountName` FROM `accountantcode` WHERE `accountCode` = ?");
        mysqli_stmt_bind_param($stmtA, 'i', $getCode);
        mysqli_stmt_execute($stmtA);
        $resFirstLevel = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtA));
        mysqli_stmt_close($stmtA);
        if($resFirstLevel){
         $account=$resFirstLevel['accountName'];
        }
       }
      }
     }

     // رقم الشيك - متاح بس لو القيد ده أصله حركة خزينة مرتبطة بـ cash_transaction
     $accountNumber='';
     if(($statment['tableName']==='Cash' || $statment['tableName']==='cash_transaction') && $statment['tableRowId']){
      $stmtChq = mysqli_prepare($link, "SELECT `chequNumber` FROM `cash_transaction` WHERE `cash_transaction_id` = ?");
      mysqli_stmt_bind_param($stmtChq, 'i', $statment['tableRowId']);
      mysqli_stmt_execute($stmtChq);
      $chqRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtChq));
      mysqli_stmt_close($stmtChq);
      if($chqRow){
       $accountNumber = ($chqRow['chequNumber']==1 || $chqRow['chequNumber']==0) ? "Transfer" : $chqRow['chequNumber'];
      }
     }

     $debtor=(float)$statment['debtor'];
     $creditor=(float)$statment['creditor'];
     $accountBalance += $debtor;
     $accountBalance -= $creditor;
     $duedate=date("d/m/Y", strtotime($statment['transactionsDate']));
    echo"<tr>
      <td>$sn</td>
      <td>$duedate</td>
      <td>".number_format($debtor,2)."</td>
      <td>".number_format($creditor,2)."</td>
      <td>".number_format($accountBalance,2)."</td>
      <td>".htmlspecialchars($statment['description'] ?? '')."</td>
      <td>".htmlspecialchars($account)."</td>
      <td>".htmlspecialchars((string)$accountNumber)."</td>
     </tr>";
    }
    mysqli_stmt_close($stmt);
   ?>
  </tbody>
  <tfoot>
    <th></th>
    <th></th>
    <th></th>
    <th></th>
    <th><?php echo number_format(($accountBalance), 2) ; ?></th>
    <th>Close Balance</th>
    <th></th>
    <th></th>
  </tfoot>
 </table>
</div>
<script type="text/javascript">
 $(document).ready(function(){
  var titleName = $(".reportTitel").val();
  var currentdate = new Date(); 
  var datetime = currentdate.getDate() + "/"
               + (currentdate.getMonth()+1)  + "/" 
               + currentdate.getFullYear() + " @ "  
               + currentdate.getHours() + ":"  
               + currentdate.getMinutes() + ":" 
               + currentdate.getSeconds();
  var table = $('.myTableBankB').DataTable({
   fixedHeader: false,
   scrollY:'35vh',
   scrollX: true,
   scrollCollapse: true,
   paging: false, 
   order:[[0, "asc"]],
   dom: 'Bfrtip',
   buttons:[
    {
     extend: 'excel',
     text: 'Excel',
     extension: '.xlsx',
     title:titleName+datetime,
     filename: function () {
      return titleName 
     },
     className: 'btn btn-secondary',
     exportOptions:{
      columns: [0,1,2,3,4,5]
     },
     footer: false,
    },
    {
     extend: 'pdf',
     text: 'PDF',
     title:titleName+datetime,
     filename: function () {
      return titleName
     },
     extension: '.pdf',
     className: 'btn btn-secondary',
     exportOptions:{
      columns: [0,1,2,3,4,5]
     },
     footer: false,
    },
    {
     extend: 'print',
     text: 'Print',
     className: 'btn btn-secondary',
     title:titleName+datetime,
     footer: true,
     exportOptions: {
      columns: [0,1,2,3,4,5]
     },          
     customize: function ( win ) {
      $(win.document.body)
      .css( {'font-size':'8pt',  'text-align': 'left'} )
      .prepend('<img src="dist/img/logoMarker.png" style="position:absolute;top:2cm;left:30%;opacity: 0.1;filter: alpha(opacity=15);width: 350px; height:400px" />');
      $(win.document.body).find( 'table' )
      .addClass( 'compact' )
      .css( {'font-size' :'inherit',  'text-align': 'left'} );
     },
    } 
   ],
  "footerCallback": function(row, data, start, end, display){
        var api = this.api(), data;
        var intval = function(i){
            return typeof i === 'string' ?
            i.replace(/[\$,]/g, '')*1:
            typeof i === 'number' ?
            i : 0;
        };
        total = api
            .column( 2 )
            .data()
            .reduce(function(a, b){
                return intval(a) + intval(b);
            }, 0 );
        pageTotal = api
            .column( 2, {page: 'current'} )
            .data()
            .reduce(function(a, b){
                return intval(a) + intval(b);
            }, 0 );
        $(api.column( 2 ).footer() ).html(
            Number((pageTotal).toFixed(1)).toLocaleString()).css("color","blue");   
            
    
        total = api
            .column( 3 )
            .data()
            .reduce(function(a, b){
                return intval(a) + intval(b);
            }, 0 );
        pageTotal = api
            .column( 3, {page: 'current'} )
            .data()
            .reduce(function(a, b){
                return intval(a) + intval(b);
            }, 0 );
        $(api.column( 3 ).footer() ).html(
            Number((pageTotal).toFixed(1)).toLocaleString()).css("color","blue");   
            
        

            
        }

   });




});
</script>