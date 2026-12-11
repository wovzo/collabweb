<?php
/**
 * Wovzo Collab - Real Meta Graph API Instagram Automation & Reels Backend
 * Zero mock/demo data. Connects directly to Meta Instagram Graph API v21.0:
 * - OAuth long-lived token lookup (.ig_tokens.json)
 * - Live Instagram Reels sync (GET /me/media)
 * - Real Reel container upload, publish & first comment (POST /{ig-user-id}/media & media_publish)
 * - Real Meta Webhooks comment listener -> Auto Comment Reply + Private Reply DM (comment_id)
 * - Persistent keyword rules & real delivery logs (.instagram_automations.json, .instagram_automation_logs.json)
 */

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

$DATA_DIR          = __DIR__;
$AUTOMATIONS_FILE  = $DATA_DIR . '/.instagram_automations.json';
$LOGS_FILE         = $DATA_DIR . '/.instagram_automation_logs.json';
$REELS_FILE        = $DATA_DIR . '/.instagram_scheduled_reels.json';
$TOKENS_FILE       = $DATA_DIR . '/.ig_tokens.json';

function is_legacy_demo_record($item) {
    if (!is_array($item)) return false;
    $id = (string)($item['id'] ?? '');
    $handle = strtolower((string)($item['handle'] ?? ''));
    $thumb = (string)($item['thumbnail_url'] ?? '');
    $caption = (string)($item['caption'] ?? '');
    $commenter = strtolower((string)($item['commenter_username'] ?? ''));
    $dmTemplate = (string)($item['dm_template'] ?? '');
    $source = strtolower((string)($item['source'] ?? ''));

    if ($source === 'demo') return true;
    if (in_array($id, ['auto_1', 'auto_2', 'auto_3'], true) && (strpos($dmTemplate, 'asraftalk') !== false || $handle === 'asraftalk')) {
        return true;
    }
    if (in_array($id, ['reel_1', 'reel_2', 'reel_3', 'reel_4'], true) && (strpos($thumb, 'images.unsplash.com') !== false || strpos($caption, 'DCXYZ123') !== false || strpos($caption, 'DCGLOW99') !== false || strpos($caption, 'DCBOAT55') !== false)) {
        return true;
    }
    if (in_array($id, ['log_1', 'log_2', 'log_3', 'log_4'], true) && in_array($commenter, ['sneha_styles', 'karthik_vlog', 'priya.sharma99', 'urban_fitwear'], true)) {
        return true;
    }
    return false;
}

function read_json($path) {
    if (file_exists($path)) {
        $content = @file_get_contents($path);
        if ($content) {
            $decoded = json_decode($content, true);
            if (is_array($decoded)) {
                $isAssoc = array_keys($decoded) !== range(0, count($decoded) - 1);
                if (!$isAssoc && !empty($decoded)) {
                    $cleaned = array_values(array_filter($decoded, function($item) {
                        return !is_legacy_demo_record($item);
                    }));
                    if (count($cleaned) !== count($decoded)) {
                        write_json($path, $cleaned);
                    }
                    return $cleaned;
                }
                return $decoded;
            }
        }
    }
    return [];
}

function write_json($path, $data) {
    return @file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
}

function ig_http_get($url, $headers = []) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return ['code' => $code, 'body' => json_decode($res, true) ?: [], 'raw' => $res, 'error' => $err];
}

function ig_http_post_form($url, $fields) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return ['code' => $code, 'body' => json_decode($res, true) ?: [], 'raw' => $res, 'error' => $err];
}

function ig_http_post_json($url, $payload, $extraHeaders = []) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    $headers = array_merge(['Content-Type: application/json'], $extraHeaders);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return ['code' => $code, 'body' => json_decode($res, true) ?: [], 'raw' => $res, 'error' => $err];
}

function find_token_for_media($tokensFile, $rules, $mediaId) {
    if (empty($mediaId)) return null;
    $tokens = read_json($tokensFile);
    foreach ($rules as $r) {
        if (($r['target_media_id'] ?? '') === $mediaId && !empty($r['handle'])) {
            $h = strtolower($r['handle']);
            if (!empty($tokens[$h])) return $tokens[$h];
        }
    }
    return null;
}

function maybe_upgrade_ig_token($tokensFile, $tokenRec) {
    if (empty($tokenRec['access_token']) || empty($tokenRec['handle'])) return $tokenRec;
    $expTs = !empty($tokenRec['expires_at']) ? strtotime($tokenRec['expires_at']) : 0;
    // Upgrade short-lived tokens (< 24h left) to 60-day long-lived token & ensure webhook subscription
    if ($expTs > 0 && ($expTs - time()) < 86400) {
        $exResp = ig_http_get("https://graph.instagram.com/access_token?" . http_build_query([
            'grant_type'    => 'ig_exchange_token',
            'client_secret' => '74b2d417e51cc05df3f0de3a6a594d3d',
            'access_token'  => $tokenRec['access_token'],
        ]));
        $newTok = $exResp['body']['access_token'] ?? $tokenRec['access_token'];
        $expIn  = (int)($exResp['body']['expires_in'] ?? 0);
        if (!empty($exResp['body']['access_token']) && $expIn > 86400) {
            $meResp = ig_http_get("https://graph.instagram.com/v21.0/me?fields=id,user_id,username", ['Authorization: Bearer ' . $newTok]);
            $tokens = read_json($tokensFile);
            $h = strtolower($tokenRec['handle']);
            $updated = [
                'handle'       => $h,
                'ig_user_id'   => (string)($meResp['body']['user_id'] ?? $tokenRec['ig_user_id'] ?? ''),
                'access_token' => $newTok,
                'expires_at'   => date('c', time() + $expIn),
                'connected_at' => $tokenRec['connected_at'] ?? date('c'),
            ];
            $tokens[$h] = $updated;
            if (!empty($updated['ig_user_id'])) $tokens['id:' . $updated['ig_user_id']] = $updated;
            if (!empty($meResp['body']['id'])) $tokens['id:' . $meResp['body']['id']] = $updated;
            write_json($tokensFile, $tokens);

            ig_http_post_form("https://graph.instagram.com/v21.0/me/subscribed_apps", [
                'subscribed_fields' => 'comments,messages',
                'access_token'      => $newTok,
            ]);
            return $updated;
        }
    }
    return $tokenRec;
}

