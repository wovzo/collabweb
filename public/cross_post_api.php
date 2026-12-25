<?php
/**
 * Wovzo Collab - Multi-Platform Video Cross-Post API
 * Supports:
 * - Instagram Reels (Meta Instagram Graph API v21.0, reads .ig_tokens.json)
 * - Facebook Page Reels & Videos (Meta Graph API v21.0, reads .fb_tokens.json)
 * - YouTube Shorts & Videos (YouTube Data API v3 Resumable Upload, reads .yt_tokens.json)
 * - Chunked video uploads (.cross_post_media/) with HTTP Range streaming
 */

require_once __DIR__ . '/social_config.php';

@set_time_limit(180);

$DATA_DIR         = __DIR__;
$IG_TOKENS_FILE   = $DATA_DIR . '/.ig_tokens.json';
$FB_TOKENS_FILE   = $DATA_DIR . '/.fb_tokens.json';
$YT_TOKENS_FILE   = $DATA_DIR . '/.yt_tokens.json';
$HISTORY_FILE     = $DATA_DIR . '/.cross_post_history.json';
$MEDIA_DIR        = $DATA_DIR . '/.cross_post_media';

$rawInput = file_get_contents('php://input');
$body     = json_decode((string)$rawInput, true) ?: [];
$action   = (string)($_GET['action'] ?? ($body['action'] ?? ''));

// ------------------------------------------------------------------
// 0. SERVE HOSTED CROSS-POST VIDEO WITH HTTP RANGE SUPPORT (For Meta & Preview)
// ------------------------------------------------------------------
if ($action === 'video_media') {
    header('Access-Control-Allow-Origin: *');
    header('Accept-Ranges: bytes');

    $fname = basename((string)($_GET['file'] ?? ''));
    if ($fname === '' || !preg_match('/^cp_[a-zA-Z0-9_-]+\.(mp4|mov|webm)$/', $fname)) {
        http_response_code(400);
        exit('Invalid video filename');
    }
    $path = $MEDIA_DIR . '/' . $fname;
    if (!file_exists($path) || !is_readable($path)) {
        http_response_code(404);
        exit('Video not found');
    }

    $ext = strtolower(pathinfo($fname, PATHINFO_EXTENSION));
    $mime = $ext === 'mov' ? 'video/quicktime' : ($ext === 'webm' ? 'video/webm' : 'video/mp4');
    $size = filesize($path);
    $start = 0;
    $end = $size - 1;

    header('Content-Type: ' . $mime);
    header('Cache-Control: public, max-age=86400');

    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/i', $_SERVER['HTTP_RANGE'], $m)) {
        if ($m[1] !== '') $start = (int)$m[1];
        if ($m[2] !== '') $end = min($end, (int)$m[2]);
        if ($start > $end || $start >= $size) {
            http_response_code(416);
            header("Content-Range: bytes */{$size}");
            exit;
        }
        http_response_code(206);
        header("Content-Range: bytes {$start}-{$end}/{$size}");
    }

    $length = $end - $start + 1;
    header("Content-Length: {$length}");

    if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
        exit;
    }

    $fp = fopen($path, 'rb');
    if ($fp) {
        fseek($fp, $start);
        $remaining = $length;
        while ($remaining > 0 && !feof($fp)) {
            $chunk = fread($fp, min(65536, $remaining));
            if ($chunk === false) break;
            echo $chunk;
            flush();
            $remaining -= strlen($chunk);
        }
        fclose($fp);
    }
    exit;
}

// ------------------------------------------------------------------
// 0.1 BROWSER OAUTH REDIRECT STARTERS (Facebook Page & YouTube)
// ------------------------------------------------------------------
$cfg = cp_get_oauth_config();

if ($action === 'auth_facebook_start') {
    $handle    = cp_clean_handle((string)($_GET['handle'] ?? ''));
    $userEmail = cp_clean_email((string)($_GET['user_email'] ?? ''));
    $source    = strtolower((string)($_GET['source'] ?? ''));
    $returnUrl = (string)($_GET['return_url'] ?? '');

    if ($cfg['fb_app_secret'] === '') {
        cp_render_oauth_result(
            false,
            'Facebook Setup Required',
            'Add Meta App Secret First',
            'Paste fb_app_secret for Meta App ID ' . $cfg['fb_app_id'] . ' into public_html/collab/.social_oauth_config.json on Serverbyt, then tap Connect Facebook Page again.',
            $source,
            $returnUrl
        );
    }

    $state = rtrim(strtr(base64_encode(json_encode([
        'handle'     => $handle,
        'user_email' => $userEmail,
        'source'     => $source,
        'return_url' => $returnUrl,
        'ts'         => time(),
    ])), '+/', '-_'), '=');

    $scopes = 'pages_show_list,pages_read_engagement,pages_manage_posts';
    $authUrl = 'https://www.facebook.com/v21.0/dialog/oauth?' . http_build_query([
        'client_id'     => $cfg['fb_app_id'],
        'redirect_uri'  => $cfg['fb_redirect_uri'],
        'scope'         => $scopes,
        'response_type' => 'code',
        'auth_type'     => 'rerequest',
        'state'         => $state,
    ]);
    header("Location: {$authUrl}");
    exit;
}

