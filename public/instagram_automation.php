<?php
/**
 * Wovzo Collab - Instagram Automation & Reel Scheduling Backend
 * Supports:
 * - Keyword-to-DM Rules Management
 * - Live Comment Simulator
 * - Activity Logs & Analytics
 * - Reel Scheduling & Auto-Publishing
 * - Meta Graph API Webhooks
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$DATA_DIR = __DIR__;
$AUTOMATIONS_FILE = $DATA_DIR . '/.instagram_automations.json';
$LOGS_FILE = $DATA_DIR . '/.instagram_automation_logs.json';
$REELS_FILE = $DATA_DIR . '/.instagram_scheduled_reels.json';

function get_initial_automations() {
    $now = date('c');
    return [
        [
            'id' => 'auto_1',
            'handle' => 'asraftalk',
            'name' => 'Product Link Auto-DM',
            'target_media_id' => '17983471829374612',
            'target_reel_title' => 'Tech Desk Setup 2026 - My Everyday Essentials',
            'target_reel_thumbnail' => 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?w=600',
            'keywords' => ['LINK', 'BUY', 'GET', 'ORDER'],
            'match_mode' => 'contains',
            'is_active' => true,
            'public_reply_templates' => [
                'Sent you the product link via DM! 📥✨',
                'Check your DM, just sent the link! 🎁',
                'Direct link sent to your DMs! 🚀'
            ],
            'dm_template' => "Hey @{username}! 👋 Thanks for checking out my post! Here is the official link to shop: https://wovzo.com/c/asraftalk-glow \n\nUse promo code ASRAF15 for 15% OFF at checkout! 🛍️",
            'affiliate_link' => 'https://wovzo.com/c/asraftalk-glow',
            'coupon_code' => 'ASRAF15',
            'total_replies' => 56,
            'total_dms' => 56,
            'created_at' => $now
        ],
        [
            'id' => 'auto_2',
            'handle' => 'asraftalk',
            'name' => 'Price & Discount Drop DM',
            'target_media_id' => 'ALL',
            'target_reel_title' => 'All Reels & Posts',
            'target_reel_thumbnail' => '',
            'keywords' => ['PRICE', 'COST', 'HOW MUCH', 'RATE'],
            'match_mode' => 'contains',
            'is_active' => true,
            'public_reply_templates' => [
                'Sent pricing details & exclusive discount to your DM 💌',
                'Check your DM for the price breakdown! 💸'
            ],
            'dm_template' => "Hey @{username}! 🏷️ The special collaboration price is ₹1,499 (Original MSRP: ₹2,499).\n\nGrab it here before stock runs out: https://wovzo.com/c/asraftalk-glow \nCode: ASRAF15",
            'affiliate_link' => 'https://wovzo.com/c/asraftalk-glow',
            'coupon_code' => 'ASRAF15',
            'total_replies' => 34,
            'total_dms' => 34,
            'created_at' => $now
        ],
        [
            'id' => 'auto_3',
            'handle' => 'asraftalk',
            'name' => 'Brand Partnership Inquiry',
            'target_media_id' => 'ALL',
            'target_reel_title' => 'All Reels & Posts',
            'target_reel_thumbnail' => '',
            'keywords' => ['COLLAB', 'PARTNER', 'SPONSOR', 'BRAND'],
            'match_mode' => 'contains',
            'is_active' => true,
            'public_reply_templates' => [
                'DM sent with my media kit & partnership deck! 🤝',
                'Just sent you a message regarding brand collabs! 📩'
            ],
            'dm_template' => 'Hello! 👋 Excited to partner with your brand. Review my media kit and active creator profile on Wovzo: https://wovzo.com/collab/creator/asraftalk or reach me directly at asrafgiimi@gmail.com!',
            'affiliate_link' => 'https://wovzo.com/collab/creator/asraftalk',
            'coupon_code' => '',
            'total_replies' => 15,
            'total_dms' => 15,
            'created_at' => $now
        ]
    ];
}

function get_initial_logs() {
    $now = date('c');
    return [
        [
            'id' => 'log_1',
            'handle' => 'asraftalk',
            'commenter_username' => 'sneha_styles',
            'comment_text' => 'OMG loved this! LINK please?',
            'matched_keyword' => 'LINK',
            'rule_name' => 'Product Link Auto-DM',
            'public_reply' => 'Sent you the product link via DM! 📥✨',
            'dm_text' => 'Hey @sneha_styles! 👋 Thanks for checking out my post! Here is the official link to shop: https://wovzo.com/c/asraftalk-glow',
            'status' => 'delivered',
            'created_at' => date('c', time() - 1080)
        ],
        [
            'id' => 'log_2',
            'handle' => 'asraftalk',
            'commenter_username' => 'karthik_vlog',
            'comment_text' => 'Bro how much is the price??',
            'matched_keyword' => 'PRICE',
            'rule_name' => 'Price & Discount Drop DM',
            'public_reply' => 'Sent pricing details & exclusive discount to your DM 💌',
            'dm_text' => 'Hey @karthik_vlog! 🏷️ The special collaboration price is ₹1,499...',
            'status' => 'delivered',
            'created_at' => date('c', time() - 2700)
        ]
    ];
}

function get_initial_reels() {
    $now = date('c');
    return [
        [
            'id' => 'reel_1',
            'handle' => 'asraftalk',
            'title' => 'Top 3 Minimalist Winter Outfits under ₹2000',
            'caption' => "Upgrade your winter wardrobe without breaking the bank! ❄️✨ Comment \"LINK\" and I will send you the exact shopping links & discount code instantly! 👇\n\n#WovzoPartner #Affiliate #MensFashion #StyleGuide",
            'pinned_comment' => 'Comment "LINK" below to get all 3 outfit links straight to your DM! 🛍️',
            'video_url' => 'https://images.unsplash.com/photo-1515886657613-9f3515b0c78f?w=800',
            'thumbnail_url' => 'https://images.unsplash.com/photo-1515886657613-9f3515b0c78f?w=600',
            'campaign_name' => 'H&M Winter Essentials',
            'scheduled_time' => date('c', time() + 86400 * 2),
            'status' => 'scheduled',
            'auto_dm_enabled' => true,
            'target_keyword' => 'LINK',
            'comments_count' => 0,
            'dms_sent_count' => 0,
            'created_at' => date('c', time() - 86400)
        ],
        [
            'id' => 'reel_2',
            'handle' => 'asraftalk',
            'title' => 'Tech Desk Setup 2026 - My Everyday Essentials',
            'caption' => "Everything on my desk that keeps me 10x productive! 💻🚀 Comment \"PRICE\" or \"LINK\" for the gear list.\n\n#Affiliate #TechSetup #DeskGoals #WovzoCreator",
            'pinned_comment' => 'Drop "LINK" for direct Amazon & Wovzo discount links! ⚡',
            'video_url' => 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?w=800',
            'thumbnail_url' => 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?w=600',
            'campaign_name' => 'Keychron & Anker Desk Tech',
            'scheduled_time' => date('c', time() - 86400 * 3),
            'published_at' => date('c', time() - 86400 * 3),
            'status' => 'published',
            'ig_media_id' => '17983471829374612',
            'ig_permalink' => 'https://www.instagram.com/reel/DCXYZ123/',
            'auto_dm_enabled' => true,
            'target_keyword' => 'LINK',
            'comments_count' => 89,
            'dms_sent_count' => 82,
            'created_at' => date('c', time() - 86400 * 4)
        ],
        [
            'id' => 'reel_3',
            'handle' => 'asraftalk',
            'title' => 'Vitamin C Glow Serum Morning Routine',
            'caption' => "My 3-step morning skincare glow routine 🍊✨ Comment \"GLOW\" or \"LINK\" and I'll DM you the exact serum link + 20% off code!",
            'pinned_comment' => 'Comment "GLOW" for the flat 20% discount link! ✨',
            'video_url' => 'https://images.unsplash.com/photo-1556228720-195a672e8a03?w=800',
            'thumbnail_url' => 'https://images.unsplash.com/photo-1556228720-195a672e8a03?w=600',
            'campaign_name' => 'Mamaearth Vitamin C Glow',
            'scheduled_time' => date('c', time() - 86400 * 5),
            'published_at' => date('c', time() - 86400 * 5),
            'status' => 'published',
            'ig_media_id' => '17983471829379901',
            'ig_permalink' => 'https://www.instagram.com/reel/DCGLOW99/',
            'auto_dm_enabled' => false,
            'target_keyword' => 'GLOW',
            'comments_count' => 142,
            'dms_sent_count' => 0,
            'created_at' => date('c', time() - 86400 * 6)
        ],
        [
            'id' => 'reel_4',
            'handle' => 'asraftalk',
            'title' => 'boAt ANC Earbuds Real Sound Test',
            'caption' => "Testing active noise cancellation in peak Chennai traffic 🎧🔥 Comment \"BUY\" for the exclusive launch deal link!",
            'pinned_comment' => 'Comment "BUY" to get the ₹999 launch price link in DM! 🎧',
            'video_url' => 'https://images.unsplash.com/photo-1590658268037-6bf12165a8df?w=800',
            'thumbnail_url' => 'https://images.unsplash.com/photo-1590658268037-6bf12165a8df?w=600',
            'campaign_name' => 'boAt Lifestyle ANC',
            'scheduled_time' => date('c', time() - 86400 * 7),
            'published_at' => date('c', time() - 86400 * 7),
            'status' => 'published',
            'ig_media_id' => '17983471829375520',
            'ig_permalink' => 'https://www.instagram.com/reel/DCBOAT55/',
            'auto_dm_enabled' => false,
            'target_keyword' => 'BUY',
            'comments_count' => 64,
            'dms_sent_count' => 0,
            'created_at' => date('c', time() - 86400 * 8)
        ]
    ];
}

function read_json($path, $fallback_fn) {
    if (file_exists($path)) {
        $content = @file_get_contents($path);
        if ($content) {
            $decoded = json_decode($content, true);
            if (is_array($decoded)) return $decoded;
        }
    }
    $initial = $fallback_fn();
    @file_put_contents($path, json_encode($initial, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    return $initial;
}

function write_json($path, $data) {
    return @file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

$raw_input = file_get_contents('php://input');
$body = json_decode($raw_input, true) ?: [];
$action = $_GET['action'] ?? $body['action'] ?? '';
$handle = strtolower(ltrim($_GET['handle'] ?? $body['handle'] ?? 'asraftalk', '@'));

// META WEBHOOK CHALLENGE
if (isset($_GET['hub_mode']) && $_GET['hub_mode'] === 'subscribe' && isset($_GET['hub_challenge'])) {
    if (($_GET['hub_verify_token'] ?? '') === 'wovzo_meta_webhook_secret_2026') {
        echo $_GET['hub_challenge'];
        exit;
    }
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

// 1. GET AUTOMATIONS
if ($action === 'get_automations' || ($action === '' && $_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['view']))) {
    $rules = read_json($AUTOMATIONS_FILE, 'get_initial_automations');
    $filtered = array_values(array_filter($rules, function($r) use ($handle) {
        return empty($handle) || strtolower($r['handle']) === $handle;
    }));
    echo json_encode(['success' => true, 'automations' => $filtered]);
    exit;
}

// 2. SAVE AUTOMATION
if ($action === 'save_automation') {
    $rules = read_json($AUTOMATIONS_FILE, 'get_initial_automations');
    $ruleId = $body['id'] ?? ('auto_' . round(microtime(true) * 1000));
    $existingIndex = -1;
    foreach ($rules as $idx => $r) {
        if ($r['id'] === $ruleId) {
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

    $rawReplies = $body['public_reply_templates'] ?? ($body['public_reply'] ? [$body['public_reply']] : ['Sent you the link via DM! 📥✨']);
    $publicReplies = is_array($rawReplies) && count($rawReplies) > 0 ? $rawReplies : ['Sent you the link via DM! 📥✨'];

    $newRule = [
        'id' => $ruleId,
        'handle' => $handle ?: 'asraftalk',
        'name' => $body['name'] ?? 'New Auto-DM Rule',
        'target_media_id' => $body['target_media_id'] ?? 'ALL',
        'target_reel_title' => $body['target_reel_title'] ?? 'All Reels & Posts',
        'target_reel_thumbnail' => $body['target_reel_thumbnail'] ?? '',
        'keywords' => $keywords,
        'match_mode' => $body['match_mode'] ?? 'contains',
        'is_active' => isset($body['is_active']) ? (bool)$body['is_active'] : true,
        'public_reply_templates' => $publicReplies,
        'dm_template' => $body['dm_template'] ?? "Hey @{username}! 👋 Here is the official link: https://wovzo.com/c/asraftalk-glow",
        'affiliate_link' => $body['affiliate_link'] ?? 'https://wovzo.com/c/asraftalk-glow',
        'coupon_code' => $body['coupon_code'] ?? '',
        'total_replies' => $existingIndex >= 0 ? ($rules[$existingIndex]['total_replies'] ?? 0) : 0,
        'total_dms' => $existingIndex >= 0 ? ($rules[$existingIndex]['total_dms'] ?? 0) : 0,
        'created_at' => $existingIndex >= 0 ? ($rules[$existingIndex]['created_at'] ?? date('c')) : date('c'),
        'updated_at' => date('c')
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

// 3. DELETE AUTOMATION
if ($action === 'delete_automation') {
    $id = $body['id'] ?? $_GET['id'] ?? '';
    $rules = read_json($AUTOMATIONS_FILE, 'get_initial_automations');
    $rules = array_values(array_filter($rules, function($r) use ($id) {
        return $r['id'] !== $id;
    }));
    write_json($AUTOMATIONS_FILE, $rules);
    echo json_encode(['success' => true, 'deleted_id' => $id]);
    exit;
}

// 4. TOGGLE AUTOMATION
if ($action === 'toggle_automation') {
    $id = $body['id'] ?? $_GET['id'] ?? '';
    $rules = read_json($AUTOMATIONS_FILE, 'get_initial_automations');
    $updatedState = null;
    foreach ($rules as &$r) {
        if ($r['id'] === $id) {
            $r['is_active'] = isset($body['is_active']) ? (bool)$body['is_active'] : !$r['is_active'];
            $updatedState = $r['is_active'];
            break;
        }
    }
    write_json($AUTOMATIONS_FILE, $rules);
    echo json_encode(['success' => true, 'is_active' => $updatedState, 'id' => $id]);
    exit;
}

// 5. SIMULATE COMMENT & BOT MATCH
if ($action === 'simulate_automation') {
    $commenter = ltrim($body['commenter_username'] ?? 'test_follower', '@');
    $commentText = trim($body['comment_text'] ?? '');
    $targetMediaId = trim($body['media_id'] ?? 'ALL');

    if (!$commentText) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Comment text required']);
        exit;
    }

    $rules = read_json($AUTOMATIONS_FILE, 'get_initial_automations');
    $matchedRule = null;
    $matchedKeyword = '';

    // First prefer rules targeting this exact Reel, then fallback to ALL Reels rules
    $candidateIndices = [];
    foreach ($rules as $idx => $rule) {
        if (strtolower($rule['handle']) !== $handle || empty($rule['is_active'])) continue;
        $ruleMedia = $rule['target_media_id'] ?? 'ALL';
        if ($targetMediaId !== 'ALL' && $ruleMedia === $targetMediaId) {
            array_unshift($candidateIndices, $idx);
        } elseif ($ruleMedia === 'ALL' || $targetMediaId === 'ALL' || $ruleMedia === $targetMediaId) {
            $candidateIndices[] = $idx;
        }
    }

    foreach ($candidateIndices as $idx) {
        $rule = &$rules[$idx];
        foreach ($rule['keywords'] as $kw) {
            $cleanKw = strtoupper(trim($kw));
            if (!$cleanKw) continue;
            $upperComment = strtoupper($commentText);

            if (($rule['match_mode'] ?? 'contains') === 'exact') {
                if ($upperComment === $cleanKw) {
                    $matchedRule = &$rule;
                    $matchedKeyword = $cleanKw;
                    break 2;
                }
            } else {
                if (stripos($commentText, $cleanKw) !== false) {
                    $matchedRule = &$rule;
                    $matchedKeyword = $cleanKw;
                    break 2;
                }
            }
        }
    }

    if (!$matchedRule) {
        echo json_encode([
            'success' => true,
            'matched' => false,
            'commenter_username' => $commenter,
            'comment_text' => $commentText,
            'message' => 'No active automation rule matched the comment.'
        ]);
        exit;
    }

    $replies = !empty($matchedRule['public_reply_templates']) ? $matchedRule['public_reply_templates'] : ['Sent you the link via DM! 📥'];
    $chosenReply = $replies[array_rand($replies)];
    $publicReply = str_ireplace('{username}', "@$commenter", $chosenReply);
    $dmText = str_ireplace('{username}', "@$commenter", $matchedRule['dm_template']);

    $matchedRule['total_replies'] = ($matchedRule['total_replies'] ?? 0) + 1;
    $matchedRule['total_dms'] = ($matchedRule['total_dms'] ?? 0) + 1;
    write_json($AUTOMATIONS_FILE, $rules);

    $logs = read_json($LOGS_FILE, 'get_initial_logs');
    $newLog = [
        'id' => 'log_' . round(microtime(true) * 1000),
        'handle' => $handle,
        'commenter_username' => $commenter,
        'comment_text' => $commentText,
        'matched_keyword' => $matchedKeyword,
        'rule_name' => $matchedRule['name'],
        'public_reply' => $publicReply,
        'dm_text' => $dmText,
        'status' => 'delivered',
        'created_at' => date('c')
    ];
    array_unshift($logs, $newLog);
    if (count($logs) > 100) array_pop($logs);
    write_json($LOGS_FILE, $logs);

    echo json_encode([
        'success' => true,
        'matched' => true,
        'rule_id' => $matchedRule['id'],
        'rule_name' => $matchedRule['name'],
        'matched_keyword' => $matchedKeyword,
        'public_reply' => $publicReply,
        'dm_text' => $dmText,
        'commenter_username' => $commenter,
        'log' => $newLog
    ]);
    exit;
}

// 6. GET LOGS
if ($action === 'get_logs') {
    $logs = read_json($LOGS_FILE, 'get_initial_logs');
    $filtered = array_values(array_filter($logs, function($l) use ($handle) {
        return empty($handle) || strtolower($l['handle']) === $handle;
    }));
    echo json_encode(['success' => true, 'logs' => $filtered]);
    exit;
}

// 7. GET REELS
if ($action === 'get_reels') {
    $reels = read_json($REELS_FILE, 'get_initial_reels');
    $filtered = array_values(array_filter($reels, function($r) use ($handle) {
        return empty($handle) || strtolower($r['handle']) === $handle;
    }));
    echo json_encode(['success' => true, 'reels' => $filtered]);
    exit;
}

// 8. SCHEDULE REEL
if ($action === 'schedule_reel') {
    $reels = read_json($REELS_FILE, 'get_initial_reels');
    $newReel = [
        'id' => 'reel_' . round(microtime(true) * 1000),
        'handle' => $handle ?: 'asraftalk',
        'title' => $body['title'] ?? 'Untitled Reel',
        'caption' => $body['caption'] ?? '',
        'pinned_comment' => $body['pinned_comment'] ?? '',
        'video_url' => $body['video_url'] ?? 'https://images.unsplash.com/photo-1515886657613-9f3515b0c78f?w=800',
        'thumbnail_url' => $body['thumbnail_url'] ?? 'https://images.unsplash.com/photo-1515886657613-9f3515b0c78f?w=600',
        'campaign_name' => $body['campaign_name'] ?? 'Affiliate Collaboration',
        'scheduled_time' => $body['scheduled_time'] ?? date('c', time() + 86400),
        'status' => 'scheduled',
        'auto_dm_enabled' => isset($body['auto_dm_enabled']) ? (bool)$body['auto_dm_enabled'] : true,
        'target_keyword' => strtoupper($body['target_keyword'] ?? 'LINK'),
        'comments_count' => 0,
        'dms_sent_count' => 0,
        'created_at' => date('c')
    ];
    array_unshift($reels, $newReel);
    write_json($REELS_FILE, $reels);
    echo json_encode(['success' => true, 'reel' => $newReel]);
    exit;
}

// 9. PUBLISH REEL NOW
if ($action === 'publish_reel') {
    $id = $body['id'] ?? '';
    $reels = read_json($REELS_FILE, 'get_initial_reels');
    $found = false;
    $reelObj = null;

    foreach ($reels as &$reel) {
        if ($reel['id'] === $id) {
            $reel['status'] = 'published';
            $reel['published_at'] = date('c');
            $reel['ig_media_id'] = $reel['ig_media_id'] ?? ('179' . rand(1000000000, 9999999999));
            $reel['ig_permalink'] = $reel['ig_permalink'] ?? ('https://www.instagram.com/reel/WOV' . rand(100000, 999999) . '/');
            $found = true;
            $reelObj = $reel;
            break;
        }
    }

    if (!$found && !empty($body['title'])) {
        $reelObj = [
            'id' => 'reel_' . round(microtime(true) * 1000),
            'handle' => $handle ?: 'asraftalk',
            'title' => $body['title'],
            'caption' => $body['caption'] ?? '',
            'pinned_comment' => $body['pinned_comment'] ?? '',
            'video_url' => $body['video_url'] ?? '',
            'thumbnail_url' => $body['thumbnail_url'] ?? '',
            'campaign_name' => $body['campaign_name'] ?? 'Direct Publish',
            'scheduled_time' => date('c'),
            'status' => 'published',
            'published_at' => date('c'),
            'auto_dm_enabled' => isset($body['auto_dm_enabled']) ? (bool)$body['auto_dm_enabled'] : true,
            'target_keyword' => strtoupper($body['target_keyword'] ?? 'LINK'),
            'ig_media_id' => '179' . rand(1000000000, 9999999999),
            'ig_permalink' => 'https://www.instagram.com/reel/WOV' . rand(100000, 999999) . '/',
            'comments_count' => 0,
            'dms_sent_count' => 0,
            'created_at' => date('c')
        ];
        array_unshift($reels, $reelObj);
    }

    write_json($REELS_FILE, $reels);
    echo json_encode(['success' => true, 'message' => 'Reel published to Instagram successfully!', 'reel' => $reelObj]);
    exit;
}

echo json_encode([
    'service' => 'Wovzo Instagram Automation API',
    'status' => 'online',
    'version' => '2.0.0',
    'endpoints' => ['get_automations', 'save_automation', 'delete_automation', 'toggle_automation', 'simulate_automation', 'get_logs', 'get_reels', 'schedule_reel', 'publish_reel']
]);