function process_instagram_comment(&$rules, &$logs, $tokenRec, $acctHandle, $igUserId, $mediaId, $commentId, $commentText, $commenter, $sourceTag = 'meta_webhook_live', $mediaMeta = []) {
    if (empty($commentId) || empty($commentText)) return false;

    // Prevent processing the creator's own reply
    if (!empty($acctHandle) && !empty($commenter) && strtolower($commenter) === strtolower($acctHandle)) {
        return false;
    }

    // Deduplicate by comment_id so we never double-reply/double-DM
    foreach ($logs as $existing) {
        if ((string)($existing['comment_id'] ?? '') === (string)$commentId) {
            return false;
        }
    }

    $accessToken = $tokenRec['access_token'] ?? '';
    $resolvedMediaTs = !empty($mediaMeta['timestamp']) ? strtotime((string)$mediaMeta['timestamp']) : 0;

    // Prioritize: Specific Reel > Next Post/Reel > Any Post/Reel
    $specificCandidates = [];
    $nextCandidates = [];
    $anyCandidates = [];
    foreach ($rules as $idx => $r) {
        if (empty($r['is_active'])) continue;
        if (!empty($acctHandle) && strtolower($r['handle'] ?? '') !== strtolower($acctHandle)) continue;
        $rm = (string)($r['target_media_id'] ?? 'ALL');
        if (!empty($mediaId) && $rm === $mediaId) {
            $specificCandidates[] = $idx;
        } elseif ($rm === 'NEXT' && !empty($mediaId)) {
            $baselineId = (string)($r['baseline_latest_media_id'] ?? '');
            if ($baselineId !== '' && $baselineId === $mediaId) {
                continue;
            }
            if ($resolvedMediaTs === 0 && !empty($accessToken)) {
                $mInfo = ig_http_get("https://graph.instagram.com/v21.0/{$mediaId}?fields=id,timestamp,caption,thumbnail_url,media_url", ['Authorization: Bearer ' . $accessToken]);
                if (!empty($mInfo['body']['timestamp'])) {
                    $resolvedMediaTs = strtotime((string)$mInfo['body']['timestamp']);
                    $mediaMeta = array_merge($mediaMeta, $mInfo['body']);
                }
            }
            $ruleCreatedTs = !empty($r['created_at']) ? strtotime((string)$r['created_at']) : 0;
            if ($resolvedMediaTs > 0 && $ruleCreatedTs > 0 && $resolvedMediaTs < ($ruleCreatedTs - 15)) {
                continue;
            }
            $nextCandidates[] = $idx;
        } elseif ($rm === 'ALL') {
            $anyCandidates[] = $idx;
        }
    }
    $candidates = array_merge($specificCandidates, $nextCandidates, $anyCandidates);

    $matchedIdx = null;
    $matchedKw = '';
    foreach ($candidates as $idx) {
        // Check excluded keywords first
        $excluded = $rules[$idx]['excluded_keywords'] ?? [];
        $isExcluded = false;
        foreach ((array)$excluded as $exKw) {
            $cleanEx = trim((string)$exKw);
            if ($cleanEx !== '' && stripos($commentText, $cleanEx) !== false) {
                $isExcluded = true;
                break;
            }
        }
        if ($isExcluded) continue;

        $mode = $rules[$idx]['match_mode'] ?? 'contains';
        if ($mode === 'any') {
            $matchedIdx = $idx;
            $matchedKw = 'ANY_COMMENT';
            break;
        }
        foreach (($rules[$idx]['keywords'] ?? []) as $kw) {
            $cleanKw = strtoupper(trim((string)$kw));
            if ($cleanKw === '') continue;
            $hit = ($mode === 'exact')
                ? (strtoupper($commentText) === $cleanKw)
                : (stripos($commentText, $cleanKw) !== false);
            if ($hit) {
                $matchedIdx = $idx;
                $matchedKw = $cleanKw;
                break 2;
            }
        }
    }

    if ($matchedIdx === null) return false;

    $matchedRule = &$rules[$matchedIdx];
    // Lock "Next Post/Reel" rule onto this newly detected Post/Reel once triggered
    if (($matchedRule['target_media_id'] ?? '') === 'NEXT' && !empty($mediaId)) {
        $matchedRule['target_media_id'] = $mediaId;
        $matchedRule['target_mode'] = 'next_bound';
        if (!empty($mediaMeta['caption'])) {
            $cap = trim((string)$mediaMeta['caption']);
            $firstLine = trim(explode("\n", $cap)[0]);
            if (mb_strlen($firstLine) > 65) $firstLine = mb_substr($firstLine, 0, 62) . '...';
            if ($firstLine !== '') $matchedRule['target_reel_title'] = $firstLine;
        } else {
            $matchedRule['target_reel_title'] = 'Next Post (Bound)';
        }
        if (!empty($mediaMeta['thumbnail_url']) || !empty($mediaMeta['media_url'])) {
            $matchedRule['target_reel_thumbnail'] = $mediaMeta['thumbnail_url'] ?? $mediaMeta['media_url'] ?? '';
        }
    }
    $replies = !empty($matchedRule['public_reply_templates'])
        ? $matchedRule['public_reply_templates']
        : ['Sent you the link via DM!'];
    $chosenReply = $replies[array_rand($replies)];
    $publicReply = str_ireplace('{username}', $commenter ? "@$commenter" : '', $chosenReply);

    $dmText = str_ireplace('{username}', $commenter ? "@$commenter" : 'there', $matchedRule['dm_template'] ?? '');
    $affLink = trim((string)($matchedRule['affiliate_link'] ?? ''));
    $coupon  = trim((string)($matchedRule['coupon_code'] ?? ''));
    if ($affLink !== '' && stripos($dmText, $affLink) === false) {
        $dmText = trim($dmText) . "\n" . $affLink;
    }
    if ($coupon !== '' && stripos($dmText, $coupon) === false) {
        $dmText = trim($dmText) . "\nCode: " . $coupon;
    }
    $dmText = trim($dmText);

    $autoReplyEnabled = !isset($matchedRule['auto_reply_enabled']) || !empty($matchedRule['auto_reply_enabled']);
    $accessToken = $tokenRec['access_token'] ?? '';
    $replyStatus = $autoReplyEnabled ? 'no_token' : 'skipped';
    $dmStatus    = 'no_token';

    if (!empty($accessToken)) {
        // 1. Real Public Comment Reply via Meta Graph API (when Auto-Reply is enabled)
        if ($autoReplyEnabled) {
            $repRes = ig_http_post_form(
                "https://graph.instagram.com/v21.0/{$commentId}/replies",
                ['message' => $publicReply, 'access_token' => $accessToken]
            );
            $replyStatus = ($repRes['code'] >= 200 && $repRes['code'] < 300)
                ? 'sent'
                : ('failed_' . $repRes['code'] . ': ' . ($repRes['body']['error']['message'] ?? ''));
        }

        // 2. Real Private Reply DM triggered by comment_id via Meta Messaging API
        if (!empty($dmText)) {
            $dmPayload = [
                'recipient' => ['comment_id' => $commentId],
                'message'   => ['text' => $dmText],
            ];
            $dmRes = ig_http_post_json(
                "https://graph.instagram.com/v21.0/me/messages",
                $dmPayload,
                ['Authorization: Bearer ' . $accessToken]
            );
            if (($dmRes['code'] < 200 || $dmRes['code'] >= 300) && !empty($igUserId)) {
                $dmRes = ig_http_post_json(
                    "https://graph.instagram.com/v21.0/{$igUserId}/messages?access_token=" . urlencode($accessToken),
                    $dmPayload
                );
            }
            $dmStatus = ($dmRes['code'] >= 200 && $dmRes['code'] < 300)
                ? 'delivered'
                : ('failed_' . $dmRes['code'] . ': ' . ($dmRes['body']['error']['message'] ?? ''));
        }
    }

    if ($replyStatus === 'sent') {
        $matchedRule['total_replies'] = ($matchedRule['total_replies'] ?? 0) + 1;
    }
    if ($dmStatus === 'delivered') {
        $matchedRule['total_dms'] = ($matchedRule['total_dms'] ?? 0) + 1;
    }

    array_unshift($logs, [
        'id'                 => 'log_live_' . round(microtime(true) * 1000) . '_' . mt_rand(100, 999),
        'handle'             => $acctHandle,
        'media_id'           => $mediaId,
        'comment_id'         => $commentId,
        'commenter_username' => $commenter ?: 'instagram_user',
        'comment_text'       => $commentText,
        'matched_keyword'    => $matchedKw,
        'rule_name'          => $matchedRule['name'] ?? 'Auto-DM',
        'public_reply'       => $publicReply,
        'dm_text'            => $dmText,
        'reply_status'       => $replyStatus,
        'status'             => $dmStatus,
        'source'             => $sourceTag,
        'created_at'         => date('c'),
    ]);

    return true;
}

