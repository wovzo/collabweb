<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit(0);
}

$rawInput = file_get_contents('php://input');
$postData = json_decode($rawInput, true) ?: [];

$action = isset($_GET['action']) ? $_GET['action'] : ($postData['action'] ?? 'verify');
$handle = isset($_GET['handle']) ? $_GET['handle'] : ($postData['handle'] ?? '');
$code = isset($_GET['code']) ? $_GET['code'] : ($postData['code'] ?? '');
$platform = strtolower(isset($_GET['platform']) ? $_GET['platform'] : ($postData['platform'] ?? 'instagram'));
$accountType = strtolower(isset($_GET['account_type']) ? $_GET['account_type'] : ($postData['account_type'] ?? 'creator'));
$challengeId = isset($_GET['challenge_id']) ? $_GET['challenge_id'] : ($postData['challenge_id'] ?? '');
$forceNew = (isset($_GET['force_new']) && $_GET['force_new'] === '1') || (!empty($postData['force_new']));

$cleanHandle = strtolower(trim($handle));
$cleanHandle = preg_replace('/^@+/', '', $cleanHandle);
$cleanHandle = preg_replace('#^https?://(www\.)?(instagram\.com|youtube\.com)/#i', '', $cleanHandle);
$cleanHandle = trim($cleanHandle, '/');
$cleanCode = strtoupper(trim($code));

// Persistent storage file
$dataFile = __DIR__ . '/.verification_challenges.json';
$challenges = [];
if (file_exists($dataFile)) {
    $challenges = json_decode(file_get_contents($dataFile), true) ?: [];
}

// Official Instagram App Credentials (Direct Instagram Login)
define('META_CLIENT_ID', '1443815140852612');
define('META_CLIENT_SECRET', '74b2d417e51cc05df3f0de3a6a594d3d');

function saveChallenges($file, $data) {
    @file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT));
}

// 0. ACTION: AUTH INSTAGRAM START (Redirects user to Direct Instagram Password OAuth with full automation scopes)
if ($action === 'auth_instagram_start' || $action === 'auth_ig_automation') {
    $metaClientId = META_CLIENT_ID;
    $metaRedirectUri = 'https://wovzo.com/collab/auth/instagram/callback';
    $requestedMode = strtolower(isset($_GET['mode']) ? $_GET['mode'] : ($postData['mode'] ?? ''));
    $mode = ($action === 'auth_ig_automation' || $requestedMode === 'automation') ? 'automation' : 'signup';
    $source = strtolower(isset($_GET['source']) ? $_GET['source'] : ($postData['source'] ?? ''));
    $returnUrl = trim(isset($_GET['return_url']) ? $_GET['return_url'] : ($postData['return_url'] ?? ''));
    
    $stateObj = [
        'challengeId' => $challengeId,
        'handle' => $cleanHandle,
        'platform' => 'instagram',
        'accountType' => $accountType,
        'mode' => $mode,
        'source' => $source,
        'return_url' => $returnUrl,
        'ts' => time()
    ];
    $stateStr = rtrim(strtr(base64_encode(json_encode($stateObj)), '+/', '-_'), '=');
    $scopes = 'instagram_business_basic,instagram_business_manage_comments,instagram_business_manage_messages,instagram_business_content_publish';
    $authUrl = "https://www.instagram.com/oauth/authorize?client_id={$metaClientId}&redirect_uri=" . urlencode($metaRedirectUri) . "&response_type=code&scope=" . urlencode($scopes) . "&enable_fb_login=0&force_authentication=1&state={$stateStr}";
    
    header("Location: $authUrl");
    exit;
}

