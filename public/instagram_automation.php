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
$CLICKS_FILE       = $DATA_DIR . '/.instagram_click_links.json';
$QUEUE_FILE        = $DATA_DIR . '/.instagram_delayed_queue.json';
$LEADS_FILE        = $DATA_DIR . '/.instagram_leads.json';
$INBOX_FILE        = $DATA_DIR . '/.instagram_dm_inbox.json';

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

function save_upgraded_ig_token($tokensFile, $tokenRec, $newTok, $expIn) {
    $meResp = ig_http_get("https://graph.instagram.com/v21.0/me?fields=id,user_id,username", ['Authorization: Bearer ' . $newTok]);
    $tokens = read_json($tokensFile);
    $h = strtolower($tokenRec['handle']);
    $updated = [
        'handle'            => $h,
        'ig_user_id'        => (string)($meResp['body']['user_id'] ?? $tokenRec['ig_user_id'] ?? ''),
        'access_token'      => $newTok,
        'expires_at'        => date('c', time() + $expIn),
        'connected_at'      => $tokenRec['connected_at'] ?? date('c'),
        'last_refreshed_at' => date('c'),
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

function maybe_upgrade_ig_token($tokensFile, $tokenRec, $forceRefresh = false) {
    if (empty($tokenRec['access_token']) || empty($tokenRec['handle'])) return $tokenRec;
    $now = time();
    $expTs = !empty($tokenRec['expires_at']) ? strtotime($tokenRec['expires_at']) : 0;

    // 1. Upgrade short-lived tokens (< 24h left or missing expiry) to 60-day long-lived token
    if ($expTs === 0 || ($expTs - $now) < 86400) {
        $exResp = ig_http_get("https://graph.instagram.com/access_token?" . http_build_query([
            'grant_type'    => 'ig_exchange_token',
            'client_secret' => '74b2d417e51cc05df3f0de3a6a594d3d',
            'access_token'  => $tokenRec['access_token'],
        ]));
        $newTok = $exResp['body']['access_token'] ?? '';
        $expIn  = (int)($exResp['body']['expires_in'] ?? 0);
        if ($newTok !== '' && $expIn > 86400) {
            return save_upgraded_ig_token($tokensFile, $tokenRec, $newTok, $expIn);
        }
    }

    // 2. Auto-renew active 60-day token via ig_refresh_token so it never expires
    //    (Meta allows refresh once token is >= 24h old; we renew whenever < 45 days remain or $forceRefresh is true)
    if ($expTs > $now) {
        $remaining = $expTs - $now;
        $lastTs = !empty($tokenRec['last_refreshed_at'])
            ? strtotime($tokenRec['last_refreshed_at'])
            : (!empty($tokenRec['connected_at']) ? strtotime($tokenRec['connected_at']) : ($expTs - 5184000));
        $ageSec = $lastTs > 0 ? ($now - $lastTs) : 0;

        if ($ageSec >= 86400 && ($forceRefresh || $remaining < (45 * 86400))) {
            $refResp = ig_http_get("https://graph.instagram.com/refresh_access_token?" . http_build_query([
                'grant_type'   => 'ig_refresh_token',
                'access_token' => $tokenRec['access_token'],
            ]));
            $newTok = $refResp['body']['access_token'] ?? '';
            $expIn  = (int)($refResp['body']['expires_in'] ?? 0);
            if ($newTok !== '' && $expIn > 86400) {
                return save_upgraded_ig_token($tokensFile, $tokenRec, $newTok, $expIn);
            }
        }
    }

    return $tokenRec;
}

function apply_account_safety_variation($text, $seedStr = '') {
    $greetings = ['Hi', 'Hey', 'Hello', 'Hey there'];
    $emojis    = ['✨', '🙌', '👇', '🚀'];
    $idx = abs(crc32($seedStr ?: microtime())) % count($greetings);
    $em  = $emojis[($idx + 1) % count($emojis)];
    $out = $text;
    // Gently vary leading greeting if it starts with Hi/Hey/Hello without changing meaning
    if (preg_match('/^(Hi|Hey|Hello)\b/i', $out)) {
        $out = preg_replace('/^(Hi|Hey|Hello)\b/i', $greetings[$idx], $out, 1);
    }
    if (mb_strlen($out) > 10 && strpos($out, $em) === false && ($idx % 2 === 1)) {
        $out .= ' ' . $em;
    }
    return $out;
}

function build_tracked_url($clicksFile, $destUrl, $ruleId, $handle) {
    $cleanUrl = trim((string)$destUrl);
    if ($cleanUrl === '') return '';
    if (!preg_match('#^https?://#i', $cleanUrl)) {
        $cleanUrl = 'https://' . $cleanUrl;
    }
    $links = read_json($clicksFile);
    $tid = substr(md5($ruleId . '|' . $cleanUrl), 0, 14);
    if (!isset($links[$tid])) {
        $links[$tid] = [
            'url'     => $cleanUrl,
            'rule_id' => $ruleId,
            'handle'  => $handle,
            'clicks'  => 0,
        ];
        write_json($clicksFile, $links);
    }
    return 'https://wovzo.com/collab/instagram_automation.php?action=track_click&tid=' . $tid;
}

function split_generic_card_text($text) {
    $clean = trim(preg_replace("/\r\n|\r/", "\n", (string)$text));
    if ($clean === '') return ['Here is your link!', ''];
    $lines = array_values(array_filter(array_map('trim', explode("\n", $clean)), fn($l) => $l !== ''));
    if (count($lines) >= 2) {
        $title = $lines[0];
        $sub = implode(' ', array_slice($lines, 1));
        if (mb_strlen($title) > 80) {
            $overflow = trim(mb_substr($title, 77));
            $cut = mb_substr($title, 0, 77);
            $sp = mb_strrpos($cut, ' ');
            if ($sp !== false && $sp > 35) {
                $overflow = trim(mb_substr($title, $sp));
                $title = trim(mb_substr($title, 0, $sp));
            } else {
                $title = trim($cut);
            }
            $sub = trim($overflow . ' ' . $sub);
        }
        return [mb_substr($title, 0, 80), mb_substr(trim($sub), 0, 80)];
    }
    $single = $lines[0];
    if (mb_strlen($single) <= 80) {
        return [$single, ''];
    }
    $chunk = mb_substr($single, 0, 80);
    $sp = mb_strrpos($chunk, ' ');
    $splitAt = ($sp !== false && $sp > 35) ? $sp : 80;
    $title = trim(mb_substr($single, 0, $splitAt));
    $sub = trim(mb_substr($single, $splitAt));
    if (mb_strlen($sub) > 80) {
        $sub = trim(mb_substr($sub, 0, 77)) . '...';
    }
    return [$title, $sub];
}

function send_instagram_dm($accessToken, $igUserId, $recipient, $dmText, $rule, $clicksFile, $seedStr = '') {
    $finalText = trim((string)$dmText);
    if (!isset($rule['account_safety']) || !empty($rule['account_safety'])) {
        $finalText = apply_account_safety_variation($finalText, $seedStr);
    }

    $dmType = $rule['dm_type'] ?? 'text_button';
    $dmImageUrl = trim((string)($rule['dm_image_url'] ?? ''));
    $buttons = (is_array($rule['dm_buttons'] ?? null)) ? $rule['dm_buttons'] : [];
    $trackClicks = !empty($rule['track_clicks']);
    $ruleId = $rule['id'] ?? '';
    $handle = $rule['handle'] ?? '';

    $formattedButtons = [];
    foreach ($buttons as $btn) {
        $bTitle = trim((string)($btn['title'] ?? ''));
        $bUrl   = trim((string)($btn['url'] ?? ''));
        if ($bTitle === '' || $bUrl === '') continue;
        $targetUrl = $trackClicks ? build_tracked_url($clicksFile, $bUrl, $ruleId, $handle) : $bUrl;
        if (!preg_match('#^https?://#i', $targetUrl)) $targetUrl = 'https://' . $targetUrl;
        $formattedButtons[] = [
            'type'  => 'web_url',
            'url'   => $targetUrl,
            'title' => mb_substr($bTitle, 0, 20),
        ];
        if (count($formattedButtons) >= 3) break;
    }

    $dmRes = null;
    if ($dmType === 'text_image_button' && $dmImageUrl !== '') {
        if (stripos($dmImageUrl, 'http://') === 0) {
            $dmImageUrl = 'https://' . substr($dmImageUrl, 7);
        } elseif (!preg_match('#^https://#i', $dmImageUrl)) {
            $dmImageUrl = 'https://' . ltrim($dmImageUrl, '/');
        }
        list($cardTitle, $cardSub) = split_generic_card_text($finalText);
        $element = [
            'title'     => $cardTitle,
            'image_url' => $dmImageUrl,
        ];
        if ($cardSub !== '') {
            $element['subtitle'] = $cardSub;
        }
        if (!empty($formattedButtons)) {
            $element['buttons'] = $formattedButtons;
            $element['default_action'] = [
                'type' => 'web_url',
                'url'  => $formattedButtons[0]['url'],
            ];
        }
        $genPayload = [
            'recipient' => $recipient,
            'message'   => [
                'attachment' => [
                    'type'    => 'template',
                    'payload' => [
                        'template_type' => 'generic',
                        'elements'      => [$element],
                    ],
                ],
            ],
        ];
        $dmRes = ig_http_post_json("https://graph.instagram.com/v21.0/me/messages", $genPayload, ['Authorization: Bearer ' . $accessToken]);
        if ($dmRes['code'] < 200 || $dmRes['code'] >= 300) {
            // If generic card fails (e.g. unreachable image URL), gracefully fall through to Button Template / Plain Text
            $dmRes = null;
        }
    }

    if ($dmRes === null && ($dmType === 'text_button' || $dmType === 'text_image_button') && !empty($formattedButtons)) {
        $tplPayload = [
            'recipient' => $recipient,
            'message'   => [
                'attachment' => [
                    'type'    => 'template',
                    'payload' => [
                        'template_type' => 'button',
                        'text'          => mb_substr($finalText !== '' ? $finalText : 'Tap below:', 0, 640),
                        'buttons'       => $formattedButtons,
                    ],
                ],
            ],
        ];
        $dmRes = ig_http_post_json("https://graph.instagram.com/v21.0/me/messages", $tplPayload, ['Authorization: Bearer ' . $accessToken]);
        if ($dmRes['code'] < 200 || $dmRes['code'] >= 300) {
            // Fallback to plain text with button URLs if template not supported for comment_id
            $lines = [$finalText];
            foreach ($formattedButtons as $fb) {
                $lines[] = $fb['title'] . ': ' . $fb['url'];
            }
            $finalText = trim(implode("\n", array_filter($lines)));
            $dmRes = null;
        }
    }

    if ($dmRes === null && $finalText !== '') {
        $dmPayload = [
            'recipient' => $recipient,
            'message'   => ['text' => $finalText],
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
    }

    if (!$dmRes) {
        return ['status' => 'no_message', 'recipient_id' => ''];
    }
    $ok = ($dmRes['code'] >= 200 && $dmRes['code'] < 300);
    return [
        'status'       => $ok ? 'delivered' : ('failed_' . $dmRes['code'] . ': ' . ($dmRes['body']['error']['message'] ?? '')),
        'recipient_id' => (string)($dmRes['body']['recipient_id'] ?? ''),
    ];
}

function format_dm_variables($template, $commenter, $matchedKw, $matchedRule, $clicksFile) {
    $handle = $commenter ?: 'there';
    $firstName = ucfirst(preg_replace('/[^a-zA-Z0-9].*$/', '', $handle) ?: 'Friend');
    $coupon = trim((string)($matchedRule['coupon_code'] ?? ''));
    $affLink = trim((string)($matchedRule['affiliate_link'] ?? ''));
    $trackedAff = '';
    if ($affLink !== '') {
        $trackedAff = !empty($matchedRule['track_clicks'])
            ? build_tracked_url($clicksFile, $affLink, $matchedRule['id'] ?? '', $matchedRule['handle'] ?? '')
            : $affLink;
    }
    $out = str_ireplace(
        ['@{username}', '{username}', '{first_name}', '{keyword}', '{coupon}', '{link}'],
        [$commenter ? "@$commenter" : 'there', $handle, $firstName, $matchedKw, $coupon, $trackedAff],
        (string)$template
    );
    $isButtonMode = in_array($matchedRule['dm_type'] ?? 'text_button', ['text_button', 'text_image_button'], true) && !empty($matchedRule['dm_buttons']);
    if (!$isButtonMode && $affLink !== '' && stripos($out, $affLink) === false && ($trackedAff === '' || stripos($out, $trackedAff) === false)) {
        $out = trim($out) . "\n" . $trackedAff;
    }
    if ($coupon !== '' && stripos($out, $coupon) === false) {
        $out = trim($out) . "\nCode: " . $coupon;
    }
    return trim($out);
}

function process_due_dm_queue($queueFile, $tokensFile, $automationsFile, $logsFile, $clicksFile) {
    $queue = read_json($queueFile);
    if (empty($queue)) return 0;

    $now = time();
    $remaining = [];
    $processed = 0;
    $rules = read_json($automationsFile);
    $logs  = read_json($logsFile);

    foreach ($queue as $job) {
        if (($job['deliver_at'] ?? 0) > $now) {
            $remaining[] = $job;
            continue;
        }
        $acctHandle = strtolower((string)($job['handle'] ?? ''));
        $tokenRec = get_ig_token_record($tokensFile, $acctHandle, $job['ig_user_id'] ?? '');
        if (!$tokenRec || empty($tokenRec['access_token'])) {
            continue;
        }
        $rule = $job['rule'] ?? [];
        $recipient = $job['recipient'] ?? ['comment_id' => $job['comment_id'] ?? ''];
        $sendRes = send_instagram_dm(
            $tokenRec['access_token'],
            (string)($tokenRec['ig_user_id'] ?? ''),
            $recipient,
            (string)($job['dm_text'] ?? ''),
            $rule,
            $clicksFile,
            (string)($job['comment_id'] ?? $job['id'] ?? '')
        );
        $processed++;

        if (($job['kind'] ?? 'primary') === 'primary' && $sendRes['status'] === 'delivered') {
            foreach ($rules as &$r) {
                if (($r['id'] ?? '') === ($rule['id'] ?? '')) {
                    $r['total_dms'] = ($r['total_dms'] ?? 0) + 1;
                    break;
                }
            }
            if (!empty($rule['follow_up_enabled']) && !empty($rule['follow_up_text'])) {
                $fuDelay = max(30, (int)($rule['follow_up_delay_seconds'] ?? 600));
                $fuRecipient = !empty($sendRes['recipient_id']) ? ['id' => $sendRes['recipient_id']] : $recipient;
                $remaining[] = [
                    'id'         => 'q_fu_' . round(microtime(true) * 1000) . '_' . mt_rand(10, 99),
                    'kind'       => 'follow_up',
                    'handle'     => $acctHandle,
                    'ig_user_id' => (string)($tokenRec['ig_user_id'] ?? ''),
                    'comment_id' => (string)($job['comment_id'] ?? ''),
                    'recipient'  => $fuRecipient,
                    'dm_text'    => (string)($job['follow_up_text'] ?? $rule['follow_up_text']),
                    'rule'       => $rule,
                    'deliver_at' => $now + $fuDelay,
                ];
            }
        }

        array_unshift($logs, [
            'id'                 => 'log_q_' . round(microtime(true) * 1000) . '_' . mt_rand(100, 999),
            'handle'             => $acctHandle,
            'media_id'           => (string)($job['media_id'] ?? ''),
            'comment_id'         => (string)($job['comment_id'] ?? ''),
            'commenter_username' => (string)($job['commenter_username'] ?? 'instagram_user'),
            'comment_text'       => ($job['kind'] ?? '') === 'follow_up' ? '[Scheduled Follow-Up DM]' : (string)($job['comment_text'] ?? '[Delayed DM]'),
            'matched_keyword'    => (string)($job['matched_keyword'] ?? 'QUEUE'),
            'rule_name'          => (string)($rule['name'] ?? 'Auto-DM'),
            'public_reply'       => '',
            'dm_text'            => (string)($job['dm_text'] ?? ''),
            'reply_status'       => 'queued_complete',
            'status'             => $sendRes['status'],
            'source'             => ($job['kind'] ?? '') === 'follow_up' ? 'follow_up_dm' : 'delayed_dm',
            'created_at'         => date('c'),
        ]);
    }

    if (count($logs) > 200) $logs = array_slice($logs, 0, 200);
    write_json($QUEUE_FILE, $remaining);
    if ($processed > 0) {
        write_json($AUTOMATIONS_FILE, $rules);
        write_json($LOGS_FILE, $logs);
    }
    return $processed;
}

function process_instagram_comment(&$rules, &$logs, $tokenRec, $acctHandle, $igUserId, $mediaId, $commentId, $commentText, $commenter, $sourceTag = 'meta_webhook_live', $mediaMeta = [], $extraFiles = []) {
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

    $clicksFile = $extraFiles['clicks'] ?? (__DIR__ . '/.instagram_click_links.json');
    $queueFile  = $extraFiles['queue'] ?? (__DIR__ . '/.instagram_delayed_queue.json');
    $leadsFile  = $extraFiles['leads'] ?? (__DIR__ . '/.instagram_leads.json');

    $dmText = format_dm_variables($matchedRule['dm_template'] ?? '', $commenter, $matchedKw, $matchedRule, $clicksFile);
    $autoReplyEnabled = !isset($matchedRule['auto_reply_enabled']) || !empty($matchedRule['auto_reply_enabled']);
    $accessToken = $tokenRec['access_token'] ?? '';
    $replyStatus = $autoReplyEnabled ? 'no_token' : 'skipped';
    $dmStatus    = 'no_token';

    $delaySeconds = max(0, (int)($matchedRule['delay_seconds'] ?? 0));
    $askFollow = !empty($matchedRule['ask_follow']);
    $askEmail  = !empty($matchedRule['ask_email']);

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

        // 2. Pre-DM Gates (Ask to Follow / Share Email), Time Delay Queue, or Immediate DM
        if ($askFollow || $askEmail) {
            $gateText = '';
            if ($askFollow) {
                $gateText = trim((string)($matchedRule['ask_follow_text'] ?? ''));
                if ($gateText === '') {
                    $gateText = "Hey @{username}! Follow @{$acctHandle} first & reply 'DONE' so I can send your link!";
                }
            } else {
                $gateText = trim((string)($matchedRule['ask_email_text'] ?? ''));
                if ($gateText === '') {
                    $gateText = "Hey @{username}! Reply with your email address to unlock the link!";
                }
            }
            $gateText = str_ireplace(['@{username}', '{username}', '{handle}'], [$commenter ? "@$commenter" : 'there', $commenter ?: 'there', "@$acctHandle"], $gateText);
            $gateRes = ig_http_post_json(
                "https://graph.instagram.com/v21.0/me/messages",
                [
                    'recipient' => ['comment_id' => $commentId],
                    'message'   => array_merge(
                        ['text' => $gateText],
                        $askFollow ? ['quick_replies' => [['content_type' => 'text', 'title' => "I'm following ✅", 'payload' => 'WOVZO_FOLLOW_DONE']]] : []
                    ),
                ],
                ['Authorization: Bearer ' . $accessToken]
            );
            if ($gateRes['code'] < 200 || $gateRes['code'] >= 300) {
                $gateRes = ig_http_post_json(
                    "https://graph.instagram.com/v21.0/me/messages",
                    ['recipient' => ['comment_id' => $commentId], 'message' => ['text' => $gateText]],
                    ['Authorization: Bearer ' . $accessToken]
                );
            }
            $okGate = ($gateRes['code'] >= 200 && $gateRes['code'] < 300);
            $dmStatus = $okGate ? ($askFollow ? 'awaiting_follow' : 'awaiting_email') : ('failed_' . $gateRes['code'] . ': ' . ($gateRes['body']['error']['message'] ?? ''));
            $recId = (string)($gateRes['body']['recipient_id'] ?? '');
            if ($okGate && $recId !== '') {
                $leadsStore = read_json($leadsFile);
                if (!isset($leadsStore['sessions'])) $leadsStore['sessions'] = [];
                $leadsStore['sessions'][$recId] = [
                    'handle'       => $acctHandle,
                    'ig_user_id'   => $igUserId,
                    'sender_id'    => $recId,
                    'username'     => $commenter,
                    'gate'         => $askFollow ? 'follow' : 'email',
                    'ask_email'    => $askEmail,
                    'dm_text'      => $dmText,
                    'rule'         => $matchedRule,
                    'media_id'     => $mediaId,
                    'comment_id'   => $commentId,
                    'created_at'   => date('c'),
                ];
                write_json($leadsFile, $leadsStore);
            }
        } elseif ($delaySeconds > 0) {
            $queue = read_json($queueFile);
            $queue[] = [
                'id'                 => 'q_dm_' . round(microtime(true) * 1000) . '_' . mt_rand(10, 99),
                'kind'               => 'primary',
                'handle'             => $acctHandle,
                'ig_user_id'         => $igUserId,
                'media_id'           => $mediaId,
                'comment_id'         => $commentId,
                'commenter_username' => $commenter,
                'comment_text'       => $commentText,
                'matched_keyword'    => $matchedKw,
                'recipient'          => ['comment_id' => $commentId],
                'dm_text'            => $dmText,
                'follow_up_text'     => !empty($matchedRule['follow_up_text']) ? format_dm_variables($matchedRule['follow_up_text'], $commenter, $matchedKw, $matchedRule, $clicksFile) : '',
                'rule'               => $matchedRule,
                'deliver_at'         => time() + $delaySeconds,
            ];
            write_json($queueFile, $queue);
            $dmStatus = 'scheduled_' . $delaySeconds . 's';
        } elseif (!empty($dmText) || !empty($matchedRule['dm_buttons'])) {
            $sendRes = send_instagram_dm(
                $accessToken,
                $igUserId,
                ['comment_id' => $commentId],
                $dmText,
                $matchedRule,
                $clicksFile,
                $commentId
            );
            $dmStatus = $sendRes['status'];
            if ($dmStatus === 'delivered' && !empty($matchedRule['follow_up_enabled']) && !empty($matchedRule['follow_up_text'])) {
                $fuDelay = max(30, (int)($matchedRule['follow_up_delay_seconds'] ?? 600));
                $queue = read_json($queueFile);
                $queue[] = [
                    'id'                 => 'q_fu_' . round(microtime(true) * 1000) . '_' . mt_rand(10, 99),
                    'kind'               => 'follow_up',
                    'handle'             => $acctHandle,
                    'ig_user_id'         => $igUserId,
                    'media_id'           => $mediaId,
                    'comment_id'         => $commentId,
                    'commenter_username' => $commenter,
                    'matched_keyword'    => $matchedKw,
                    'recipient'          => !empty($sendRes['recipient_id']) ? ['id' => $sendRes['recipient_id']] : ['comment_id' => $commentId],
                    'dm_text'            => format_dm_variables($matchedRule['follow_up_text'], $commenter, $matchedKw, $matchedRule, $clicksFile),
                    'rule'               => $matchedRule,
                    'deliver_at'         => time() + $fuDelay,
                ];
                write_json($queueFile, $queue);
            }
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

function verify_ig_user_follows_creator($accessToken, $senderId, $debugFile = '') {
    $res = ig_http_get(
        "https://graph.instagram.com/v21.0/{$senderId}?fields=id,username,name,is_user_follow_business",
        ['Authorization: Bearer ' . $accessToken]
    );
    $body = is_array($res['body'] ?? null) ? $res['body'] : [];
    if ($res['code'] < 200 || $res['code'] >= 300 || !array_key_exists('is_user_follow_business', $body)) {
        $res2 = ig_http_get(
            "https://graph.instagram.com/v22.0/{$senderId}?fields=id,username,is_user_follow_business&access_token=" . urlencode($accessToken)
        );
        if (!empty($res2['body'])) {
            $res = $res2;
            $body = is_array($res2['body']) ? $res2['body'] : [];
        }
    }
    if ($debugFile !== '') {
        $dbg = read_json($debugFile);
        array_unshift($dbg, [
            'type'       => 'follow_check',
            'sender_id'  => $senderId,
            'http_code'  => $res['code'] ?? 0,
            'body'       => $body,
            'checked_at' => date('c'),
        ]);
        write_json($debugFile, array_slice($dbg, 0, 20));
    }
    $known = array_key_exists('is_user_follow_business', $body);
    $verified = $known && ($body['is_user_follow_business'] === true || $body['is_user_follow_business'] === 1 || $body['is_user_follow_business'] === 'true');
    $errMsg = (string)($body['error']['message'] ?? '');
    return [
        'known'    => $known,
        'verified' => $verified,
        'username' => (string)($body['username'] ?? ''),
        'error'    => $errMsg,
    ];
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
// 0. TRACK BUTTON / AFFILIATE LINK CLICKS (302 Redirect + Counter)
// ------------------------------------------------------------------
if ($action === 'track_click') {
    $tid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['tid'] ?? ''));
    $links = read_json($CLICKS_FILE);
    if (!empty($tid) && !empty($links[$tid]['url'])) {
        $links[$tid]['clicks'] = ($links[$tid]['clicks'] ?? 0) + 1;
        $links[$tid]['last_clicked_at'] = date('c');
        write_json($CLICKS_FILE, $links);

        $ruleId = (string)($links[$tid]['rule_id'] ?? '');
        if ($ruleId !== '') {
            $rules = read_json($AUTOMATIONS_FILE);
            foreach ($rules as &$r) {
                if (($r['id'] ?? '') === $ruleId) {
                    $r['total_clicks'] = ($r['total_clicks'] ?? 0) + 1;
                    break;
                }
            }
            write_json($AUTOMATIONS_FILE, $rules);
        }
        header('Location: ' . $links[$tid]['url'], true, 302);
        exit;
    }
    header('Location: https://wovzo.com/collab/', true, 302);
    exit;
}

// ------------------------------------------------------------------
// 0.05 SERVE & UPLOAD DM CARD IMAGES (.dm_media/)
// ------------------------------------------------------------------
if ($action === 'dm_media') {
    $file = preg_replace('/[^a-zA-Z0-9._-]/', '', (string)($_GET['file'] ?? ''));
    $path = $DATA_DIR . '/.dm_media/' . $file;
    if ($file !== '' && file_exists($path) && is_file($path)) {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mime = ($ext === 'png') ? 'image/png' : (($ext === 'webp') ? 'image/webp' : 'image/jpeg');
        header('Content-Type: ' . $mime);
        header('Cross-Origin-Resource-Policy: cross-origin');
        header('Cache-Control: public, max-age=2592000');
        readfile($path);
        exit;
    }
    http_response_code(404);
    exit;
}

if ($action === 'upload_dm_image') {
    $b64 = (string)($body['image_base64'] ?? '');
    if ($b64 === '') {
        echo json_encode(['success' => false, 'error' => 'Missing image_base64']);
        exit;
    }
    if (preg_match('#^data:image/([a-zA-Z0-9]+);base64,#i', $b64, $m)) {
        $ext = strtolower($m[1]);
        $b64 = substr($b64, strlen($m[0]));
    } else {
        $ext = strtolower(preg_replace('/[^a-z0-9]/i', '', (string)($body['ext'] ?? 'jpg')));
    }
    if ($ext === 'jpeg') $ext = 'jpg';
    if (!in_array($ext, ['jpg', 'png', 'webp'], true)) $ext = 'jpg';
    $rawBytes = base64_decode($b64, true);
    if ($rawBytes === false || strlen($rawBytes) < 100 || strlen($rawBytes) > 8 * 1024 * 1024) {
        echo json_encode(['success' => false, 'error' => 'Invalid or oversized image (max 8MB)']);
        exit;
    }
    $mediaDir = $DATA_DIR . '/.dm_media';
    if (!is_dir($mediaDir)) {
        @mkdir($mediaDir, 0755, true);
    }
    $filename = 'dm_' . time() . '_' . substr(md5($rawBytes), 0, 8) . '.' . $ext;
    if (@file_put_contents($mediaDir . '/' . $filename, $rawBytes) === false) {
        echo json_encode(['success' => false, 'error' => 'Failed to store uploaded image']);
        exit;
    }
    echo json_encode([
        'success' => true,
        'url'     => 'https://wovzo.com/collab/instagram_automation.php?action=dm_media&file=' . $filename,
    ]);
    exit;
}

// ------------------------------------------------------------------
// 0.1 CORS-SAFE INSTAGRAM THUMBNAIL PROXY (For Flutter Web Canvas/IMG)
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

            process_instagram_comment($rules, $logs, $tokenRec, $acctHandle, $igUserId, $mediaId, $commentId, $commentText, $commenter, 'meta_webhook_live', [], ['clicks' => $CLICKS_FILE, 'queue' => $QUEUE_FILE, 'leads' => $LEADS_FILE]);
        }

        // Handle incoming DM messages (Store in Human Agent Support Inbox + Follow Gate & Email Lead Capture)
        $messagingEvents = $entry['messaging'] ?? [];
        if (!empty($messagingEvents)) {
            $leadsStore = read_json($LEADS_FILE);
            $sessions = $leadsStore['sessions'] ?? [];
            $leadsList = $leadsStore['leads'] ?? [];
            $inboxStore = read_json($INBOX_FILE);
            $inboxChanged = false;
            foreach ($messagingEvents as $ev) {
                if (!empty($ev['message']['is_echo'])) continue;
                $senderId = (string)($ev['sender']['id'] ?? '');
                $msgText = trim((string)($ev['message']['text'] ?? ''));
                $qrPayload = (string)($ev['message']['quick_reply']['payload'] ?? $ev['postback']['payload'] ?? '');
                if ($senderId === '') continue;

                // Record real customer DM inside Support Inbox for Human Agent manual replies
                if ($msgText !== '' && $qrPayload !== 'WOVZO_FOLLOW_DONE') {
                    $inboxTokenRec = get_ig_token_record($TOKENS_FILE, '', $entryIgId);
                    $inboxHandle = strtolower((string)($inboxTokenRec['handle'] ?? ''));
                    if ($inboxHandle !== '' && $senderId !== (string)($inboxTokenRec['ig_user_id'] ?? '') && $senderId !== $entryIgId) {
                        $tKey = $inboxHandle . ':' . $senderId;
                        if (empty($inboxStore[$tKey])) {
                            $senderUsername = 'ig_user_' . substr($senderId, -4);
                            if (!empty($inboxTokenRec['access_token'])) {
                                $uInfo = ig_http_get("https://graph.instagram.com/v21.0/{$senderId}?fields=username,name&access_token=" . urlencode($inboxTokenRec['access_token']));
                                if (!empty($uInfo['body']['username'])) {
                                    $senderUsername = (string)$uInfo['body']['username'];
                                } elseif (!empty($uInfo['body']['name'])) {
                                    $senderUsername = (string)$uInfo['body']['name'];
                                }
                            }
                            $inboxStore[$tKey] = [
                                'thread_key'       => $tKey,
                                'handle'           => $inboxHandle,
                                'sender_id'        => $senderId,
                                'sender_name'      => $senderUsername,
                                'status'           => 'open',
                                'last_message'     => $msgText,
                                'last_customer_at' => date('c'),
                                'updated_at'       => date('c'),
                                'unread_count'     => 0,
                                'messages'         => [],
                            ];
                        }
                        $inboxStore[$tKey]['messages'][] = [
                            'id'        => (string)($ev['message']['mid'] ?? ('dm_' . round(microtime(true) * 1000))),
                            'sender'    => 'customer',
                            'text'      => $msgText,
                            'timestamp' => date('c'),
                        ];
                        if (count($inboxStore[$tKey]['messages']) > 50) {
                            $inboxStore[$tKey]['messages'] = array_slice($inboxStore[$tKey]['messages'], -50);
                        }
                        $inboxStore[$tKey]['last_message'] = $msgText;
                        $inboxStore[$tKey]['last_customer_at'] = date('c');
                        $inboxStore[$tKey]['updated_at'] = date('c');
                        $inboxStore[$tKey]['status'] = 'open';
                        $inboxStore[$tKey]['unread_count'] = (int)($inboxStore[$tKey]['unread_count'] ?? 0) + 1;
                        $inboxChanged = true;
                    }
                }

                if (empty($sessions[$senderId])) continue;

                $sess = $sessions[$senderId];
                $sHandle = strtolower((string)($sess['handle'] ?? ''));
                $sTokenRec = get_ig_token_record($TOKENS_FILE, $sHandle, $sess['ig_user_id'] ?? $entryIgId);
                if (!$sTokenRec || empty($sTokenRec['access_token'])) continue;

                if (($sess['gate'] ?? '') === 'email') {
                    if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $msgText, $emMatch)) {
                        array_unshift($leadsList, [
                            'id'         => 'lead_' . round(microtime(true) * 1000),
                            'handle'     => $sHandle,
                            'username'   => $sess['username'] ?? 'instagram_user',
                            'email'      => strtolower($emMatch[0]),
                            'rule_name'  => $sess['rule']['name'] ?? 'Auto-DM',
                            'created_at' => date('c'),
                        ]);
                        unset($sessions[$senderId]);
                        $sendRes = send_instagram_dm($sTokenRec['access_token'], (string)($sTokenRec['ig_user_id'] ?? ''), ['id' => $senderId], (string)$sess['dm_text'], $sess['rule'] ?? [], $CLICKS_FILE, $senderId);
                        if (($sendRes['status'] ?? '') === 'delivered') {
                            foreach ($rules as &$r) {
                                if (($r['id'] ?? '') === ($sess['rule']['id'] ?? '')) {
                                    $r['total_dms'] = ($r['total_dms'] ?? 0) + 1;
                                    break;
                                }
                            }
                        }
                        array_unshift($logs, [
                            'id'                 => 'log_lead_' . round(microtime(true) * 1000),
                            'handle'             => $sHandle,
                            'media_id'           => (string)($sess['media_id'] ?? ''),
                            'comment_id'         => (string)($sess['comment_id'] ?? ''),
                            'commenter_username' => (string)($sess['username'] ?? 'instagram_user'),
                            'comment_text'       => 'Email shared: ' . strtolower($emMatch[0]),
                            'matched_keyword'    => 'EMAIL_LEAD',
                            'rule_name'          => (string)($sess['rule']['name'] ?? 'Auto-DM'),
                            'public_reply'       => '',
                            'dm_text'            => (string)$sess['dm_text'],
                            'reply_status'       => 'captured',
                            'status'             => $sendRes['status'],
                            'source'             => 'email_gate_unlocked',
                            'created_at'         => date('c'),
                        ]);
                    }
                } elseif (($sess['gate'] ?? '') === 'follow') {
                    if ($qrPayload === 'WOVZO_FOLLOW_DONE' || $msgText !== '') {
                        $followCheck = verify_ig_user_follows_creator($sTokenRec['access_token'], $senderId, $whDebugFile);
                        if (!empty($followCheck['username'])) {
                            $sess['username'] = $followCheck['username'];
                        }
                        $senderUser = (string)($sess['username'] ?? 'instagram_user');

                        if (!empty($followCheck['verified'])) {
                            if (!empty($sess['ask_email'])) {
                                $sess['gate'] = 'email';
                                $sessions[$senderId] = $sess;
                                $emPrompt = trim((string)($sess['rule']['ask_email_text'] ?? 'Awesome! Now reply with your email address to unlock your link!'));
                                $emPrompt = str_ireplace(['@{username}', '{username}', '@{handle}', '{handle}'], ["@$senderUser", $senderUser, "@$sHandle", "@$sHandle"], $emPrompt);
                                send_instagram_dm($sTokenRec['access_token'], (string)($sTokenRec['ig_user_id'] ?? ''), ['id' => $senderId], $emPrompt, ['dm_type' => 'text_only', 'account_safety' => false], $CLICKS_FILE, $senderId);
                            } else {
                                unset($sessions[$senderId]);
                                $sendRes = send_instagram_dm($sTokenRec['access_token'], (string)($sTokenRec['ig_user_id'] ?? ''), ['id' => $senderId], (string)$sess['dm_text'], $sess['rule'] ?? [], $CLICKS_FILE, $senderId);
                                if (($sendRes['status'] ?? '') === 'delivered') {
                                    foreach ($rules as &$r) {
                                        if (($r['id'] ?? '') === ($sess['rule']['id'] ?? '')) {
                                            $r['total_dms'] = ($r['total_dms'] ?? 0) + 1;
                                            break;
                                        }
                                    }
                                    if (!empty($sess['rule']['follow_up_enabled']) && !empty($sess['rule']['follow_up_text'])) {
                                        $fuDelay = max(30, (int)($sess['rule']['follow_up_delay_seconds'] ?? 600));
                                        $fuQueue = read_json($QUEUE_FILE);
                                        $fuQueue[] = [
                                            'id'                 => 'q_fu_' . round(microtime(true) * 1000) . '_' . mt_rand(10, 99),
                                            'kind'               => 'follow_up',
                                            'handle'             => $sHandle,
                                            'ig_user_id'         => (string)($sTokenRec['ig_user_id'] ?? ''),
                                            'media_id'           => (string)($sess['media_id'] ?? ''),
                                            'comment_id'         => (string)($sess['comment_id'] ?? ''),
                                            'commenter_username' => $senderUser,
                                            'matched_keyword'    => 'FOLLOW_GATE',
                                            'recipient'          => ['id' => $senderId],
                                            'dm_text'            => format_dm_variables($sess['rule']['follow_up_text'], $senderUser, 'FOLLOW_GATE', $sess['rule'] ?? [], $CLICKS_FILE),
                                            'rule'               => $sess['rule'] ?? [],
                                            'deliver_at'         => time() + $fuDelay,
                                        ];
                                        write_json($QUEUE_FILE, $fuQueue);
                                    }
                                }
                                array_unshift($logs, [
                                    'id'                 => 'log_fol_' . round(microtime(true) * 1000),
                                    'handle'             => $sHandle,
                                    'media_id'           => (string)($sess['media_id'] ?? ''),
                                    'comment_id'         => (string)($sess['comment_id'] ?? ''),
                                    'commenter_username' => $senderUser,
                                    'comment_text'       => 'Follow verified via Meta API',
                                    'matched_keyword'    => 'FOLLOW_GATE',
                                    'rule_name'          => (string)($sess['rule']['name'] ?? 'Auto-DM'),
                                    'public_reply'       => '',
                                    'dm_text'            => (string)$sess['dm_text'],
                                    'reply_status'       => 'verified',
                                    'status'             => $sendRes['status'],
                                    'source'             => 'follow_gate_unlocked',
                                    'created_at'         => date('c'),
                                ]);
                            }
                        } else {
                            // User is NOT following yet — keep them in follow gate & re-prompt with Quick Reply
                            $sessions[$senderId] = $sess;
                            $retryTpl = trim((string)($sess['rule']['ask_follow_retry_text'] ?? ''));
                            if ($retryTpl === '') {
                                $retryTpl = "Oops @{username}! Looks like you haven't followed @{$sHandle} yet 😅\nPlease follow @{$sHandle} first, then tap \"I'm following ✅\" again to unlock your link!";
                            }
                            $retryMsg = str_ireplace(
                                ['@{username}', '{username}', '@{handle}', '{handle}'],
                                ["@$senderUser", $senderUser, "@$sHandle", "@$sHandle"],
                                $retryTpl
                            );
                            ig_http_post_json(
                                "https://graph.instagram.com/v21.0/me/messages",
                                [
                                    'recipient' => ['id' => $senderId],
                                    'message'   => [
                                        'text'          => $retryMsg,
                                        'quick_replies' => [
                                            ['content_type' => 'text', 'title' => "I'm following ✅", 'payload' => 'WOVZO_FOLLOW_DONE'],
                                        ],
                                    ],
                                ],
                                ['Authorization: Bearer ' . $sTokenRec['access_token']]
                            );
                            array_unshift($logs, [
                                'id'                 => 'log_nofol_' . round(microtime(true) * 1000),
                                'handle'             => $sHandle,
                                'media_id'           => (string)($sess['media_id'] ?? ''),
                                'comment_id'         => (string)($sess['comment_id'] ?? ''),
                                'commenter_username' => $senderUser,
                                'comment_text'       => $followCheck['known']
                                    ? "Clicked \"I'm following\" but NOT following @$sHandle yet (re-prompted)"
                                    : ('Follow verification pending: ' . ($followCheck['error'] ?: 'retry requested')),
                                'matched_keyword'    => 'FOLLOW_GATE',
                                'rule_name'          => (string)($sess['rule']['name'] ?? 'Auto-DM'),
                                'public_reply'       => '',
                                'dm_text'            => $retryMsg,
                                'reply_status'       => $followCheck['known'] ? 'not_following' : 'verify_retry',
                                'status'             => 'awaiting_follow',
                                'source'             => 'follow_gate_blocked',
                                'created_at'         => date('c'),
                            ]);
                        }
                    }
                }
            }
            $leadsStore['sessions'] = $sessions;
            $leadsStore['leads'] = array_slice($leadsList, 0, 500);
            write_json($LEADS_FILE, $leadsStore);
            if ($inboxChanged) {
                write_json($INBOX_FILE, $inboxStore);
            }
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
// 0D. BACKGROUND CRON TICK / AUTO-REFRESH ALL 60-DAY IG TOKENS & DM QUEUE
// ------------------------------------------------------------------
if ($action === 'cron_tick' || $action === 'refresh_tokens') {
    $forceRefresh = !empty($_GET['force']) || !empty($body['force']);
    $tokensMap = read_json($TOKENS_FILE);
    $checked = 0;
    $refreshed = 0;
    $tokenStatus = [];
    foreach ($tokensMap as $k => $rec) {
        if (strpos($k, 'id:') === 0 || empty($rec['access_token']) || empty($rec['handle'])) continue;
        $checked++;
        $beforeExp = (string)($rec['expires_at'] ?? '');
        $afterRec = maybe_upgrade_ig_token($TOKENS_FILE, $rec, $forceRefresh);
        $afterExp = (string)($afterRec['expires_at'] ?? '');
        $didRefresh = ($afterExp !== '' && $afterExp !== $beforeExp);
        if ($didRefresh) $refreshed++;
        $expTs = $afterExp !== '' ? strtotime($afterExp) : 0;
        $daysLeft = $expTs > 0 ? round(($expTs - time()) / 86400, 1) : 0;
        $tokenStatus[] = [
            'handle'            => $afterRec['handle'],
            'expires_at'        => $afterExp,
            'days_left'         => $daysLeft,
            'refreshed_now'     => $didRefresh,
            'last_refreshed_at' => $afterRec['last_refreshed_at'] ?? null,
        ];
    }
    $queueProcessed = process_due_dm_queue($QUEUE_FILE, $TOKENS_FILE, $AUTOMATIONS_FILE, $LOGS_FILE, $CLICKS_FILE);
    echo json_encode([
        'success'          => true,
        'accounts_checked' => $checked,
        'tokens_refreshed' => $refreshed,
        'queue_processed'  => $queueProcessed,
        'tokens'           => $tokenStatus,
    ]);
    exit;
}

// ------------------------------------------------------------------
// 1. CONNECTION STATUS & AUTOMATION RULES (GET)
// ------------------------------------------------------------------
if ($action === 'get_automations' || ($action === '' && $_SERVER['REQUEST_METHOD'] === 'GET')) {
    if ($igConnected && $tokenRec) {
        $tokenRec = maybe_upgrade_ig_token($TOKENS_FILE, $tokenRec);
        $igConnected = !empty($tokenRec['access_token']);
    }
    $rules = read_json($AUTOMATIONS_FILE);
    $filtered = array_values(array_filter($rules, function($r) use ($handle) {
        if (empty($handle)) return false;
        return strtolower($r['handle'] ?? '') === $handle;
    }));
    $leadsStore = read_json($LEADS_FILE);
    $leadsCount = count(array_filter($leadsStore['leads'] ?? [], function($l) use ($handle) {
        return !empty($handle) && strtolower($l['handle'] ?? '') === $handle;
    }));
    echo json_encode([
        'success'      => true,
        'ig_connected' => $igConnected,
        'ig_user_id'   => $tokenRec['ig_user_id'] ?? null,
        'expires_at'   => $tokenRec['expires_at'] ?? null,
        'leads_count'  => $leadsCount,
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

    $rawButtons = is_array($body['dm_buttons'] ?? null) ? $body['dm_buttons'] : [];
    $cleanButtons = [];
    foreach ($rawButtons as $b) {
        if (!is_array($b)) continue;
        $bt = trim((string)($b['title'] ?? ''));
        $bu = trim((string)($b['url'] ?? ''));
        if ($bt !== '' && $bu !== '') {
            $cleanButtons[] = ['title' => mb_substr($bt, 0, 20), 'url' => $bu];
        }
        if (count($cleanButtons) >= 3) break;
    }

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
        'delay_value'              => max(0, (int)($body['delay_value'] ?? 0)),
        'delay_unit'               => (string)($body['delay_unit'] ?? 'instant'),
        'delay_seconds'            => max(0, (int)($body['delay_seconds'] ?? 0)),
        'ask_follow'               => !empty($body['ask_follow']),
        'ask_follow_text'          => trim((string)($body['ask_follow_text'] ?? '')),
        'ask_follow_retry_text'    => trim((string)($body['ask_follow_retry_text'] ?? '')),
        'ask_email'                => !empty($body['ask_email']),
        'ask_email_text'           => trim((string)($body['ask_email_text'] ?? '')),
        'dm_type'                  => (string)($body['dm_type'] ?? 'text_button'),
        'dm_image_url'             => trim((string)($body['dm_image_url'] ?? '')),
        'dm_buttons'               => $cleanButtons,
        'track_clicks'             => !isset($body['track_clicks']) || !empty($body['track_clicks']),
        'account_safety'           => !isset($body['account_safety']) || !empty($body['account_safety']),
        'follow_up_enabled'        => !empty($body['follow_up_enabled']),
        'follow_up_delay_seconds'  => max(30, (int)($body['follow_up_delay_seconds'] ?? 600)),
        'follow_up_text'           => trim((string)($body['follow_up_text'] ?? '')),
        'is_active'                => isset($body['is_active']) ? (bool)$body['is_active'] : true,
        'public_reply_templates'   => $publicReplies,
        'dm_template'              => $body['dm_template'] ?? '',
        'affiliate_link'           => $body['affiliate_link'] ?? '',
        'coupon_code'              => $body['coupon_code'] ?? '',
        'total_replies'            => $existingIndex >= 0 ? ($rules[$existingIndex]['total_replies'] ?? 0) : 0,
        'total_dms'                => $existingIndex >= 0 ? ($rules[$existingIndex]['total_dms'] ?? 0) : 0,
        'total_clicks'             => $existingIndex >= 0 ? ($rules[$existingIndex]['total_clicks'] ?? 0) : 0,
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
                $cTs = !empty($c['timestamp']) ? strtotime((string)$c['timestamp']) : 0;
                // Meta Private Replies expire after 7 days; skip older comments cleanly
                if ($cTs > 0 && (time() - $cTs) > (6 * 86400)) {
                    continue;
                }
                $cId = (string)($c['id'] ?? '');
                $cText = trim((string)($c['text'] ?? ''));
                $cUser = (string)($c['username'] ?? $c['from']['username'] ?? '');
                if (process_instagram_comment($rules, $logs, $curTokenRec, $curHandle, $igUserId, $mId, $cId, $cText, $cUser, 'meta_comment_sync', $mediaMetaById[$mId] ?? [], ['clicks' => $CLICKS_FILE, 'queue' => $QUEUE_FILE, 'leads' => $LEADS_FILE])) {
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

    // Deliver any due delayed or follow-up DMs
    $queueProcessed = process_due_dm_queue($QUEUE_FILE, $TOKENS_FILE, $AUTOMATIONS_FILE, $LOGS_FILE, $CLICKS_FILE);
    if ($queueProcessed > 0) {
        $logs = read_json($LOGS_FILE);
    }

    $filteredLogs = ($handle === 'all' || $handle === '')
        ? $logs
        : array_values(array_filter($logs, function($l) use ($handle) {
            return strtolower($l['handle'] ?? '') === $handle;
        }));

    echo json_encode([
        'success'        => true,
        'scanned_media'  => $scannedMediaTotal,
        'comments_seen'  => $commentsSeen,
        'triggered'      => $triggered + $queueProcessed,
        'queue_sent'     => $queueProcessed,
        'errors'         => $scanErrors,
        'logs'           => $filteredLogs,
    ]);
    exit;
}

// ------------------------------------------------------------------
// 6B. GET CAPTURED EMAIL LEADS
// ------------------------------------------------------------------
if ($action === 'get_leads') {
    $leadsStore = read_json($LEADS_FILE);
    $filteredLeads = array_values(array_filter($leadsStore['leads'] ?? [], function($l) use ($handle) {
        return !empty($handle) && strtolower($l['handle'] ?? '') === $handle;
    }));
    echo json_encode(['success' => true, 'leads' => $filteredLeads]);
    exit;
}

// ------------------------------------------------------------------
// 6. GET REAL ACTIVITY LOGS (Only real webhook/API events)
// ------------------------------------------------------------------
if ($action === 'get_logs') {
    process_due_dm_queue($QUEUE_FILE, $TOKENS_FILE, $AUTOMATIONS_FILE, $LOGS_FILE, $CLICKS_FILE);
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

// ------------------------------------------------------------------
// 10. HUMAN AGENT LIVE SUPPORT INBOX (7-Day Manual Support Window)
// ------------------------------------------------------------------
if ($action === 'get_support_inbox') {
    $inboxStore = read_json($INBOX_FILE);
    $doSync = isset($_GET['sync']) && $_GET['sync'] === '1';

    if ($doSync && $igConnected && !empty($tokenRec['access_token']) && !empty($handle)) {
        $accessToken = $tokenRec['access_token'];
        $convResp = ig_http_get(
            "https://graph.instagram.com/v21.0/me/conversations?" . http_build_query([
                'fields' => 'id,updated_time,participants,messages.limit(10){id,message,from,created_time}',
                'limit'  => 10,
            ]),
            ['Authorization: Bearer ' . $accessToken]
        );
        if ($convResp['code'] >= 200 && $convResp['code'] < 300 && !empty($convResp['body']['data'])) {
            $myIgId = (string)($tokenRec['ig_user_id'] ?? '');
            foreach ($convResp['body']['data'] as $conv) {
                $peerId = '';
                $peerName = 'Instagram Customer';
                foreach (($conv['participants']['data'] ?? []) as $p) {
                    $pid = (string)($p['id'] ?? '');
                    $pname = strtolower((string)($p['username'] ?? ''));
                    if ($pid !== '' && $pid !== $myIgId && $pname !== $handle) {
                        $peerId = $pid;
                        $peerName = (string)($p['username'] ?? ($p['name'] ?? 'Instagram User'));
                        break;
                    }
                }
                if ($peerId === '') continue;
                $tKey = $handle . ':' . $peerId;
                $msgs = [];
                $rawMsgs = array_reverse($conv['messages']['data'] ?? []);
                foreach ($rawMsgs as $m) {
                    $fromUser = strtolower((string)($m['from']['username'] ?? ''));
                    $fromId = (string)($m['from']['id'] ?? '');
                    $isAgent = ($fromUser === $handle || ($myIgId !== '' && $fromId === $myIgId));
                    $msgs[] = [
                        'id'        => (string)($m['id'] ?? ''),
                        'sender'    => $isAgent ? 'agent' : 'customer',
                        'text'      => (string)($m['message'] ?? ''),
                        'timestamp' => (string)($m['created_time'] ?? date('c')),
                    ];
                }
                if (!empty($msgs)) {
                    $lastMsg = end($msgs);
                    $existing = $inboxStore[$tKey] ?? [];
                    $inboxStore[$tKey] = [
                        'thread_key'       => $tKey,
                        'conversation_id'  => (string)($conv['id'] ?? ''),
                        'handle'           => $handle,
                        'sender_id'        => $peerId,
                        'sender_name'      => $peerName,
                        'status'           => $existing['status'] ?? 'open',
                        'last_message'     => (string)($lastMsg['text'] ?? ''),
                        'last_customer_at' => (string)($conv['updated_time'] ?? date('c')),
                        'updated_at'       => (string)($conv['updated_time'] ?? date('c')),
                        'unread_count'     => (int)($existing['unread_count'] ?? 0),
                        'messages'         => $msgs,
                    ];
                }
            }
            write_json($INBOX_FILE, $inboxStore);
        }
    }

    $threads = array_values(array_filter($inboxStore, function($t) use ($handle) {
        if (!is_array($t)) return false;
        if (empty($handle)) return false;
        return strtolower((string)($t['handle'] ?? '')) === $handle;
    }));
    usort($threads, function($a, $b) {
        return strcmp((string)($b['updated_at'] ?? ''), (string)($a['updated_at'] ?? ''));
    });

    echo json_encode([
        'success'      => true,
        'ig_connected' => $igConnected,
        'threads'      => $threads,
    ]);
    exit;
}

if ($action === 'send_human_reply') {
    $recipientId = trim((string)($body['recipient_id'] ?? ''));
    $replyText   = trim((string)($body['message'] ?? ''));
    $agentName   = trim((string)($body['agent_name'] ?? 'Wovzo Support Agent'));

    if (!$igConnected || empty($tokenRec['access_token'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Connect your Instagram Professional account first to send Human Agent support replies.']);
        exit;
    }
    if ($recipientId === '' || $replyText === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Recipient ID and manual reply message are required.']);
        exit;
    }

    $accessToken = $tokenRec['access_token'];
    $payload = [
        'recipient'      => ['id' => $recipientId],
        'message'        => ['text' => $replyText],
        'messaging_type' => 'MESSAGE_TAG',
        'tag'            => 'HUMAN_AGENT',
    ];
    $sendResp = ig_http_post_json("https://graph.instagram.com/v21.0/me/messages", $payload, ['Authorization: Bearer ' . $accessToken]);
    $usedTag = 'HUMAN_AGENT';

    // Fallback inside standard 24h window if HUMAN_AGENT permission is still pending App Review
    if ($sendResp['code'] < 200 || $sendResp['code'] >= 300) {
        $stdResp = ig_http_post_json(
            "https://graph.instagram.com/v21.0/me/messages",
            ['recipient' => ['id' => $recipientId], 'message' => ['text' => $replyText]],
            ['Authorization: Bearer ' . $accessToken]
        );
        if ($stdResp['code'] >= 200 && $stdResp['code'] < 300) {
            $sendResp = $stdResp;
            $usedTag = 'RESPONSE_24H';
        }
    }

    if ($sendResp['code'] < 200 || $sendResp['code'] >= 300) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error'   => $sendResp['body']['error']['message'] ?? 'Meta Graph API rejected the support reply.',
            'details' => $sendResp['body'],
        ]);
        exit;
    }

    $inboxStore = read_json($INBOX_FILE);
    $tKey = $handle . ':' . $recipientId;
    if (empty($inboxStore[$tKey])) {
        $inboxStore[$tKey] = [
            'thread_key'       => $tKey,
            'handle'           => $handle,
            'sender_id'        => $recipientId,
            'sender_name'      => 'ig_user_' . substr($recipientId, -4),
            'status'           => 'open',
            'last_message'     => $replyText,
            'last_customer_at' => date('c'),
            'updated_at'       => date('c'),
            'unread_count'     => 0,
            'messages'         => [],
        ];
    }
    $inboxStore[$tKey]['messages'][] = [
        'id'         => (string)($sendResp['body']['message_id'] ?? ('ag_' . round(microtime(true) * 1000))),
        'sender'     => 'agent',
        'agent_name' => $agentName,
        'tag'        => $usedTag,
        'text'       => $replyText,
        'timestamp'  => date('c'),
    ];
    $inboxStore[$tKey]['last_message'] = $replyText;
    $inboxStore[$tKey]['updated_at'] = date('c');
    $inboxStore[$tKey]['unread_count'] = 0;
    write_json($INBOX_FILE, $inboxStore);

    $logs = read_json($LOGS_FILE);
    array_unshift($logs, [
        'id'                 => 'log_ha_' . round(microtime(true) * 1000),
        'handle'             => $handle,
        'media_id'           => '',
        'comment_id'         => '',
        'commenter_username' => (string)($inboxStore[$tKey]['sender_name'] ?? $recipientId),
        'comment_text'       => 'Manual Human Support Reply',
        'matched_keyword'    => $usedTag,
        'rule_name'          => 'Human Agent Support Inbox',
        'public_reply'       => '',
        'dm_text'            => $replyText,
        'reply_status'       => 'manual_agent',
        'status'             => 'delivered',
        'source'             => 'human_agent_inbox',
        'created_at'         => date('c'),
    ]);
    if (count($logs) > 200) $logs = array_slice($logs, 0, 200);
    write_json($LOGS_FILE, $logs);

    echo json_encode([
        'success'  => true,
        'used_tag' => $usedTag,
        'thread'   => $inboxStore[$tKey],
    ]);
    exit;
}

if ($action === 'update_ticket_status') {
    $tKey = trim((string)($body['thread_key'] ?? ''));
    $newStatus = strtolower(trim((string)($body['status'] ?? 'resolved'))) === 'open' ? 'open' : 'resolved';
    $inboxStore = read_json($INBOX_FILE);
    if ($tKey !== '' && isset($inboxStore[$tKey])) {
        $inboxStore[$tKey]['status'] = $newStatus;
        $inboxStore[$tKey]['unread_count'] = 0;
        write_json($INBOX_FILE, $inboxStore);
        echo json_encode(['success' => true, 'thread' => $inboxStore[$tKey]]);
        exit;
    }
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Support thread not found.']);
    exit;
}

// ------------------------------------------------------------------
// 11. REAL ACCOUNT INSIGHTS (instagram_business_manage_insights)
// ------------------------------------------------------------------
if ($action === 'get_insights') {
    if (!$igConnected || empty($tokenRec['access_token'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Connect your Instagram Professional account first to load Insights.']);
        exit;
    }
    $accessToken = $tokenRec['access_token'];
    $meResp = ig_http_get(
        "https://graph.instagram.com/v21.0/me?" . http_build_query([
            'fields'       => 'id,user_id,username,name,followers_count,follows_count,media_count,profile_picture_url',
            'access_token' => $accessToken,
        ])
    );
    $igId = (string)($meResp['body']['user_id'] ?? ($meResp['body']['id'] ?? ($tokenRec['ig_user_id'] ?? 'me')));
    $insResp = ig_http_get(
        "https://graph.instagram.com/v21.0/{$igId}/insights?" . http_build_query([
            'metric'       => 'reach,profile_views,accounts_engaged,total_interactions',
            'metric_type'  => 'total_value',
            'period'       => 'day',
            'access_token' => $accessToken,
        ])
    );
    // Fallback without metric_type if Graph version rejects total_value for one metric
    if ($insResp['code'] < 200 || $insResp['code'] >= 300) {
        $insResp = ig_http_get(
            "https://graph.instagram.com/v21.0/{$igId}/insights?" . http_build_query([
                'metric'       => 'reach,profile_views',
                'period'       => 'day',
                'access_token' => $accessToken,
            ])
        );
    }

    $metrics = [];
    foreach (($insResp['body']['data'] ?? []) as $row) {
        $name = (string)($row['name'] ?? '');
        $val = $row['total_value']['value'] ?? ($row['values'][0]['value'] ?? 0);
        if ($name !== '') {
            $metrics[] = [
                'name'  => $name,
                'title' => (string)($row['title'] ?? ucwords(str_replace('_', ' ', $name))),
                'value' => $val,
            ];
        }
    }

    echo json_encode([
        'success'        => true,
        'ig_user_id'     => $igId,
        'profile'        => $meResp['body'] ?? [],
        'insights_code'  => $insResp['code'],
        'insights_error' => $insResp['body']['error']['message'] ?? null,
        'metrics'        => $metrics,
    ]);
    exit;
}

if ($action === 'check_publish_limit') {
    if (!$igConnected || empty($tokenRec['access_token'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Connect your Instagram Professional account first.']);
        exit;
    }
    $accessToken = $tokenRec['access_token'];
    $igId = (string)($tokenRec['ig_user_id'] ?? 'me');
    $limResp = ig_http_get(
        "https://graph.instagram.com/v21.0/{$igId}/content_publishing_limit?" . http_build_query([
            'fields'       => 'quota_usage,config',
            'access_token' => $accessToken,
        ])
    );
    echo json_encode([
        'success'    => ($limResp['code'] >= 200 && $limResp['code'] < 300),
        'ig_user_id' => $igId,
        'http_code'  => $limResp['code'],
        'response'   => $limResp['body'],
    ]);
    exit;
}

echo json_encode([
    'service'      => 'Wovzo Instagram Real Meta Graph API Engine',
    'status'       => 'online',
    'version'      => '3.0.0-real',
    'ig_connected' => $igConnected,
]);