function get_ig_token_record($tokensFile, $handle, $igUserId = '') {
    $tokens = read_json($tokensFile);
    if (!empty($handle) && isset($tokens[$handle])) {
        return $tokens[$handle];
    }
    if (!empty($igUserId) && isset($tokens['id:' . $igUserId])) {
        return $tokens['id:' . $igUserId];
    }
    return null;
}

$raw_input = file_get_contents('php://input');
$body = json_decode($raw_input, true) ?: [];
$action = $_GET['action'] ?? $body['action'] ?? '';
$handle = strtolower(ltrim(trim($_GET['handle'] ?? $body['handle'] ?? ''), '@'));

// ------------------------------------------------------------------
// 0. CORS-SAFE INSTAGRAM THUMBNAIL PROXY (For Flutter Web Canvas/IMG)
// ------------------------------------------------------------------
if ($action === 'thumb_proxy') {
    $imgUrl = trim((string)($_GET['url'] ?? ''));
    $host = strtolower((string)parse_url($imgUrl, PHP_URL_HOST));
    $allowed = $host && (
        substr($host, -17) === '.cdninstagram.com' ||
        substr($host, -10) === '.fbcdn.net' ||
        $host === 'cdninstagram.com' ||
        $host === 'scontent.cdninstagram.com'
    );
    if (!$allowed) {
        http_response_code(400);
        exit('Invalid image host');
    }
    $ch = curl_init($imgUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $bin = curl_exec($ch);
    $ct = curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: 'image/jpeg';
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code >= 200 && $code < 300 && $bin) {
        header('Content-Type: ' . $ct);
        header('Cross-Origin-Resource-Policy: cross-origin');
        header('Cache-Control: public, max-age=3600');
        echo $bin;
        exit;
    }
    http_response_code(404);
    exit;
}

// ------------------------------------------------------------------
// 0A. META WEBHOOK VERIFICATION CHALLENGE (GET)
// ------------------------------------------------------------------
if (isset($_GET['hub_mode']) && $_GET['hub_mode'] === 'subscribe' && isset($_GET['hub_challenge'])) {
    if (($_GET['hub_verify_token'] ?? '') === 'wovzo_meta_webhook_secret_2026') {
        header('Content-Type: text/plain');
        echo $_GET['hub_challenge'];
        exit;
    }
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

// ------------------------------------------------------------------
// 0B. REAL META WEBHOOK EVENT RECEIVER (POST) -> COMMENT REPLY & DM
// ------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($body['object'] ?? '') === 'instagram' && !empty($body['entry'])) {
    $rules = read_json($AUTOMATIONS_FILE);
    $logs  = read_json($LOGS_FILE);
    $whDebugFile = $DATA_DIR . '/.instagram_webhook_debug.json';
    $whLogs = read_json($whDebugFile);

    foreach ($body['entry'] as $entry) {
        $entryIgId = (string)($entry['id'] ?? '');
        $changes = $entry['changes'] ?? [];
        foreach ($changes as $change) {
            $field = (string)($change['field'] ?? '');
            $val   = $change['value'] ?? [];
            $mediaId = (string)($val['media']['id'] ?? '');
            array_unshift($whLogs, [
                'received_at' => date('c'),
                'entry_id'    => $entryIgId,
                'field'       => $field,
                'media_id'    => $mediaId,
            ]);
            if ($field !== 'comments' && $field !== 'live_comments') continue;
            $commentId   = (string)($val['id'] ?? $val['comment_id'] ?? '');
            $commentText = trim((string)($val['text'] ?? ''));
            $commenter   = (string)($val['from']['username'] ?? $val['username'] ?? '');
            if (empty($commentId) || empty($commentText)) continue;

            // Find token for this IG Business/Creator account
            $tokenRec = get_ig_token_record($TOKENS_FILE, $handle, $entryIgId);
            if (!$tokenRec && !empty($mediaId)) {
                $tokenRec = find_token_for_media($TOKENS_FILE, $rules, $mediaId);
            }
            $acctHandle = strtolower($tokenRec['handle'] ?? $handle);
            $igUserId = (string)($tokenRec['ig_user_id'] ?? $entryIgId);

            process_instagram_comment($rules, $logs, $tokenRec, $acctHandle, $igUserId, $mediaId, $commentId, $commentText, $commenter, 'meta_webhook_live');
        }
    }

    if (count($whLogs) > 20) $whLogs = array_slice($whLogs, 0, 20);
    write_json($whDebugFile, $whLogs);
    if (count($logs) > 200) $logs = array_slice($logs, 0, 200);
    write_json($AUTOMATIONS_FILE, $rules);
    write_json($LOGS_FILE, $logs);

    echo json_encode(['status' => 'EVENT_RECEIVED']);
    exit;
}

