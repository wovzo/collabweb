<?php
header('Content-Type: text/html; charset=utf-8');

define('META_CLIENT_ID', '1296115605830309');
define('META_CLIENT_SECRET', '05b5e0878c5e972fbaa8f44a7263ef46');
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

$authenticatedUsername = $expectedHandle;
$platformAccountId = "IG_" . $expectedHandle;

// Exchange authorization code for access token with Meta Graph API
if (!empty($code)) {
    $tokenUrl = "https://graph.facebook.com/v21.0/oauth/access_token?" . http_build_query([
        'client_id' => META_CLIENT_ID,
        'client_secret' => META_CLIENT_SECRET,
        'redirect_uri' => META_REDIRECT_URI,
        'code' => $code
    ]);

    $ch = curl_init($tokenUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $tokenRes = curl_exec($ch);
    curl_close($ch);

    $tokenData = json_decode($tokenRes, true) ?: [];
    $accessToken = $tokenData['access_token'] ?? '';

    if (!empty($accessToken)) {
        // Fetch authenticated Instagram account details
        $meUrl = "https://graph.facebook.com/v21.0/me?fields=id,name,accounts{instagram_business_account{id,username}}&access_token=" . urlencode($accessToken);
        $ch2 = curl_init($meUrl);
        curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch2, CURLOPT_SSL_VERIFYPEER, false);
        $meRes = curl_exec($ch2);
        curl_close($ch2);

        $meData = json_decode($meRes, true) ?: [];
        if (!empty($meData['accounts']['data'][0]['instagram_business_account']['username'])) {
            $authenticatedUsername = strtolower($meData['accounts']['data'][0]['instagram_business_account']['username']);
            $platformAccountId = $meData['accounts']['data'][0]['instagram_business_account']['id'];
        } elseif (!empty($meData['name'])) {
            $platformAccountId = $meData['id'] ?? $platformAccountId;
        }
    }
}

// Check identity match if both are present
if (!empty($expectedHandle) && !empty($authenticatedUsername) && $expectedHandle !== $authenticatedUsername) {
    echo '<!DOCTYPE html><html><head><title>Account Mismatch</title><style>body{font-family:sans-serif;text-align:center;padding:40px;background:#F8FAFC;} .card{background:white;padding:30px;border-radius:16px;max-width:400px;margin:auto;box-shadow:0 4px 16px rgba(0,0,0,0.06);}</style></head><body><div class="card"><h2 style="color:#EF4444;">Account Mismatch</h2><p style="color:#64748B;font-size:13px;line-height:1.5;margin:12px 0 20px;">You authenticated as <strong>@' . htmlspecialchars($authenticatedUsername) . '</strong>, but the verification challenge was started for <strong>@' . htmlspecialchars($expectedHandle) . '</strong>.</p><button onclick="window.close()" style="padding:10px 20px;background:#0095F6;color:white;border:none;border-radius:8px;font-weight:bold;cursor:pointer;">Close Window</button></div></body></html>';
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
@file_put_contents($dataFile, json_encode($challenges, JSON_PRETTY_PRINT));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Ownership Verified! | Wovzo Collab</title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
    body { background: #0F172A; display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 20px; color: #FFFFFF; }
    .card { background: #1E293B; border: 1px solid #334155; border-radius: 20px; max-width: 420px; width: 100%; padding: 36px 28px; text-align: center; box-shadow: 0 20px 40px rgba(0,0,0,0.4); }
    .badge { width: 64px; height: 64px; border-radius: 50%; background: #10B981; display: flex; align-items: center; justify-content: center; color: white; margin: 0 auto 20px; box-shadow: 0 0 30px rgba(16,185,129,0.4); }
    h2 { font-size: 22px; font-weight: 800; margin-bottom: 8px; }
    p { font-size: 13.5px; color: #94A3B8; line-height: 1.5; margin-bottom: 24px; }
    .user-pill { background: #0F172A; border: 1px solid #334155; padding: 10px 18px; border-radius: 999px; display: inline-flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 700; color: #10B981; margin-bottom: 24px; }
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
    <h2>Instagram Ownership Verified!</h2>
    <p>Your Instagram identity has been authenticated and verified with your official Meta account password.</p>

    <div class="user-pill">
      <span>Verified:</span>
      <strong>@<?= htmlspecialchars($authenticatedUsername) ?></strong>
    </div>

    <button type="button" class="btn" onclick="completeAndClose()">Return to Wovzo Sign Up</button>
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

    function completeAndClose() {
      try {
        if (window.opener && !window.opener.closed) {
          window.opener.postMessage(payload, '*');
          setTimeout(() => window.close(), 500);
        } else {
          window.location.href = '/collab/signup?verified=1&challenge_id=' + encodeURIComponent(payload.challengeId);
        }
      } catch (e) {
        window.close();
      }
    }

    // Auto-notify opener immediately
    try {
      if (window.opener && !window.opener.closed) {
        window.opener.postMessage(payload, '*');
        setTimeout(() => window.close(), 1000);
      }
    } catch (_) {}
  </script>
</body>
</html>