if ($action === 'auth_youtube_start') {
    $handle    = cp_clean_handle((string)($_GET['handle'] ?? ''));
    $userEmail = cp_clean_email((string)($_GET['user_email'] ?? ''));
    $source    = strtolower((string)($_GET['source'] ?? ''));
    $returnUrl = (string)($_GET['return_url'] ?? '');

    if ($cfg['yt_client_id'] === '' || $cfg['yt_client_secret'] === '') {
        cp_render_oauth_result(
            false,
            'YouTube Setup Required',
            'Add Google OAuth Client Keys First',
            'Create an OAuth 2.0 Web Client in Google Cloud Console (YouTube Data API v3 enabled, redirect URI: ' . $cfg['yt_redirect_uri'] . ') and save yt_client_id & yt_client_secret in .social_oauth_config.json.',
            $source,
            $returnUrl
        );
    }

    $state = rtrim(strtr(base64_encode(json_encode([
        'handle'     => $handle,
        'user_email' => $userEmail,
        'source'     => $source,
        'return_url' => $returnUrl,
        'ts'         => time(),
    ])), '+/', '-_'), '=');

    $authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id'              => $cfg['yt_client_id'],
        'redirect_uri'           => $cfg['yt_redirect_uri'],
        'response_type'          => 'code',
        'scope'                  => 'https://www.googleapis.com/auth/youtube.upload https://www.googleapis.com/auth/youtube.readonly',
        'access_type'            => 'offline',
        'include_granted_scopes' => 'true',
        'prompt'                 => 'consent',
        'state'                  => $state,
    ]);
    header("Location: {$authUrl}");
    exit;
}

// ------------------------------------------------------------------
// JSON API RESPONSES BELOW
// ------------------------------------------------------------------
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$handle    = cp_clean_handle((string)($_GET['handle'] ?? ($body['handle'] ?? '')));
$userEmail = cp_clean_email((string)($_GET['user_email'] ?? ($body['user_email'] ?? '')));

function ensure_fresh_yt_token(string $ytTokensFile, ?array $ytRec, array $cfg, string $handle, string $userEmail): ?array {
    if (!$ytRec || empty($ytRec['access_token'])) return null;
    $expTs = !empty($ytRec['expires_at']) ? strtotime($ytRec['expires_at']) : 0;
    if ($expTs > (time() + 180)) {
        return $ytRec;
    }
    $refresh = (string)($ytRec['refresh_token'] ?? '');
    if ($refresh === '' || $cfg['yt_client_id'] === '' || $cfg['yt_client_secret'] === '') {
        return $ytRec;
    }
    $resp = cp_http_post_form('https://oauth2.googleapis.com/token', [
        'client_id'     => $cfg['yt_client_id'],
        'client_secret' => $cfg['yt_client_secret'],
        'refresh_token' => $refresh,
        'grant_type'    => 'refresh_token',
    ]);
    $newTok = (string)($resp['body']['access_token'] ?? '');
    if ($newTok !== '') {
        $ytRec['access_token'] = $newTok;
        $ytRec['expires_at']   = date('c', time() + max(300, (int)($resp['body']['expires_in'] ?? 3600)));
        cp_save_token($ytTokensFile, $handle, $userEmail, $ytRec);
    }
    return $ytRec;
}

