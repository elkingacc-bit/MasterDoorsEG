<div class="table-responsive-lg text-center">
 <table class='table table-sm table-bordered table-striped'>
  <thead class='bg-info'>
   <th>Items</th>
   <th>Quantity</th>
   <th>Unit Price</th>
   <th>Amount</th>
  </thead>
  <tbody>    
   <?php
    date_default_timezone_set("Africa/Cairo");
    include_once("../connection.php");
    $orderId=(int)($_POST['orderId'] ?? 0);

    // كل خطوة فى السلسلة دي (فاتورة -> أمر شراء -> أمر مورد) لازم تتأكد إنها لقت نتيجة قبل
    // ما تكمل - لو حلقة فى السلسلة مفقودة (زى فاتورة رقم أمرها مش موجود فى purchasesorder)
    // كانت بتوصل لاستعلام SQL ناقص (WHERE custPOId = ، من غير قيمة) وتوقف الصفحة بالكامل.
    $stmt = mysqli_prepare($link, "SELECT `supplierOrderNum` FROM `supplierInvoice` WHERE `suppliersInvoiceId` = ?");
    mysqli_stmt_bind_param($stmt, "i", $orderId);
    mysqli_stmt_execute($stmt);
    $supplierStockInv = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$supplierStockInv) {
     echo "<tr><td colspan='4'>Invoice not found.</td></tr>";
     exit;
    }
    $soNum=$supplierStockInv['supplierOrderNum'];

    $stmt = mysqli_prepare($link, "SELECT `poId` FROM `purchasesorder` WHERE `purchasesOrderNum` = ?");
    mysqli_stmt_bind_param($stmt, "s", $soNum);
    mysqli_stmt_execute($stmt);
    $manufacturInv = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$manufacturInv) {
     echo "<tr><td colspan='4'>Linked purchase order (" . htmlspecialchars($soNum) . ") not found for this invoice.</td></tr>";
     exit;
    }
    $poId=$manufacturInv['poId'];

    $stmt = mysqli_prepare($link, "SELECT `SOId` FROM `supplierorder` WHERE `custPOId` = ?");
    mysqli_stmt_bind_param($stmt, "i", $poId);
    mysqli_stmt_execute($stmt);
    $supplierOrderData = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$supplierOrderData) {
     echo "<tr><td colspan='4'>Linked supplier order not found for this invoice.</td></tr>";
     exit;
    }
    $SOId=$supplierOrderData['SOId'];


 $quantity=0;
     $col2=0;
$col3=0;
$total=0;


    $sqlSupplierInoiceData="SELECT `OIId`,`ItemRowId`,`qty`,`price`,`status`,`SOIdRef`,`soType`,`OIRef` FROM `supporderitems` WHERE `SOIdRef` = $SOId";
    $querySupplierInoiceData=mysqli_query($link,$sqlSupplierInoiceData)or die("ERROR_SNSC : 02");
    while($supplierInoiceGetData=mysqli_fetch_assoc($querySupplierInoiceData)){
     // Get Supplier Order Items Countant
     $itemId=$supplierInoiceGetData['ItemRowId'];
     $orderType=$supplierInoiceGetData['soType'];
     // Reset per-item values each loop iteration - otherwise, when an item has no
     // matching row in supplierInvoiceData, it would silently repeat the previous
     // item's quantity/price/total instead of showing zero.
     $quantity=0;
     $col2=0;
     $col3=0;
     if($orderType == "Automatic"){
      $sqlOrderItems="SELECT `doorspecs` FROM `autodoorsoffer` WHERE `id` = $itemId";
      $queryOrderItemsData=mysqli_query($link,$sqlOrderItems)or die("ERROR_SNSC : 01");
      $itemsData=mysqli_fetch_assoc($queryOrderItemsData);
      $items=$itemsData['doorspecs'];
     }
     else if($orderType == "Doors" ){
      $sqlOrderItems="SELECT `itemname` FROM `itemoffer` WHERE `id` = $itemId";
      $queryOrderItemsData=mysqli_query($link,$sqlOrderItems)or die("ERROR_SNSC : 01");
      $itemsData=mysqli_fetch_assoc($queryOrderItemsData);
      $items=$itemsData['itemname'];
     }
     $sqlSupplierInvoiceDetiles="SELECT `supplierInvoiceCount`,`supplierInvoiceUnitPrice`,`supplierInvoiceTotalItems` FROM `supplierInvoiceData`
     WHERE `supplierInvoiceNumber` = $orderId AND `ItemRowId` = $itemId";
     // Get Supplier Name
     $querySupplierInvoiceDetilesData=mysqli_query($link,$sqlSupplierInvoiceDetiles)or die("ERROR_SNSC : 01");
     if(mysqli_num_rows($querySupplierInvoiceDetilesData) > 0){
      $supplierInvoiceDetilesData=mysqli_fetch_assoc($querySupplierInvoiceDetilesData);        
     $quantity=$supplierInvoiceDetilesData['supplierInvoiceCount'];
     $col2=$supplierInvoiceDetilesData['supplierInvoiceUnitPrice'];
     $col3=$supplierInvoiceDetilesData['supplierInvoiceTotalItems'];
     $total+=$col3;
     }
     



         
     echo"<tr>
      <td>$items</td>
      <td>$quantity</td>
      <td>".number_format(($col2), 2)."</td>
      <td>".number_format(($col3), 2)."</td>
     </tr>";
    }
   ?>
  </tbody>
  <tfoot>
   <th></th>
   <th></th>
   <th></th>
   <th><?php echo $total;?>  </th>
     
  </tfoot>
 </table>
</div>