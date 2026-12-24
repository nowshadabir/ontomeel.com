<?php
require_once '../../includes/db_connect.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = $_POST['email'] ?? '';
    $otp = $_POST['otp'] ?? '';

    if (!isset($_SESSION['admin_recovery_request'])) {
        echo json_encode(['success' => false, 'message' => 'ওটিপি সেশন শেষ হয়ে গেছে। পুনরায় চেষ্টা করুন।']);
        exit();
    }

    $req = $_SESSION['admin_recovery_request'];

    if ($req['email'] !== $email) {
        echo json_encode(['success' => false, 'message' => 'ইমেইল ম্যাচ করেনি।']);
        exit();
    }

    throttle('admin_recovery_verify', 15, 900);
    $otp_state = check_session_otp('admin_recovery_request', trim($otp));
    if ($otp_state !== 'ok') {
        $otp_errors = [
            'wrong' => 'ভুল ওটিপি দিয়েছেন।',
            'expired' => 'ওটিপি-র মেয়াদ শেষ হয়ে গেছে।',
            'locked' => 'অনেকবার ভুল কোড দিয়েছেন। নতুন ওটিপি পাঠান।',
        ];
        echo json_encode(['success' => false, 'message' => $otp_errors[$otp_state] ?? 'ওটিপি সেশন শেষ হয়ে গেছে।']);
        exit();
    }

    // Mark as verified
    $_SESSION['admin_recovery_request']['verified'] = true;
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
}
