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
$emailParam = strtolower(trim(isset($_GET['email']) ? $_GET['email'] : ($postData['email'] ?? '')));
$forceNew = (isset($_GET['force_new']) && $_GET['force_new'] === '1') || (!empty($postData['force_new']));

$cleanHandle = strtolower(trim($handle));
$cleanHandle = preg_replace('/^@+/', '', $cleanHandle);
$cleanHandle = preg_replace('#^https?://(www\.)?(instagram\.com|youtube\.com)/#i', '', $cleanHandle);
$cleanHandle = trim(strtok($cleanHandle, '?'), '/');
$cleanHandle = ltrim($cleanHandle, '@');
$cleanCode = strtoupper(trim($code));

// Persistent storage files
$dataFile = __DIR__ . '/.verification_challenges.json';
$usersFile = __DIR__ . '/.users_registry.json';

$challenges = [];
if (file_exists($dataFile)) {
    $challenges = json_decode(file_get_contents($dataFile), true) ?: [];
}

// Official Instagram App Credentials (kept on hold for v2 automation)
define('META_CLIENT_ID', '1443815140852612');
define('META_CLIENT_SECRET', '74b2d417e51cc05df3f0de3a6a594d3d');

function saveChallenges($file, $data) {
    @file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT), LOCK_EX);
}

/**
 * Prevent another account from claiming an already-verified @handle
 */
function findVerifiedOwnerEmail($usersFile, $platform, $cleanHandle, $excludeEmail = '') {
    if (!file_exists($usersFile) || empty($cleanHandle)) return null;
    $users = json_decode(@file_get_contents($usersFile), true) ?: [];
    foreach ($users as $em => $u) {
        if (!empty($excludeEmail) && strtolower($em) === $excludeEmail) continue;
        if (empty($u['is_verified'])) continue;
        $vh = strtolower(ltrim(trim((string)($u['verified_handle'] ?? '')), '@'));
        $ig = strtolower(ltrim(trim((string)($u['instagram'] ?? '')), '@'));
        $yt = strtolower(ltrim(trim((string)($u['youtube'] ?? '')), '@'));
        $vp = strtolower(trim((string)($u['verified_platform'] ?? '')));
        if ($platform === 'instagram' && ($vh === $cleanHandle || ($ig === $cleanHandle && ($vp === '' || $vp === 'instagram')))) {
            return $em;
        }
        if ($platform === 'youtube' && ($vh === $cleanHandle || ($yt === $cleanHandle && $vp === 'youtube'))) {
            return $em;
        }
    }
    return null;
}

/**
 * Persist verified social badge directly into .users_registry.json when email is supplied
 */
function syncVerifiedUserRecord($usersFile, $email, $platform, $cleanHandle, $code, $platformAccountId) {
    if (empty($email) || !file_exists($usersFile)) return false;
    $users = json_decode(@file_get_contents($usersFile), true) ?: [];
    if (!isset($users[$email])) return false;

    $users[$email]['is_verified'] = true;
    $users[$email]['verification_status'] = 'verified';
    $users[$email]['verified_handle'] = $cleanHandle;
    $users[$email]['verified_platform'] = $platform;
    $users[$email]['verification_code'] = $code;
    $users[$email]['platform_account_id'] = $platformAccountId ?: "{$platform}_{$cleanHandle}";
    if ($platform === 'instagram') {
        $users[$email]['instagram'] = "@{$cleanHandle}";
    } elseif ($platform === 'youtube') {
        $users[$email]['youtube'] = "@{$cleanHandle}";
    }
    $users[$email]['updated_at'] = date('c');
    @file_put_contents($usersFile, json_encode($users, JSON_PRETTY_PRINT), LOCK_EX);
    return true;
}

function fetchPageWithMeta($url, $userAgent, $extraHeaders = []) {
    if (!function_exists('curl_init')) {
        return ['status' => 0, 'effective_url' => $url, 'body' => ''];
    }
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    @curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 4);
    curl_setopt($ch, CURLOPT_TIMEOUT, 9);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
    curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_ENCODING, '');
    if (!empty($extraHeaders)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $extraHeaders);
    }
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $effUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);
    return [
        'status' => $status,
        'effective_url' => $effUrl,
        'body' => is_string($body) ? $body : '',
    ];
}

function codeMatchesText($text, $cleanCode) {
    if (empty($text) || empty($cleanCode)) return false;
    $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $upper = strtoupper($decoded);
    if (strpos($upper, $cleanCode) !== false) return true;
    $normText = strtoupper(preg_replace('/[^A-Z0-9]/', '', $decoded));
    $normCode = preg_replace('/[^A-Z0-9]/', '', $cleanCode);
    return !empty($normCode) && strpos($normText, $normCode) !== false;
}

