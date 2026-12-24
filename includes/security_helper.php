<?php
/**
 * Security Helper Functions
 * Provides CSRF protection, rate limiting, input sanitization, and security headers
 */

// Prevent clickjacking
header('X-Frame-Options: SAMEORIGIN');

// Prevent XSS in browsers
header('X-XSS-Protection: 1; mode=block');

// Prevent MIME type sniffing
header('X-Content-Type-Options: nosniff');

// Referrer policy for privacy
header('Referrer-Policy: strict-origin-when-cross-origin');

// Content Security Policy - reduce XSS attack surface
// Note: Adjust directives based on your needs
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.tailwindcss.com https://fonts.googleapis.com https://go.screenpal.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: https:; connect-src 'self' https:; frame-src 'self' https://go.screenpal.com https://www.youtube.com;");

// Force secure session parameters globally
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.use_strict_mode', 1);
    ini_set('session.cookie_samesite', 'Lax');
    // Secure flag if HTTPS is on (including behind reverse proxies/Cloudflare)
    $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    if ($isHttps) {
        ini_set('session.cookie_secure', 1);
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

/**
 * Generate CSRF token
 */
function csrf_token()
{
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }

    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF token
 */
function verify_csrf_token($token)
{
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }

    if (!isset($_SESSION['csrf_token'])) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Sanitize input - prevent XSS
 */
function sanitize_input($data)
{
    if (is_array($data)) {
        return array_map('sanitize_input', $data);
    }

    // Remove leading/trailing whitespace
    $data = trim($data);

    // Convert special HTML characters to entities
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');

    return $data;
}

/**
 * Sanitize for HTML output (when you need to allow some HTML)
 */
function sanitize_html($data)
{
    // Basic sanitization - remove script tags and event handlers
    $data = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $data);
    $data = preg_replace('/\s+on\w+\s*=/i', ' data-removed=', $data);
    $data = preg_replace('/javascript:/i', 'removed:', $data);

    return $data;
}

/**
 * Rate limiting - Simple file-based rate limiter
 * Counts per client IP, or per $key (e.g. an account id) when one is given.
 * Returns true if request is allowed, false if rate limited
 */
function rate_limit_file($identifier, $key = null)
{
    $key = $key ?? ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    return sys_get_temp_dir() . '/rate_limit_' . md5(__DIR__ . '|' . $identifier . '|' . $key) . '.txt';
}

function check_rate_limit($identifier, $max_attempts = 10, $time_window = 300, $key = null)
{
    $fp = @fopen(rate_limit_file($identifier, $key), 'c+');
    if (!$fp) {
        error_log("Rate limiter cannot write to temp dir ($identifier)");
        return true;
    }
    flock($fp, LOCK_EX); // parallel requests must not slip past the counter

    $now = time();
    $attempts = json_decode(stream_get_contents($fp), true) ?: [];
    $attempts = array_values(array_filter($attempts, function ($t) use ($now, $time_window) {
        return ($now - $t) < $time_window;
    }));

    $allowed = count($attempts) < $max_attempts;
    if ($allowed) {
        $attempts[] = $now;
        rewind($fp);
        ftruncate($fp, 0);
        fwrite($fp, json_encode($attempts));
    }
    flock($fp, LOCK_UN);
    fclose($fp);

    return $allowed;
}

/**
 * Stop the request with HTTP 429 when the limit is exceeded.
 */
function throttle($identifier, $max_attempts, $time_window, $key = null, $json = true)
{
    if (check_rate_limit($identifier, $max_attempts, $time_window, $key)) {
        return;
    }
    log_security_event('rate_limit_exceeded', ['identifier' => $identifier]);
    http_response_code(429);
    header('Retry-After: ' . $time_window);
    $message = 'অতিরিক্ত অনুরোধ করা হয়েছে! কিছুক্ষণ পর আবার চেষ্টা করুন।';
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'status' => 'error', 'message' => $message], JSON_UNESCAPED_UNICODE);
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo $message;
    }
    exit;
}

