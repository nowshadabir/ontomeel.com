<?php
require_once __DIR__ . '/../../includes/db_connect.php';

// Only a logged-in SuperAdmin may create admin accounts
$guard = $pdo->prepare("SELECT role FROM admins WHERE id = ?");
$guard->execute([$_SESSION['admin_id'] ?? 0]);
if ($guard->fetchColumn() !== 'SuperAdmin') {
    http_response_code(403);
    header("Location: ../login/index.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $full_name = trim($_POST['full_name']);
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $role = $_POST['role'];

    // Basic validation
    if (empty($full_name) || empty($username) || empty($email) || empty($password)) {
        die("Please fill all required fields.");
    }

    if (!in_array($role, ['SuperAdmin', 'Manager', 'Editor'], true) || strlen($password) < 8) {
        die("Invalid role, or password shorter than 8 characters.");
    }

    // Hash password
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

    try {
        $stmt = $pdo->prepare("INSERT INTO admins (username, email, password, full_name, role) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$username, $email, $hashed_password, $full_name, $role]);

        // Redirect to admin login
        header("Location: ../login/index.php?signup=success");
        exit();
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            die("Error: Username or Email already exists.");
        } else {
            error_log("Admin Signup Error: " . $e->getMessage());
            die("Error: could not create the account.");
        }
    }
} else {
    header("Location: index.php");
    exit();
}
?>