<?php
/**
 * Shared configuration & OAuth/JSON helpers for Wovzo Collab Multi-Platform Cross-Posting
 * Reads protected server secrets from `.social_oauth_config.json` (git-ignored & .htaccess blocked).
 */

function cp_get_oauth_config(): array {
    $cfgPath = __DIR__ . '/.social_oauth_config.json';
    $cfg = [];
    if (file_exists($cfgPath)) {
        $raw = @file_get_contents($cfgPath);
        if ($raw) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $cfg = $decoded;
            }
        }
    }

    return [
        'fb_app_id'        => trim((string)($cfg['fb_app_id'] ?? (getenv('FB_APP_ID') ?: '1296115605830309'))),
        'fb_app_secret'    => trim((string)($cfg['fb_app_secret'] ?? (getenv('FB_APP_SECRET') ?: ''))),
        'fb_redirect_uri'  => 'https://wovzo.com/collab/auth/facebook/callback',
        'yt_client_id'     => trim((string)($cfg['yt_client_id'] ?? (getenv('YOUTUBE_CLIENT_ID') ?: ''))),
        'yt_client_secret' => trim((string)($cfg['yt_client_secret'] ?? (getenv('YOUTUBE_CLIENT_SECRET') ?: ''))),
        'yt_redirect_uri'  => 'https://wovzo.com/collab/auth/youtube/callback',
    ];
}

function cp_read_json(string $path): array {
    if (file_exists($path)) {
        $raw = @file_get_contents($path);
        if ($raw) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
    }
    return [];
}

function cp_write_json(string $path, array $data): bool {
    return @file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
}

function cp_clean_handle(string $handle): string {
    $h = strtolower(trim($handle));
    $h = preg_replace('/^@+/', '', $h);
    return trim((string)$h);
}

function cp_clean_email(string $email): string {
    return strtolower(trim($email));
}

function cp_lookup_keys(string $handle, string $email): array {
    $keys = [];
    $h = cp_clean_handle($handle);
    $e = cp_clean_email($email);
    if ($h !== '') $keys[] = $h;
    if ($e !== '') $keys[] = 'email:' . $e;
    if (empty($keys)) $keys[] = 'default_creator';
    return $keys;
}

function cp_find_token(array $store, string $handle, string $email): ?array {
    foreach (cp_lookup_keys($handle, $email) as $k) {
        if (!empty($store[$k]) && is_array($store[$k])) {
            return $store[$k];
        }
    }
    return null;
}

function cp_save_token(string $path, string $handle, string $email, array $record): void {
    $store = cp_read_json($path);
    foreach (cp_lookup_keys($handle, $email) as $k) {
        $store[$k] = $record;
    }
    cp_write_json($path, $store);
}

function cp_delete_token(string $path, string $handle, string $email): void {
    $store = cp_read_json($path);
    foreach (cp_lookup_keys($handle, $email) as $k) {
        unset($store[$k]);
    }
    cp_write_json($path, $store);
}

function cp_http_get(string $url, array $headers = []): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return ['code' => $code, 'body' => json_decode((string)$res, true) ?: [], 'raw' => $res, 'error' => $err];
}

function cp_http_post_form(string $url, array $fields, array $headers = []): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 25);
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return ['code' => $code, 'body' => json_decode((string)$res, true) ?: [], 'raw' => $res, 'error' => $err];
}

function cp_http_post_json(string $url, array $payload, array $extraHeaders = []): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    $headers = array_merge(['Content-Type: application/json'], $extraHeaders);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 25);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return ['code' => $code, 'body' => json_decode((string)$res, true) ?: [], 'raw' => $res, 'error' => $err];
}

function cp_safe_return_url(string $rawUrl): string {
    $raw = trim($rawUrl);
    if ($raw !== '' && preg_match('#^https?://(localhost|127\.0\.0\.1|192\.168\.[0-9.]+|wovzo\.com)(:[0-9]+)?(/.*)?$#i', $raw)) {
        return $raw;
    }
    return '';
}

function cp_render_oauth_result(bool $ok, string $platformLabel, string $title, string $message, string $source = '', string $returnUrl = ''): void {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $safeReturn = cp_safe_return_url($returnUrl);
    $accent = $ok ? '#10B981' : '#EF4444';
    $badgeBg = $ok ? '#ECFDF5' : '#FEF2F2';
    $badgeBorder = $ok ? '#A7F3D0' : '#FECACA';
    $icon = $ok ? '✓' : '!';
    $redirectScript = '';
    if ($ok && $source === 'web' && $safeReturn !== '') {
        $jsTarget = json_encode($safeReturn);
        $redirectScript = "<script>setTimeout(function(){ window.location.href = {$jsTarget}; }, 1500);</script>";
    }
    $btnHtml = ($source === 'web' && $safeReturn !== '')
        ? '<a href="' . htmlspecialchars($safeReturn, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;padding:12px 24px;background:#FF6A00;color:#fff;text-decoration:none;border-radius:12px;font-weight:700;">Return to Wovzo Collab</a>'
        : '<button onclick="window.close()" style="padding:12px 24px;background:#FF6A00;color:#fff;border:none;border-radius:12px;font-weight:700;cursor:pointer;">Return to Wovzo App</button>';

    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . htmlspecialchars($platformLabel . ' - ' . $title, ENT_QUOTES, 'UTF-8') . '</title>'
        . '<style>body{font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;background:#F8FAFC;margin:0;padding:32px 16px;display:flex;align-items:center;justify-content:center;min-height:90vh;}'
        . '.card{background:#fff;max-width:440px;width:100%;padding:28px;border-radius:20px;box-shadow:0 10px 30px rgba(15,23,42,.08);text-align:center;border:1px solid #E2E8F0;}'
        . '.badge{width:56px;height:56px;border-radius:16px;display:inline-flex;align-items:center;justify-content:center;font-size:26px;font-weight:900;background:' . $badgeBg . ';color:' . $accent . ';border:1px solid ' . $badgeBorder . ';margin-bottom:14px;}'
        . 'h2{margin:0 0 8px;color:#0F172A;font-size:20px;}p{color:#475569;font-size:14px;line-height:1.5;margin:0 0 20px;}</style>'
        . $redirectScript
        . '</head><body><div class="card"><div class="badge">' . $icon . '</div>'
        . '<h2>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h2>'
        . '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
        . $btnHtml
        . '<p style="margin-top:12px;font-size:12px;color:#94A3B8;">You can switch back to the Wovzo Collab app — your connection syncs automatically.</p>'
        . '</div></body></html>';
    exit;
}
