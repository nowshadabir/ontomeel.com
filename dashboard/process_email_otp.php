<?php
include '../includes/db_connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

try {
    $action = $_POST['action'] ?? '';

    if ($action === 'send_email_otp') {
        $email = trim($_POST['email'] ?? '');

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'একটি সঠিক ইমেইল ঠিকানা দিন।']);
            exit();
        }

        $check = $pdo->prepare("SELECT id FROM members WHERE email = ? AND id != ?");
        $check->execute([$email, $_SESSION['user_id']]);
        if ($check->fetch()) {
            echo json_encode(['success' => false, 'message' => 'এই ইমেইল ঠিকানাটি ইতিমধ্যে অন্য একটি অ্যাকাউন্টে ব্যবহৃত হচ্ছে।']);
            exit();
        }

        throttle('email_otp', 3, 900, 'u' . $_SESSION['user_id']);
        throttle('email_otp_ip', 10, 900);

        $otp = random_int(100000, 999999);
        $expiry = time() + (10 * 60);

        $_SESSION['member_email_otp'] = [
            'email' => $email,
            'otp' => $otp,
            'expiry' => $expiry,
        ];
        
        require_once '../includes/smtp_client.php';
        $smtp_config = [
            'host' => getenv('SMTP_HOST') ?: 'ontomeel.com',
            'port' => getenv('SMTP_PORT') ?: 465,
            'user' => getenv('SMTP_USER') ?: 'auth@ontomeel.com',
            'pass' => getenv('SMTP_PASS'),
            'from_name' => 'Ontomeel',
        ];

        $subject = "Your Email Verification Code: $otp";
        $message = "Your email verification code for Ontomeel is:\r\n\r\n" .
                   "    $otp\r\n\r\n" .
                   "This code will expire in 10 minutes.\r\n" .
                   "If you did not request this, please ignore this email.\r\n\r\n" .
                   "— Ontomeel Team";

        $result = send_smtp_email($email, $subject, $message, $smtp_config);

        if ($result['success']) {
            echo json_encode(['success' => true, 'message' => 'OTP পাঠানো হয়েছে।']);
        } else {
            error_log("Member Email OTP SMTP Error: " . ($result['message'] ?? 'unknown'));
            echo json_encode(['success' => false, 'message' => 'ইমেইল পাঠাতে সমস্যা হয়েছে।']);
        }
        exit();
    }

    if ($action === 'verify_email_otp') {
        $input_otp = trim($_POST['otp'] ?? '');

        throttle('email_otp_verify', 15, 900, 'u' . $_SESSION['user_id']);
        $otp_state = check_session_otp('member_email_otp', $input_otp);
        if ($otp_state !== 'ok') {
            $otp_errors = [
                'wrong' => 'OTP কোড সঠিক নয়। আবার চেষ্টা করুন।',
                'expired' => 'OTP মেয়াদ শেষ হয়ে গেছে। নতুন OTP আনুন।',
                'locked' => 'অনেকবার ভুল কোড দিয়েছেন। নতুন OTP আনুন।',
            ];
            echo json_encode(['success' => false, 'message' => $otp_errors[$otp_state] ?? 'OTP সেশন পাওয়া যায়নি। আবার OTP পাঠান।']);
            exit();
        }

        $session_data = $_SESSION['member_email_otp'];
        $email = $session_data['email'];
        $stmt = $pdo->prepare("UPDATE members SET email = ? WHERE id = ?");
        $stmt->execute([$email, $_SESSION['user_id']]);

        unset($_SESSION['member_email_otp']);

        echo json_encode(['success' => true, 'message' => 'ইমেইল সফলভাবে সেভ করা হয়েছে।']);
        exit();
    }

    echo json_encode(['success' => false, 'message' => 'Invalid action']);

} catch (PDOException $e) {
    error_log('Email OTP DB Error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'ডাটাবেস ত্রুটি হয়েছে।']);
}
?>
