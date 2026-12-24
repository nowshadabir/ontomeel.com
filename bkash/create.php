<?php
require_once '../includes/db_connect.php';
throttle('create_bkash', 10, 600);

$strJsonFileContents = file_get_contents("config.json");
$array = json_decode($strJsonFileContents, true);

$id_token = $_SESSION['id_token'];

// Amount always comes from the stored order, never from the browser.
require_once '../includes/db_connect.php';
$invoice = trim($_GET['invoice'] ?? '');
$orderStmt = $pdo->prepare("SELECT total_amount, member_id, payment_status FROM orders WHERE invoice_no = ? LIMIT 1");
$orderStmt->execute([$invoice]);
$order = $orderStmt->fetch(PDO::FETCH_ASSOC);

if (!$order || $order['payment_status'] === 'Paid' || (float)$order['total_amount'] <= 0
    || (!empty($order['member_id']) && (int)$order['member_id'] !== (int)($_SESSION['user_id'] ?? 0))) {
    http_response_code(400);
    echo json_encode(['errorCode' => 'INVALID_ORDER', 'errorMessage' => 'Invalid order']);
    exit;
}
$amount = number_format((float)$order['total_amount'], 2, '.', '');
$callbackURL = 'http://' . $_SERVER['HTTP_HOST'] . (dirname($_SERVER['PHP_SELF']) == '/' ? '' : dirname($_SERVER['PHP_SELF'])) . '/callback.php';

$post_token = array(
    'mode' => '0011',
    'payerReference' => $invoice,
    'callbackURL' => $callbackURL,
    'amount' => $amount,
    'currency' => 'BDT',
    'intent' => 'sale',
    'merchantInvoiceNumber' => $invoice
);

$url = curl_init($array['base_url'] . "/create");
$posttoken = json_encode($post_token);
$header = array(
    'Content-Type:application/json',
    "Authorization:" . $id_token,
    "X-APP-Key:" . $array['app_key']
);

curl_setopt($url, CURLOPT_HTTPHEADER, $header);
curl_setopt($url, CURLOPT_CUSTOMREQUEST, "POST");
curl_setopt($url, CURLOPT_RETURNTRANSFER, true);
curl_setopt($url, CURLOPT_POSTFIELDS, $posttoken);
curl_setopt($url, CURLOPT_FOLLOWLOCATION, 1);
$resultdata = curl_exec($url);

$response = json_decode($resultdata, true);

if (isset($response['paymentID'])) {
    $stmt = $pdo->prepare("UPDATE orders SET payment_id = ? WHERE invoice_no = ?");
    $stmt->execute([$response['paymentID'], $invoice]);
}

echo $resultdata;
?>