function clear_rate_limit($identifier, $key = null)
{
    @unlink(rate_limit_file($identifier, $key));
}

/**
 * Check an OTP held in $_SESSION[$slot]. The code is destroyed after 5 wrong tries.
 * Returns 'ok', 'wrong', 'expired', 'locked' or 'missing'.
 */
function check_session_otp($slot, $submitted, $expiry_field = 'expiry')
{
    if (empty($_SESSION[$slot]['otp'])) {
        return 'missing';
    }
    if (time() > $_SESSION[$slot][$expiry_field]) {
        unset($_SESSION[$slot]);
        return 'expired';
    }
    if (hash_equals((string) $_SESSION[$slot]['otp'], (string) $submitted)) {
        return 'ok';
    }
    $_SESSION[$slot]['tries'] = ($_SESSION[$slot]['tries'] ?? 0) + 1;
    if ($_SESSION[$slot]['tries'] >= 5) {
        unset($_SESSION[$slot]);
        return 'locked';
    }
    return 'wrong';
}

/**
 * CSRF defence: refuse POSTs that a browser sent from another website.
 * Payment gateway callbacks define NO_SESSION and are exempt (they carry no session).
 */
function reject_cross_site_post()
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || defined('NO_SESSION')) {
        return;
    }
    $source = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
    if ($source === '') {
        return;
    }
    $strip = function ($host) {
        return preg_replace('/^www\./', '', strtolower((string) $host));
    };
    $from = $strip(parse_url($source, PHP_URL_HOST));
    $here = $strip(parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
    if ($from === '' || $from !== $here) {
        http_response_code(403);
        exit('Cross-site request blocked.');
    }
}
reject_cross_site_post();

/**
 * Secure session configuration
 */
function init_secure_session()
{
    // Cross-site gateway POSTs arrive without the cookie; starting a session would log the user out.
    if (defined('NO_SESSION')) {
        return true;
    }

    if (session_status() == PHP_SESSION_NONE) {
        $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

        if (PHP_VERSION_ID >= 70300) {
            session_set_cookie_params([
                'lifetime' => 86400 * 30,
                'path' => '/',
                'domain' => '',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        } else {
            ini_set('session.cookie_httponly', 1);
            ini_set('session.cookie_secure', $isHttps ? 1 : 0);
            ini_set('session.use_strict_mode', 1);
            ini_set('session.cookie_samesite', 'Lax');
            session_set_cookie_params(86400 * 30, '/');
        }

        session_start();

        // Regenerate session ID periodically to prevent fixation
        if (!isset($_SESSION['created_at'])) {
            $_SESSION['created_at'] = time();
        } else {
            // Regenerate every 30 minutes
            if (time() - $_SESSION['created_at'] > 1800) {
                session_regenerate_id(true);
                $_SESSION['created_at'] = time();
            }
        }

        // Set session timeout (30 days of inactivity)
        $timeout = 86400 * 30; // 30 days
        if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $timeout)) {
            // Session expired
            session_unset();
            session_destroy();
            return false;
        }
        $_SESSION['last_activity'] = time();
    }

    return true;
}

/**
 * Generate a random secure token
 */
function generate_token($length = 32)
{
    return bin2hex(random_bytes($length / 2));
}

/**
 * Validate email format
 */
function is_valid_email($email)
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate phone number (Bangladeshi format)
 */
function is_valid_phone($phone)
{
    // Remove any non-digit characters
    $phone = preg_replace('/[^0-9]/', '', $phone);

    // Check for valid Bangladeshi phone formats
    // 01X followed by 9 digits (11 total)
    return preg_match('/^01[3-9][0-9]{8}$/', $phone) === 1;
}

/**
 * Log security events
 */
function log_security_event($event_type, $details = [])
{
    $log_data = [
        'timestamp' => date('Y-m-d H:i:s'),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
        'event_type' => $event_type,
        'details' => $details
    ];

    $log_file = __DIR__ . '/../logs/security.log';
    $log_dir = dirname($log_file);

    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0755, true);
    }

    error_log(json_encode($log_data) . "\n", 3, $log_file);
}
?>