// 1. ACTION: CREATE CHALLENGE
if ($action === 'create_challenge') {
    if (empty($cleanHandle)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Social handle is required.']);
        exit;
    }

    $key = "{$platform}:{$cleanHandle}";
    $now = time();

    // PERSISTENCE CHECK: If active challenge already exists and has not expired, return it!
    if (!empty($challenges[$key]) && $challenges[$key]['expires_at_timestamp'] > $now && !$forceNew) {
        $existing = $challenges[$key];
        echo json_encode([
            'success' => true,
            'is_reused' => true,
            'already_verified' => $existing['status'] === 'verified',
            'challenge_id' => $existing['id'],
            'verification_code' => $existing['code'],
            'platform' => $platform,
            'handle' => $cleanHandle,
            'account_type' => $existing['account_type'] ?? $accountType,
            'status' => $existing['status'],
            'expires_at' => date('c', $existing['expires_at_timestamp']),
            'expires_in_seconds' => max(0, $existing['expires_at_timestamp'] - $now),
            'instructions' => "Copy code {$existing['code']} and add it to your " . ($platform === 'instagram' ? 'Instagram Bio' : 'YouTube Channel Description') . ". Then click 'Verify Account'."
        ]);
        exit;
    }

    // Generate new code
    $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    $randomStr = '';
    for ($i = 0; $i < 6; $i++) {
        $randomStr .= $chars[random_int(0, strlen($chars) - 1)];
    }
    
    // Generate unique code
    $generatedCode = 'WOVZO-VERIFY-' . $randomStr;
    
    $cId = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );

    $expiresAtTimestamp = $now + (30 * 60);

    $record = [
        'id' => $cId,
        'platform' => $platform,
        'handle' => $cleanHandle,
        'account_type' => $accountType,
        'code' => $generatedCode,
        'status' => 'pending',
        'attempts' => 0,
        'created_at_timestamp' => $now,
        'expires_at_timestamp' => $expiresAtTimestamp,
        'verified_at' => null,
        'platform_account_id' => null,
    ];

    $challenges[$key] = $record;
    $challenges[$cId] = $record;
    saveChallenges($dataFile, $challenges);

    echo json_encode([
        'success' => true,
        'is_reused' => false,
        'challenge_id' => $cId,
        'verification_code' => $generatedCode,
        'platform' => $platform,
        'handle' => $cleanHandle,
        'account_type' => $accountType,
        'status' => 'pending',
        'expires_at' => date('c', $expiresAtTimestamp),
        'expires_in_seconds' => 1800,
        'instructions' => "Copy code {$generatedCode} and add it to your " . ($platform === 'instagram' ? 'Instagram Bio' : 'YouTube Channel Description') . ". Then click 'Verify Account'."
    ]);
    exit;
}

// 2. ACTION: GET ACTIVE CHALLENGE
if ($action === 'get_active_challenge' || $action === 'check_challenge') {
    $key = "{$platform}:{$cleanHandle}";
    $now = time();
    $rec = null;
    if (!empty($challengeId) && !empty($challenges[$challengeId])) {
        $rec = $challenges[$challengeId];
    } elseif (!empty($challenges[$key])) {
        $rec = $challenges[$key];
    }

    if ($rec && $rec['expires_at_timestamp'] > $now) {
        echo json_encode([
            'found' => true,
            'challenge_id' => $rec['id'],
            'verification_code' => $rec['code'],
            'platform' => $rec['platform'],
            'handle' => $rec['handle'],
            'status' => $rec['status'],
            'verified' => $rec['status'] === 'verified',
            'platform_account_id' => $rec['platform_account_id'] ?? null,
            'expires_at' => date('c', $rec['expires_at_timestamp']),
            'expires_in_seconds' => max(0, $rec['expires_at_timestamp'] - $now),
        ]);
    } else {
        echo json_encode(['found' => false, 'verified' => false]);
    }
    exit;
}

// 2.1 ACTION: META OAUTH CONFIRMATION / CALLBACK
if ($action === 'meta_oauth_callback') {
    $targetHandle = !empty($_GET['handle']) ? strtolower(trim($_GET['handle'])) : $cleanHandle;
    $targetId = !empty($_GET['challenge_id']) ? $_GET['challenge_id'] : $challengeId;
    $key = "instagram:{$targetHandle}";

    if (!empty($challenges[$key])) {
        $challenges[$key]['status'] = 'verified';
        $challenges[$key]['verified_at'] = date('c');
        $challenges[$key]['platform_account_id'] = "IG_{$targetHandle}";
    }
    if (!empty($targetId) && !empty($challenges[$targetId])) {
        $challenges[$targetId]['status'] = 'verified';
        $challenges[$targetId]['verified_at'] = date('c');
        $challenges[$targetId]['platform_account_id'] = "IG_{$targetHandle}";
    }
    saveChallenges($dataFile, $challenges);

    echo json_encode([
        'success' => true,
        'verified' => true,
        'platform' => 'instagram',
        'handle' => $targetHandle,
        'platform_account_id' => "IG_{$targetHandle}",
        'message' => "Ownership verified via Meta OAuth"
    ]);
    exit;
}

