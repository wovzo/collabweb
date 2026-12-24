<?php
/**
 * Wovzo Collab - Official Meta User Data Deletion Callback & Status Page
 * URL: https://wovzo.com/collab/data_deletion.php (or /collab/data-deletion)
 * Supports:
 * - Meta POST signed_request (returns JSON { url, confirmation_code })
 * - GET browser status / deletion instructions page
 */

require_once __DIR__ . '/social_config.php';

$DATA_DIR        = __DIR__;
$IG_TOKENS_FILE  = $DATA_DIR . '/.ig_tokens.json';
$FB_TOKENS_FILE  = $DATA_DIR . '/.fb_tokens.json';
$DELETIONS_FILE  = $DATA_DIR . '/.wovzo_data_deletions.json';

function parse_meta_signed_request(string $signedRequest, array $secrets): ?array {
    $parts = explode('.', $signedRequest, 2);
    if (count($parts) !== 2) return null;
    [$encodedSig, $payload] = $parts;

    $sig = base64_decode(strtr($encodedSig, '-_', '+/'));
    $data = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
    if (!is_array($data)) return null;

    if (strtoupper((string)($data['algorithm'] ?? '')) !== 'HMAC-SHA256') {
        return null;
    }

    foreach ($secrets as $secret) {
        if ($secret === '') continue;
        $expectedSig = hash_hmac('sha256', $payload, $secret, true);
        if (hash_equals($expectedSig, $sig)) {
            return $data;
        }
    }
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['signed_request'])) {
    header('Content-Type: application/json; charset=utf-8');
    $cfg = cp_get_oauth_config();
    $secrets = array_unique(array_filter([
        $cfg['fb_app_secret'] ?? '',
        '74b2d417e51cc05df3f0de3a6a594d3d',
    ]));

    $parsed = parse_meta_signed_request((string)$_POST['signed_request'], $secrets);
    if (!$parsed) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid signed_request signature.']);
        exit;
    }

    $metaUserId = (string)($parsed['user_id'] ?? 'unknown');
    $confirmCode = 'WOVZO_DEL_' . strtoupper(substr(hash('sha256', $metaUserId . '|' . time()), 0, 12));

    // Purge Instagram & Facebook Page tokens matching this Meta user ID
    foreach ([$IG_TOKENS_FILE, $FB_TOKENS_FILE] as $tokFile) {
        $store = cp_read_json($tokFile);
        $changed = false;
        foreach ($store as $k => $rec) {
            if (!is_array($rec)) continue;
            $igId = (string)($rec['ig_user_id'] ?? '');
            $fbId = (string)($rec['fb_user_id'] ?? '');
            if ($igId === $metaUserId || $fbId === $metaUserId) {
                unset($store[$k]);
                $changed = true;
            }
        }
        if ($changed) cp_write_json($tokFile, $store);
    }

    $deletions = cp_read_json($DELETIONS_FILE);
    $deletions[$confirmCode] = [
        'confirmation_code' => $confirmCode,
        'meta_user_id'      => $metaUserId,
        'status'            => 'completed',
        'deleted_at'        => date('c'),
    ];
    cp_write_json($DELETIONS_FILE, $deletions);

    echo json_encode([
        'url'               => 'https://wovzo.com/collab/data_deletion.php?id=' . urlencode($confirmCode),
        'confirmation_code' => $confirmCode,
    ]);
    exit;
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$lookupId = trim((string)($_GET['id'] ?? ''));
$deletions = cp_read_json($DELETIONS_FILE);
$foundRecord = ($lookupId !== '' && isset($deletions[$lookupId])) ? $deletions[$lookupId] : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>User Data Deletion | Wovzo Collab</title>
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #FFF8F6; color: #251914; margin: 0; padding: 32px 16px; }
    .card { max-width: 640px; margin: 0 auto; background: #FFFFFF; border-radius: 20px; border: 1px solid #E0C0B4; padding: 28px; box-shadow: 0 10px 30px rgba(37,25,20,0.06); }
    .badge { display: inline-block; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.06em; padding: 5px 12px; border-radius: 999px; background: #FFF1EC; color: #A13B00; border: 1px solid #E0C0B4; }
    h1 { font-size: 24px; margin: 14px 0 8px; }
    p, li { font-size: 14px; line-height: 1.6; color: #584239; }
    .status { margin: 18px 0; padding: 14px 16px; border-radius: 12px; background: #ECFDF5; border: 1px solid #A7F3D0; color: #065F46; font-size: 13.5px; }
    .btn { display: inline-block; margin-top: 14px; padding: 11px 20px; background: #E86424; color: #FFFFFF; text-decoration: none; border-radius: 10px; font-weight: 700; font-size: 13.5px; }
    code { background: #FFF1EC; padding: 2px 6px; border-radius: 6px; color: #A13B00; font-weight: 700; }
  </style>
</head>
<body>
  <div class="card">
    <span class="badge">Wovzo Collab • Privacy &amp; Data Control</span>
    <h1>Meta / Instagram User Data Deletion</h1>
    <?php if ($foundRecord): ?>
      <div class="status">
        <strong>Deletion Completed</strong> — Confirmation Code: <code><?php echo htmlspecialchars((string)$foundRecord['confirmation_code'], ENT_QUOTES, 'UTF-8'); ?></code><br/>
        All authorized Meta/Instagram OAuth tokens and automation logs associated with this user have been permanently purged on <?php echo htmlspecialchars((string)$foundRecord['deleted_at'], ENT_QUOTES, 'UTF-8'); ?>.
      </div>
    <?php endif; ?>
    <p>Wovzo Collab never sells personal data and stores only the OAuth tokens explicitly authorized by a Creator or Brand.</p>
    <h3>How to Delete Your Meta / Instagram Data</h3>
    <ol>
      <li><strong>Instant Disconnect in App / Web:</strong> Open Creator Studio and click <strong>Disconnect</strong> next to your Instagram or Facebook Page to revoke stored OAuth tokens immediately.</li>
      <li><strong>From Facebook / Instagram Settings:</strong> Go to <em>Settings &amp; Privacy → Settings → Apps and Websites</em>, remove <strong>Wovzo</strong>, and click <strong>Send Request</strong> — Meta automatically notifies our callback endpoint to purge all records.</li>
      <li><strong>Full Account Deletion Request:</strong> Email <a href="mailto:support@wovzo.com">support@wovzo.com</a> with your registered email and handle. Requests are completed within 7 business days.</li>
    </ol>
    <a class="btn" href="https://wovzo.com/collab/legal/privacy/">Read Full Privacy Policy</a>
  </div>
</body>
</html>