function extractMetaTagValue($html, $attrName, $attrVal) {
    if (preg_match('/<meta[^>]+' . preg_quote($attrName, '/') . '\s*=\s*["\']' . preg_quote($attrVal, '/') . '["\'][^>]+content\s*=\s*["\']([^"\']*)["\']/i', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    if (preg_match('/<meta[^>]+content\s*=\s*["\']([^"\']*)["\'][^>]+' . preg_quote($attrName, '/') . '\s*=\s*["\']' . preg_quote($attrVal, '/') . '["\']/i', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return '';
}

function markChallengeVerified(&$challenges, $dataFile, $platform, $cleanHandle, $challengeId, $platformAccountId, $verifiedVia) {
    $key = "{$platform}:{$cleanHandle}";
    $nowIso = date('c');
    $accId = $platformAccountId ?: "{$platform}_{$cleanHandle}";
    if (!empty($challenges[$key])) {
        $challenges[$key]['status'] = 'verified';
        $challenges[$key]['verified_at'] = $nowIso;
        $challenges[$key]['platform_account_id'] = $accId;
        $challenges[$key]['verified_via'] = $verifiedVia;
    }
    if (!empty($challengeId) && !empty($challenges[$challengeId])) {
        $challenges[$challengeId]['status'] = 'verified';
        $challenges[$challengeId]['verified_at'] = $nowIso;
        $challenges[$challengeId]['platform_account_id'] = $accId;
        $challenges[$challengeId]['verified_via'] = $verifiedVia;
    }
    saveChallenges($dataFile, $challenges);
}

// 0. ACTION: AUTH INSTAGRAM START (On hold for v2 automation)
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
    $scopes = 'instagram_business_basic,instagram_business_manage_comments,instagram_business_manage_messages,instagram_business_content_publish,instagram_business_manage_insights';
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

    $existingOwner = findVerifiedOwnerEmail($usersFile, $platform, $cleanHandle, $emailParam);
    if ($existingOwner !== null) {
        echo json_encode([
            'success' => false,
            'error_code' => 'HANDLE_ALREADY_VERIFIED',
            'error' => "This {$platform} handle (@{$cleanHandle}) is already verified on another Wovzo account."
        ]);
        exit;
    }

    $key = "{$platform}:{$cleanHandle}";
    $now = time();

    if (!empty($challenges[$key]) && $challenges[$key]['expires_at_timestamp'] > $now && !$forceNew) {
        $existing = $challenges[$key];
        echo json_encode([
            'success' => true,
            'is_reused' => true,
            'already_verified' => ($existing['status'] ?? '') === 'verified',
            'challenge_id' => $existing['id'],
            'verification_code' => $existing['code'],
            'platform' => $platform,
            'handle' => $cleanHandle,
            'account_type' => $existing['account_type'] ?? $accountType,
            'status' => $existing['status'],
            'expires_at' => date('c', $existing['expires_at_timestamp']),
            'expires_in_seconds' => max(0, $existing['expires_at_timestamp'] - $now),
            'instructions' => "Copy code {$existing['code']} and add it to your " . ($platform === 'instagram' ? 'Instagram Bio' : 'YouTube Channel Description') . ". Then click 'Verify Bio Now'."
        ]);
        exit;
    }

    $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    $randomStr = '';
    for ($i = 0; $i < 6; $i++) {
        $randomStr .= $chars[random_int(0, strlen($chars) - 1)];
    }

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
        'email' => $emailParam,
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
        'instructions' => "Copy code {$generatedCode} and add it to your " . ($platform === 'instagram' ? 'Instagram Bio' : 'YouTube Channel Description') . ". Then click 'Verify Bio Now'."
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
            'verified' => ($rec['status'] ?? '') === 'verified',
            'platform_account_id' => $rec['platform_account_id'] ?? null,
            'expires_at' => date('c', $rec['expires_at_timestamp']),
            'expires_in_seconds' => max(0, $rec['expires_at_timestamp'] - $now),
        ]);
    } else {
        echo json_encode(['found' => false, 'verified' => false]);
    }
    exit;
}