// ------------------------------------------------------------------
// 1. GET SOCIAL CONNECTIONS (IG + Facebook Pages + YouTube Channel)
// ------------------------------------------------------------------
if ($action === 'get_social_connections') {
    $igTokens = cp_read_json($IG_TOKENS_FILE);
    $igRec    = ($handle !== '' && !empty($igTokens[$handle])) ? $igTokens[$handle] : null;
    $fbRec    = cp_find_token(cp_read_json($FB_TOKENS_FILE), $handle, $userEmail);
    $ytRec    = ensure_fresh_yt_token($YT_TOKENS_FILE, cp_find_token(cp_read_json($YT_TOKENS_FILE), $handle, $userEmail), $cfg, $handle, $userEmail);

    $safePages = [];
    if ($fbRec && !empty($fbRec['pages']) && is_array($fbRec['pages'])) {
        foreach ($fbRec['pages'] as $p) {
            $safePages[] = [
                'id'          => (string)($p['id'] ?? ''),
                'name'        => (string)($p['name'] ?? 'Page'),
                'category'    => (string)($p['category'] ?? ''),
                'picture_url' => (string)($p['picture_url'] ?? ''),
            ];
        }
    }

    echo json_encode([
        'success'       => true,
        'config_status' => [
            'fb_configured'    => $cfg['fb_app_secret'] !== '',
            'fb_app_id'        => $cfg['fb_app_id'],
            'fb_redirect_uri'  => $cfg['fb_redirect_uri'],
            'yt_configured'    => ($cfg['yt_client_id'] !== '' && $cfg['yt_client_secret'] !== ''),
            'yt_redirect_uri'  => $cfg['yt_redirect_uri'],
        ],
        'instagram' => [
            'connected'  => !empty($igRec['access_token']),
            'handle'     => $igRec['handle'] ?? $handle,
            'ig_user_id' => $igRec['ig_user_id'] ?? '',
            'expires_at' => $igRec['expires_at'] ?? '',
        ],
        'facebook' => [
            'connected'          => !empty($safePages),
            'user_name'          => $fbRec['fb_user_name'] ?? '',
            'selected_page_id'   => $fbRec['selected_page_id'] ?? ($safePages[0]['id'] ?? ''),
            'selected_page_name' => $fbRec['selected_page_name'] ?? ($safePages[0]['name'] ?? ''),
            'pages'              => $safePages,
            'connected_at'       => $fbRec['connected_at'] ?? '',
        ],
        'youtube' => [
            'connected'     => !empty($ytRec['access_token']),
            'channel_id'    => $ytRec['channel_id'] ?? '',
            'channel_title' => $ytRec['channel_title'] ?? '',
            'custom_url'    => $ytRec['custom_url'] ?? '',
            'thumbnail_url' => $ytRec['thumbnail_url'] ?? '',
            'connected_at'  => $ytRec['connected_at'] ?? '',
        ],
    ]);
    exit;
}

// ------------------------------------------------------------------
// 2. SELECT ACTIVE FACEBOOK PAGE / DISCONNECT ACCOUNTS
// ------------------------------------------------------------------
if ($action === 'select_fb_page') {
    $pageId = trim((string)($body['page_id'] ?? ''));
    $fbRec = cp_find_token(cp_read_json($FB_TOKENS_FILE), $handle, $userEmail);
    if (!$fbRec || empty($fbRec['pages'])) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Facebook Page not connected.']);
        exit;
    }
    foreach ($fbRec['pages'] as $p) {
        if ((string)$p['id'] === $pageId) {
            $fbRec['selected_page_id']   = (string)$p['id'];
            $fbRec['selected_page_name'] = (string)$p['name'];
            cp_save_token($FB_TOKENS_FILE, $handle, $userEmail, $fbRec);
            echo json_encode(['success' => true, 'selected_page_id' => $p['id'], 'selected_page_name' => $p['name']]);
            exit;
        }
    }
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Selected Facebook Page not found.']);
    exit;
}

if ($action === 'disconnect_facebook') {
    cp_delete_token($FB_TOKENS_FILE, $handle, $userEmail);
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'disconnect_youtube') {
    cp_delete_token($YT_TOKENS_FILE, $handle, $userEmail);
    echo json_encode(['success' => true]);
    exit;
}