$tokenRec = !empty($handle) ? get_ig_token_record($TOKENS_FILE, $handle) : null;
$igConnected = !empty($tokenRec['access_token']);

// ------------------------------------------------------------------
// 0C. DISCONNECT / RESET SAVED IG TOKEN
// ------------------------------------------------------------------
if ($action === 'disconnect_ig') {
    if (!empty($handle)) {
        $tokens = read_json($TOKENS_FILE);
        $oldId = $tokens[$handle]['ig_user_id'] ?? '';
        unset($tokens[$handle]);
        if (!empty($oldId)) {
            unset($tokens['id:' . $oldId]);
        }
        write_json($TOKENS_FILE, $tokens);
    }
    echo json_encode(['success' => true, 'ig_connected' => false]);
    exit;
}

// ------------------------------------------------------------------
// 1. CONNECTION STATUS & AUTOMATION RULES (GET)
// ------------------------------------------------------------------
if ($action === 'get_automations' || ($action === '' && $_SERVER['REQUEST_METHOD'] === 'GET')) {
    $rules = read_json($AUTOMATIONS_FILE);
    $filtered = array_values(array_filter($rules, function($r) use ($handle) {
        if (empty($handle)) return false;
        return strtolower($r['handle'] ?? '') === $handle;
    }));
    echo json_encode([
        'success'      => true,
        'ig_connected' => $igConnected,
        'ig_user_id'   => $tokenRec['ig_user_id'] ?? null,
        'expires_at'   => $tokenRec['expires_at'] ?? null,
        'automations'  => $filtered,
    ]);
    exit;
}

// ------------------------------------------------------------------
// 2. SAVE / UPDATE AUTOMATION RULE
// ------------------------------------------------------------------
if ($action === 'save_automation') {
    if (empty($handle)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Instagram handle required.']);
        exit;
    }

    $rules = read_json($AUTOMATIONS_FILE);
    $ruleId = $body['id'] ?? ('auto_' . round(microtime(true) * 1000));
    $existingIndex = -1;
    foreach ($rules as $idx => $r) {
        if (($r['id'] ?? '') === $ruleId) {
            $existingIndex = $idx;
            break;
        }
    }

    $rawKeywords = $body['keywords'] ?? ['LINK'];
    if (is_string($rawKeywords)) {
        $keywords = array_values(array_filter(array_map('trim', explode(',', strtoupper($rawKeywords)))));
    } else {
        $keywords = array_values(array_filter(array_map('strtoupper', array_map('trim', (array)$rawKeywords))));
    }
    if (empty($keywords)) $keywords = ['LINK'];

    $rawReplies = $body['public_reply_templates'] ?? (!empty($body['public_reply']) ? [$body['public_reply']] : ['Sent you the link via DM!']);
    $publicReplies = is_array($rawReplies) && count($rawReplies) > 0 ? $rawReplies : ['Sent you the link via DM!'];

    $targetMediaId = $body['target_media_id'] ?? 'ALL';
    $targetMode = $body['target_mode'] ?? ($targetMediaId === 'ALL' ? 'any' : ($targetMediaId === 'NEXT' ? 'next' : 'specific'));
    $baselineLatestId = trim((string)($body['baseline_latest_media_id'] ?? ''));
    if ($targetMediaId === 'NEXT' && $baselineLatestId === '' && $igConnected && !empty($tokenRec['access_token'])) {
        $latestResp = ig_http_get("https://graph.instagram.com/v21.0/me/media?fields=id&limit=1", ['Authorization: Bearer ' . $tokenRec['access_token']]);
        if (!empty($latestResp['body']['data'][0]['id'])) {
            $baselineLatestId = (string)$latestResp['body']['data'][0]['id'];
        }
    }

    $rawExcluded = $body['excluded_keywords'] ?? [];
    $excludedKeywords = is_string($rawExcluded)
        ? array_values(array_filter(array_map('trim', explode(',', strtoupper($rawExcluded)))))
        : array_values(array_filter(array_map('strtoupper', array_map('trim', (array)$rawExcluded))));

    $newRule = [
        'id'                       => $ruleId,
        'handle'                   => $handle,
        'name'                     => trim($body['name'] ?? 'Auto-DM Rule'),
        'target_mode'              => $targetMode,
        'target_media_id'          => $targetMediaId,
        'baseline_latest_media_id' => $baselineLatestId,
        'target_reel_title'        => $body['target_reel_title'] ?? ($targetMediaId === 'NEXT' ? 'Next Post/Reel' : 'All Reels & Posts'),
        'target_reel_thumbnail'    => $body['target_reel_thumbnail'] ?? '',
        'keywords'                 => $keywords,
        'excluded_keywords'        => $excludedKeywords,
        'match_mode'               => $body['match_mode'] ?? 'contains',
        'auto_reply_enabled'       => isset($body['auto_reply_enabled']) ? (bool)$body['auto_reply_enabled'] : true,
        'is_active'                => isset($body['is_active']) ? (bool)$body['is_active'] : true,
        'public_reply_templates'   => $publicReplies,
        'dm_template'              => $body['dm_template'] ?? '',
        'affiliate_link'           => $body['affiliate_link'] ?? '',
        'coupon_code'              => $body['coupon_code'] ?? '',
        'total_replies'            => $existingIndex >= 0 ? ($rules[$existingIndex]['total_replies'] ?? 0) : 0,
        'total_dms'                => $existingIndex >= 0 ? ($rules[$existingIndex]['total_dms'] ?? 0) : 0,
        'created_at'               => $existingIndex >= 0 ? ($rules[$existingIndex]['created_at'] ?? date('c')) : date('c'),
        'updated_at'               => date('c'),
    ];

    if ($existingIndex >= 0) {
        $rules[$existingIndex] = $newRule;
    } else {
        array_unshift($rules, $newRule);
    }

    write_json($AUTOMATIONS_FILE, $rules);
    echo json_encode(['success' => true, 'automation' => $newRule]);
    exit;
}