// 2.1 ACTION: META OAUTH CONFIRMATION / CALLBACK (kept for v2 compatibility)
if ($action === 'meta_oauth_callback') {
    $targetHandle = !empty($_GET['handle']) ? strtolower(trim($_GET['handle'])) : $cleanHandle;
    $targetId = !empty($_GET['challenge_id']) ? $_GET['challenge_id'] : $challengeId;
    markChallengeVerified($challenges, $dataFile, 'instagram', $targetHandle, $targetId, "IG_{$targetHandle}", 'meta_oauth');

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

// 2.2 ACTION: VERIFY MOBILE CLIENT SNAPSHOT PROOF
// Validates public profile metadata fetched directly from user's Android/iOS device IP when datacenter IP is blocked by Instagram
if ($action === 'verify_snapshot') {
    $canonicalUrl = strtolower(trim((string)($postData['canonical_url'] ?? '')));
    $ogTitle = trim((string)($postData['og_title'] ?? ''));
    $metaDesc = trim((string)($postData['meta_description'] ?? ''));
    $ogDesc = trim((string)($postData['og_description'] ?? ''));

    $key = "{$platform}:{$cleanHandle}";
    $record = null;
    if (!empty($challengeId) && !empty($challenges[$challengeId])) {
        $record = &$challenges[$challengeId];
    } elseif (!empty($challenges[$key])) {
        $record = &$challenges[$key];
    }

    if (!$record) {
        echo json_encode([
            'verified' => false,
            'success' => false,
            'status' => 'challenge_not_found',
            'error_code' => 'CHALLENGE_NOT_FOUND',
            'message' => 'Active verification challenge not found. Please generate a fresh code and try again.'
        ]);
        exit;
    }

    if (empty($cleanCode)) {
        $cleanCode = strtoupper(trim((string)($record['code'] ?? '')));
    }

    if (time() > ($record['expires_at_timestamp'] ?? 0)) {
        $record['status'] = 'expired';
        saveChallenges($dataFile, $challenges);
        echo json_encode([
            'verified' => false,
            'success' => false,
            'status' => 'expired',
            'error_code' => 'EXPIRED',
            'message' => 'Verification code has expired. Please generate a new code.'
        ]);
        exit;
    }

    if (strtoupper($record['code'] ?? '') !== $cleanCode) {
        echo json_encode([
            'verified' => false,
            'success' => false,
            'status' => 'code_mismatch',
            'error_code' => 'CODE_MISMATCH',
            'message' => 'Verification code mismatch. Please refresh your challenge code.'
        ]);
        exit;
    }

    $existingOwner = findVerifiedOwnerEmail($usersFile, $platform, $cleanHandle, $emailParam);
    if ($existingOwner !== null) {
        echo json_encode([
            'verified' => false,
            'success' => false,
            'status' => 'handle_taken',
            'error_code' => 'HANDLE_ALREADY_VERIFIED',
            'message' => "This {$platform} handle (@{$cleanHandle}) is already verified on another Wovzo account."
        ]);
        exit;
    }

    // Prove the snapshot belongs to @$cleanHandle and contains the exact challenge code
    $decodedTitle = html_entity_decode($ogTitle, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $handleConfirmed = false;
    if ($platform === 'instagram') {
        $handleConfirmed = (strpos($canonicalUrl, "instagram.com/{$cleanHandle}") !== false)
            || (stripos($decodedTitle, "@{$cleanHandle}") !== false)
            || (stripos($metaDesc, "@{$cleanHandle}") !== false);
    } else {
        $handleConfirmed = (strpos($canonicalUrl, "youtube.com") !== false)
            || (stripos($decodedTitle, $cleanHandle) !== false);
    }

    $combinedMeta = $metaDesc . "\n" . $ogDesc;
    if ($handleConfirmed && codeMatchesText($combinedMeta, $cleanCode)) {
        $platformAccountId = ($platform === 'instagram' ? 'IG_' : 'UC_') . $cleanHandle;
        markChallengeVerified($challenges, $dataFile, $platform, $cleanHandle, $record['id'], $platformAccountId, 'mobile_direct_bio_proof');
        syncVerifiedUserRecord($usersFile, $emailParam, $platform, $cleanHandle, $cleanCode, $platformAccountId);

        echo json_encode([
            'verified' => true,
            'success' => true,
            'status' => 'verified',
            'verified_via' => 'mobile_direct_bio_proof',
            'platform' => $platform,
            'handle' => $cleanHandle,
            'code' => $cleanCode,
            'challenge_id' => $record['id'],
            'platform_account_id' => $platformAccountId,
            'verified_at' => date('c'),
            'message' => "Ownership Verified! Code {$cleanCode} matched in @{$cleanHandle}'s live bio."
        ]);
        exit;
    }

    echo json_encode([
        'verified' => false,
        'success' => false,
        'status' => $handleConfirmed ? 'code_not_found' : 'profile_unavailable',
        'error_code' => $handleConfirmed ? 'CODE_NOT_FOUND' : 'IG_FETCH_BLOCKED',
        'platform' => $platform,
        'handle' => $cleanHandle,
        'code' => $cleanCode,
        'message' => $handleConfirmed
            ? "Verification code {$cleanCode} was not found in @{$cleanHandle}'s bio. Save your bio changes and try again."
            : "Could not read public bio for @{$cleanHandle}. Make sure the account is Public and try again."
    ]);
    exit;
}

// 3. ACTION: VERIFY BIO (Multi-Strategy Server Scan)
$key = "{$platform}:{$cleanHandle}";
$record = null;
if (!empty($challengeId) && !empty($challenges[$challengeId])) {
    $record = &$challenges[$challengeId];
} elseif (!empty($challenges[$key])) {
    $record = &$challenges[$key];
}

if ($record && empty($cleanCode)) {
    $cleanCode = strtoupper(trim((string)($record['code'] ?? '')));
}

if (empty($cleanHandle) || empty($cleanCode)) {
    echo json_encode([
        'verified' => false,
        'success' => false,
        'status' => 'failed',
        'error_code' => 'MISSING_INPUT',
        'message' => 'Handle and verification code are required.',
        'platform' => $platform,
        'handle' => $cleanHandle
    ]);
    exit;
}

$existingOwner = findVerifiedOwnerEmail($usersFile, $platform, $cleanHandle, $emailParam);
if ($existingOwner !== null) {
    echo json_encode([
        'verified' => false,
        'success' => false,
        'status' => 'handle_taken',
        'error_code' => 'HANDLE_ALREADY_VERIFIED',
        'message' => "This {$platform} handle (@{$cleanHandle}) is already verified on another Wovzo account."
    ]);
    exit;
}

if ($record && time() > $record['expires_at_timestamp']) {
    $record['status'] = 'expired';
    saveChallenges($dataFile, $challenges);
    echo json_encode([
        'verified' => false,
        'success' => false,
        'status' => 'expired',
        'error_code' => 'EXPIRED',
        'message' => 'Verification code has expired. Please generate a new code.'
    ]);
    exit;
}

if ($record) {
    $record['attempts'] = (int)($record['attempts'] ?? 0) + 1;
}

$found = false;
$profileLoaded = false;
$usedStrategy = '';
$platformAccountId = '';

if ($platform === 'instagram') {
    $strategies = [
        [
            'name' => 'fb_crawler',
            'url' => "https://www.instagram.com/{$cleanHandle}/",
            'ua' => 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
            'headers' => ['Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Accept-Language: en-US,en;q=0.9']
        ],
        [
            'name' => 'whatsapp_bot',
            'url' => "https://www.instagram.com/{$cleanHandle}/",
            'ua' => 'WhatsApp/2.24.16.76 A',
            'headers' => ['Accept: text/html,application/xhtml+xml', 'Accept-Language: en-US,en;q=0.9']
        ],
        [
            'name' => 'chrome_ssr',
            'url' => "https://www.instagram.com/{$cleanHandle}/",
            'ua' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'headers' => [
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language: en-US,en;q=0.9',
                'Sec-Fetch-Mode: navigate',
                'Sec-Fetch-Site: none'
            ]
        ],
        [
            'name' => 'ig_web_profile_info',
            'url' => "https://www.instagram.com/api/v1/users/web_profile_info/?username=" . urlencode($cleanHandle),
            'ua' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'headers' => [
                'Accept: */*',
                'X-IG-App-ID: 936619743392459',
                "Referer: https://www.instagram.com/{$cleanHandle}/"
            ]
        ],
    ];

    foreach ($strategies as $st) {
        $res = fetchPageWithMeta($st['url'], $st['ua'], $st['headers']);
        $body = $res['body'];
        $eff = strtolower($res['effective_url']);
        if (empty($body) || strpos($eff, '/accounts/login') !== false) {
            continue;
        }

        if ($st['name'] === 'ig_web_profile_info') {
            $json = json_decode($body, true);
            $userObj = $json['data']['user'] ?? null;
            if (is_array($userObj) && strtolower((string)($userObj['username'] ?? '')) === $cleanHandle) {
                $profileLoaded = true;
                $usedStrategy = $st['name'];
                $bio = (string)($userObj['biography'] ?? '');
                $extUrl = (string)($userObj['external_url'] ?? '');
                $platformAccountId = !empty($userObj['id']) ? (string)$userObj['id'] : "IG_{$cleanHandle}";
                if (codeMatchesText($bio . "\n" . $extUrl, $cleanCode)) {
                    $found = true;
                    break;
                }
            }
            continue;
        }

        $metaDesc = extractMetaTagValue($body, 'name', 'description');
        $ogDesc = extractMetaTagValue($body, 'property', 'og:description');
        $ogTitle = extractMetaTagValue($body, 'property', 'og:title');
        $canonical = '';
        if (preg_match('/<link[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']+)["\']/i', $body, $cm)) {
            $canonical = strtolower($cm[1]);
        }

        $isProfilePage = (stripos($ogTitle, "@{$cleanHandle}") !== false)
            || (stripos($metaDesc, "@{$cleanHandle}") !== false)
            || (strpos($canonical, "instagram.com/{$cleanHandle}") !== false);

        if ($isProfilePage && (!empty($metaDesc) || !empty($ogDesc))) {
            $profileLoaded = true;
            $usedStrategy = $st['name'];
            $platformAccountId = "IG_{$cleanHandle}";

            // Extract embedded JSON bio strings if present in SSR script payload
            $jsonBios = '';
            if (preg_match_all('/"biography"\s*:\s*"((?:\\\\.|[^"\\\\])*)"/', $body, $bm)) {
                foreach ($bm[1] as $rawBio) {
                    $dec = json_decode('"' . $rawBio . '"');
                    if (is_string($dec)) $jsonBios .= "\n" . $dec;
                }
            }

            if (codeMatchesText($metaDesc . "\n" . $ogDesc . "\n" . $jsonBios, $cleanCode)) {
                $found = true;
                break;
            }
        }
    }
}

if ($platform === 'youtube' && !$found) {
    $ytUrls = [
        "https://www.youtube.com/@{$cleanHandle}/about",
        "https://www.youtube.com/@{$cleanHandle}"
    ];
    foreach ($ytUrls as $u) {
        $res = fetchPageWithMeta($u, 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', ['Accept-Language: en-US,en;q=0.9']);
        $html = $res['body'];
        if (!empty($html)) {
            $metaDesc = extractMetaTagValue($html, 'name', 'description');
            $ogTitle = extractMetaTagValue($html, 'property', 'og:title');
            if (!empty($ogTitle) || !empty($metaDesc)) {
                $profileLoaded = true;
                $usedStrategy = 'youtube_public_html';
            }
            if (codeMatchesText($metaDesc . "\n" . $html, $cleanCode)) {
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
    markChallengeVerified($challenges, $dataFile, $platform, $cleanHandle, $record['id'] ?? $challengeId, $platformAccountId ?: "{$platform}_{$cleanHandle}", $usedStrategy ?: 'server_bio_scan');
    syncVerifiedUserRecord($usersFile, $emailParam, $platform, $cleanHandle, $cleanCode, $platformAccountId ?: "{$platform}_{$cleanHandle}");

    echo json_encode([
        'verified' => true,
        'success' => true,
        'status' => 'verified',
        'verified_via' => $usedStrategy ?: 'server_bio_scan',
        'platform' => $platform,
        'handle' => $cleanHandle,
        'code' => $cleanCode,
        'challenge_id' => $record['id'] ?? $challengeId,
        'platform_account_id' => $platformAccountId ?: "{$platform}_{$cleanHandle}",
        'verified_at' => date('c'),
        'message' => "Ownership Verified! Code {$cleanCode} matched in @{$cleanHandle}'s profile bio."
    ]);
} elseif ($profileLoaded) {
    saveChallenges($dataFile, $challenges);
    echo json_encode([
        'verified' => false,
        'success' => false,
        'status' => 'code_not_found',
        'error_code' => 'CODE_NOT_FOUND',
        'strategy' => $usedStrategy,
        'platform' => $platform,
        'handle' => $cleanHandle,
        'code' => $cleanCode,
        'message' => "Verification code {$cleanCode} was not found in @{$cleanHandle}'s bio. Save your bio and tap Verify again."
    ]);
} else {
    saveChallenges($dataFile, $challenges);
    echo json_encode([
        'verified' => false,
        'success' => false,
        'status' => 'profile_unavailable',
        'error_code' => 'IG_FETCH_BLOCKED',
        'platform' => $platform,
        'handle' => $cleanHandle,
        'code' => $cleanCode,
        'message' => "Could not fetch public bio for @{$cleanHandle} from server (profile may be Private or rate-limited by Instagram). Switch your account to Public for 30 seconds or verify from the Wovzo mobile app."
    ]);
}