// ------------------------------------------------------------------
// 3. CHUNKED VIDEO UPLOAD (Bypasses shared-hosting body size limits)
// ------------------------------------------------------------------
if ($action === 'upload_video_chunk') {
    $uploadId   = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($body['upload_id'] ?? ''));
    $chunkIdx   = (int)($body['chunk_index'] ?? 0);
    $totalChunk = max(1, (int)($body['total_chunks'] ?? 1));
    $ext        = strtolower(preg_replace('/[^a-z0-9]/i', '', (string)($body['ext'] ?? 'mp4')));
    if (!in_array($ext, ['mp4', 'mov', 'webm'], true)) $ext = 'mp4';

    $b64 = (string)($body['data'] ?? '');
    if ($uploadId === '' || $b64 === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing upload_id or video chunk data.']);
        exit;
    }

    $bytes = base64_decode($b64, true);
    if ($bytes === false) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid base64 video chunk.']);
        exit;
    }

    if (!is_dir($MEDIA_DIR)) {
        @mkdir($MEDIA_DIR, 0755, true);
    }

    $partPath = $MEDIA_DIR . '/cp_' . $uploadId . '.part';
    if ($chunkIdx === 0 && file_exists($partPath)) {
        @unlink($partPath);
    }

    $existingSize = file_exists($partPath) ? filesize($partPath) : 0;
    if (($existingSize + strlen($bytes)) > 200 * 1024 * 1024) {
        @unlink($partPath);
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Video exceeds 200MB upload limit.']);
        exit;
    }

    if (@file_put_contents($partPath, $bytes, FILE_APPEND | LOCK_EX) === false) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed writing video chunk to hosting storage.']);
        exit;
    }

    if ($chunkIdx + 1 >= $totalChunk) {
        $finalName = 'cp_' . $uploadId . '.' . $ext;
        $finalPath = $MEDIA_DIR . '/' . $finalName;
        if (!@rename($partPath, $finalPath)) {
            @copy($partPath, $finalPath);
            @unlink($partPath);
        }
        $totalBytes = file_exists($finalPath) ? filesize($finalPath) : 0;
        echo json_encode([
            'success'    => true,
            'completed'  => true,
            'file'       => $finalName,
            'size_bytes' => $totalBytes,
            'url'        => 'https://wovzo.com/collab/cross_post_api.php?action=video_media&file=' . $finalName,
        ]);
        exit;
    }

    echo json_encode([
        'success'     => true,
        'completed'   => false,
        'chunk_index' => $chunkIdx,
    ]);
    exit;
}

// ------------------------------------------------------------------
// 4. PUBLISH TO INSTAGRAM + FACEBOOK PAGE + YOUTUBE IN ONE SHOT
// ------------------------------------------------------------------
function resolve_local_video_path(string $videoUrl, string $mediaDir): string {
    if (preg_match('/file=(cp_[a-zA-Z0-9_-]+\.(mp4|mov|webm))/', $videoUrl, $m)) {
        $candidate = $mediaDir . '/' . basename($m[1]);
        if (file_exists($candidate) && is_readable($candidate)) {
            return $candidate;
        }
    }
    return '';
}

function ig_complete_publish(string $igUserId, string $tok, string $creationId, string $pinnedComment): array {
    $pubRes = cp_http_post_form("https://graph.instagram.com/v21.0/{$igUserId}/media_publish", [
        'creation_id'  => $creationId,
        'access_token' => $tok,
    ]);
    if (($pubRes['code'] < 200 || $pubRes['code'] >= 300 || empty($pubRes['body']['id']))
        && stripos((string)($pubRes['body']['error']['message'] ?? ''), 'not available') !== false) {
        sleep(3);
        $pubRes = cp_http_post_form("https://graph.instagram.com/v21.0/{$igUserId}/media_publish", [
            'creation_id'  => $creationId,
            'access_token' => $tok,
        ]);
    }
    if ($pubRes['code'] < 200 || $pubRes['code'] >= 300 || empty($pubRes['body']['id'])) {
        return ['success' => false, 'error' => $pubRes['body']['error']['message'] ?? 'Failed publishing Reel to Instagram.'];
    }

    $igMediaId = (string)$pubRes['body']['id'];
    $infoRes   = cp_http_get("https://graph.instagram.com/v21.0/{$igMediaId}?fields=permalink&access_token=" . urlencode($tok));
    $permalink = (string)($infoRes['body']['permalink'] ?? '');

    if ($pinnedComment !== '') {
        cp_http_post_form("https://graph.instagram.com/v21.0/{$igMediaId}/comments", [
            'message'      => $pinnedComment,
            'access_token' => $tok,
        ]);
    }

    return [
        'success'   => true,
        'media_id'  => $igMediaId,
        'permalink' => $permalink,
    ];
}

