<style>
 h1{font-size: 12px;}
</style>
<?php
 date_default_timezone_set("Africa/Cairo");
 include_once("../connection.php");
 $sDate=$_POST['startDate'];
 $eDate=$_POST['endDate'];
 $tCode=$_POST['accCode'];
 $sqlFirstLevelData="SELECT `suppliername` FROM `allsuppliers` WHERE `suppliercode` = $tCode";
 $queryFirstLevelData=mysqli_query($link,$sqlFirstLevelData)or die("ERROR LOA_S:01");
 $firstLevel=mysqli_fetch_assoc($queryFirstLevelData);
 $bankName=$firstLevel['suppliername'];
 $startDate = date('Y-m-d', strtotime($sDate. ' - 1 days'));
 echo"
  <input value='$bankName From $sDate To $eDate' class='reportTitel' hidden>
  <h3 class='text-center text-body'>$bankName From $sDate To $eDate</h3>
 ";
?>
<div class="table-responsive-lg">
 <table class="table table-sm table-bordered table-striped myTableSupplierAS w-100">
  <thead  class="bg-primary text-center">
    <th class="col-1">SN</th>
   <th class="col-2">Date</th>
   <th class="col-2">buying</th>  
   <th class="col-2">Paid</th>
   <th class="col-2">Balance</th>
   <th class="col-3">Description</th>
   <th class="col-1">Actions</th>
  </thead>
  <tbody>
   <?php
    //Get Start Work Date
    $sqlStatmentStart="SELECT `transactionsDate` FROM `financialTransactions` WHERE `transactionCode` = $tCode ORDER BY `transactionsDate` ASC LIMIT 1";
    $queryStatmentStart=mysqli_query($link,$sqlStatmentStart)or die("ERROR :01-AU_AU_S".mysqli_error($link));
    if($statmentStart=mysqli_fetch_assoc($queryStatmentStart)){
     $srartWorkDate=$statmentStart['transactionsDate'];  
     if($srartWorkDate > $sDate){
        $startBalance=0;
     }
     else{
      $sqlStatmentStartBalance="SELECT (sum(`creditor`) - sum(`debtor`)) as balance 
      FROM `financialTransactions` 
      WHERE `transactionsDate` < '$sDate' AND `transactionCode` = $tCode ";
      $queryStatmentStartBalance=mysqli_query($link,$sqlStatmentStartBalance)or die("ERROR :01-AU_AU_S".mysqli_error($link));
      if($statmentStartBalance=mysqli_fetch_assoc($queryStatmentStartBalance)){
       $startBalance=$statmentStartBalance['balance'];        
      }
      else{
       $startBalance=0;        
      }
     }
    }
    else{
     $startBalance=0;
    }
    echo"<tr>
     <td></td>
     <td>$startDate</td>
     <td>".number_format((0), 2)."</td>
     <td>".number_format((0), 2)."</td>
     <td>".number_format(($startBalance), 2)."</td>
     <td>Opening Balance</td>
     <td></td>
    </tr>";
    // LEFT JOIN عشان نعرف نوع الفاتورة (paiedStuts=3 يعني مشتريات/مخزن - مالهاش أمر تصنيع خالص)
    // فمانعرضش زرار طباعة أمر تصنيع هيفشل دايمًا على الفواتير دي.
    $sqlStatment="SELECT ft.`transactionsDate`,ft.`debtor`,ft.`creditor`,ft.`description`,ft.`transactionCode`,ft.`tableName`,ft.`tableRowId`, si.`paiedStuts`
     FROM `financialTransactions` ft
     LEFT JOIN `supplierInvoice` si ON ft.`tableName` = 'supplierInvoice' AND si.`suppliersInvoiceId` = ft.`tableRowId`
     WHERE ft.`transactionsDate` BETWEEN '$sDate' AND '$eDate' AND ft.`transactionCode` = $tCode";
    $queryStatment=mysqli_query($link,$sqlStatment)or die("ERROR :01-AU_AU_S".mysqli_error($link));
    $sn=0;
    $balance = $startBalance;
    while($statment=mysqli_fetch_assoc($queryStatment)){
    $sn++;
    $balance += $statment['creditor'];
       $balance -= $statment['debtor'];
    // فاتورة مورد (أو مستخلص مصنع) مرتبطة بالحركة دي - نعرض زرار عرض الفاتورة/طباعة أمر التصنيع
    $actionsHtml = '';
    if ($statment['tableName'] === 'supplierInvoice' && (int)$statment['tableRowId'] > 0) {
     $invId = (int)$statment['tableRowId'];
     $actionsHtml = "<button class='btn btn-link btn-sm viewSupplierInvoiceItems' value='$invId' data-toggle='tooltip' data-placement='left' title='View Invoice'>
      <i class='fas fa-file-invoice' aria-hidden='true' style='font-size:16px;color:#0275d8'></i>
     </button>";
     if ((int)$statment['paiedStuts'] !== 3) {
      $actionsHtml .= "<button class='btn btn-link btn-sm printManufacturOrderBtn' value='$invId' data-toggle='tooltip' data-placement='left' title='Print Manufacturing Order'>
       <i class='fas fa-print' aria-hidden='true' style='font-size:16px;color:#5cb85c'></i>
      </button>";
     }
    }
    echo"<tr>
      <td>$sn</td>
      <td>$statment[transactionsDate]</td>
      <td>$statment[creditor]</td>
      <td>$statment[debtor]</td>
      <td>".number_format(($balance), 2)."</td>
      <td>$statment[description]</td>
      <td>$actionsHtml</td>
    </tr>";
    }
   ?>
  </tbody>
 <tfoot>
   <th></th>
   <th></th>
   <th></th>
   <th></th>
   <th><?php echo number_format(($balance), 2); ?></th>
   <th>Closed Balance</th>
   <th></th>
 </tfoot>
 </table>
</div>
<!-- Modal -->
<div class="modal fade" id="statementInvoiceModal" aria-hidden="true" aria-labelledby="statementInvoiceModalTitle" tabindex="-1">
 <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
  <div class="modal-content">
   <div class="modal-header">
    <h5 class="modal-title" id="statementInvoiceModalTitle">Invoice Items</h5>
    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
   </div>
   <div class="modal-body statementInvoiceModalBody"></div>
  </div>
 </div>
</div>
<script type="text/javascript">
$(document).ready(function(){
  $(function(){
   $('[data-toggle="tooltip"]').tooltip()
  });

  $(document).on('click', '.viewSupplierInvoiceItems', function(){
   var invId = $(this).val();
   $.ajax({
    url:'dist/php/Acc/viewSupplierInvoiceItemsRouter.php',
    type:"POST",
    data:{orderId:invId},
    success: function(getInvItems){
     $(".statementInvoiceModalBody").html(getInvItems);
     $("#statementInvoiceModalTitle").html('Invoice Items');
     $("#statementInvoiceModal").modal('show');
    }
   });
   return false;
  });

  $(document).on('click', '.printManufacturOrderBtn', function(){
   var invId = $(this).val();
   $.ajax({
    url:'dist/php/Acc/getPurchasesOrderIdFromInvoice.php',
    type:"POST",
    data:{invoiceId:invId},
    success: function(orderId){
     if(orderId == 0 || orderId == "0" || orderId == ""){
      alert("Manufacturing Order not found for this invoice");
      return;
     }
     window.open("dist/php/Acc/printManufacturOrder.php?orderId="+orderId, "_blank");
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
  var table = $('.myTableSupplierAS').DataTable({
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
            i.replace(/[\A]/g, '')*1:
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