<?php
/**
 * Wovzo Collab — Unified cPanel Hosting Backend API
 * Persists all Users, Profiles, Campaigns, Applications, Messages,
 * Payout Requests, and Escrow Deposits directly on your hosting server.
 * Zero external database or local server required.
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$DATA_DIR = __DIR__;
$USERS_FILE        = $DATA_DIR . '/.users_registry.json';
$CAMPAIGNS_FILE    = $DATA_DIR . '/.wovzo_campaigns.json';
$APPLICATIONS_FILE = $DATA_DIR . '/.wovzo_applications.json';
$MESSAGES_FILE     = $DATA_DIR . '/.wovzo_messages.json';
$PAYOUTS_FILE      = $DATA_DIR . '/.wovzo_payouts.json';
$ESCROW_FILE       = $DATA_DIR . '/.wovzo_escrow.json';
$CHALLENGES_FILE   = $DATA_DIR . '/.verification_challenges.json';
$OTPS_FILE         = $DATA_DIR . '/.wovzo_otps.json';

function read_store($path, $default_fn = null) {
    if (file_exists($path)) {
        $raw = @file_get_contents($path);
        if ($raw !== false && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                // Auto-purge legacy demo application/escrow records so Wallet/Applications stay 100% real
                if (basename($path) === '.wovzo_applications.json') {
                    $cleaned = array_values(array_filter($decoded, function($a) {
                        $id = (string)($a['id'] ?? '');
                        return strpos($id, 'app-demo-') !== 0;
                    }));
                    if (count($cleaned) !== count($decoded)) {
                        @file_put_contents($path, json_encode($cleaned, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
                    }
                    return $cleaned;
                }
                if (basename($path) === '.wovzo_escrow.json') {
                    $cleaned = array_values(array_filter($decoded, function($e) {
                        return ($e['id'] ?? '') !== 'dep-init';
                    }));
                    if (count($cleaned) !== count($decoded)) {
                        @file_put_contents($path, json_encode($cleaned, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
                    }
                    return $cleaned;
                }
                return $decoded;
            }
        }
    }
    $initial = $default_fn ? $default_fn() : [];
    @file_put_contents($path, json_encode($initial, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    return $initial;
}

function write_store($path, $data) {
    return @file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
}

function norm_role($role) {
    $r = strtolower(trim((string)$role));
    return ($r === 'brand') ? 'brand' : 'influencer';
}

function user_id_for_email($email) {
    return 'usr_' . substr(md5(strtolower(trim($email))), 0, 16);
}

function sanitize_user($u) {
    if (!is_array($u)) return null;
    $copy = $u;
    unset($copy['password']);
    if (empty($copy['id']) && !empty($copy['email'])) {
        $copy['id'] = user_id_for_email($copy['email']);
    }
    $copy['role'] = norm_role($copy['role'] ?? 'influencer');
    return $copy;
}

function seed_users() {
    $now = date('c');
    return [
        'brand@wovzo.com' => [
            'id' => 'demo-brand-user-id',
            'email' => 'brand@wovzo.com',
            'password' => 'WovzoBrand123',
            'name' => 'FabIndia Apparel',
            'brand_name' => 'FabIndia Apparel',
            'role' => 'brand',
            'bio' => 'Official Brand Partner on Wovzo Collab',
            'niche' => 'Fashion & Lifestyle',
            'instagram' => '@fabindianews',
            'youtube' => '',
            'location' => 'Mumbai, India',
            'phone' => '',
            'website' => 'https://wovzo.com',
            'avatar_url' => '',
            'is_verified' => true,
            'verified_handle' => 'fabindianews',
            'verified_platform' => 'instagram',
            'escrow_balance' => 25000,
            'created_at' => $now,
        ],
        'meta.reviewer@wovzo.com' => [
            'id' => 'meta-app-reviewer-id',
            'email' => 'meta.reviewer@wovzo.com',
            'password' => 'WovzoMetaReview!2026',
            'name' => 'Meta App Reviewer',
            'brand_name' => '',
            'role' => 'influencer',
            'bio' => 'Dedicated Creator Studio & Meta Graph API Review Account',
            'niche' => 'Tech & Lifestyle',
            'instagram' => '@wovzo_reviewer',
            'youtube' => '',
            'location' => 'Bengaluru, India',
            'phone' => '',
            'website' => 'https://wovzo.com/collab',
            'avatar_url' => '',
            'is_verified' => true,
            'is_reviewer' => true,
            'verified_handle' => 'wovzo_reviewer',
            'verified_platform' => 'instagram',
            'escrow_balance' => 0,
            'created_at' => $now,
        ],
    ];
}

function seed_campaigns() {
    $now = time();
    return [
        [
            'id' => 'exp-1',
            'brand_id' => 'demo-brand-user-id',
            'brand_email' => 'brand@wovzo.com',
            'title' => 'Diwali Festive Apparel Launch',
            'description' => 'Create an aesthetic Instagram Reel showcasing 2 festive outfits with styling tips.',
            'budget' => '15000',
            'requirements' => 'Niche: Fashion • Platform: Instagram • Min 5k followers',
            'status' => 'active',
            'escrow_funded' => true,
            'escrow_status' => 'funded',
            'escrow_amount' => 15000,
            'profiles' => ['name' => 'FabIndia Apparel'],
            'created_at' => date('c', $now - 86400 * 3),
        ],
        [
            'id' => 'exp-2',
            'brand_id' => 'brand-boat-id',
            'brand_email' => 'brand@wovzo.com',
            'title' => 'boAt Rockerz ANC Wireless Earbuds',
            'description' => 'Unboxing and sound test review Reel + Story link with promo code.',
            'budget' => '12000',
            'requirements' => 'Niche: Tech • Platform: Instagram/YouTube • Good audio setup',
            'status' => 'active',
            'escrow_funded' => true,
            'escrow_status' => 'funded',
            'escrow_amount' => 12000,
            'profiles' => ['name' => 'boAt Lifestyle'],
            'created_at' => date('c', $now - 86400 * 2),
        ],
        [
            'id' => 'exp-3',
            'brand_id' => 'brand-mamaearth-id',
            'brand_email' => 'brand@wovzo.com',
            'title' => 'Vitamin C Glow Serum Morning Routine',
            'description' => 'Share a 30-second skincare routine Reel highlighting Vitamin C Glow Serum.',
            'budget' => '8500',
            'requirements' => 'Niche: Beauty • Platform: Instagram • Clean lighting',
            'status' => 'active',
            'escrow_funded' => false,
            'escrow_status' => 'unfunded',
            'escrow_amount' => 0,
            'profiles' => ['name' => 'Mamaearth Official'],
            'created_at' => date('c', $now - 86400),
        ],
    ];
}

function seed_applications() {
    return [];
}

function seed_messages() {
    return [];
}

function seed_payouts() {
    return [];
}

function seed_escrow() {
    return [];
}

$raw = file_get_contents('php://input');
$body = json_decode($raw, true);
if (!is_array($body)) $body = [];
$input = array_merge($_GET, $_POST, $body);
$action = $input['action'] ?? '';

// ------------------------------------------------------------------
// 0. EMAIL OTP SEND & VERIFY (Hosting PHP Mail / Free Real OTP)
// ------------------------------------------------------------------
if ($action === 'send_otp') {
    $email = strtolower(trim($input['email'] ?? ''));
    $name  = trim($input['name'] ?? '');
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Please enter a valid email address first.']);
        exit;
    }

    $users = read_store($USERS_FILE, 'seed_users');
    if (isset($users[$email])) {
        http_response_code(409);
        echo json_encode(['success' => false, 'error' => 'An account with this email address already exists. Please Sign In instead.']);
        exit;
    }

    $otps = read_store($OTPS_FILE, function() { return []; });
    $now = time();
    if (!empty($otps[$email]['sent_at']) && ($now - (int)$otps[$email]['sent_at']) < 30) {
        $wait = 30 - ($now - (int)$otps[$email]['sent_at']);
        http_response_code(429);
        echo json_encode(['success' => false, 'error' => "Please wait {$wait}s before requesting another OTP."]);
        exit;
    }

    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $greet = $name !== '' ? htmlspecialchars($name, ENT_QUOTES, 'UTF-8') : 'Creator';
    $subject = "{$code} is your Wovzo Collab verification code";
    $htmlBody = "<!DOCTYPE html><html><body style=\"font-family:Arial,sans-serif;background:#f8fafc;padding:24px;margin:0;\">"
        . "<div style=\"max-width:460px;margin:0 auto;background:#ffffff;border-radius:16px;padding:28px;border:1px solid #e2e8f0;\">"
        . "<div style=\"font-size:20px;font-weight:800;color:#FF6A00;margin-bottom:8px;\">Wovzo Collab</div>"
        . "<h2 style=\"margin:0 0 12px;color:#0f172a;font-size:18px;\">Verify your email address</h2>"
        . "<p style=\"color:#475569;font-size:14px;line-height:1.5;margin:0 0 18px;\">Hi {$greet}, use this 6-digit verification code to complete your Wovzo Collab account setup:</p>"
        . "<div style=\"background:#fff7ed;border:1px solid #fed7aa;border-radius:12px;padding:16px;text-align:center;font-size:30px;font-weight:900;letter-spacing:8px;color:#c2410c;margin-bottom:18px;\">{$code}</div>"
        . "<p style=\"color:#64748b;font-size:12px;line-height:1.4;margin:0;\">This code expires in 10 minutes. If you did not request this, you can safely ignore this email.</p>"
        . "</div></body></html>";

    $headers = [
        'MIME-Version: 1.0',
        'Content-type: text/html; charset=UTF-8',
        'From: Wovzo Collab <noreply@wovzo.com>',
        'Reply-To: support@wovzo.com',
        'X-Mailer: Wovzo-OTP/1.0',
    ];
    $hdrStr = implode("\r\n", $headers);
    $sent = @mail($email, $subject, $htmlBody, $hdrStr, '-fnoreply@wovzo.com');
    if (!$sent) {
        $sent = @mail($email, $subject, $htmlBody, $hdrStr);
    }
    if (!$sent) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Could not send OTP email from server. Please check hosting mail configuration.']);
        exit;
    }

    $otps[$email] = [
        'code'       => $code,
        'sent_at'    => $now,
        'expires_at' => $now + 600,
        'attempts'   => 0,
        'verified'   => false,
    ];
    // Clean stale OTPs > 1 hour old
    foreach ($otps as $k => $v) {
        if (($v['expires_at'] ?? 0) < ($now - 3600)) unset($otps[$k]);
    }
    write_store($OTPS_FILE, $otps);

    echo json_encode([
        'success'    => true,
        'email'      => $email,
        'expires_in' => 600,
        'message'    => "6-digit OTP sent to {$email}. Please check your inbox & spam folder.",
    ]);
    exit;
}

if ($action === 'verify_otp') {
    $email = strtolower(trim($input['email'] ?? ''));
    $otp   = preg_replace('/\D/', '', trim((string)($input['otp'] ?? '')));
    if (empty($email) || strlen($otp) !== 6) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Please enter a valid email and 6-digit OTP code.']);
        exit;
    }

    $otps = read_store($OTPS_FILE, function() { return []; });
    if (empty($otps[$email])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'No active OTP found for this email. Please tap Send OTP first.']);
        exit;
    }

    $rec = $otps[$email];
    if (time() > (int)($rec['expires_at'] ?? 0)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'OTP expired. Please request a new code.']);
        exit;
    }
    if ((int)($rec['attempts'] ?? 0) >= 5) {
        http_response_code(429);
        echo json_encode(['success' => false, 'error' => 'Too many invalid attempts. Please request a new OTP.']);
        exit;
    }
    if (!hash_equals((string)$rec['code'], $otp)) {
        $otps[$email]['attempts'] = (int)($rec['attempts'] ?? 0) + 1;
        write_store($OTPS_FILE, $otps);
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Incorrect OTP code. Please check your email and try again.']);
        exit;
    }

    $otps[$email]['verified'] = true;
    $otps[$email]['verified_at'] = time();
    write_store($OTPS_FILE, $otps);
    $otpToken = hash('sha256', $email . '|' . $rec['code'] . '|wovzo_otp_salt');

    echo json_encode([
        'success'   => true,
        'verified'  => true,
        'otp_token' => $otpToken,
        'message'   => 'Email OTP verified successfully!',
    ]);
    exit;
}

// ------------------------------------------------------------------
// 1. SIGN UP (Persists directly in .users_registry.json on hosting)
// ------------------------------------------------------------------
if ($action === 'signup') {
    $email = strtolower(trim($input['email'] ?? ''));
    $password = trim($input['password'] ?? '');
    $name = trim($input['name'] ?? '');
    $role = norm_role($input['role'] ?? 'influencer');
    $handle = strtolower(ltrim(trim($input['verified_handle'] ?? $input['instagram'] ?? ''), '@'));
    $platform = strtolower(trim($input['verified_platform'] ?? 'instagram'));
    $challengeId = trim($input['challenge_id'] ?? '');
    $brandName = trim($input['brand_name'] ?? '');
    $youtube = trim($input['youtube'] ?? '');
    $instagram = trim($input['instagram'] ?? ($handle ? '@' . $handle : ''));

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Please enter a valid email address.']);
        exit;
    }
    if (strlen($password) < 6) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Password must be at least 6 characters.']);
        exit;
    }

    $users = read_store($USERS_FILE, 'seed_users');
    if (isset($users[$email])) {
        http_response_code(409);
        echo json_encode(['success' => false, 'error' => 'An account with this email address already exists. Please Sign In instead.']);
        exit;
    }

    // Strictly require verified Email OTP for ALL new account signups
    $otps = read_store($OTPS_FILE, function() { return []; });
    $otpRec = $otps[$email] ?? null;
    $expectedToken = $otpRec ? hash('sha256', $email . '|' . ($otpRec['code'] ?? '') . '|wovzo_otp_salt') : '';
    $passedToken = trim((string)($input['otp_token'] ?? ''));
    $otpOk = $otpRec && !empty($otpRec['verified']) && $passedToken !== '' && hash_equals($expectedToken, $passedToken);
    if (!$otpOk) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Email OTP verification is mandatory before creating an account.']);
        exit;
    }

    // Check duplicate verified handle across users
    if (!empty($handle)) {
        foreach ($users as $existing) {
            $exHandle = strtolower(ltrim($existing['verified_handle'] ?? $existing['instagram'] ?? '', '@'));
            if (!empty($exHandle) && $exHandle === $handle) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => "This social account (@{$handle}) is already linked to another Wovzo account. Please Sign In instead."]);
                exit;
            }
        }
    }

    // Verify challenge record exists & is verified if challengeId or verified handle exists
    $challenges = read_store($CHALLENGES_FILE, function() { return []; });
    $isVerified = false;
    $platformAccountId = $input['platform_account_id'] ?? '';
    $challengeKey = "{$platform}:{$handle}";
    if (!empty($challengeId) && isset($challenges[$challengeId]) && ($challenges[$challengeId]['status'] ?? '') === 'verified') {
        $isVerified = true;
        $platformAccountId = $challenges[$challengeId]['platform_account_id'] ?? $platformAccountId;
    } elseif (!empty($handle) && isset($challenges[$challengeKey]) && ($challenges[$challengeKey]['status'] ?? '') === 'verified') {
        $isVerified = true;
        $platformAccountId = $challenges[$challengeKey]['platform_account_id'] ?? $platformAccountId;
    }

    $categories = is_array($input['categories'] ?? null) ? array_values($input['categories']) : [];
    $languages  = is_array($input['languages'] ?? null) ? array_values($input['languages']) : [];
    $services   = is_array($input['services'] ?? null) ? array_values($input['services']) : [];
    $addons     = is_array($input['addons'] ?? null) ? array_values($input['addons']) : [];
    $portfolio  = is_array($input['portfolio_links'] ?? null) ? array_values($input['portfolio_links']) : [];
    $nicheVal   = trim((string)($input['niche'] ?? ''));
    if ($nicheVal === '' && !empty($categories)) {
        $nicheVal = implode(', ', array_slice($categories, 0, 2));
    }
    if ($nicheVal === '') $nicheVal = 'Fashion & Lifestyle';

    $displayName = $role === 'brand'
        ? (!empty($brandName) ? $brandName : (!empty($name) ? $name : 'Brand'))
        : (!empty($name) ? $name : ($handle ?: 'Creator'));

    $dob = trim((string)($input['dob'] ?? ''));
    if ($dob !== '') {
        $dobTs = strtotime($dob);
        if ($dobTs !== false) {
            $ageCutoff = strtotime('-13 years');
            if ($dobTs > $ageCutoff) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'You must be at least 13 years old to create an account.']);
                exit;
            }
        }
    }

    $newUser = [
        'id' => user_id_for_email($email),
        'email' => $email,
        'password' => $password,
        'name' => $displayName,
        'brand_name' => $role === 'brand' ? $brandName : '',
        'role' => $role,
        'bio' => trim((string)($input['bio'] ?? '')) !== '' ? trim((string)$input['bio']) : ($role === 'brand' ? 'Official Brand Partner on Wovzo Collab' : 'Content creator & digital influencer 🚀'),
        'niche' => $nicheVal,
        'creator_tier' => trim((string)($input['creator_tier'] ?? '')),
        'categories' => $categories,
        'languages' => $languages,
        'followers_count' => trim((string)($input['followers_count'] ?? '')),
        'services' => $services,
        'delivery_days' => max(1, (int)($input['delivery_days'] ?? 3)),
        'addons' => $addons,
        'portfolio_links' => $portfolio,
        'instagram' => $instagram,
        'youtube' => $youtube,
        'location' => trim((string)($input['location'] ?? '')) !== '' ? trim((string)$input['location']) : 'India',
        'phone' => trim((string)($input['phone'] ?? '')),
        'dob' => $dob,
        'website' => trim((string)($input['website'] ?? '')),
        'avatar_url' => trim((string)($input['avatar_url'] ?? '')),
        'is_verified' => $isVerified,
        'verified_handle' => $handle,
        'verified_platform' => $platform,
        'platform_account_id' => $platformAccountId,
        'verification_code' => $input['verification_code'] ?? ($isVerified ? 'META_OAUTH' : ''),
        'escrow_balance' => 0,
        'upi_id' => '',
        'account_holder_name' => '',
        'bank_name' => '',
        'account_number' => '',
        'ifsc_code' => '',
        'created_at' => date('c'),
    ];

    $users[$email] = $newUser;
    write_store($USERS_FILE, $users);
    if (isset($otps[$email])) {
        unset($otps[$email]);
        write_store($OTPS_FILE, $otps);
    }

    echo json_encode(['success' => true, 'user' => sanitize_user($newUser)]);
    exit;
}

// ------------------------------------------------------------------
// 2. LOGIN
// ------------------------------------------------------------------
if ($action === 'login') {
    $email = strtolower(trim($input['email'] ?? ''));
    $password = trim($input['password'] ?? '');
    $requestedRole = norm_role($input['role'] ?? 'influencer');

    $users = read_store($USERS_FILE, 'seed_users');
    if ($email === 'meta.reviewer@wovzo.com' && !isset($users[$email])) {
        $seeded = seed_users();
        $users[$email] = $seeded[$email];
        write_store($USERS_FILE, $users);
    }
    if (!isset($users[$email])) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'No account found with this email. Please Sign Up first to create your account.']);
        exit;
    }

    $user = $users[$email];
    $storedPass = $user['password'] ?? '';
    $passOk = ($password === $storedPass);
    if (!$passOk) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Incorrect password. Please check your credentials and try again.']);
        exit;
    }

    $regRole = norm_role($user['role'] ?? 'influencer');
    if ($regRole !== $requestedRole) {
        $targetName = $regRole === 'influencer' ? 'Creator' : 'Brand';
        $currentName = $requestedRole === 'influencer' ? 'Creator' : 'Brand';
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'error' => "Access Denied: This account is registered as a {$targetName}. You selected {$currentName}. Please switch to {$targetName} to sign in."
        ]);
        exit;
    }

    echo json_encode(['success' => true, 'user' => sanitize_user($user)]);
    exit;
}

// ------------------------------------------------------------------
// 3. RESET / UPDATE PASSWORD
// ------------------------------------------------------------------
if ($action === 'update_password') {
    $email = strtolower(trim($input['email'] ?? ''));
    $newPassword = trim($input['password'] ?? '');
    if (empty($email) || strlen($newPassword) < 6) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Valid email and password (6+ chars) required.']);
        exit;
    }
    $users = read_store($USERS_FILE, 'seed_users');
    if ($email === 'meta.reviewer@wovzo.com' && !isset($users[$email])) {
        $seeded = seed_users();
        $users[$email] = $seeded[$email];
        write_store($USERS_FILE, $users);
    }
    if (!isset($users[$email])) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Account not found.']);
        exit;
    }
    $users[$email]['password'] = $newPassword;
    write_store($USERS_FILE, $users);
    echo json_encode(['success' => true, 'message' => 'Password updated successfully!']);
    exit;
}

// ------------------------------------------------------------------
// 4. GET PROFILE
// ------------------------------------------------------------------
if ($action === 'get_profile') {
    $email = strtolower(trim($input['email'] ?? ''));
    $userId = trim($input['user_id'] ?? '');
    $users = read_store($USERS_FILE, 'seed_users');

    $found = null;
    if (!empty($email) && isset($users[$email])) {
        $found = $users[$email];
    } elseif (!empty($userId)) {
        foreach ($users as $u) {
            if (($u['id'] ?? user_id_for_email($u['email'] ?? '')) === $userId) {
                $found = $u;
                break;
            }
        }
    }

    if (!$found) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Profile not found.']);
        exit;
    }

    echo json_encode(['success' => true, 'profile' => sanitize_user($found)]);
    exit;
}

// ------------------------------------------------------------------
// 5. UPDATE PROFILE (Bio, Niche, Socials, Payment Details, Avatar)
// ------------------------------------------------------------------
if ($action === 'update_profile') {
    $email = strtolower(trim($input['email'] ?? ''));
    $users = read_store($USERS_FILE, 'seed_users');

    if (empty($email) || !isset($users[$email])) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Account not found.']);
        exit;
    }

    $allowedFields = [
        'name', 'brand_name', 'bio', 'niche', 'creator_tier', 'categories',
        'languages', 'followers_count', 'services', 'delivery_days', 'addons',
        'portfolio_links', 'instagram', 'youtube',
        'location', 'phone', 'dob', 'website', 'avatar_url', 'is_verified',
        'verified_handle', 'verified_platform', 'verification_code',
        'verification_status', 'verification_proof', 'upi_id',
        'account_holder_name', 'bank_name', 'account_number', 'ifsc_code',
        'escrow_balance'
    ];
    $challenges = read_store($CHALLENGES_FILE, function() { return []; });
    foreach ($allowedFields as $field) {
        if (array_key_exists($field, $input)) {
            if ($field === 'is_verified') {
                if (!empty($input['is_verified'])) {
                    // Only grant is_verified=true if user already owns it OR verify_bio.php verified the handle challenge
                    $reqHandle = strtolower(ltrim(trim((string)($input['verified_handle'] ?? $users[$email]['instagram'] ?? '')), '@'));
                    $reqPlat = strtolower(trim((string)($input['verified_platform'] ?? 'instagram')));
                    $cId = trim((string)($input['challenge_id'] ?? ''));
                    $cKey = "{$reqPlat}:{$reqHandle}";
                    $alreadySameHandle = !empty($users[$email]['is_verified'])
                        && strtolower(ltrim(trim((string)($users[$email]['verified_handle'] ?? '')), '@')) === $reqHandle;
                    $hasVerifiedChallenge = (!empty($cId) && ($challenges[$cId]['status'] ?? '') === 'verified')
                        || (!empty($reqHandle) && ($challenges[$cKey]['status'] ?? '') === 'verified');
                    if ($alreadySameHandle || $hasVerifiedChallenge) {
                        $users[$email]['is_verified'] = true;
                        $users[$email]['verification_status'] = 'verified';
                    }
                } else {
                    $users[$email]['is_verified'] = false;
                }
                continue;
            }
            $users[$email][$field] = $input[$field];
        }
    }
    $users[$email]['updated_at'] = date('c');
    write_store($USERS_FILE, $users);

    echo json_encode(['success' => true, 'profile' => sanitize_user($users[$email])]);
    exit;
}

// ------------------------------------------------------------------
// 6. LIST CHAT USERS
// ------------------------------------------------------------------
if ($action === 'list_users') {
    $targetRole = isset($input['role']) ? norm_role($input['role']) : '';
    $excludeEmail = strtolower(trim($input['exclude_email'] ?? ''));
    $users = read_store($USERS_FILE, 'seed_users');

    $list = [];
    foreach ($users as $em => $u) {
        if (!empty($excludeEmail) && strtolower($em) === $excludeEmail) continue;
        $r = norm_role($u['role'] ?? 'influencer');
        if (!empty($targetRole) && $r !== $targetRole) continue;
        $list[] = [
            'id' => $u['id'] ?? user_id_for_email($em),
            'name' => $u['name'] ?? $em,
            'email' => $em,
            'role' => $r,
            'instagram' => $u['instagram'] ?? '',
            'is_verified' => !empty($u['is_verified']),
        ];
    }

    echo json_encode(['success' => true, 'users' => $list]);
    exit;
}

// ------------------------------------------------------------------
// 7. GET CAMPAIGNS
// ------------------------------------------------------------------
if ($action === 'get_campaigns') {
    $brandId = trim($input['brand_id'] ?? '');
    $campaigns = read_store($CAMPAIGNS_FILE, 'seed_campaigns');
    $apps = read_store($APPLICATIONS_FILE, 'seed_applications');
    $users = read_store($USERS_FILE, 'seed_users');

    $counts = [];
    foreach ($apps as $a) {
        $cid = $a['campaign_id'] ?? '';
        if ($cid) $counts[$cid] = ($counts[$cid] ?? 0) + 1;
    }

    $result = [];
    foreach ($campaigns as $c) {
        if (!empty($brandId) && ($c['brand_id'] ?? '') !== $brandId) continue;
        $c['applications'] = [['count' => $counts[$c['id']] ?? 0]];
        if (empty($c['profiles']['name']) && !empty($c['brand_email']) && isset($users[$c['brand_email']])) {
            $c['profiles'] = ['name' => $users[$c['brand_email']]['name'] ?? 'Brand'];
        }
        $result[] = $c;
    }

    echo json_encode(['success' => true, 'campaigns' => $result]);
    exit;
}

// ------------------------------------------------------------------
// 8. CREATE CAMPAIGN
// ------------------------------------------------------------------
if ($action === 'create_campaign') {
    $brandId = trim($input['brand_id'] ?? 'demo-brand-user-id');
    $brandEmail = strtolower(trim($input['brand_email'] ?? ''));
    $brandName = trim($input['brand_name'] ?? 'Wovzo Brand');
    $title = trim($input['title'] ?? '');
    $description = trim($input['description'] ?? '');
    $budget = (string)($input['budget'] ?? '0');
    $requirements = trim($input['requirements'] ?? '');

    if (empty($title) || empty($description)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Campaign title and description are required.']);
        exit;
    }

    $campaigns = read_store($CAMPAIGNS_FILE, 'seed_campaigns');
    $newCamp = [
        'id' => 'camp-' . round(microtime(true) * 1000),
        'brand_id' => $brandId,
        'brand_email' => $brandEmail,
        'title' => $title,
        'description' => $description,
        'budget' => $budget,
        'requirements' => $requirements,
        'status' => 'active',
        'escrow_funded' => false,
        'escrow_status' => 'unfunded',
        'escrow_amount' => 0,
        'profiles' => ['name' => $brandName],
        'created_at' => date('c'),
    ];
    array_unshift($campaigns, $newCamp);
    write_store($CAMPAIGNS_FILE, $campaigns);

    echo json_encode(['success' => true, 'campaign' => $newCamp]);
    exit;
}

// ------------------------------------------------------------------
// 9. GET APPLICATIONS (Creator or Brand view)
// ------------------------------------------------------------------
if ($action === 'get_applications') {
    $influencerId = trim($input['influencer_id'] ?? '');
    $brandId = trim($input['brand_id'] ?? '');
    $apps = read_store($APPLICATIONS_FILE, 'seed_applications');
    $campaigns = read_store($CAMPAIGNS_FILE, 'seed_campaigns');
    $users = read_store($USERS_FILE, 'seed_users');

    $campById = [];
    foreach ($campaigns as $c) $campById[$c['id']] = $c;

    $userById = [];
    foreach ($users as $u) {
        $uid = $u['id'] ?? user_id_for_email($u['email'] ?? '');
        $userById[$uid] = $u;
    }

    $result = [];
    foreach ($apps as $a) {
        $camp = $campById[$a['campaign_id'] ?? ''] ?? null;
        $inf = $userById[$a['influencer_id'] ?? ''] ?? null;

        if (!empty($influencerId) && ($a['influencer_id'] ?? '') !== $influencerId) continue;
        if (!empty($brandId) && ($camp['brand_id'] ?? '') !== $brandId) continue;

        $enriched = $a;
        $enriched['campaigns'] = $camp ?: ($a['campaigns'] ?? ['title' => 'Campaign', 'budget' => 0, 'brand_id' => $brandId]);
        $enriched['profiles'] = $inf ? [
            'name' => $inf['name'] ?? 'Creator',
            'instagram' => $inf['instagram'] ?? '',
            'is_verified' => !empty($inf['is_verified']),
        ] : ($a['profiles'] ?? ['name' => 'Creator', 'instagram' => '', 'is_verified' => true]);

        $result[] = $enriched;
    }

    echo json_encode(['success' => true, 'applications' => $result]);
    exit;
}

// ------------------------------------------------------------------
// 10. APPLY TO CAMPAIGN
// ------------------------------------------------------------------
if ($action === 'apply_campaign') {
    $campaignId = trim($input['campaign_id'] ?? '');
    $influencerId = trim($input['influencer_id'] ?? '');
    $influencerEmail = strtolower(trim($input['influencer_email'] ?? ''));
    $pitch = trim($input['pitch'] ?? '');

    if (empty($campaignId) || empty($influencerId)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Campaign ID and Influencer ID are required.']);
        exit;
    }

    $apps = read_store($APPLICATIONS_FILE, 'seed_applications');
    foreach ($apps as $existing) {
        if (($existing['campaign_id'] ?? '') === $campaignId && ($existing['influencer_id'] ?? '') === $influencerId) {
            echo json_encode(['success' => true, 'application' => $existing, 'already_applied' => true]);
            exit;
        }
    }

    $newApp = [
        'id' => 'app-' . round(microtime(true) * 1000),
        'campaign_id' => $campaignId,
        'influencer_id' => $influencerId,
        'influencer_email' => $influencerEmail,
        'status' => 'pending',
        'pitch' => $pitch,
        'created_at' => date('c'),
    ];
    array_unshift($apps, $newApp);
    write_store($APPLICATIONS_FILE, $apps);

    echo json_encode(['success' => true, 'application' => $newApp]);
    exit;
}

// ------------------------------------------------------------------
// 11. UPDATE APPLICATION STATUS / SUBMIT DELIVERABLE
// ------------------------------------------------------------------
if ($action === 'update_application') {
    $appId = trim($input['id'] ?? '');
    if (empty($appId)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Application ID required.']);
        exit;
    }

    $apps = read_store($APPLICATIONS_FILE, 'seed_applications');
    $updated = null;
    foreach ($apps as &$a) {
        if (($a['id'] ?? '') === $appId) {
            foreach (['status', 'submission_url', 'submission_notes', 'submitted_at', 'completed_at', 'revision_notes'] as $f) {
                if (array_key_exists($f, $input)) {
                    $a[$f] = $input[$f];
                }
            }
            $updated = $a;
            break;
        }
    }
    if (!$updated) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Application not found.']);
        exit;
    }

    write_store($APPLICATIONS_FILE, $apps);
    echo json_encode(['success' => true, 'application' => $updated]);
    exit;
}

// ------------------------------------------------------------------
// 12. MESSAGES: GET & SEND
// ------------------------------------------------------------------
if ($action === 'get_messages') {
    $userId = trim($input['user_id'] ?? '');
    $peerId = trim($input['peer_id'] ?? '');
    $messages = read_store($MESSAGES_FILE, 'seed_messages');

    $conv = [];
    foreach ($messages as $m) {
        $s = $m['sender_id'] ?? '';
        $r = $m['receiver_id'] ?? '';
        if (($s === $userId && $r === $peerId) || ($s === $peerId && $r === $userId)) {
            $conv[] = $m;
        }
    }

    echo json_encode(['success' => true, 'messages' => $conv]);
    exit;
}

if ($action === 'send_message') {
    $senderId = trim($input['sender_id'] ?? '');
    $receiverId = trim($input['receiver_id'] ?? '');
    $content = (string)($input['content'] ?? '');

    if (empty($senderId) || empty($receiverId) || $content === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Sender, receiver, and content required.']);
        exit;
    }

    $messages = read_store($MESSAGES_FILE, 'seed_messages');
    $msg = [
        'id' => 'msg-' . round(microtime(true) * 1000) . '-' . rand(100, 999),
        'sender_id' => $senderId,
        'receiver_id' => $receiverId,
        'content' => $content,
        'created_at' => date('c'),
    ];
    $messages[] = $msg;
    write_store($MESSAGES_FILE, $messages);

    echo json_encode(['success' => true, 'message' => $msg]);
    exit;
}

// ------------------------------------------------------------------
// 13. CREATOR WALLET & PAYOUT REQUESTS
// ------------------------------------------------------------------
if ($action === 'get_wallet') {
    $userId = trim($input['user_id'] ?? '');
    $apps = read_store($APPLICATIONS_FILE, 'seed_applications');
    $campaigns = read_store($CAMPAIGNS_FILE, 'seed_campaigns');
    $payouts = read_store($PAYOUTS_FILE, 'seed_payouts');

    $campById = [];
    foreach ($campaigns as $c) $campById[$c['id']] = $c;

    $earned = 0;
    $escrow = 0;
    $completed = [];
    foreach ($apps as $a) {
        if (($a['influencer_id'] ?? '') !== $userId) continue;
        $c = $campById[$a['campaign_id'] ?? ''] ?? [];
        $budget = (int)($c['budget'] ?? 0);
        $st = $a['status'] ?? '';
        if ($st === 'completed') {
            $earned += $budget;
            $completed[] = [
                'title' => $c['title'] ?? 'Campaign',
                'budget' => $budget,
                'brand' => $c['profiles']['name'] ?? 'Brand',
                'date' => $a['completed_at'] ?? $a['created_at'] ?? date('c'),
            ];
        } elseif ($st === 'accepted' || $st === 'submitted') {
            $escrow += $budget;
        }
    }

    $withdrawn = 0;
    $userPayouts = [];
    foreach ($payouts as $p) {
        if (($p['user_id'] ?? '') !== $userId) continue;
        $amt = (int)($p['amount'] ?? 0);
        if (($p['status'] ?? '') === 'processed' || ($p['status'] ?? '') === 'pending') {
            $withdrawn += $amt;
        }
        $userPayouts[] = $p;
    }

    echo json_encode([
        'success' => true,
        'total_earnings' => $earned,
        'pending_escrow' => $escrow,
        'total_withdrawn' => $withdrawn,
        'available_balance' => max(0, $earned - $withdrawn),
        'completed_campaigns' => $completed,
        'payout_requests' => $userPayouts,
    ]);
    exit;
}

if ($action === 'request_payout') {
    $userId = trim($input['user_id'] ?? '');
    $amount = (int)($input['amount'] ?? 0);
    if (empty($userId) || $amount <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Valid user_id and positive amount required.']);
        exit;
    }

    $payouts = read_store($PAYOUTS_FILE, 'seed_payouts');
    $newPayout = [
        'id' => 'pay-' . round(microtime(true) * 1000),
        'user_id' => $userId,
        'amount' => $amount,
        'payout_method' => $input['payout_method'] ?? 'upi',
        'payout_details' => $input['payout_details'] ?? [],
        'status' => 'pending',
        'created_at' => date('c'),
    ];
    array_unshift($payouts, $newPayout);
    write_store($PAYOUTS_FILE, $payouts);

    echo json_encode(['success' => true, 'payout' => $newPayout]);
    exit;
}

// ------------------------------------------------------------------
// 14. BRAND ESCROW (GET, DEPOSIT, FUND CAMPAIGN)
// ------------------------------------------------------------------
if ($action === 'get_escrow') {
    $brandId = trim($input['brand_id'] ?? '');
    $brandEmail = strtolower(trim($input['brand_email'] ?? ''));
    $users = read_store($USERS_FILE, 'seed_users');
    $campaigns = read_store($CAMPAIGNS_FILE, 'seed_campaigns');
    $apps = read_store($APPLICATIONS_FILE, 'seed_applications');
    $deposits = read_store($ESCROW_FILE, 'seed_escrow');

    $bal = 0;
    if (!empty($brandEmail) && isset($users[$brandEmail])) {
        $bal = (int)($users[$brandEmail]['escrow_balance'] ?? 0);
    }

    $brandCamps = [];
    $locked = 0;
    $campById = [];
    foreach ($campaigns as $c) {
        $campById[$c['id']] = $c;
        if (!empty($brandId) && ($c['brand_id'] ?? '') !== $brandId) continue;
        $brandCamps[] = $c;
        if (!empty($c['escrow_funded']) || ($c['escrow_status'] ?? '') === 'funded') {
            $locked += (int)($c['budget'] ?? 0);
        }
    }

    $disbursed = 0;
    foreach ($apps as $a) {
        if (($a['status'] ?? '') !== 'completed') continue;
        $c = $campById[$a['campaign_id'] ?? ''] ?? null;
        if ($c && (empty($brandId) || ($c['brand_id'] ?? '') === $brandId)) {
            $disbursed += (int)($c['budget'] ?? 0);
        }
    }

    $brandDeposits = [];
    foreach ($deposits as $d) {
        if (!empty($brandId) && ($d['brand_id'] ?? '') !== $brandId) continue;
        $brandDeposits[] = $d;
    }

    echo json_encode([
        'success' => true,
        'escrow_balance' => $bal,
        'active_escrow' => $locked,
        'total_disbursed' => $disbursed,
        'campaigns' => $brandCamps,
        'deposits' => $brandDeposits,
    ]);
    exit;
}

if ($action === 'deposit_escrow') {
    $brandId = trim($input['brand_id'] ?? '');
    $brandEmail = strtolower(trim($input['brand_email'] ?? ''));
    $amount = (int)($input['amount'] ?? 0);
    $method = $input['payment_method'] ?? 'test_sandbox';
    $utr = trim($input['utr_number'] ?? '');

    if (empty($brandId) || $amount <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Valid brand_id and amount required.']);
        exit;
    }

    $deposits = read_store($ESCROW_FILE, 'seed_escrow');
    $status = ($method === 'test_sandbox') ? 'completed' : 'pending_verification';
    $dep = [
        'id' => 'dep-' . round(microtime(true) * 1000),
        'brand_id' => $brandId,
        'amount' => $amount,
        'payment_method' => $method,
        'utr_number' => $utr,
        'status' => $status,
        'created_at' => date('c'),
    ];
    array_unshift($deposits, $dep);
    write_store($ESCROW_FILE, $deposits);

    $newBal = null;
    if ($status === 'completed' && !empty($brandEmail)) {
        $users = read_store($USERS_FILE, 'seed_users');
        if (isset($users[$brandEmail])) {
            $newBal = (int)($users[$brandEmail]['escrow_balance'] ?? 0) + $amount;
            $users[$brandEmail]['escrow_balance'] = $newBal;
            write_store($USERS_FILE, $users);
        }
    }

    echo json_encode(['success' => true, 'deposit' => $dep, 'escrow_balance' => $newBal]);
    exit;
}

if ($action === 'fund_campaign') {
    $brandId = trim($input['brand_id'] ?? '');
    $brandEmail = strtolower(trim($input['brand_email'] ?? ''));
    $campaignId = trim($input['campaign_id'] ?? '');

    $campaigns = read_store($CAMPAIGNS_FILE, 'seed_campaigns');
    $users = read_store($USERS_FILE, 'seed_users');

    $targetIdx = -1;
    foreach ($campaigns as $idx => $c) {
        if (($c['id'] ?? '') === $campaignId) {
            $targetIdx = $idx;
            break;
        }
    }
    if ($targetIdx < 0) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Campaign not found.']);
        exit;
    }

    $budget = (int)($campaigns[$targetIdx]['budget'] ?? 0);
    $bal = (!empty($brandEmail) && isset($users[$brandEmail])) ? (int)($users[$brandEmail]['escrow_balance'] ?? 0) : 0;
    if ($bal < $budget) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Insufficient escrow balance.']);
        exit;
    }

    $newBal = $bal - $budget;
    if (!empty($brandEmail) && isset($users[$brandEmail])) {
        $users[$brandEmail]['escrow_balance'] = $newBal;
        write_store($USERS_FILE, $users);
    }

    $campaigns[$targetIdx]['escrow_funded'] = true;
    $campaigns[$targetIdx]['escrow_amount'] = $budget;
    $campaigns[$targetIdx]['escrow_status'] = 'funded';
    write_store($CAMPAIGNS_FILE, $campaigns);

    echo json_encode(['success' => true, 'escrow_balance' => $newBal, 'campaign' => $campaigns[$targetIdx]]);
    exit;
}

echo json_encode([
    'service' => 'Wovzo Collab Hosting Backend API',
    'status' => 'online',
    'version' => '1.0.0',
]);