function publish_to_instagram(array $igRec, string $videoUrl, string $caption, string $pinnedComment): array {
    if (empty($igRec['access_token']) || empty($igRec['ig_user_id'])) {
        return ['success' => false, 'error' => 'Instagram not connected. Connect Instagram in Creator Studio first.'];
    }
    $igUserId = (string)$igRec['ig_user_id'];
    $tok      = (string)$igRec['access_token'];

    $createRes = cp_http_post_form("https://graph.instagram.com/v21.0/{$igUserId}/media", [
        'media_type'   => 'REELS',
        'video_url'    => $videoUrl,
        'caption'      => $caption,
        'access_token' => $tok,
    ]);
    if ($createRes['code'] < 200 || $createRes['code'] >= 300 || empty($createRes['body']['id'])) {
        return ['success' => false, 'error' => $createRes['body']['error']['message'] ?? 'Meta rejected Instagram Reel container.'];
    }

    $creationId = (string)$createRes['body']['id'];
    $ready = false;
    $lastSc = '';
    for ($i = 0; $i < 5; $i++) {
        sleep(2);
        $statusRes = cp_http_get("https://graph.instagram.com/v21.0/{$creationId}?fields=status_code,status&access_token=" . urlencode($tok));
        $lastSc = strtoupper((string)($statusRes['body']['status_code'] ?? ''));
        if ($lastSc === 'FINISHED' || $lastSc === 'PUBLISHED') {
            $ready = true;
            break;
        }
        if ($lastSc === 'ERROR' || $lastSc === 'EXPIRED') {
            return ['success' => false, 'error' => 'Instagram video processing failed: ' . ($statusRes['body']['status'] ?? $lastSc), 'details' => $statusRes['body']];
        }
    }

    if (!$ready) {
        return [
            'success'     => false,
            'pending'     => true,
            'creation_id' => $creationId,
            'status_code' => $lastSc ?: 'IN_PROGRESS',
            'error'       => 'Instagram is still processing video (' . ($lastSc ?: 'IN_PROGRESS') . '). Continuing...',
        ];
    }

    return ig_complete_publish($igUserId, $tok, $creationId, $pinnedComment);
}

function publish_to_facebook_page(?array $fbRec, string $videoUrl, string $localPath, string $title, string $caption, string $postType): array {
    if (!$fbRec || empty($fbRec['pages'])) {
        return ['success' => false, 'error' => 'Facebook Page not connected. Tap Connect Facebook Page first.'];
    }
    $selId = (string)($fbRec['selected_page_id'] ?? $fbRec['pages'][0]['id']);
    $page  = $fbRec['pages'][0];
    foreach ($fbRec['pages'] as $p) {
        if ((string)$p['id'] === $selId) {
            $page = $p;
            break;
        }
    }

    $pageId    = (string)$page['id'];
    $pageToken = (string)$page['access_token'];
    $pageName  = (string)$page['name'];

    // Prefer 3-phase Facebook Page Reels API when mode is 'reel'
    if ($postType === 'reel') {
        $startRes = cp_http_post_form("https://graph.facebook.com/v21.0/{$pageId}/video_reels", [
            'upload_phase' => 'start',
            'access_token' => $pageToken,
        ]);

        if (!empty($startRes['body']['video_id'])) {
            $videoId   = (string)$startRes['body']['video_id'];
            $uploadUrl = (string)($startRes['body']['upload_url'] ?? "https://rupload.facebook.com/video-upload/v21.0/{$videoId}");

            // Phase 2: Transfer binary stream (preferred when hosted locally) OR remote file_url
            $ch = curl_init($uploadUrl);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 120);

            if ($localPath !== '' && file_exists($localPath)) {
                $size = filesize($localPath);
                $fp = fopen($localPath, 'rb');
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    "Authorization: OAuth {$pageToken}",
                    "offset: 0",
                    "file_size: {$size}",
                    "Content-Type: application/octet-stream",
                ]);
                curl_setopt($ch, CURLOPT_INFILE, $fp);
                curl_setopt($ch, CURLOPT_INFILESIZE, $size);
                curl_setopt($ch, CURLOPT_UPLOAD, true);
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
                $upRaw  = curl_exec($ch);
                $upCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if ($fp) fclose($fp);
            } else {
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    "Authorization: OAuth {$pageToken}",
                    "file_url: {$videoUrl}",
                ]);
                $upRaw  = curl_exec($ch);
                $upCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
            }

            $upBody = json_decode((string)$upRaw, true) ?: [];
            if ($upCode >= 200 && $upCode < 300 && empty($upBody['error'])) {
                $finishRes = cp_http_post_form("https://graph.facebook.com/v21.0/{$pageId}/video_reels", [
                    'upload_phase' => 'finish',
                    'video_id'     => $videoId,
                    'video_state'  => 'PUBLISHED',
                    'description'  => $caption !== '' ? $caption : $title,
                    'title'        => $title,
                    'access_token' => $pageToken,
                ]);
                if ($finishRes['code'] >= 200 && $finishRes['code'] < 300 && !empty($finishRes['body']['success'])) {
                    return [
                        'success'   => true,
                        'video_id'  => $videoId,
                        'page_name' => $pageName,
                        'permalink' => "https://www.facebook.com/reel/{$videoId}",
                    ];
                }
            }
        }
    }

    // Standard Facebook Page Video publish (works for landscape, >90s videos, or fallback)
    $fbFields = [
        'title'        => $title !== '' ? $title : 'Video Post',
        'description'  => $caption,
        'access_token' => $pageToken,
    ];
    if ($localPath !== '' && file_exists($localPath)) {
        $ch = curl_init("https://graph-video.facebook.com/v21.0/{$pageId}/videos");
        curl_setopt($ch, CURLOPT_POST, true);
        $fbFields['source'] = new CURLFile($localPath, 'video/mp4', basename($localPath));
        curl_setopt($ch, CURLOPT_POSTFIELDS, $fbFields);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 120);
        $raw  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $resBody = json_decode((string)$raw, true) ?: [];
    } else {
        $fbFields['file_url'] = $videoUrl;
        $res = cp_http_post_form("https://graph-video.facebook.com/v21.0/{$pageId}/videos", $fbFields);
        $code = $res['code'];
        $resBody = $res['body'];
    }

    if ($code >= 200 && $code < 300 && !empty($resBody['id'])) {
        $vid = (string)$resBody['id'];
        return [
            'success'   => true,
            'video_id'  => $vid,
            'page_name' => $pageName,
            'permalink' => "https://www.facebook.com/{$pageId}/videos/{$vid}",
        ];
    }

    return [
        'success' => false,
        'error'   => $resBody['error']['message'] ?? 'Facebook Graph API rejected the Page video upload.',
    ];
}

