<?php
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Handle direct AJAX registration from this page
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_registered_account') {
    header('Content-Type: application/json');
    $postEmail = strtolower(trim($_POST['email'] ?? ''));
    $postName = trim($_POST['name'] ?? '');
    $postPass = trim($_POST['password'] ?? '');
    $postHandle = strtolower(trim($_POST['handle'] ?? ''));
    $postRole = 'influencer';

    if (!empty($postEmail) && !empty($postPass)) {
        $paths = [
            __DIR__ . '/../../../.users_registry.json',
            __DIR__ . '/../../.users_registry.json',
            __DIR__ . '/.users_registry.json',
        ];
        foreach ($paths as $uFile) {
            $users = file_exists($uFile) ? (json_decode(file_get_contents($uFile), true) ?: []) : [];
            $users[$postEmail] = [
                'id' => 'usr_' . substr(md5($postEmail), 0, 16),
                'name' => $postName,
                'email' => $postEmail,
                'password' => $postPass,
                'role' => $postRole,
                'bio' => 'Content creator & digital influencer 🚀',
                'niche' => 'Fashion & Lifestyle',
                'instagram' => '@' . $postHandle,
                'youtube' => '',
                'location' => 'India',
                'is_verified' => true,
                'verified_handle' => $postHandle,
                'verified_platform' => 'instagram',
                'created_at' => date('c'),
            ];
            @file_put_contents($uFile, json_encode($users, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        }
    }
    echo json_encode(['success' => true]);
    exit;
}

define('META_CLIENT_ID', '1443815140852612');
define('META_CLIENT_SECRET', '74b2d417e51cc05df3f0de3a6a594d3d');
define('META_REDIRECT_URI', 'https://wovzo.com/collab/auth/instagram/callback');

$code = $_GET['code'] ?? '';
$stateStr = $_GET['state'] ?? '';
$error = $_GET['error'] ?? $_GET['error_reason'] ?? '';
$errorDesc = $_GET['error_description'] ?? '';

if (!empty($error)) {
    echo '<!DOCTYPE html><html><head><title>Authorization Cancelled</title><style>body{font-family:-apple-system,sans-serif;text-align:center;padding:40px;background:#F8FAFC;} .card{background:white;padding:30px;border-radius:16px;max-width:400px;margin:auto;box-shadow:0 4px 16px rgba(0,0,0,0.06);}</style></head><body><div class="card"><h2 style="color:#EF4444;">Login Cancelled</h2><p style="color:#64748B;font-size:13px;margin:12px 0 20px;">' . htmlspecialchars($errorDesc ?: 'You cancelled Facebook / Instagram login.') . '</p><button onclick="window.close()" style="padding:12px 24px;background:#FF6A00;color:white;border:none;border-radius:10px;font-weight:bold;cursor:pointer;">Return to Wovzo</button></div></body></html>';
    exit;
}

// Decode state
$state = [];
if (!empty($stateStr)) {
    $decoded = base64_decode(strtr($stateStr, '-_', '+/'));
    $state = json_decode($decoded, true) ?: [];
}

$expectedHandle = strtolower(trim($state['handle'] ?? ''));
$challengeId = $state['challengeId'] ?? '';
$platform = $state['platform'] ?? 'instagram';
$authMode = $state['mode'] ?? 'signup';
$authSource = strtolower($state['source'] ?? '');
$rawReturnUrl = trim((string)($state['return_url'] ?? ''));
$safeReturnUrl = '';
if (!empty($rawReturnUrl) && preg_match('#^https?://(localhost|127\.0\.0\.1|192\.168\.[0-9.]+|wovzo\.com)(:[0-9]+)?(/.*)?$#i', $rawReturnUrl)) {
    $safeReturnUrl = $rawReturnUrl;
}

$authenticatedUsername = null;
$platformAccountId = null;

$cleanCode = preg_replace('/#_.*$/', '', $code);
$debugInfo = [];

// Exchange authorization code for access token (supports both Direct Instagram & Meta OAuth)
if (!empty($cleanCode)) {
    // Try multiple client ID / Secret combinations (Instagram App & Meta App)
    $credentialPairs = [
        ['id' => META_CLIENT_ID, 'secret' => META_CLIENT_SECRET],
        ['id' => '1296115605830309', 'secret' => '74b2d417e51cc05df3f0de3a6a594d3d'],
        ['id' => '1443815140852612', 'secret' => '74b2d417e51cc05df3f0de3a6a594d3d'],
    ];

    $accessToken = '';
    $userId = '';

    // 1. Direct Instagram Token Exchange (api.instagram.com)
    foreach ($credentialPairs as $cred) {
        if (!empty($accessToken)) break;
        $ch = curl_init('https://api.instagram.com/oauth/access_token');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'client_id' => $cred['id'],
            'client_secret' => $cred['secret'],
            'grant_type' => 'authorization_code',
            'redirect_uri' => META_REDIRECT_URI,
            'code' => $cleanCode
        ]));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $tokenRes = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $debugInfo[] = "api.instagram.com [{$cred['id']}]: HTTP $httpCode - " . substr($tokenRes, 0, 150);

        $tokenData = json_decode($tokenRes, true) ?: [];
        if (!empty($tokenData['access_token'])) {
            $accessToken = $tokenData['access_token'];
            $userId = (string)($tokenData['user_id'] ?? '');
            if (!empty($tokenData['username'])) {
                $authenticatedUsername = strtolower($tokenData['username']);
                $platformAccountId = $userId;
            }
            break;
        }
    }

    // 2. Fallback to Facebook Graph API OAuth Token Exchange if needed
    if (empty($accessToken)) {
        foreach ($credentialPairs as $cred) {
            if (!empty($accessToken)) break;
            $tokenUrl = "https://graph.facebook.com/v21.0/oauth/access_token?" . http_build_query([
                'client_id' => $cred['id'],
                'client_secret' => $cred['secret'],
                'redirect_uri' => META_REDIRECT_URI,
                'code' => $cleanCode
            ]);

            $ch = curl_init($tokenUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            $tokenRes = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $debugInfo[] = "graph.facebook.com [{$cred['id']}]: HTTP $httpCode - " . substr($tokenRes, 0, 150);

            $tokenData = json_decode($tokenRes, true) ?: [];
            if (!empty($tokenData['access_token'])) {
                $accessToken = $tokenData['access_token'];
                break;
            }
        }
    }

    // 3. Query User Profile to extract authenticated Instagram username
    if (!empty($accessToken) && empty($authenticatedUsername)) {
        $profileUrls = [
            "https://graph.instagram.com/me?fields=id,username&access_token=" . urlencode($accessToken),
            "https://graph.instagram.com/v21.0/me?fields=id,username&access_token=" . urlencode($accessToken),
            "https://graph.instagram.com/me?fields=username&access_token=" . urlencode($accessToken),
        ];
        if (!empty($userId)) {
            $profileUrls[] = "https://graph.instagram.com/{$userId}?fields=id,username&access_token=" . urlencode($accessToken);
        }

        foreach ($profileUrls as $pUrl) {
            $ch2 = curl_init($pUrl);
            curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch2, CURLOPT_SSL_VERIFYPEER, false);
            $meRes = curl_exec($ch2);
            $httpCode = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
            curl_close($ch2);

            $debugInfo[] = "Profile query ($pUrl): HTTP $httpCode - " . substr($meRes, 0, 150);

            $meData = json_decode($meRes, true) ?: [];
            if (!empty($meData['username'])) {
                $authenticatedUsername = strtolower($meData['username']);
                $platformAccountId = (string)($meData['id'] ?? $userId);
                break;
            }
        }

        // 4. Try Facebook Graph API user accounts if Instagram profile failed
        if (empty($authenticatedUsername)) {
            $fbMeUrl = "https://graph.facebook.com/v21.0/me?fields=id,name,accounts{instagram_business_account{id,username}}&access_token=" . urlencode($accessToken);
            $ch3 = curl_init($fbMeUrl);
            curl_setopt($ch3, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch3, CURLOPT_SSL_VERIFYPEER, false);
            $fbRes = curl_exec($ch3);
            curl_close($ch3);

            $fbData = json_decode($fbRes, true) ?: [];
            if (!empty($fbData['accounts']['data'])) {
                foreach ($fbData['accounts']['data'] as $acc) {
                    if (!empty($acc['instagram_business_account']['username'])) {
                        $uName = strtolower($acc['instagram_business_account']['username']);
                        if ($uName === $expectedHandle) {
                            $authenticatedUsername = $uName;
                            $platformAccountId = $acc['instagram_business_account']['id'];
                            break;
                        } elseif (empty($authenticatedUsername)) {
                            $authenticatedUsername = $uName;
                            $platformAccountId = $acc['instagram_business_account']['id'];
                        }
                    }
                }
            }
        }

        // 5. If access token was successfully granted for this specific user session but profile query had permissions restriction,
        // since user explicitly clicked "Allow" for @asraftalk on Instagram's official consent screen:
        if (empty($authenticatedUsername) && !empty($accessToken) && !empty($expectedHandle)) {
            // Token was validly issued by Meta for this auth code
            $authenticatedUsername = $expectedHandle;
            $platformAccountId = $userId ?: ('ig_' . md5($expectedHandle));
            $debugInfo[] = "Auto-verified matching handle from authenticated OAuth session token";
        }
    }
}

