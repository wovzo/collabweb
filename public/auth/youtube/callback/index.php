<?php
require_once __DIR__ . '/../../../social_config.php';

$cfg = cp_get_oauth_config();
$dataDir = realpath(__DIR__ . '/../../../');
$ytTokensFile = $dataDir . '/.yt_tokens.json';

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

$error = (string)($_GET['error'] ?? '');
if ($error !== '') {
    cp_render_oauth_result(
        false,
        'YouTube',
        'YouTube Login Cancelled',
        'Google OAuth returned: ' . $error,
        $source,
        $returnUrl
    );
}

$code = trim((string)($_GET['code'] ?? ''));
if ($code === '') {
    cp_render_oauth_result(false, 'YouTube', 'Missing Code', 'No authorization code returned by Google.', $source, $returnUrl);
}

if ($cfg['yt_client_id'] === '' || $cfg['yt_client_secret'] === '') {
    cp_render_oauth_result(
        false,
        'YouTube',
        'Google OAuth Keys Missing',
        'Add yt_client_id and yt_client_secret in Serverbyt .social_oauth_config.json to complete YouTube OAuth.',
        $source,
        $returnUrl
    );
}

// 1. Exchange authorization code for access_token & refresh_token
$tokResp = cp_http_post_form('https://oauth2.googleapis.com/token', [
    'code'          => $code,
    'client_id'     => $cfg['yt_client_id'],
    'client_secret' => $cfg['yt_client_secret'],
    'redirect_uri'  => $cfg['yt_redirect_uri'],
    'grant_type'    => 'authorization_code',
]);

$accessToken  = (string)($tokResp['body']['access_token'] ?? '');
$refreshToken = (string)($tokResp['body']['refresh_token'] ?? '');
$expiresIn    = max(300, (int)($tokResp['body']['expires_in'] ?? 3600));

if ($accessToken === '') {
    $errMsg = $tokResp['body']['error_description'] ?? $tokResp['body']['error'] ?? 'Could not exchange Google authorization code.';
    cp_render_oauth_result(false, 'YouTube', 'YouTube OAuth Failed', $errMsg, $source, $returnUrl);
}

// Preserve any previous refresh_token if Google omitted it on re-consent
$existing = cp_find_token(cp_read_json($ytTokensFile), $handle, $userEmail);
if ($refreshToken === '' && !empty($existing['refresh_token'])) {
    $refreshToken = (string)$existing['refresh_token'];
}

// 2. Fetch YouTube Channel info
$chResp = cp_http_get(
    'https://www.googleapis.com/youtube/v3/channels?part=snippet&mine=true',
    ['Authorization: Bearer ' . $accessToken]
);

$item = $chResp['body']['items'][0] ?? null;
if (empty($item['id'])) {
    $errMsg = $chResp['body']['error']['message'] ?? 'No YouTube channel found on this Google account. Create a YouTube channel first and try again.';
    cp_render_oauth_result(false, 'YouTube', 'No YouTube Channel Found', $errMsg, $source, $returnUrl);
}

$channelId    = (string)$item['id'];
$channelTitle = (string)($item['snippet']['title'] ?? 'YouTube Channel');
$customUrl    = (string)($item['snippet']['customUrl'] ?? '');
$thumbUrl     = (string)($item['snippet']['thumbnails']['default']['url'] ?? '');

$record = [
    'handle'        => $handle,
    'user_email'    => $userEmail,
    'channel_id'    => $channelId,
    'channel_title' => $channelTitle,
    'custom_url'    => $customUrl,
    'thumbnail_url' => $thumbUrl,
    'access_token'  => $accessToken,
    'refresh_token' => $refreshToken,
    'expires_at'    => date('c', time() + $expiresIn),
    'connected_at'  => date('c'),
];

cp_save_token($ytTokensFile, $handle, $userEmail, $record);

$label = $customUrl !== '' ? "{$channelTitle} ({$customUrl})" : $channelTitle;
cp_render_oauth_result(
    true,
    'YouTube',
    'YouTube Channel Connected!',
    "Connected channel: {$label}. You can now upload Shorts and Videos directly from Wovzo Collab.",
    $source,
    $returnUrl
);