// ------------------------------------------------------------------
// 3. DELETE AUTOMATION RULE
// ------------------------------------------------------------------
if ($action === 'delete_automation') {
    $id = $body['id'] ?? $_GET['id'] ?? '';
    $rules = read_json($AUTOMATIONS_FILE);
    $rules = array_values(array_filter($rules, function($r) use ($id) {
        return ($r['id'] ?? '') !== $id;
    }));
    write_json($AUTOMATIONS_FILE, $rules);
    echo json_encode(['success' => true, 'deleted_id' => $id]);
    exit;
}

// ------------------------------------------------------------------
// 4. TOGGLE AUTOMATION RULE
// ------------------------------------------------------------------
if ($action === 'toggle_automation') {
    $id = $body['id'] ?? $_GET['id'] ?? '';
    $rules = read_json($AUTOMATIONS_FILE);
    $updatedState = null;
    foreach ($rules as &$r) {
        if (($r['id'] ?? '') === $id) {
            $r['is_active'] = isset($body['is_active']) ? (bool)$body['is_active'] : !($r['is_active'] ?? false);
            $updatedState = $r['is_active'];
            break;
        }
    }
    write_json($AUTOMATIONS_FILE, $rules);
    echo json_encode(['success' => true, 'is_active' => $updatedState, 'id' => $id]);
    exit;
}

// ------------------------------------------------------------------
// 5. RULE MATCH TESTER (Tests only real saved rules; does NOT fake IG metrics)
// ------------------------------------------------------------------
if ($action === 'simulate_automation') {
    $commenter     = ltrim($body['commenter_username'] ?? 'viewer', '@');
    $commentText   = trim($body['comment_text'] ?? '');
    $targetMediaId = trim($body['media_id'] ?? 'ALL');

    if (!$commentText) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Comment text required']);
        exit;
    }

    $rules = read_json($AUTOMATIONS_FILE);
    $matchedRule = null;
    $matchedKeyword = '';

    $candidateIndices = [];
    foreach ($rules as $idx => $rule) {
        if (strtolower($rule['handle'] ?? '') !== $handle || empty($rule['is_active'])) continue;
        $ruleMedia = $rule['target_media_id'] ?? 'ALL';
        if ($targetMediaId !== 'ALL' && $ruleMedia === $targetMediaId) {
            array_unshift($candidateIndices, $idx);
        } elseif ($ruleMedia === 'ALL' || $targetMediaId === 'ALL' || $ruleMedia === $targetMediaId) {
            $candidateIndices[] = $idx;
        }
    }

    foreach ($candidateIndices as $idx) {
        $rule = $rules[$idx];
        if (($rule['match_mode'] ?? 'contains') === 'any') {
            $matchedRule = $rule;
            $matchedKeyword = 'ANY_COMMENT';
            break;
        }
        foreach (($rule['keywords'] ?? []) as $kw) {
            $cleanKw = strtoupper(trim((string)$kw));
            if (!$cleanKw) continue;
            if (($rule['match_mode'] ?? 'contains') === 'exact') {
                if (strtoupper($commentText) === $cleanKw) {
                    $matchedRule = $rule;
                    $matchedKeyword = $cleanKw;
                    break 2;
                }
            } else {
                if (stripos($commentText, $cleanKw) !== false) {
                    $matchedRule = $rule;
                    $matchedKeyword = $cleanKw;
                    break 2;
                }
            }
        }
    }

    if (!$matchedRule) {
        echo json_encode([
            'success'            => true,
            'matched'            => false,
            'commenter_username' => $commenter,
            'comment_text'       => $commentText,
            'message'            => 'No active rule for this account matched that comment.'
        ]);
        exit;
    }

    $replies = !empty($matchedRule['public_reply_templates'])
        ? $matchedRule['public_reply_templates']
        : ['Sent you the link via DM!'];
    $chosenReply = $replies[array_rand($replies)];
    $publicReply = str_ireplace('{username}', "@$commenter", $chosenReply);
    $dmText = str_ireplace('{username}', "@$commenter", $matchedRule['dm_template'] ?? '');

    echo json_encode([
        'success'            => true,
        'matched'            => true,
        'is_dry_run'         => true,
        'rule_id'            => $matchedRule['id'],
        'rule_name'          => $matchedRule['name'],
        'matched_keyword'    => $matchedKeyword,
        'public_reply'       => $publicReply,
        'dm_text'            => $dmText,
        'commenter_username' => $commenter,
    ]);
    exit;
}

