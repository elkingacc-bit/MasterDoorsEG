<style>
 h1{font-size: 12px;}
</style>
<?php
 date_default_timezone_set("Africa/Cairo");
 include_once("../connection.php");
 $tCode=$_POST['accCode'];
 $sqlFirstLevelData="SELECT `suppliername` FROM `allsuppliers` WHERE `suppliercode` = $tCode";
 $queryFirstLevelData=mysqli_query($link,$sqlFirstLevelData)or die("ERROR LOA_S:01");
 $firstLevel=mysqli_fetch_assoc($queryFirstLevelData);
 $mySupplier=$firstLevel['suppliername'];
 echo"
  <input value='$mySupplier Statement' class='reportTitel' hidden>
 ";
?>
<div class="table-responsive-lg">
 <table class="table table-sm table-bordered table-striped myTableSupplierD w-100">
  <thead  class="bg-primary text-center">
   <th>Date</th>
   <th>Order</th>
   <th>Payment</th>
   <th>Description</th>
   <th>Actions</th>
  </thead>
  <tbody>
   <?php
    // ضفنا refId - أمر التصنيع (purchasesorderid) لصفوف الـ invoice، ورقم الفاتورة
    // (suppliersInvoiceId) لصفوف الـ invoice2 - عشان أزرار عرض الفاتورة/طباعة أمر التصنيع.
    // paiedStuts=3 يعني فاتورة مشتريات/مخزن مالهاش أمر تصنيع خالص - لازم نميزها عشان منعرضش
    // زرار طباعة أمر تصنيع هيفشل دايمًا على فاتورة من النوع ده.
    $sqlStatment="SELECT `purchasesorderid` AS refId, `purchasesOrderDate` AS `date`, `totalAmout` AS `amount_or_debtor`, 'invoice' AS `transaction_type`,`purchasesOrderNum` AS `disc`, 1 AS isManufactur
    FROM `purchasesorder`
    WHERE supplierid = $tCode
    UNION ALL  -- Use UNION if you want to remove duplicate rows
    SELECT `suppliersInvoiceId` AS refId, `suppliersInvoiceDate` AS `date`, `suppliersInvoiceTotal` AS `amount_or_debtor`, 'invoice2' AS `transaction_type`,`suppliersInvoiceNumber` AS `disc`,
     CASE WHEN `paiedStuts` = 3 THEN 0 ELSE 1 END AS isManufactur
    FROM `supplierinvoice`
    WHERE `supplierCode` = $tCode
    UNION ALL  -- Use UNION if you want to remove duplicate rows
    SELECT NULL AS refId, `transactionDate` AS `date`, `withdrawal` AS `amount_or_debtor`, 'transaction' AS `transaction_type`,`description` AS `disc`, 0 AS isManufactur
    FROM `cash_transaction`
    WHERE `account` = $tCode AND description != 'Invoice Supplier'";
    $queryStatment=mysqli_query($link,$sqlStatment);
    $sn=0;
    $inv=0;
    $paid=0;
    while($statment=mysqli_fetch_assoc($queryStatment)){
     $sn++;
     $actionsHtml='';
     if($statment['transaction_type'] == 'invoice'){
      $credit=$statment['amount_or_debtor'];
      $debet = 0;
      $disc="Invoice Num - ".$statment['disc'];
      $refId=(int)$statment['refId'];
      $actionsHtml = "<button class='btn btn-link btn-sm printManufacturOrderBtn2' value='$refId' data-toggle='tooltip' data-placement='left' title='Print Manufacturing Order'>
       <i class='fas fa-print' aria-hidden='true' style='font-size:16px;color:#5cb85c'></i>
      </button>";
     }
     else if($statment['transaction_type'] == 'transaction'){
      $debet=$statment['amount_or_debtor'];
      $credit = 0;
      $disc=$statment['disc'];
     }
     else if($statment['transaction_type'] == 'invoice2'){
      $credit=$statment['amount_or_debtor'];
      $debet = 0;
      $disc="Invoice Num - ".$statment['disc'];
      $refId=(int)$statment['refId'];
      $actionsHtml = "<button class='btn btn-link btn-sm viewSupplierInvoiceItems2' value='$refId' data-toggle='tooltip' data-placement='left' title='View Invoice'>
       <i class='fas fa-file-invoice' aria-hidden='true' style='font-size:16px;color:#0275d8'></i>
      </button>";
      if((int)$statment['isManufactur'] === 1){
       $actionsHtml .= "<button class='btn btn-link btn-sm printManufacturOrderFromInvoiceBtn' value='$refId' data-toggle='tooltip' data-placement='left' title='Print Manufacturing Order'>
        <i class='fas fa-print' aria-hidden='true' style='font-size:16px;color:#5cb85c'></i>
       </button>";
      }
     }
     $inv+= $credit;
     $paid+= $debet;
     echo"<tr>
      <td>$statment[date]</td>
      <td>".number_format(($credit), 2)."</td>
      <td>".number_format(($debet), 2)."</td>
      <td>$disc</td>
      <td>$actionsHtml</td>
     </tr>";
    }
    $balance=($inv - $paid);
   ?>
  </tbody>
  <tfoot>
   <th></th>
   <th></th>
   <th></th>
   <th><?php echo number_format(($balance), 2); ?></th>
   <th></th>
  </tfoot>
 </table>