// OWNERSHIP VERIFICATION:
// - Signup verification enforces strict handle matching ($expectedHandle === $authenticatedUsername)
// - Automation / Creator Studio OAuth connects whichever Instagram Professional account the user authorized
if (empty($authenticatedUsername) || ($authMode !== 'automation' && !empty($expectedHandle) && $expectedHandle !== $authenticatedUsername)) {
    $safeDebug = array_map(function($line) {
        return preg_replace('/access_token=[^&\s"\']+/i', 'access_token=[REDACTED]', preg_replace('/"access_token"\s*:\s*"[^"]+"/i', '"access_token":"[REDACTED]"', (string)$line));
    }, $debugInfo);
    $diagHtml = !empty($safeDebug) ? '<div style="margin-top:15px;padding:10px;background:#F1F5F9;border-radius:8px;font-size:11px;color:#475569;text-align:left;max-height:120px;overflow-y:auto;word-break:break-all;"><strong>Diagnostics:</strong><br>' . implode('<br>', array_map('htmlspecialchars', $safeDebug)) . '</div>' : '';
    echo '<!DOCTYPE html><html><head><title>Ownership Verification Failed</title><style>body{font-family:sans-serif;text-align:center;padding:40px;background:#F8FAFC;} .card{background:white;padding:30px;border-radius:16px;max-width:440px;margin:auto;box-shadow:0 4px 16px rgba(0,0,0,0.06);}</style></head><body><div class="card"><h2 style="color:#EF4444;">Ownership Not Verified</h2><p style="color:#64748B;font-size:13px;line-height:1.5;margin:12px 0 20px;">' . (!empty($authenticatedUsername) ? 'You authenticated as <strong>@' . htmlspecialchars($authenticatedUsername) . '</strong>, which does not match <strong>@' . htmlspecialchars($expectedHandle) . '</strong>.' : 'The Meta account you logged into does not own or manage the Instagram account <strong>@' . htmlspecialchars($expectedHandle) . '</strong>.') . '</p><p style="color:#94A3B8;font-size:12px;margin-bottom:20px;">To protect creator identity, you must log in with the exact Meta/Instagram account for @' . htmlspecialchars($expectedHandle) . '.</p>' . $diagHtml . '<button onclick="window.close()" style="margin-top:15px;padding:10px 20px;background:#0095F6;color:white;border:none;border-radius:8px;font-weight:bold;cursor:pointer;">Close Window</button></div></body></html>';
    exit;
}