// ------------------------------------------------------------------
// 6A. SCAN LIVE COMMENTS ON TARGET REELS & TRIGGER REAL REPLY + DM
// ------------------------------------------------------------------
if ($action === 'scan_comments') {
    $rules = read_json($AUTOMATIONS_FILE);
    $logs  = read_json($LOGS_FILE);
    $tokensMap = read_json($TOKENS_FILE);

    $targetHandles = [];
    if ($handle === 'all' || $handle === '') {
        foreach ($tokensMap as $k => $rec) {
            if (strpos($k, 'id:') === 0 || empty($rec['access_token']) || empty($rec['handle'])) continue;
            $targetHandles[] = strtolower($rec['handle']);
        }
        $targetHandles = array_values(array_unique($targetHandles));
    } else {
        if (!$igConnected || empty($tokenRec['access_token'])) {
            echo json_encode(['success' => false, 'error' => 'Instagram not connected', 'triggered' => 0]);
            exit;
        }
        $targetHandles = [$handle];
    }

    $triggered = 0;
    $commentsSeen = 0;
    $scannedMediaTotal = 0;
    $scanErrors = [];

    foreach ($targetHandles as $curHandle) {
        $curTokenRec = maybe_upgrade_ig_token($TOKENS_FILE, get_ig_token_record($TOKENS_FILE, $curHandle));
        if (!$curTokenRec || empty($curTokenRec['access_token'])) continue;
        $accessToken = $curTokenRec['access_token'];
        $igUserId = (string)($curTokenRec['ig_user_id'] ?? '');

        $mediaIds = [];
        $mediaMetaById = [];
        $hasAllOrNextRule = false;
        foreach ($rules as $r) {
            if (empty($r['is_active']) || strtolower($r['handle'] ?? '') !== $curHandle) continue;
            $rm = (string)($r['target_media_id'] ?? 'ALL');
            if ($rm === 'ALL' || $rm === 'NEXT' || $rm === '') {
                $hasAllOrNextRule = true;
            } elseif (ctype_digit($rm)) {
                $mediaIds[] = $rm;
            }
        }

        if ($hasAllOrNextRule) {
            $mResp = ig_http_get(
                "https://graph.instagram.com/v21.0/me/media?fields=id,timestamp,caption,thumbnail_url,media_url&limit=8",
                ['Authorization: Bearer ' . $accessToken]
            );
            if (!empty($mResp['body']['data'])) {
                foreach ($mResp['body']['data'] as $m) {
                    if (!empty($m['id'])) {
                        $mid = (string)$m['id'];
                        $mediaIds[] = $mid;
                        $mediaMetaById[$mid] = $m;
                    }
                }
            }
        }
        $mediaIds = array_values(array_unique(array_filter($mediaIds)));
        $scannedMediaTotal += count($mediaIds);

        foreach ($mediaIds as $mId) {
            $cResp = ig_http_get(
                "https://graph.instagram.com/v21.0/{$mId}/comments?" . http_build_query([
                    'fields' => 'id,text,username,from,timestamp',
                    'limit'  => 25,
                ]),
                ['Authorization: Bearer ' . $accessToken]
            );
            if ($cResp['code'] < 200 || $cResp['code'] >= 300) {
                $scanErrors[] = "media $mId: " . ($cResp['body']['error']['message'] ?? "HTTP {$cResp['code']}");
                continue;
            }
            $comments = $cResp['body']['data'] ?? [];
            foreach ($comments as $c) {
                $commentsSeen++;
                $cId = (string)($c['id'] ?? '');
                $cText = trim((string)($c['text'] ?? ''));
                $cUser = (string)($c['username'] ?? $c['from']['username'] ?? '');
                if (process_instagram_comment($rules, $logs, $curTokenRec, $curHandle, $igUserId, $mId, $cId, $cText, $cUser, 'meta_comment_sync', $mediaMetaById[$mId] ?? [])) {
                    $triggered++;
                }
            }
        }
    }

    if ($triggered > 0) {
        if (count($logs) > 200) $logs = array_slice($logs, 0, 200);
        write_json($AUTOMATIONS_FILE, $rules);
        write_json($LOGS_FILE, $logs);
    }

    $filteredLogs = ($handle === 'all' || $handle === '')
        ? $logs
        : array_values(array_filter($logs, function($l) use ($handle) {
            return strtolower($l['handle'] ?? '') === $handle;
        }));

    echo json_encode([
        'success'       => true,
        'scanned_media' => $scannedMediaTotal,
        'comments_seen' => $commentsSeen,
        'triggered'     => $triggered,
        'errors'        => $scanErrors,
        'logs'          => $filteredLogs,
    ]);
    exit;
}

// ------------------------------------------------------------------
// 6. GET REAL ACTIVITY LOGS (Only real webhook/API events)
// ------------------------------------------------------------------
if ($action === 'get_logs') {
    $logs = read_json($LOGS_FILE);
    $filtered = array_values(array_filter($logs, function($l) use ($handle) {
        if (empty($handle)) return false;
        return strtolower($l['handle'] ?? '') === $handle;
    }));
    echo json_encode(['success' => true, 'logs' => $filtered]);
    exit;
}