</div>
<!-- Modal -->
<div class="modal fade" id="statementInvoiceModal2" aria-hidden="true" aria-labelledby="statementInvoiceModal2Title" tabindex="-1">
 <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
  <div class="modal-content">
   <div class="modal-header">
    <h5 class="modal-title" id="statementInvoiceModal2Title">Invoice Items</h5>
    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
   </div>
   <div class="modal-body statementInvoiceModal2Body"></div>
  </div>
 </div>
</div>
<script type="text/javascript">
 $(document).ready(function(){
  var titleName = $(".reportTitel").val();
  $('.m-0').html('');
  $('.m-0').html(titleName);

  $(function(){
   $('[data-toggle="tooltip"]').tooltip()
  });

  $(document).on('click', '.printManufacturOrderBtn2', function(){
   var refId = $(this).val();
   if(refId == '0' || refId == ''){
    alert('Manufacturing Order not found');
    return false;
   }
   window.open("dist/php/Acc/printManufacturOrder.php?orderId="+refId, "_blank");
   return false;
  });

  $(document).on('click', '.viewSupplierInvoiceItems2', function(){
   var invId = $(this).val();
   $.ajax({
    url:'dist/php/Acc/viewSupplierInvoiceItemsRouter.php',
    type:"POST",
    data:{orderId:invId},
    success: function(getInvItems){
     $(".statementInvoiceModal2Body").html(getInvItems);
     $("#statementInvoiceModal2Title").html('Invoice Items');
     $("#statementInvoiceModal2").modal('show');
    }
   });
   return false;
  });

  $(document).on('click', '.printManufacturOrderFromInvoiceBtn', function(){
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
  var currentdate = new Date(); 
  var datetime = currentdate.getDate() + "/"
               + (currentdate.getMonth()+1)  + "/" 
               + currentdate.getFullYear() + " @ "  
               + currentdate.getHours() + ":"  
               + currentdate.getMinutes() + ":" 
               + currentdate.getSeconds();
  var table = $('.myTableSupplierD').DataTable({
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
      columns: [0,1,2,3]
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
      columns: [0,1,2,3]
     },
     footer: false,
    },
    {
     extend: 'print',
     text: 'Print',
     className: 'btn btn-info',
     title:titleName+datetime,
     footer: true,
     exportOptions: {
      columns: [0,1,2,3]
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
            .column( 1 )
            .data()
            .reduce(function(a, b){
                return intval(a) + intval(b);
            }, 0 );
        pageTotal = api
            .column( 1, {page: 'current'} )
            .data()
            .reduce(function(a, b){
                return intval(a) + intval(b);
            }, 0 );
        $(api.column( 1 ).footer() ).html(
            Number((pageTotal).toFixed(1)).toLocaleString()).css("color","blue");   
            
    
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
            
        

            
        }

   });




});
</script>