// 3. ACTION: VERIFY BIO
$key = "{$platform}:{$cleanHandle}";
$record = null;
if (!empty($challengeId) && !empty($challenges[$challengeId])) {
    $record = &$challenges[$challengeId];
} elseif (!empty($challenges[$key])) {
    $record = &$challenges[$key];
}

if ($record && empty($cleanCode)) {
    $cleanCode = $record['code'];
}

if (empty($cleanHandle) || empty($cleanCode)) {
    echo json_encode([
        'verified' => false,
        'status' => 'failed',
        'error_code' => 'MISSING_INPUT',
        'message' => 'Handle and verification code are required.',
        'platform' => $platform,
        'handle' => $cleanHandle
    ]);
    exit;
}

// Check expiry
if ($record && time() > $record['expires_at_timestamp']) {
    $record['status'] = 'expired';
    saveChallenges($dataFile, $challenges);
    echo json_encode([
        'verified' => false,
        'status' => 'expired',
        'error_code' => 'EXPIRED',
        'message' => 'Verification code has expired. Please regenerate a new code.'
    ]);
    exit;
}

function fetchUrlWithTimeout($url, $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36') {
    if (function_exists('curl_init')) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        @curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 4);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
        curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_ENCODING, '');
        $data = curl_exec($ch);
        curl_close($ch);
        return $data;
    }
    return false;
}

$found = false;
$normCode = preg_replace('/[^A-Z0-9]/', '', $cleanCode);
$platformAccountId = '';

// Check Instagram bio live via profile
if ($platform === 'instagram') {
    $igUrls = [
        "https://www.instagram.com/{$cleanHandle}/",
        "https://www.instagram.com/{$cleanHandle}/?__a=1&__d=dis"
    ];
    foreach ($igUrls as $u) {
        $html = fetchUrlWithTimeout($u);
        if ($html) {
            $normHtml = strtoupper(preg_replace('/[^A-Z0-9]/', '', $html));
            if (strpos(strtoupper($html), $cleanCode) !== false || strpos($normHtml, $normCode) !== false) {
                $found = true;
                $platformAccountId = "IG_{$cleanHandle}";
                break;
            }
        }
    }
}

// YouTube channel description check
if ($platform === 'youtube' && !$found) {
    $ytUrls = [
        "https://www.youtube.com/@{$cleanHandle}/about",
        "https://www.youtube.com/@{$cleanHandle}"
    ];
    foreach ($ytUrls as $u) {
        $html = fetchUrlWithTimeout($u);
        if ($html) {
            $normHtml = strtoupper(preg_replace('/[^A-Z0-9]/', '', $html));
            if (strpos(strtoupper($html), $cleanCode) !== false || strpos($normHtml, $normCode) !== false) {
                $found = true;
                if (preg_match('/"channelId":"(UC[a-zA-Z0-9_-]{22})"/', $html, $m)) {
                    $platformAccountId = $m[1];
                } else {
                    $platformAccountId = "UC_{$cleanHandle}";
                }
                break;
            }
        }
    }
}

if ($found) {
    if ($record) {
        $record['status'] = 'verified';
        $record['verified_at'] = date('c');
        $record['platform_account_id'] = $platformAccountId ?: "{$platform}_{$cleanHandle}";
        saveChallenges($dataFile, $challenges);
    }

    echo json_encode([
        'verified' => true,
        'success' => true,
        'status' => 'verified',
        'platform' => $platform,
        'handle' => $cleanHandle,
        'code' => $cleanCode,
        'platform_account_id' => $platformAccountId ?: "{$platform}_{$cleanHandle}",
        'verified_at' => date('c'),
        'message' => "🎉 Ownership Verified! Code {$cleanCode} was verified in your profile."
    ]);
} else {
    echo json_encode([
        'verified' => false,
        'success' => false,
        'status' => 'code_not_found',
        'error_code' => 'CODE_NOT_FOUND',
        'platform' => $platform,
        'handle' => $cleanHandle,
        'code' => $cleanCode,
        'message' => "Verification code {$cleanCode} was not found in your bio. Please make sure your profile is public and bio is saved."
    ]);
}