// ------------------------------------------------------------------
// 7. GET REAL INSTAGRAM REELS (Meta Graph API /me/media + local queue)
// ------------------------------------------------------------------
if ($action === 'get_reels') {
    $liveReels = [];
    $igError = null;
    $igDebug = [];

    if ($igConnected && !empty($tokenRec['access_token'])) {
        $accessToken = $tokenRec['access_token'];
        $igUserId = trim((string)($tokenRec['ig_user_id'] ?? ''));

        // Resolve canonical user_id (ASID vs IGID) when using Instagram Login tokens
        $resolvedIds = [];
        if (!empty($igUserId)) $resolvedIds[] = $igUserId;

        $bearerHeader = ['Authorization: Bearer ' . $accessToken];

        foreach ([
            ["https://graph.instagram.com/v22.0/me?fields=user_id,username", $bearerHeader],
            ["https://graph.instagram.com/v21.0/me?fields=user_id,username", $bearerHeader],
            ["https://graph.instagram.com/v21.0/me?fields=id,user_id,username&access_token=" . urlencode($accessToken), []],
            ["https://graph.instagram.com/me?fields=user_id,username&access_token=" . urlencode($accessToken), []],
        ] as [$meUrl, $meHeaders]) {
            $meResp = ig_http_get($meUrl, $meHeaders);
            $safePath = parse_url($meUrl, PHP_URL_HOST) . parse_url($meUrl, PHP_URL_PATH);
            $igDebug[] = "$safePath -> HTTP {$meResp['code']} " . ($meResp['body']['error']['message'] ?? ('id=' . ($meResp['body']['id'] ?? '') . ',uid=' . ($meResp['body']['user_id'] ?? '')));
            if ($meResp['code'] >= 200 && $meResp['code'] < 300) {
                if (!empty($meResp['body']['user_id'])) {
                    array_unshift($resolvedIds, (string)$meResp['body']['user_id']);
                }
                if (!empty($meResp['body']['id'])) {
                    $resolvedIds[] = (string)$meResp['body']['id'];
                }
                break;
            }
        }
        $resolvedIds = array_values(array_unique(array_filter($resolvedIds)));

        $candidateUrls = [];
        foreach ($resolvedIds as $rid) {
            $candidateUrls[] = ["https://graph.instagram.com/v22.0/{$rid}/media?" . http_build_query([
                'fields' => 'id,caption,media_type,media_product_type,media_url,thumbnail_url,permalink,timestamp,comments_count,like_count',
                'limit'  => 25,
            ]), $bearerHeader];
            $candidateUrls[] = ["https://graph.instagram.com/v21.0/{$rid}/media?" . http_build_query([
                'fields'       => 'id,caption,media_type,media_product_type,media_url,thumbnail_url,permalink,timestamp,comments_count,like_count',
                'limit'        => 25,
                'access_token' => $accessToken,
            ]), []];
            $candidateUrls[] = ["https://graph.instagram.com/v21.0/{$rid}/media?" . http_build_query([
                'fields'       => 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp',
                'limit'        => 25,
                'access_token' => $accessToken,
            ]), []];
            $candidateUrls[] = ["https://graph.facebook.com/v21.0/{$rid}/media?" . http_build_query([
                'fields'       => 'id,caption,media_type,media_product_type,media_url,thumbnail_url,permalink,timestamp,comments_count,like_count',
                'limit'        => 25,
                'access_token' => $accessToken,
            ]), []];
        }
        $candidateUrls[] = ["https://graph.instagram.com/v22.0/me/media?" . http_build_query([
            'fields' => 'id,caption,media_type,media_product_type,media_url,thumbnail_url,permalink,timestamp',
            'limit'  => 25,
        ]), $bearerHeader];
        $candidateUrls[] = ["https://graph.instagram.com/v21.0/me/media?" . http_build_query([
            'fields' => 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp',
            'limit'  => 25,
        ]), $bearerHeader];
        $candidateUrls[] = ["https://graph.instagram.com/v21.0/me?fields=" . urlencode('media.limit(25){id,caption,media_type,media_url,thumbnail_url,permalink,timestamp}') . "&access_token=" . urlencode($accessToken), []];

        $mediaItems = null;
        foreach ($candidateUrls as [$mediaUrl, $mHeaders]) {
            $tryResp = ig_http_get($mediaUrl, $mHeaders);
            $safePath = parse_url($mediaUrl, PHP_URL_HOST) . parse_url($mediaUrl, PHP_URL_PATH);
            $errMsg = $tryResp['body']['error']['message'] ?? '';
            $igDebug[] = "$safePath -> HTTP {$tryResp['code']} $errMsg";

            if ($tryResp['code'] >= 200 && $tryResp['code'] < 300) {
                if (isset($tryResp['body']['data']) && is_array($tryResp['body']['data'])) {
                    $mediaItems = $tryResp['body']['data'];
                    $igError = null;
                    break;
                }
                if (isset($tryResp['body']['media']['data']) && is_array($tryResp['body']['media']['data'])) {
                    $mediaItems = $tryResp['body']['media']['data'];
                    $igError = null;
                    break;
                }
            }
            if (!empty($errMsg)) {
                $igError = $errMsg;
            }
        }

        if (is_array($mediaItems)) {
            foreach ($mediaItems as $m) {
                $mType = strtoupper($m['media_product_type'] ?? $m['media_type'] ?? 'REELS');
                $caption = trim((string)($m['caption'] ?? ''));
                $firstLine = $caption !== '' ? trim(explode("\n", $caption)[0]) : ($mType === 'REELS' || $mType === 'VIDEO' ? 'Instagram Reel' : 'Instagram Post');
                if (mb_strlen($firstLine) > 65) $firstLine = mb_substr($firstLine, 0, 62) . '...';

                $liveReels[] = [
                    'id'              => $m['id'],
                    'ig_media_id'     => $m['id'],
                    'handle'          => $handle,
                    'media_type'      => $mType,
                    'title'           => $firstLine,
                    'caption'         => $caption,
                    'thumbnail_url'   => $m['thumbnail_url'] ?? $m['media_url'] ?? '',
                    'video_url'       => $m['media_url'] ?? '',
                    'ig_permalink'    => $m['permalink'] ?? '',
                    'status'          => 'published',
                    'published_at'    => $m['timestamp'] ?? date('c'),
                    'comments_count'  => (int)($m['comments_count'] ?? 0),
                    'likes_count'     => (int)($m['like_count'] ?? 0),
                    'source'          => 'meta_graph_api',
                ];
            }
        }
    }

    // Merge user's saved scheduled/draft reels for this handle
    $savedReels = read_json($REELS_FILE);
    $liveIds = array_column($liveReels, 'ig_media_id');
    $userSaved = array_values(array_filter($savedReels, function($r) use ($handle, $liveIds) {
        if (empty($handle) || strtolower($r['handle'] ?? '') !== $handle) return false;
        if (!empty($r['ig_media_id']) && in_array($r['ig_media_id'], $liveIds, true)) return false;
        return true;
    }));

    $merged = array_merge($userSaved, $liveReels);

    echo json_encode([
        'success'      => true,
        'ig_connected' => $igConnected,
        'ig_error'     => $igError,
        'ig_debug'     => empty($liveReels) ? $igDebug : [],
        'reels'        => $merged,
    ]);
    exit;
}

// ------------------------------------------------------------------
// 8. SCHEDULE REEL LOCALLY ON HOSTING
// ------------------------------------------------------------------
if ($action === 'schedule_reel') {
    if (empty($handle)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Instagram handle required.']);
        exit;
    }
    $reels = read_json($REELS_FILE);
    $newReel = [
        'id'             => 'reel_' . round(microtime(true) * 1000),
        'handle'         => $handle,
        'title'          => trim($body['title'] ?? 'Scheduled Reel'),
        'caption'        => trim($body['caption'] ?? ''),
        'pinned_comment' => trim($body['pinned_comment'] ?? ''),
        'video_url'      => trim($body['video_url'] ?? ''),
        'thumbnail_url'  => trim($body['thumbnail_url'] ?? ''),
        'campaign_name'  => trim($body['campaign_name'] ?? ''),
        'scheduled_time' => $body['scheduled_time'] ?? date('c', time() + 86400),
        'status'         => 'scheduled',
        'auto_dm_enabled'=> isset($body['auto_dm_enabled']) ? (bool)$body['auto_dm_enabled'] : true,
        'target_keyword' => strtoupper(trim($body['target_keyword'] ?? '')),
        'comments_count' => 0,
        'dms_sent_count' => 0,
        'created_at'     => date('c'),
    ];
    array_unshift($reels, $newReel);
    write_json($REELS_FILE, $reels);
    echo json_encode(['success' => true, 'reel' => $newReel]);
    exit;
}

