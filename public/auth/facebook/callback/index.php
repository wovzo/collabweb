<?php
require_once __DIR__ . '/../../../social_config.php';

$cfg = cp_get_oauth_config();
$dataDir = realpath(__DIR__ . '/../../../');
$fbTokensFile = $dataDir . '/.fb_tokens.json';

$stateStr = (string)($_GET['state'] ?? '');
$state = [];
if ($stateStr !== '') {
    $decoded = base64_decode(strtr($stateStr, '-_', '+/'));
    $state = json_decode((string)$decoded, true) ?: [];
}

$handle    = cp_clean_handle((string)($state['handle'] ?? ''));
$userEmail = cp_clean_email((string)($state['user_email'] ?? ''));
$source    = strtolower((string)($state['source'] ?? ''));
$returnUrl = (string)($state['return_url'] ?? '');

$error = $_GET['error'] ?? $_GET['error_reason'] ?? '';
$errorDesc = (string)($_GET['error_description'] ?? '');
if ($error !== '') {
    cp_render_oauth_result(
        false,
        'Facebook Page',
        'Facebook Login Cancelled',
        $errorDesc !== '' ? $errorDesc : 'Authorization was cancelled on Facebook.',
        $source,
        $returnUrl
    );
}

$code = trim((string)($_GET['code'] ?? ''));
if ($code === '') {
    cp_render_oauth_result(false, 'Facebook Page', 'Missing Code', 'No authorization code returned by Facebook.', $source, $returnUrl);
}

if ($cfg['fb_app_secret'] === '') {
    cp_render_oauth_result(
        false,
        'Facebook Page',
        'Facebook App Secret Missing',
        'Add fb_app_secret for App ID ' . $cfg['fb_app_id'] . ' in Serverbyt .social_oauth_config.json to complete Facebook Page login.',
        $source,
        $returnUrl
    );
}

// 1. Exchange authorization code for User Access Token
$tokenResp = cp_http_get('https://graph.facebook.com/v21.0/oauth/access_token?' . http_build_query([
    'client_id'     => $cfg['fb_app_id'],
    'client_secret' => $cfg['fb_app_secret'],
    'redirect_uri'  => $cfg['fb_redirect_uri'],
    'code'          => $code,
]));

$shortToken = (string)($tokenResp['body']['access_token'] ?? '');
if ($shortToken === '') {
    $errMsg = $tokenResp['body']['error']['message'] ?? 'Could not exchange Facebook OAuth code.';
    cp_render_oauth_result(false, 'Facebook Page', 'Facebook OAuth Failed', $errMsg, $source, $returnUrl);
}

// 2. Upgrade to 60-day long-lived User Token (so Page tokens do not expire)
$longResp = cp_http_get('https://graph.facebook.com/v21.0/oauth/access_token?' . http_build_query([
    'grant_type'        => 'fb_exchange_token',
    'client_id'         => $cfg['fb_app_id'],
    'client_secret'     => $cfg['fb_app_secret'],
    'fb_exchange_token' => $shortToken,
]));
$userToken = (string)($longResp['body']['access_token'] ?? $shortToken);

// 3. Query User & Managed Pages
$meResp = cp_http_get('https://graph.facebook.com/v21.0/me?' . http_build_query([
    'fields'       => 'id,name',
    'access_token' => $userToken,
]));
$fbUserId   = (string)($meResp['body']['id'] ?? '');
$fbUserName = (string)($meResp['body']['name'] ?? 'Facebook User');

$pagesResp = cp_http_get('https://graph.facebook.com/v21.0/me/accounts?' . http_build_query([
    'fields'       => 'id,name,category,access_token,picture{url}',
    'limit'        => 25,
    'access_token' => $userToken,
]));

$pages = [];
foreach (($pagesResp['body']['data'] ?? []) as $p) {
    if (!empty($p['id']) && !empty($p['access_token'])) {
        $pages[] = [
            'id'           => (string)$p['id'],
            'name'         => (string)($p['name'] ?? 'Facebook Page'),
            'category'     => (string)($p['category'] ?? ''),
            'picture_url'  => (string)($p['picture']['data']['url'] ?? ''),
            'access_token' => (string)$p['access_token'],
        ];
    }
}

if (empty($pages)) {
    cp_render_oauth_result(
        false,
        'Facebook Page',
        'No Facebook Page Found',
        'Meta requires a Facebook Page to publish Reels and Videos via API. Create a Facebook Page on your account and reconnect.',
        $source,
        $returnUrl
    );
}

$record = [
    'handle'             => $handle,
    'user_email'         => $userEmail,
    'fb_user_id'         => $fbUserId,
    'fb_user_name'       => $fbUserName,
    'user_access_token'  => $userToken,
    'selected_page_id'   => $pages[0]['id'],
    'selected_page_name' => $pages[0]['name'],
    'pages'              => $pages,
    'connected_at'       => date('c'),
];

cp_save_token($fbTokensFile, $handle, $userEmail, $record);

$pageNames = implode(', ', array_map(fn($p) => $p['name'], $pages));
cp_render_oauth_result(
    true,
    'Facebook Page',
    'Facebook Page Connected!',
    'Connected ' . count($pages) . ' Page(s): ' . $pageNames . '. You can now cross-post Reels & Videos to Facebook directly from Wovzo Collab.',
    $source,
    $returnUrl
);