function publish_to_youtube(?array $ytRec, string $videoUrl, string $localPath, string $title, string $description, array $tags, string $privacy): array {
    if (!$ytRec || empty($ytRec['access_token'])) {
        return ['success' => false, 'error' => 'YouTube Channel not connected. Tap Connect YouTube first.'];
    }

    $tempDownloaded = '';
    $fileToUpload = $localPath;
    if ($fileToUpload === '' || !file_exists($fileToUpload)) {
        $tmp = tempnam(sys_get_temp_dir(), 'wovzo_yt_');
        if ($tmp === false) {
            return ['success' => false, 'error' => 'Could not allocate temporary storage for YouTube upload.'];
        }
        $fpOut = fopen($tmp, 'wb');
        $chDl = curl_init($videoUrl);
        curl_setopt($chDl, CURLOPT_FILE, $fpOut);
        curl_setopt($chDl, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($chDl, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($chDl, CURLOPT_TIMEOUT, 90);
        curl_exec($chDl);
        $dlCode = (int)curl_getinfo($chDl, CURLINFO_HTTP_CODE);
        curl_close($chDl);
        fclose($fpOut);

        if ($dlCode < 200 || $dlCode >= 300 || !file_exists($tmp) || filesize($tmp) < 1000) {
            @unlink($tmp);
            return ['success' => false, 'error' => 'Failed fetching public video URL for YouTube upload (HTTP ' . $dlCode . ').'];
        }
        $tempDownloaded = $tmp;
        $fileToUpload   = $tmp;
    }

    $fileSize = filesize($fileToUpload);
    $ext      = strtolower(pathinfo($fileToUpload, PATHINFO_EXTENSION));
    $mime     = $ext === 'mov' ? 'video/quicktime' : ($ext === 'webm' ? 'video/webm' : 'video/mp4');
    $safePriv = in_array($privacy, ['public', 'unlisted', 'private'], true) ? $privacy : 'public';

    $meta = [
        'snippet' => [
            'title'       => mb_substr($title !== '' ? $title : 'Wovzo Creator Video #Shorts', 0, 100),
            'description' => $description !== '' ? $description : $title,
            'tags'        => array_values(array_slice(array_filter(array_map('trim', $tags)), 0, 15)),
            'categoryId'  => '22',
        ],
        'status' => [
            'privacyStatus' => $safePriv,
        ],
    ];
    $metaJson = json_encode($meta);

    // Step 1: Initialize YouTube Resumable Upload Session
    $respHeaders = [];
    $chInit = curl_init('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status');
    curl_setopt($chInit, CURLOPT_POST, true);
    curl_setopt($chInit, CURLOPT_POSTFIELDS, $metaJson);
    curl_setopt($chInit, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($chInit, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($chInit, CURLOPT_TIMEOUT, 25);
    curl_setopt($chInit, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $ytRec['access_token'],
        'Content-Type: application/json; charset=UTF-8',
        'Content-Length: ' . strlen($metaJson),
        'X-Upload-Content-Type: ' . $mime,
        'X-Upload-Content-Length: ' . $fileSize,
    ]);
    curl_setopt($chInit, CURLOPT_HEADERFUNCTION, function($curl, $header) use (&$respHeaders) {
        $parts = explode(':', $header, 2);
        if (count($parts) === 2) {
            $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
        }
        return strlen($header);
    });
    $initRaw  = curl_exec($chInit);
    $initCode = (int)curl_getinfo($chInit, CURLINFO_HTTP_CODE);
    curl_close($chInit);

    $uploadSessionUrl = $respHeaders['location'] ?? '';
    if (($initCode !== 200 && $initCode !== 201) || $uploadSessionUrl === '') {
        if ($tempDownloaded !== '') @unlink($tempDownloaded);
        $errData = json_decode((string)$initRaw, true) ?: [];
        return [
            'success' => false,
            'error'   => $errData['error']['message'] ?? "YouTube init upload failed (HTTP {$initCode}).",
        ];
    }

    // Step 2: Stream Video Bytes via PUT
    $fpIn = fopen($fileToUpload, 'rb');
    $chPut = curl_init($uploadSessionUrl);
    curl_setopt($chPut, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($chPut, CURLOPT_CUSTOMREQUEST, 'PUT');
    curl_setopt($chPut, CURLOPT_INFILE, $fpIn);
    curl_setopt($chPut, CURLOPT_INFILESIZE, $fileSize);
    curl_setopt($chPut, CURLOPT_UPLOAD, true);
    curl_setopt($chPut, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($chPut, CURLOPT_TIMEOUT, 150);
    curl_setopt($chPut, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $ytRec['access_token'],
        'Content-Type: ' . $mime,
        'Content-Length: ' . $fileSize,
    ]);
    $putRaw  = curl_exec($chPut);
    $putCode = (int)curl_getinfo($chPut, CURLINFO_HTTP_CODE);
    $putErr  = curl_error($chPut);
    curl_close($chPut);
    if ($fpIn) fclose($fpIn);
    if ($tempDownloaded !== '') @unlink($tempDownloaded);

    $putBody = json_decode((string)$putRaw, true) ?: [];
    if (($putCode === 200 || $putCode === 201) && !empty($putBody['id'])) {
        $ytId = (string)$putBody['id'];
        return [
            'success'       => true,
            'video_id'      => $ytId,
            'channel_title' => $ytRec['channel_title'] ?? '',
            'privacy'       => $safePriv,
            'permalink'     => "https://youtu.be/{$ytId}",
        ];
    }

    return [
        'success' => false,
        'error'   => $putBody['error']['message'] ?? ($putErr !== '' ? $putErr : "YouTube upload failed (HTTP {$putCode})."),
    ];
}

if ($action === 'cross_publish') {
    $title         = trim((string)($body['title'] ?? ''));
    $caption       = trim((string)($body['caption'] ?? ''));
    $videoUrl      = trim((string)($body['video_url'] ?? ''));
    $pinnedComment = trim((string)($body['ig_pinned_comment'] ?? ''));
    $ytPrivacy     = strtolower(trim((string)($body['yt_privacy'] ?? 'public')));
    $fbPostType    = strtolower(trim((string)($body['fb_post_type'] ?? 'reel')));
    $rawTags       = $body['tags'] ?? [];
    $tags          = is_array($rawTags) ? $rawTags : explode(',', (string)$rawTags);
    $targets       = is_array($body['targets'] ?? null) ? array_map('strtolower', $body['targets']) : [];

    if ($videoUrl === '' || !preg_match('#^https?://#i', $videoUrl)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Upload a video from gallery or provide a valid public HTTPS .mp4 URL.']);
        exit;
    }
    if (empty($targets)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Select at least one platform (Instagram, Facebook, or YouTube).']);
        exit;
    }

    $localPath = resolve_local_video_path($videoUrl, $MEDIA_DIR);
    $results   = [];
    $anySuccess = false;

    if (in_array('instagram', $targets, true)) {
        $igTokens = cp_read_json($IG_TOKENS_FILE);
        $igRec    = ($handle !== '' && !empty($igTokens[$handle])) ? $igTokens[$handle] : [];
        $igCaption = $caption !== '' ? $caption : $title;
        $r = publish_to_instagram($igRec, $videoUrl, $igCaption, $pinnedComment);
        $results['instagram'] = $r;
        if (!empty($r['success'])) $anySuccess = true;
    }

    if (in_array('facebook', $targets, true)) {
        $fbRec = cp_find_token(cp_read_json($FB_TOKENS_FILE), $handle, $userEmail);
        $r = publish_to_facebook_page($fbRec, $videoUrl, $localPath, $title, $caption, $fbPostType);
        $results['facebook'] = $r;
        if (!empty($r['success'])) $anySuccess = true;
    }

    if (in_array('youtube', $targets, true)) {
        $ytRec = ensure_fresh_yt_token($YT_TOKENS_FILE, cp_find_token(cp_read_json($YT_TOKENS_FILE), $handle, $userEmail), $cfg, $handle, $userEmail);
        $ytDesc = $caption !== '' ? $caption : $title;
        $r = publish_to_youtube($ytRec, $videoUrl, $localPath, $title, $ytDesc, $tags, $ytPrivacy);
        $results['youtube'] = $r;
        if (!empty($r['success'])) $anySuccess = true;
    }

    $entry = [
        'id'         => 'cp_' . round(microtime(true) * 1000),
        'handle'     => $handle,
        'user_email' => $userEmail,
        'title'      => $title !== '' ? $title : 'Cross-Post Video',
        'caption'    => $caption,
        'video_url'  => $videoUrl,
        'targets'    => array_values($targets),
        'results'    => $results,
        'created_at' => date('c'),
    ];

    $history = cp_read_json($HISTORY_FILE);
    array_unshift($history, $entry);
    if (count($history) > 100) {
        $history = array_slice($history, 0, 100);
    }
    cp_write_json($HISTORY_FILE, $history);

    echo json_encode([
        'success' => $anySuccess,
        'post'    => $entry,
        'results' => $results,
    ]);
    exit;
}

if ($action === 'poll_ig_publish') {
    $creationId    = trim((string)($body['creation_id'] ?? ($_GET['creation_id'] ?? '')));
    $pinnedComment = trim((string)($body['ig_pinned_comment'] ?? ''));
    if ($creationId === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing creation_id']);
        exit;
    }
    $igTokens = cp_read_json($IG_TOKENS_FILE);
    $igRec    = ($handle !== '' && !empty($igTokens[$handle])) ? $igTokens[$handle] : [];
    if (empty($igRec['access_token']) || empty($igRec['ig_user_id'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Instagram not connected.']);
        exit;
    }
    $igUserId = (string)$igRec['ig_user_id'];
    $tok      = (string)$igRec['access_token'];
    $statusRes = cp_http_get("https://graph.instagram.com/v21.0/{$creationId}?fields=status_code,status&access_token=" . urlencode($tok));
    $sc = strtoupper((string)($statusRes['body']['status_code'] ?? ''));
    if ($sc === 'ERROR' || $sc === 'EXPIRED') {
        echo json_encode(['success' => false, 'pending' => false, 'status_code' => $sc, 'error' => 'Instagram video processing failed: ' . ($statusRes['body']['status'] ?? $sc), 'details' => $statusRes['body']]);
        exit;
    }
    if ($sc !== 'FINISHED' && $sc !== 'PUBLISHED') {
        echo json_encode(['success' => false, 'pending' => true, 'status_code' => $sc ?: 'IN_PROGRESS', 'details' => $statusRes['body']]);
        exit;
    }
    $res = ig_complete_publish($igUserId, $tok, $creationId, $pinnedComment);
    echo json_encode($res);
    exit;
}

if ($action === 'get_cross_posts') {
    $history = cp_read_json($HISTORY_FILE);
    $filtered = array_values(array_filter($history, function($row) use ($handle, $userEmail) {
        if ($handle !== '' && strtolower((string)($row['handle'] ?? '')) === $handle) return true;
        if ($userEmail !== '' && strtolower((string)($row['user_email'] ?? '')) === $userEmail) return true;
        return ($handle === '' && $userEmail === '');
    }));
    echo json_encode(['success' => true, 'posts' => $filtered]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'error' => 'Unknown action: ' . $action]);