// ------------------------------------------------------------------
// 9. PUBLISH REEL DIRECTLY TO INSTAGRAM VIA META GRAPH API v21.0
// ------------------------------------------------------------------
if ($action === 'publish_reel') {
    if (!$igConnected || empty($tokenRec['access_token']) || empty($tokenRec['ig_user_id'])) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'error'   => 'Instagram account not connected with publishing permissions. Tap "Connect Instagram (Meta OAuth)" first.',
        ]);
        exit;
    }

    $id = $body['id'] ?? '';
    $reels = read_json($REELS_FILE);
    $targetIdx = -1;
    foreach ($reels as $idx => $r) {
        if (($r['id'] ?? '') === $id) {
            $targetIdx = $idx;
            break;
        }
    }

    $title    = trim($body['title'] ?? ($targetIdx >= 0 ? ($reels[$targetIdx]['title'] ?? '') : 'Instagram Reel'));
    $caption  = trim($body['caption'] ?? ($targetIdx >= 0 ? ($reels[$targetIdx]['caption'] ?? '') : ''));
    $videoUrl = trim($body['video_url'] ?? ($targetIdx >= 0 ? ($reels[$targetIdx]['video_url'] ?? '') : ''));
    $pinned   = trim($body['pinned_comment'] ?? ($targetIdx >= 0 ? ($reels[$targetIdx]['pinned_comment'] ?? '') : ''));

    if (empty($videoUrl) || !preg_match('#^https?://#i', $videoUrl)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error'   => 'A valid public HTTPS video URL (.mp4) is required by Meta Graph API to publish an Instagram Reel.',
        ]);
        exit;
    }

    $igUserId    = $tokenRec['ig_user_id'];
    $accessToken = $tokenRec['access_token'];

    // Step 1: Create Reel Media Container
    $createRes = ig_http_post_form("https://graph.instagram.com/v21.0/{$igUserId}/media", [
        'media_type'   => 'REELS',
        'video_url'    => $videoUrl,
        'caption'      => $caption,
        'access_token' => $accessToken,
    ]);

    if ($createRes['code'] < 200 || $createRes['code'] >= 300 || empty($createRes['body']['id'])) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error'   => $createRes['body']['error']['message'] ?? 'Meta Graph API rejected the Reel media container.',
            'details' => $createRes['body'],
        ]);
        exit;
    }

    $creationId = $createRes['body']['id'];

    // Step 2: Poll container status until FINISHED (up to 15 seconds)
    $ready = false;
    for ($attempt = 0; $attempt < 6; $attempt++) {
        $statusRes = ig_http_get("https://graph.instagram.com/v21.0/{$creationId}?fields=status_code,status&access_token=" . urlencode($accessToken));
        $sc = strtoupper($statusRes['body']['status_code'] ?? '');
        if ($sc === 'FINISHED' || $sc === 'PUBLISHED') {
            $ready = true;
            break;
        }
        if ($sc === 'ERROR' || $sc === 'EXPIRED') {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error'   => 'Instagram video processing failed: ' . ($statusRes['body']['status'] ?? $sc),
            ]);
            exit;
        }
        sleep(2);
    }

    // Step 3: Publish container
    $pubRes = ig_http_post_form("https://graph.instagram.com/v21.0/{$igUserId}/media_publish", [
        'creation_id'  => $creationId,
        'access_token' => $accessToken,
    ]);

    if ($pubRes['code'] < 200 || $pubRes['code'] >= 300 || empty($pubRes['body']['id'])) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error'   => $pubRes['body']['error']['message'] ?? ($ready ? 'Failed to publish Reel on Instagram.' : 'Video still processing on Meta servers; retry publishing shortly.'),
            'details' => $pubRes['body'],
        ]);
        exit;
    }

    $igMediaId = $pubRes['body']['id'];

    // Step 4: Fetch real permalink
    $infoRes = ig_http_get("https://graph.instagram.com/v21.0/{$igMediaId}?fields=permalink,thumbnail_url&access_token=" . urlencode($accessToken));
    $permalink = $infoRes['body']['permalink'] ?? '';
    $thumbUrl  = $infoRes['body']['thumbnail_url'] ?? '';

    // Step 5: Post real first comment if provided
    if (!empty($pinned)) {
        ig_http_post_form("https://graph.instagram.com/v21.0/{$igMediaId}/comments", [
            'message'      => $pinned,
            'access_token' => $accessToken,
        ]);
    }

    $publishedReel = [
        'id'              => $targetIdx >= 0 ? $reels[$targetIdx]['id'] : ('reel_' . round(microtime(true) * 1000)),
        'handle'          => $handle,
        'title'           => $title,
        'caption'         => $caption,
        'pinned_comment'  => $pinned,
        'video_url'       => $videoUrl,
        'thumbnail_url'   => $thumbUrl,
        'campaign_name'   => trim($body['campaign_name'] ?? ''),
        'scheduled_time'  => date('c'),
        'published_at'    => date('c'),
        'status'          => 'published',
        'ig_media_id'     => $igMediaId,
        'ig_permalink'    => $permalink,
        'comments_count'  => 0,
        'dms_sent_count'  => 0,
        'source'          => 'meta_graph_api',
    ];

    if ($targetIdx >= 0) {
        $reels[$targetIdx] = $publishedReel;
    } else {
        array_unshift($reels, $publishedReel);
    }
    write_json($REELS_FILE, $reels);

    echo json_encode([
        'success' => true,
        'message' => 'Reel published live to Instagram via Meta Graph API!',
        'reel'    => $publishedReel,
    ]);
    exit;
}

echo json_encode([
    'service'      => 'Wovzo Instagram Real Meta Graph API Engine',
    'status'       => 'online',
    'version'      => '3.0.0-real',
    'ig_connected' => $igConnected,
]);