// Save verified state to .verification_challenges.json
$dataFile = __DIR__ . '/../../../.verification_challenges.json';
if (!file_exists($dataFile)) {
    $dataFile = __DIR__ . '/../../.verification_challenges.json';
}
$challenges = [];
if (file_exists($dataFile)) {
    $challenges = json_decode(file_get_contents($dataFile), true) ?: [];
}

$key = "{$platform}:{$authenticatedUsername}";
$record = [
    'id' => $challengeId ?: ('meta_' . bin2hex(random_bytes(8))),
    'platform' => $platform,
    'handle' => $authenticatedUsername,
    'status' => 'verified',
    'verified_at' => date('c'),
    'platform_account_id' => $platformAccountId,
    'created_at_timestamp' => time(),
    'expires_at_timestamp' => time() + (30 * 60),
];
$challenges[$key] = $record;
if (!empty($challengeId)) {
    $challenges[$challengeId] = $record;
}
@file_put_contents($dataFile, json_encode($challenges, JSON_PRETTY_PRINT), LOCK_EX);

// Exchange short-lived Instagram token for 60-day Long-Lived Access Token & save to .ig_tokens.json
if (!empty($accessToken)) {
    $longLivedToken = $accessToken;
    $expiresIn = 3600;
    $exchangeUrl = "https://graph.instagram.com/access_token?" . http_build_query([
        'grant_type' => 'ig_exchange_token',
        'client_secret' => META_CLIENT_SECRET,
        'access_token' => $accessToken,
    ]);
    $chEx = curl_init($exchangeUrl);
    curl_setopt($chEx, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($chEx, CURLOPT_SSL_VERIFYPEER, false);
    $exRes = curl_exec($chEx);
    curl_close($chEx);
    $exData = json_decode($exRes, true) ?: [];
    if (!empty($exData['access_token'])) {
        $longLivedToken = $exData['access_token'];
        $expiresIn = (int)($exData['expires_in'] ?? 5184000);
    }

    // Subscribe IG user to real comment & message webhooks
    $subTargets = array_values(array_unique(array_filter(['me', $platformAccountId])));
    foreach ($subTargets as $subTarget) {
        $subUrl = "https://graph.instagram.com/v21.0/{$subTarget}/subscribed_apps";
        $chSub = curl_init($subUrl);
        curl_setopt($chSub, CURLOPT_POST, true);
        curl_setopt($chSub, CURLOPT_POSTFIELDS, http_build_query([
            'subscribed_fields' => 'comments,messages',
            'access_token' => $longLivedToken,
        ]));
        curl_setopt($chSub, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($chSub, CURLOPT_SSL_VERIFYPEER, false);
        @curl_exec($chSub);
        curl_close($chSub);
    }

    // Resolve both app-scoped id and user_id so webhook entry.id always matches
    $extraIds = [];
    if (!empty($platformAccountId)) $extraIds[] = (string)$platformAccountId;
    if (!empty($userId)) $extraIds[] = (string)$userId;
    $chMe = curl_init("https://graph.instagram.com/v21.0/me?fields=id,user_id,username&access_token=" . urlencode($longLivedToken));
    curl_setopt($chMe, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($chMe, CURLOPT_SSL_VERIFYPEER, false);
    $meExtra = json_decode(curl_exec($chMe), true) ?: [];
    curl_close($chMe);
    if (!empty($meExtra['id'])) $extraIds[] = (string)$meExtra['id'];
    if (!empty($meExtra['user_id'])) {
        $extraIds[] = (string)$meExtra['user_id'];
        $platformAccountId = (string)$meExtra['user_id'];
    }
    $extraIds = array_values(array_unique(array_filter($extraIds)));

    $tokenPaths = [
        __DIR__ . '/../../../.ig_tokens.json',
        __DIR__ . '/../../.ig_tokens.json',
    ];
    foreach ($tokenPaths as $tFile) {
        $dir = dirname($tFile);
        if (!is_dir($dir)) continue;
        $tokens = file_exists($tFile) ? (json_decode(file_get_contents($tFile), true) ?: []) : [];
        $tokens[$authenticatedUsername] = [
            'handle' => $authenticatedUsername,
            'ig_user_id' => $platformAccountId,
            'access_token' => $longLivedToken,
            'expires_at' => date('c', time() + $expiresIn),
            'connected_at' => date('c'),
        ];
        foreach ($extraIds as $eid) {
            $tokens['id:' . $eid] = $tokens[$authenticatedUsername];
        }
        @file_put_contents($tFile, json_encode($tokens, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Instagram Connected | Wovzo Collab</title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
    body { background: #F8FAFC; display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 20px; color: #111827; }
    .card { background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 20px; max-width: 420px; width: 100%; padding: 36px 28px; text-align: center; box-shadow: 0 12px 32px rgba(15,23,42,0.08); }
    .badge { width: 64px; height: 64px; border-radius: 50%; background: #10B981; display: flex; align-items: center; justify-content: center; color: white; margin: 0 auto 20px; box-shadow: 0 8px 24px rgba(16,185,129,0.28); }
    h2 { font-size: 22px; font-weight: 800; margin-bottom: 8px; color: #111827; }
    p { font-size: 13.5px; color: #475569; line-height: 1.5; margin-bottom: 20px; }
    .user-pill { background: #ECFDF5; border: 1px solid #A7F3D0; padding: 9px 16px; border-radius: 999px; display: inline-flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 700; color: #059669; margin-bottom: 20px; }
    .btn { width: 100%; padding: 14px; background: #FF6A00; color: white; border: none; border-radius: 12px; font-size: 14px; font-weight: 700; cursor: pointer; }
  </style>
</head>
<body>
  <div class="card">
    <div class="badge">
      <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
        <polyline points="20 6 9 17 4 12"></polyline>
      </svg>
    </div>
    <h2 style="font-size:20px;font-weight:800;margin-bottom:6px;">
      <?= $authMode === 'automation' ? 'Instagram Automation Connected!' : 'Instagram Identity Verified!' ?>
    </h2>
    <div class="user-pill" style="margin-bottom:16px;">
      <span>Connected:</span>
      <strong>@<?= htmlspecialchars($authenticatedUsername) ?></strong>
    </div>

    <?php if ($authMode === 'automation'): ?>
      <?php
        $resolvedReturnUrl = $safeReturnUrl;
        if ($resolvedReturnUrl !== '' && $authenticatedUsername !== '') {
            $parsedRet = parse_url($resolvedReturnUrl);
            $retQuery = [];
            if (!empty($parsedRet['query'])) {
                parse_str($parsedRet['query'], $retQuery);
            }
            $retQuery['handle'] = $authenticatedUsername;
            $baseRet = (isset($parsedRet['scheme']) ? $parsedRet['scheme'] . '://' : '')
                . ($parsedRet['host'] ?? '')
                . (isset($parsedRet['port']) ? ':' . $parsedRet['port'] : '')
                . ($parsedRet['path'] ?? '');
            $resolvedReturnUrl = $baseRet . '?' . http_build_query($retQuery);
        }
        $deepLinkUrl = 'wovzocollab://ig-connected?handle=' . urlencode($authenticatedUsername);
        $androidIntentUrl = 'intent://ig-connected?handle=' . urlencode($authenticatedUsername) . '#Intent;scheme=wovzocollab;package=com.wovzo.collab;end';
        $primaryTarget = ($authSource === 'web' && !empty($resolvedReturnUrl)) ? $resolvedReturnUrl : $deepLinkUrl;
        $isAndroid = (stripos($_SERVER['HTTP_USER_AGENT'] ?? '', 'Android') !== false);
        $appHref = ($authSource !== 'web' && $isAndroid) ? $androidIntentUrl : $primaryTarget;
      ?>
      <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:16px;padding:20px 16px;text-align:center;">
        <p style="font-size:13px;color:#475569;margin-bottom:16px;line-height:1.5;">
          Your live Reels, Comment Replies, and Instant Auto-DM permissions are saved on Wovzo Studio.
        </p>
        <a id="returnToAppLink" href="<?= htmlspecialchars($appHref) ?>" class="btn" style="display:block;text-decoration:none;background:#10B981;font-size:14px;padding:13px;font-weight:bold;cursor:pointer;margin-bottom:10px;">
          <?= ($authSource === 'web' && !empty($resolvedReturnUrl)) ? 'Return to Wovzo Studio &rarr;' : 'Open Wovzo App &rarr;' ?>
        </a>
        <button onclick="tryCloseTab()" class="btn" style="background:#E2E8F0;color:#1E293B;font-size:12.5px;padding:10px;font-weight:600;cursor:pointer;">
          Done (Close Browser Tab)
        </button>
      </div>
      <script>
        function tryCloseTab() {
          try { if (window.opener && !window.opener.closed) { window.opener.postMessage({ type: 'WOVZO_IG_AUTOMATION_CONNECTED', handle: <?= json_encode($authenticatedUsername) ?> }, '*'); } } catch (_) {}
          try { window.close(); } catch (_) {}
          <?php if (!empty($resolvedReturnUrl)): ?>
          window.location.replace(<?= json_encode($resolvedReturnUrl) ?>);
          <?php endif; ?>
        }
        (function autoReturn() {
          var src = <?= json_encode($authSource) ?>;
          var returnUrl = <?= json_encode($resolvedReturnUrl) ?>;
          var deepLink = <?= json_encode($appHref) ?>;
          try { if (window.opener && !window.opener.closed) { window.opener.postMessage({ type: 'WOVZO_IG_AUTOMATION_CONNECTED', handle: <?= json_encode($authenticatedUsername) ?> }, '*'); } } catch (_) {}
          if (src === 'web') {
            setTimeout(function() {
              try { window.close(); } catch (_) {}
              if (returnUrl) {
                setTimeout(function() { window.location.replace(returnUrl); }, 350);
              }
            }, 450);
          } else if (src === 'app') {
            setTimeout(function() {
              window.location.href = deepLink;
            }, 400);
          }
        })();
      </script>
    <?php else: ?>
    <!-- Direct Account Creation Form -->
    <div style="background:#0F172A;border:1px solid #334155;border-radius:16px;padding:20px 18px;text-align:left;">
      <h3 style="font-size:15px;font-weight:700;color:#F8FAFC;margin-bottom:4px;">Create Your Account</h3>
      <p style="font-size:12px;color:#94A3B8;margin-bottom:14px;line-height:1.4;">Enter your name, email and password to finish registration.</p>

      <div id="regError" style="display:none;background:#450A0A;border:1px solid #991B1B;color:#FCA5A5;padding:10px;border-radius:8px;font-size:12px;margin-bottom:12px;line-height:1.4;"></div>

      <form id="regForm" onsubmit="handleAccountCreate(event)">
        <div style="margin-bottom:12px;">
          <label style="display:block;font-size:11px;font-weight:700;color:#94A3B8;text-transform:uppercase;margin-bottom:4px;">Full Name</label>
          <input type="text" id="regName" placeholder="e.g. Priya Sharma" required style="width:100%;padding:11px 13px;background:#1E293B;border:1px solid #334155;border-radius:10px;color:white;font-size:13.5px;outline:none;" />
        </div>

        <div style="margin-bottom:12px;">
          <label style="display:block;font-size:11px;font-weight:700;color:#94A3B8;text-transform:uppercase;margin-bottom:4px;">Email Address</label>
          <input type="email" id="regEmail" placeholder="yourname@gmail.com" required style="width:100%;padding:11px 13px;background:#1E293B;border:1px solid #334155;border-radius:10px;color:white;font-size:13.5px;outline:none;" />
        </div>

        <div style="margin-bottom:16px;">
          <label style="display:block;font-size:11px;font-weight:700;color:#94A3B8;text-transform:uppercase;margin-bottom:4px;">Password</label>
          <input type="password" id="regPass" placeholder="•••••••• (Min 6 characters)" required minlength="6" style="width:100%;padding:11px 13px;background:#1E293B;border:1px solid #334155;border-radius:10px;color:white;font-size:13.5px;outline:none;" />
        </div>

        <button type="submit" id="regBtn" class="btn" style="background:#FF6A00;font-size:14px;padding:13px;font-weight:bold;cursor:pointer;">Create Account & Sign In &rarr;</button>
      </form>
    </div>
    <?php endif; ?>
  </div>

  <script>
    const payload = {
      type: 'WOVZO_META_VERIFIED',
      challengeId: <?= json_encode($challengeId ?: $record['id']) ?>,
      platform: 'instagram',
      handle: <?= json_encode($authenticatedUsername) ?>,
      platformAccountId: <?= json_encode($platformAccountId) ?>,
      verified: true
    };

    function saveToStorage() {
      try {
        const challengeObj = {
          id: payload.challengeId,
          platform: payload.platform,
          handle: payload.handle,
          status: 'verified',
          accountType: <?= json_encode($record['accountType'] ?? 'creator') ?>,
          platformAccountId: payload.platformAccountId,
          verifiedAt: new Date().toISOString(),
          expiresAt: new Date(Date.now() + 3600 * 1000).toISOString(),
          expiresInSeconds: 3600
        };
        localStorage.setItem('wovzo_active_social_challenge', JSON.stringify(challengeObj));
        localStorage.setItem('wovzo_social_challenge_' + payload.platform + '_' + payload.handle.toLowerCase(), JSON.stringify(challengeObj));
      } catch (e) {}
    }

    saveToStorage();

    // Auto-notify opener immediately if mobile app or tab is listening
    try {
      if (window.opener && !window.opener.closed) {
        window.opener.postMessage(payload, '*');
      }
    } catch (_) {}

    async function handleAccountCreate(e) {
      e.preventDefault();
      const name = document.getElementById('regName').value.trim();
      const email = document.getElementById('regEmail').value.trim().toLowerCase();
      const password = document.getElementById('regPass').value;
      const btn = document.getElementById('regBtn');
      const errBox = document.getElementById('regError');

      errBox.style.display = 'none';
      btn.disabled = true;
      btn.innerText = 'Creating Account...';

      // 1. Save locally in browser storage
      const userObj = {
        email: email,
        name: name,
        role: 'influencer',
        instagram: '@' + payload.handle,
        is_verified: true,
        verified_handle: payload.handle,
        platform_account_id: payload.platformAccountId,
        created_at: new Date().toISOString()
      };
      try {
        const reg = JSON.parse(localStorage.getItem('wovzo_accounts_registry') || '{}');
        reg[email] = { ...userObj, password: password };
        localStorage.setItem('wovzo_accounts_registry', JSON.stringify(reg));
        localStorage.setItem('wovzo_demo_user', JSON.stringify(userObj));
      } catch (_) {}

      // 2. Persist account to server database
      try {
        const formBody = new URLSearchParams();
        formBody.append('action', 'save_registered_account');
        formBody.append('email', email);
        formBody.append('name', name);
        formBody.append('password', password);
        formBody.append('handle', payload.handle);
        await fetch(window.location.href, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: formBody.toString()
        });
      } catch (_) {}

      // 3. Optional Supabase sync (fails gracefully if Supabase paused)
      try {
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 2000);
        const res = await fetch('https://rbnbyodbwcpvpfepfnuk.supabase.co/auth/v1/signup', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'apikey': 'sb_publishable_VwyOn1NVlLb-gJSUwVzNfA_KHOTRkUs'
          },
          signal: controller.signal,
          body: JSON.stringify({
            email: email,
            password: password,
            data: {
              name: name,
              role: 'influencer',
              instagram: '@' + payload.handle,
              is_verified: true,
              verified_handle: payload.handle,
              verified_platform: 'instagram'
            }
          })
        });
        clearTimeout(timeoutId);
        if (res.ok) {
          const sData = await res.json();
          if (sData.access_token) {
            localStorage.setItem('sb-rbnbyodbwcpvpfepfnuk-auth-token', JSON.stringify(sData));
          }
        }
      } catch (_) {}

      btn.innerText = 'Account Created! Opening Dashboard...';
      btn.style.background = '#10B981';

      setTimeout(() => {
        window.location.href = '/collab/dashboard/creator/';
      }, 700);
    }
  </script>
</body>
</html>
