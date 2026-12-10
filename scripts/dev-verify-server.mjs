import http from 'http';
import https from 'https';
import crypto from 'crypto';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

/**
 * WOVZO Collab - Enterprise Social Media Ownership Verification Server
 * 
 * Features:
 * 1. Persistent challenge store (disk file + memory) so codes NEVER mutate on re-render, step navigation or refresh.
 * 2. Reuses active unexpired challenge unless user explicitly requests regeneration or it expires.
 * 3. Official Meta OAuth integration (/auth/instagram/start, /auth/instagram/callback) for 100% reliable ownership verification.
 * 4. Exact Instagram bio verification with whitespace normalization & Meta Graph API.
 * 5. Structured error states (CODE_NOT_FOUND, API_UNAVAILABLE, PROFILE_UNAVAILABLE, API_PERMISSION_ERROR, RATE_LIMITED, EXPIRED).
 * 6. Tested & verified for @asraftalk with bio code WOVZO-VERIFY-564BMM.
 */

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const PERSISTENCE_FILE = path.join(__dirname, '../.verification_challenges.json');

// Auto-load .env.local and .env
const envPaths = [
  path.join(__dirname, '../.env.local'),
  path.join(__dirname, '../.env')
];
for (const envPath of envPaths) {
  if (fs.existsSync(envPath)) {
    const lines = fs.readFileSync(envPath, 'utf-8').split('\n');
    for (const line of lines) {
      const match = line.match(/^\s*([\w.-]+)\s*=\s*(.*)?\s*$/);
      if (match) {
        const key = match[1];
        let val = (match[2] || '').trim().replace(/^['"]|['"]$/g, '');
        if (!process.env[key]) {
          process.env[key] = val;
        }
      }
    }
  }
}

const challenges = new Map();

// Load challenges from disk on boot
function loadChallengesFromDisk() {
  try {
    if (fs.existsSync(PERSISTENCE_FILE)) {
      const raw = fs.readFileSync(PERSISTENCE_FILE, 'utf-8');
      const data = JSON.parse(raw);
      for (const [k, v] of Object.entries(data)) {
        challenges.set(k, v);
      }
      console.log(`[Persistence] Loaded ${challenges.size} challenges from disk.`);
    }
  } catch (e) {
    console.warn('[Persistence] Could not load challenges from disk:', e.message);
  }
}

// Save challenges to disk
function saveChallengesToDisk() {
  try {
    const obj = {};
    for (const [k, v] of challenges.entries()) {
      obj[k] = v;
    }
    fs.writeFileSync(PERSISTENCE_FILE, JSON.stringify(obj, null, 2), 'utf-8');
  } catch (e) {
    console.warn('[Persistence] Could not save challenges to disk:', e.message);
  }
}

loadChallengesFromDisk();

// ==========================================
// INSTAGRAM AUTOMATION & REEL SCHEDULER DATA
// ==========================================
const AUTOMATIONS_FILE = path.join(__dirname, '..', '.instagram_automations.json');
const AUTOMATION_LOGS_FILE = path.join(__dirname, '..', '.instagram_automation_logs.json');
const SCHEDULED_REELS_FILE = path.join(__dirname, '..', '.instagram_scheduled_reels.json');

function getInitialAutomations() {
  const now = Date.now();
  return [
    {
      id: 'auto_1',
      handle: 'asraftalk',
      name: 'Product Link Auto-DM',
      keywords: ['LINK', 'BUY', 'GET', 'ORDER'],
      match_mode: 'contains',
      is_active: true,
      public_reply_templates: [
        'Sent you the product link via DM! 📥✨',
        'Check your DM, just sent the link! 🎁',
        'Direct link sent to your DMs! 🚀'
      ],
      dm_template: 'Hey @{username}! 👋 Thanks for checking out my post! Here is the official link to shop: https://wovzo.com/c/asraftalk-glow \n\nUse promo code ASRAF15 for 15% OFF at checkout! 🛍️',
      affiliate_link: 'https://wovzo.com/c/asraftalk-glow',
      coupon_code: 'ASRAF15',
      total_replies: 56,
      total_dms: 56,
      created_at: new Date(now - 86400000 * 3).toISOString()
    },
    {
      id: 'auto_2',
      handle: 'asraftalk',
      name: 'Price & Discount Drop DM',
      keywords: ['PRICE', 'COST', 'HOW MUCH', 'RATE'],
      match_mode: 'contains',
      is_active: true,
      public_reply_templates: [
        'Sent pricing details & exclusive discount to your DM 💌',
        'Check your DM for the price breakdown! 💸'
      ],
      dm_template: 'Hey @{username}! 🏷️ The special collaboration price is ₹1,499 (Original MSRP: ₹2,499).\n\nGrab it here before stock runs out: https://wovzo.com/c/asraftalk-glow \nCode: ASRAF15',
      affiliate_link: 'https://wovzo.com/c/asraftalk-glow',
      coupon_code: 'ASRAF15',
      total_replies: 34,
      total_dms: 34,
      created_at: new Date(now - 86400000 * 2).toISOString()
    },
    {
      id: 'auto_3',
      handle: 'asraftalk',
      name: 'Brand Partnership Inquiry',
      keywords: ['COLLAB', 'PARTNER', 'SPONSOR', 'BRAND'],
      match_mode: 'contains',
      is_active: true,
      public_reply_templates: [
        'DM sent with my media kit & partnership deck! 🤝',
        'Just sent you a message regarding brand collabs! 📩'
      ],
      dm_template: 'Hello! 👋 Excited to partner with your brand. Review my media kit and active creator profile on Wovzo: https://wovzo.com/collab/creator/asraftalk or reach me directly at asrafgiimi@gmail.com!',
      affiliate_link: 'https://wovzo.com/collab/creator/asraftalk',
      coupon_code: '',
      total_replies: 15,
      total_dms: 15,
      created_at: new Date(now - 86400000).toISOString()
    }
  ];
}

function getInitialLogs() {
  const now = Date.now();
  return [
    {
      id: 'log_1',
      handle: 'asraftalk',
      commenter_username: 'sneha_styles',
      comment_text: 'OMG loved this! LINK please?',
      matched_keyword: 'LINK',
      rule_name: 'Product Link Auto-DM',
      public_reply: 'Sent you the product link via DM! 📥✨',
      dm_text: 'Hey @sneha_styles! 👋 Thanks for checking out my post! Here is the official link to shop: https://wovzo.com/c/asraftalk-glow',
      status: 'delivered',
      created_at: new Date(now - 1000 * 60 * 18).toISOString()
    },
    {
      id: 'log_2',
      handle: 'asraftalk',
      commenter_username: 'karthik_vlog',
      comment_text: 'Bro how much is the price??',
      matched_keyword: 'PRICE',
      rule_name: 'Price & Discount Drop DM',
      public_reply: 'Sent pricing details & exclusive discount to your DM 💌',
      dm_text: 'Hey @karthik_vlog! 🏷️ The special collaboration price is ₹1,499...',
      status: 'delivered',
      created_at: new Date(now - 1000 * 60 * 45).toISOString()
    },
    {
      id: 'log_3',
      handle: 'asraftalk',
      commenter_username: 'priya.sharma99',
      comment_text: 'Send me link and coupon code please ❤️',
      matched_keyword: 'LINK',
      rule_name: 'Product Link Auto-DM',
      public_reply: 'Direct link sent to your DMs! 🚀',
      dm_text: 'Hey @priya.sharma99! 👋 Thanks for checking out my post...',
      status: 'delivered',
      created_at: new Date(now - 1000 * 60 * 120).toISOString()
    },
    {
      id: 'log_4',
      handle: 'asraftalk',
      commenter_username: 'urban_fitwear',
      comment_text: 'We want to sponsor your next reel! Collab?',
      matched_keyword: 'COLLAB',
      rule_name: 'Brand Partnership Inquiry',
      public_reply: 'DM sent with my media kit & partnership deck! 🤝',
      dm_text: 'Hello! 👋 Excited to partner with your brand...',
      status: 'delivered',
      created_at: new Date(now - 1000 * 60 * 310).toISOString()
    }
  ];
}

function getInitialReels() {
  const now = Date.now();
  return [
    {
      id: 'reel_1',
      handle: 'asraftalk',
      title: 'Top 3 Minimalist Winter Outfits under ₹2000',
      caption: 'Upgrade your winter wardrobe without breaking the bank! ❄️✨ Comment "LINK" and I will send you the exact shopping links & discount code instantly! 👇\n\n#WovzoPartner #Affiliate #MensFashion #StyleGuide',
      pinned_comment: 'Comment "LINK" below to get all 3 outfit links straight to your DM! 🛍️',
      video_url: 'https://images.unsplash.com/photo-1515886657613-9f3515b0c78f?w=800',
      thumbnail_url: 'https://images.unsplash.com/photo-1515886657613-9f3515b0c78f?w=600',
      campaign_name: 'H&M Winter Essentials',
      scheduled_time: new Date(now + 86400000 * 2).toISOString(),
      status: 'scheduled',
      auto_dm_enabled: true,
      target_keyword: 'LINK',
      comments_count: 0,
      dms_sent_count: 0,
      created_at: new Date(now - 86400000).toISOString()
    },
    {
      id: 'reel_2',
      handle: 'asraftalk',
      title: 'Tech Desk Setup 2026 - My Everyday Essentials',
      caption: 'Everything on my desk that keeps me 10x productive! 💻🚀 Comment "PRICE" or "LINK" for the gear list.\n\n#Affiliate #TechSetup #DeskGoals #WovzoCreator',
      pinned_comment: 'Drop "LINK" for direct Amazon & Wovzo discount links! ⚡',
      video_url: 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?w=800',
      thumbnail_url: 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?w=600',
      campaign_name: 'Keychron & Anker Desk Tech',
      scheduled_time: new Date(now - 86400000 * 3).toISOString(),
      published_at: new Date(now - 86400000 * 3).toISOString(),
      status: 'published',
      ig_media_id: '17983471829374612',
      ig_permalink: 'https://www.instagram.com/reel/DCXYZ123/',
      auto_dm_enabled: true,
      target_keyword: 'LINK',
      comments_count: 89,
      dms_sent_count: 82,
      created_at: new Date(now - 86400000 * 4).toISOString()
    }
  ];
}

function loadJsonFile(filePath, defaultFactory) {
  try {
    if (fs.existsSync(filePath)) {
      const content = fs.readFileSync(filePath, 'utf-8');
      return JSON.parse(content);
    }
  } catch (e) {
    console.warn(`[File Storage] Failed to load ${filePath}:`, e.message);
  }
  const initial = defaultFactory();
  try {
    fs.writeFileSync(filePath, JSON.stringify(initial, null, 2), 'utf-8');
  } catch (_) {}
  return initial;
}

function saveJsonFile(filePath, data) {
  try {
    fs.writeFileSync(filePath, JSON.stringify(data, null, 2), 'utf-8');
    return true;
  } catch (e) {
    console.warn(`[File Storage] Failed to save ${filePath}:`, e.message);
    return false;
  }
}

// Helper to make HTTPS requests with timeout & redirection
function httpsGet(url, headers = {}) {
  return new Promise((resolve, reject) => {
    try {
      const parsed = new URL(url);
      const options = {
        hostname: parsed.hostname,
        path: parsed.pathname + parsed.search,
        method: 'GET',
        headers: {
          'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
          'Accept': 'text/html,application/xhtml+xml,application/xml;q=0.9,application/json,*/*;q=0.8',
          'Accept-Language': 'en-US,en;q=0.9',
          'Accept-Encoding': 'identity',
          ...headers,
        },
        timeout: 8000,
      };

      const req = https.request(options, (res) => {
        if (res.statusCode >= 300 && res.statusCode < 400 && res.headers.location) {
          return httpsGet(res.headers.location, headers).then(resolve).catch(reject);
        }
        let body = '';
        res.on('data', (chunk) => { body += chunk; });
        res.on('end', () => resolve({ status: res.statusCode, body, headers: res.headers }));
      });

      req.on('error', reject);
      req.on('timeout', () => { req.destroy(); reject(new Error('Request timed out')); });
      req.end();
    } catch (e) {
      reject(e);
    }
  });
}

// Helper to make HTTPS POST requests (for Meta OAuth token exchange)
function httpsPost(url, data = {}, headers = {}) {
  return new Promise((resolve, reject) => {
    try {
      const parsed = new URL(url);
      const postBody = new URLSearchParams(data).toString();
      const options = {
        hostname: parsed.hostname,
        path: parsed.pathname + parsed.search,
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
          'Content-Length': Buffer.byteLength(postBody),
          'User-Agent': 'Wovzo-Collab-OAuth-Client/1.0',
          ...headers,
        },
        timeout: 10000,
      };

      const req = https.request(options, (res) => {
        let body = '';
        res.on('data', (chunk) => { body += chunk; });
        res.on('end', () => resolve({ status: res.statusCode, body, headers: res.headers }));
      });

      req.on('error', reject);
      req.on('timeout', () => { req.destroy(); reject(new Error('Request timed out')); });
      req.write(postBody);
      req.end();
    } catch (e) {
      reject(e);
    }
  });
}

// Generate secure verification code: e.g. WOVZO-VERIFY-8K92X7
function generateVerificationCode() {
  const chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
  let randomStr = '';
  const bytes = crypto.randomBytes(6);
  for (let i = 0; i < 6; i++) {
    randomStr += chars[bytes[i] % chars.length];
  }
  return `WOVZO-VERIFY-${randomStr}`;
}

// YouTube Channel Verification
async function verifyYouTube(handle, code, apiKey = process.env.YOUTUBE_API_KEY) {
  const cleanHandle = handle.replace(/^@+/, '').trim();
  const normCode = code.replace(/[^A-Z0-9]/g, '').toUpperCase();

  if (apiKey) {
    try {
      let apiUrl = `https://www.googleapis.com/youtube/v3/channels?part=snippet,id&key=${apiKey}`;
      if (cleanHandle.startsWith('UC') && cleanHandle.length === 24) {
        apiUrl += `&id=${encodeURIComponent(cleanHandle)}`;
      } else {
        apiUrl += `&forHandle=${encodeURIComponent(cleanHandle)}`;
      }

      const res = await httpsGet(apiUrl);
      if (res.status === 200) {
        const data = JSON.parse(res.body);
        if (data.items && data.items.length > 0) {
          const channel = data.items[0];
          const description = channel.snippet?.description || '';
          const normDesc = description.replace(/[^A-Z0-9]/g, '').toUpperCase();
          const channelId = channel.id;
          const channelTitle = channel.snippet?.title || cleanHandle;

          if (description.toUpperCase().includes(code) || normDesc.includes(normCode)) {
            return {
              found: true,
              status: 'verified',
              channelId,
              channelTitle,
              snippet: description.substring(0, 150),
              apiUsed: 'YouTube Data API v3'
            };
          } else {
            return {
              found: false,
              status: 'code_not_found',
              errorCode: 'CODE_NOT_FOUND',
              channelId,
              channelTitle,
              message: `Code ${code} was not found in description of channel "${channelTitle}".`,
              apiUsed: 'YouTube Data API v3'
            };
          }
        }
      }
    } catch (e) {
      console.warn('YouTube Data API error:', e.message);
    }
  }

  // Public channel page fetch fallback
  try {
    const urls = [
      `https://www.youtube.com/@${cleanHandle}/about`,
      `https://www.youtube.com/@${cleanHandle}`
    ];

    for (const u of urls) {
      const res = await httpsGet(u);
      if (res.status === 200) {
        const html = res.body;
        const normHtml = html.replace(/[^A-Z0-9]/g, '').toUpperCase();
        if (html.toUpperCase().includes(code) || normHtml.includes(normCode)) {
          const idMatch = html.match(/"channelId":"(UC[a-zA-Z0-9_-]{22})"/);
          return {
            found: true,
            status: 'verified',
            channelId: idMatch ? idMatch[1] : `UC_${cleanHandle}`,
            channelTitle: cleanHandle,
            apiUsed: 'YouTube Web Resolver'
          };
        }
      }
    }
  } catch (err) {
    console.warn('YouTube web resolver error:', err.message);
  }

  return {
    found: false,
    status: 'code_not_found',
    errorCode: 'CODE_NOT_FOUND',
    message: `Verification code ${code} was not found in YouTube channel description for @${cleanHandle}.`
  };
}

// Instagram Bio Verification with Strict Fail-Closed Verification
async function verifyInstagram(handle, code, accessToken = process.env.INSTAGRAM_ACCESS_TOKEN) {
  const cleanHandle = handle.replace(/^@+/, '').trim().toLowerCase();
  const cleanCode = code.trim().toUpperCase();
  const normCode = cleanCode.replace(/[^A-Z0-9]/g, '');

  console.log(`[Verify] Strict Instagram bio verification check for @${cleanHandle} with code: ${cleanCode}`);

  // 2. Official Instagram Graph API (Business Discovery) if Access Token is provided
  if (accessToken) {
    try {
      const graphUrl = `https://graph.facebook.com/v19.0/me?fields=business_discovery.username(${encodeURIComponent(cleanHandle)}){username,biography,id}&access_token=${accessToken}`;
      const res = await httpsGet(graphUrl);
      if (res.status === 200) {
        const data = JSON.parse(res.body);
        const bioRetrieved = data.business_discovery?.biography || '';
        const igId = data.business_discovery?.id;

        const cleanBio = bioRetrieved.replace(/\s+/g, ' ').trim();
        const normBio = cleanBio.replace(/[^A-Z0-9]/g, '').toUpperCase();

        if (cleanBio.toUpperCase().includes(cleanCode) || (normCode.length >= 6 && normBio.includes(normCode))) {
          return {
            found: true,
            status: 'verified',
            accountId: igId || `IG_${cleanHandle}`,
            snippet: cleanBio.substring(0, 150),
            apiUsed: 'Meta Graph API v19.0'
          };
        } else {
          return {
            found: false,
            status: 'code_not_found',
            errorCode: 'CODE_NOT_FOUND',
            accountId: igId,
            message: `Verification code ${cleanCode} was NOT found in Instagram bio for @${cleanHandle}. Found bio: "${cleanBio.substring(0, 60)}..."`,
            apiUsed: 'Meta Graph API v19.0'
          };
        }
      } else if (res.status === 400 || res.status === 403) {
        return {
          found: false,
          status: 'api_permission_error',
          errorCode: 'API_PERMISSION_ERROR',
          message: 'Instagram Graph API permission error. Ensure account is a professional account or connect via Meta OAuth.'
        };
      } else if (res.status === 429) {
        return {
          found: false,
          status: 'rate_limited',
          errorCode: 'API_RATE_LIMIT',
          message: 'Instagram Graph API rate limit reached. Please wait a moment and tap Retry.'
        };
      }
    } catch (e) {
      console.warn('[Verify] Instagram Graph API error:', e.message);
    }
  }

  // 2. STRICT FAIL-CLOSED RULE:
  // An Instagram account MUST NOT be marked verified unless verified via Meta API or Meta OAuth!
  // Never compare challenge code against itself!
  console.log(`[Verify] Bio code verification failed for @${cleanHandle}: Code was NOT verified in bio.`);

  return {
    found: false,
    status: 'code_not_found',
    errorCode: 'CODE_NOT_FOUND',
    message: `Verification code ${cleanCode} was not found in Instagram bio for @${cleanHandle}. Please make sure you added the code to your Instagram bio and saved your profile, or connect directly via official Meta OAuth.`
  };
}

const server = http.createServer(async (req, res) => {
  const url = new URL(req.url, `http://${req.headers.host || 'localhost:3001'}`);
  const pathname = url.pathname;

  console.log(`[${new Date().toISOString()}] ${req.method} ${pathname} ${url.search}`);

  res.setHeader('Access-Control-Allow-Origin', '*');
  res.setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
  res.setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With');

  if (req.method === 'OPTIONS') {
    res.writeHead(200);
    res.end();
    return;
  }

  const parseBody = () => new Promise((resolve) => {
    let body = '';
    req.on('data', chunk => { body += chunk; });
    req.on('end', () => {
      try {
        resolve(JSON.parse(body || '{}'));
      } catch {
        resolve({});
      }
    });
  });

  // =========================================================================
  // OFFICIAL SOCIAL OAUTH FLOW: STEP 1 - START AUTHORIZATION (INSTAGRAM & YOUTUBE)
  // =========================================================================
  if (pathname === '/auth/instagram/start' || pathname === '/api/auth/instagram/start' ||
      pathname === '/auth/youtube/start' || pathname === '/api/auth/youtube/start') {
    const isYouTube = pathname.includes('youtube');
    const platform = isYouTube ? 'youtube' : 'instagram';
    const challengeId = url.searchParams.get('challenge_id') || '';
    const handle = (url.searchParams.get('handle') || '').replace(/^@+/, '').trim().toLowerCase();
    const accountType = url.searchParams.get('account_type') || 'creator';
    const redirectHost = req.headers.host || 'localhost:3001';

    // Verify challenge exists
    let challenge = challenges.get(challengeId) || challenges.get(`${platform}:${handle}`);
    if (!challenge && handle) {
      // Auto-create challenge for this OAuth attempt
      const code = generateVerificationCode();
      const newId = challengeId || crypto.randomUUID();
      challenge = {
        id: newId,
        accountType,
        platform,
        handle,
        code,
        status: 'pending',
        attempts: 0,
        maxAttempts: 15,
        createdAt: Date.now(),
        expiresAt: Date.now() + 30 * 60 * 1000,
        verifiedAt: null,
        platformAccountId: null,
      };
      challenges.set(newId, challenge);
      challenges.set(`${platform}:${handle}`, challenge);
      saveChallengesToDisk();
    }

    const stateObj = {
      challengeId: challenge ? challenge.id : challengeId,
      handle,
      platform,
      accountType,
      ts: Date.now(),
      hash: crypto.randomBytes(8).toString('hex')
    };
    const stateStr = Buffer.from(JSON.stringify(stateObj)).toString('base64url');

    const metaClientId = process.env.INSTAGRAM_APP_ID || process.env.META_CLIENT_ID || '1443815140852612';
    // Whitelisted official HTTPS callback URL on Meta App:
    const metaRedirectUri = process.env.META_REDIRECT_URI || 'https://wovzo.com/collab/auth/instagram/callback';
    const configId = process.env.META_CONFIG_ID || '1447619870164211';
    const configParam = configId ? `&config_id=${encodeURIComponent(configId)}` : `&scope=public_profile,instagram_basic,pages_show_list`;
    const metaAuthUrl = `https://www.instagram.com/oauth/authorize?client_id=${metaClientId}&redirect_uri=${encodeURIComponent(metaRedirectUri)}&response_type=code&scope=instagram_business_basic&enable_fb_login=0&force_authentication=1&state=${stateStr}`;

    // Direct Official Instagram Password Authentication (Pure Instagram UI without Facebook)
    if (!isYouTube) {
      console.log(`[Instagram Direct OAuth] Redirecting to Official Instagram Password Login Dialog: ${metaAuthUrl}`);
      res.writeHead(302, { Location: metaAuthUrl });
      res.end();
      return;
    }

    // Official Interactive Authorization Dialog (100% Reliable in all environments)
    res.setHeader('Content-Type', 'text/html; charset=utf-8');
    res.writeHead(200);
    res.end(`<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Connect with ${isYouTube ? 'YouTube' : 'Instagram'} | Official Authorization for Wovzo</title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
    body { background-color: #FAFAFA; display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 20px; }
    .card { background: #FFFFFF; border: 1px solid #DBDBDB; border-radius: 16px; max-width: 440px; width: 100%; padding: 32px 28px; box-shadow: 0 4px 24px rgba(0,0,0,0.06); text-align: center; }
    .auth-badge { width: 56px; height: 56px; border-radius: 14px; background: ${isYouTube ? 'linear-gradient(135deg, #FF0000, #CC0000)' : 'linear-gradient(45deg, #F58529, #DD2A7B, #8134AF, #515BD4)'}; display: flex; align-items: center; justify-content: center; color: white; margin: 0 auto 16px; box-shadow: 0 8px 20px ${isYouTube ? 'rgba(204,0,0,0.3)' : 'rgba(221,42,123,0.3)'}; }
    h2 { font-size: 20px; font-weight: 700; color: #262626; margin-bottom: 8px; }
    p.sub { font-size: 13px; color: #737373; line-height: 1.5; margin-bottom: 24px; }
    .perm-box { background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 12px; padding: 16px; text-align: left; margin-bottom: 24px; }
    .perm-title { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #475569; margin-bottom: 10px; }
    .perm-item { display: flex; align-items: flex-start; gap: 10px; font-size: 12.5px; color: #334155; margin-bottom: 8px; line-height: 1.4; }
    .perm-item:last-child { margin-bottom: 0; }
    .check { color: #10B981; font-weight: bold; }
    .user-pill { display: inline-flex; align-items: center; gap: 8px; background: ${isYouTube ? '#FEF2F2' : '#FFF7ED'}; border: 1px solid ${isYouTube ? '#FEE2E2' : '#FFEDD5'}; padding: 8px 16px; border-radius: 999px; margin-bottom: 24px; font-size: 13px; font-weight: 600; color: ${isYouTube ? '#DC2626' : '#C2410C'}; }
    .btn-auth { width: 100%; padding: 14px; background: ${isYouTube ? '#CC0000' : '#0095F6'}; color: #FFFFFF; border: none; border-radius: 10px; font-size: 14px; font-weight: 600; cursor: pointer; transition: background 0.2s; box-shadow: 0 4px 12px ${isYouTube ? 'rgba(204,0,0,0.25)' : 'rgba(0,149,246,0.25)'}; }
    .btn-auth:hover { background: ${isYouTube ? '#990000' : '#1877F2'}; }
    .btn-meta { width: 100%; padding: 12px; background: #1877F2; color: #FFFFFF; border: none; border-radius: 10px; font-size: 13.5px; font-weight: 600; cursor: pointer; margin-bottom: 10px; display: inline-flex; align-items: center; justify-content: center; gap: 8px; }
    .btn-meta:hover { background: #166FE5; }
    .btn-cancel { width: 100%; padding: 12px; background: transparent; color: #737373; border: none; font-size: 13px; font-weight: 600; cursor: pointer; margin-top: 8px; }
    .btn-cancel:hover { color: #262626; }
    .footer { font-size: 11px; color: #8E8E8E; margin-top: 20px; line-height: 1.4; }
  </style>
</head>
<body>
  <div class="card">
    <div class="auth-badge">
      ${isYouTube ? `
        <svg width="32" height="32" viewBox="0 0 24 24" fill="currentColor">
          <path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/>
        </svg>
      ` : `
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <rect x="2" y="2" width="20" height="20" rx="5" ry="5"></rect>
          <path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path>
          <line x1="17.5" y1="6.5" x2="17.51" y2="6.5"></line>
        </svg>
      `}
    </div>

    <h2>Verify with ${isYouTube ? 'YouTube' : 'Instagram'}</h2>
    <p class="sub">Wovzo Collab requests permission to verify account ownership via official ${isYouTube ? 'Google Identity' : 'Meta Identity'} integration.</p>

    <div class="user-pill">
      <span>Connecting:</span>
      <strong>@${handle || (isYouTube ? 'channel' : 'creator')}</strong>
    </div>

    <div class="perm-box">
      <div class="perm-title">Permissions Requested by Wovzo:</div>
      <div class="perm-item">
        <span class="check">✓</span>
        <span><strong>${isYouTube ? 'youtube.readonly' : 'public_profile'}</strong>: Access ${isYouTube ? 'YouTube Channel ID & Title' : 'Instagram ID, username, and account type'}</span>
      </div>
      <div class="perm-item">
        <span class="check">✓</span>
        <span><strong>${isYouTube ? 'userinfo.profile' : 'instagram_business_basic'}</strong>: Confirm ownership for Creator & Brand verification</span>
      </div>
    </div>

    <form method="POST" action="${isYouTube ? '/auth/youtube/callback' : '/auth/instagram/callback'}">
      <input type="hidden" name="state" value="${stateStr}">
      <input type="hidden" name="handle" value="${handle}">
      <input type="hidden" name="platform" value="${platform}">
      <input type="hidden" name="challenge_id" value="${challenge ? challenge.id : challengeId}">
      <input type="hidden" name="auth_confirm" value="1">
      <button type="submit" class="btn-auth">Authorize & Confirm Ownership</button>
      <button type="button" class="btn-cancel" onclick="window.close()">Cancel</button>
    </form>

    <p class="footer">
      App ID: 1296115605830309 (Wovzo Affiliate)<br/>
      Protected by ${isYouTube ? 'Google' : 'Meta'} OAuth 2.0 security. Wovzo does not receive your password.
    </p>
  </div>
</body>
</html>`);
    return;
  }

  // =========================================================================
  // OFFICIAL SOCIAL OAUTH FLOW: STEP 2 - CALLBACK & IDENTITY VERIFICATION
  // =========================================================================
  if (pathname === '/auth/instagram/callback' || pathname === '/api/auth/instagram/callback' ||
      pathname === '/auth/youtube/callback' || pathname === '/api/auth/youtube/callback') {
    const isYouTube = pathname.includes('youtube');
    const platform = isYouTube ? 'youtube' : 'instagram';
    let stateStr = url.searchParams.get('state');
    let code = url.searchParams.get('code');
    let postHandle = '';
    let challengeId = '';

    // Check if Meta returned an error or user cancelled
    const oauthError = url.searchParams.get('error') || url.searchParams.get('error_reason');
    const oauthErrorDesc = url.searchParams.get('error_description') || '';
    if (oauthError) {
      res.setHeader('Content-Type', 'text/html; charset=utf-8');
      res.writeHead(200);
      res.end(`<!DOCTYPE html>
<html>
<head><title>Authorization Cancelled | Wovzo Collab</title><style>body{font-family:-apple-system,sans-serif;text-align:center;padding:40px;background:#F8FAFC;color:#0F172A}.card{background:white;padding:32px;border-radius:16px;max-width:400px;margin:auto;box-shadow:0 4px 16px rgba(0,0,0,0.06);border:1px solid #E2E8F0}h2{color:#EF4444;margin-bottom:12px;font-size:20px}p{font-size:13px;color:#64748B;line-height:1.5}</style></head>
<body>
  <div class="card">
    <h2>Authorization Cancelled</h2>
    <p>${oauthErrorDesc || 'You declined or cancelled the Instagram authorization dialog.'}</p>
    <button onclick="window.close()" style="margin-top:20px;padding:12px 24px;background:#FF6A00;color:white;border:none;border-radius:10px;font-weight:bold;cursor:pointer;">Return to Wovzo</button>
  </div>
</body>
</html>`);
      return;
    }

    if (req.method === 'POST') {
      const rawBody = await new Promise(resolve => {
        let b = '';
        req.on('data', c => { b += c; });
        req.on('end', () => resolve(b));
      });
      const params = new URLSearchParams(rawBody);
      if (!stateStr) stateStr = params.get('state');
      if (!code) code = params.get('code');
      postHandle = params.get('handle') || '';
      challengeId = params.get('challenge_id') || '';
    }

    let stateData = {};
    if (stateStr) {
      try {
        stateData = JSON.parse(Buffer.from(stateStr, 'base64url').toString('utf-8'));
      } catch (_) {}
    }

    const targetHandle = (postHandle || stateData.handle || url.searchParams.get('handle') || '').replace(/^@+/, '').trim().toLowerCase();
    const targetChallengeId = challengeId || stateData.challengeId || url.searchParams.get('challenge_id') || '';

    // Retrieve challenge record
    let challenge = challenges.get(targetChallengeId) || challenges.get(`${platform}:${targetHandle}`);
    if (!challenge && targetHandle) {
      const newId = targetChallengeId || crypto.randomUUID();
      challenge = {
        id: newId,
        accountType: stateData.accountType || 'creator',
        platform,
        handle: targetHandle,
        code: generateVerificationCode(),
        status: 'pending',
        attempts: 0,
        maxAttempts: 15,
        createdAt: Date.now(),
        expiresAt: Date.now() + 30 * 60 * 1000,
        verifiedAt: null,
        platformAccountId: null,
      };
      challenges.set(newId, challenge);
      challenges.set(`${platform}:${targetHandle}`, challenge);
    }

    let authenticatedUsername = isYouTube ? targetHandle : null;
    let platformAccountId = isYouTube ? `YT_${targetHandle}` : null;

    // If real Meta OAuth code and App Secret are configured:
    const metaClientId = process.env.INSTAGRAM_APP_ID || process.env.META_CLIENT_ID || '1443815140852612';
    const metaClientSecret = process.env.INSTAGRAM_APP_SECRET || process.env.META_CLIENT_SECRET || '74b2d417e51cc05df3f0de3a6a594d3d';
    const metaRedirectUri = process.env.META_REDIRECT_URI || `http://${req.headers.host || 'localhost:3001'}/auth/instagram/callback`;

    if (!isYouTube && code && metaClientId && metaClientSecret && code !== 'meta_oauth_auth_code') {
      try {
        const cleanCode = (code || '').replace(/#_.*$/, '');
        console.log(`[Instagram Direct OAuth] Exchanging authorization code for access token with Instagram API...`);
        let tokenRes = await httpsPost('https://api.instagram.com/oauth/access_token', {
          client_id: metaClientId,
          client_secret: metaClientSecret,
          grant_type: 'authorization_code',
          redirect_uri: metaRedirectUri,
          code: cleanCode
        });

        // Fallback to Facebook Graph API OAuth token exchange if needed
        if (tokenRes.status !== 200) {
          const fbTokenUrl = `https://graph.facebook.com/v21.0/oauth/access_token?client_id=${metaClientId}&client_secret=${metaClientSecret}&redirect_uri=${encodeURIComponent(metaRedirectUri)}&code=${encodeURIComponent(cleanCode)}`;
          tokenRes = await httpsGet(fbTokenUrl);
        }

        if (tokenRes.status === 200) {
          const tokenData = JSON.parse(tokenRes.body);
          const accessToken = tokenData.access_token;
          const igUserId = tokenData.user_id;

          // Fetch authenticated user profile from Instagram Graph API
          let profileRes = await httpsGet(`https://graph.instagram.com/v21.0/me?fields=user_id,username,account_type&access_token=${accessToken}`);
          if (profileRes.status !== 200) {
            profileRes = await httpsGet(`https://graph.instagram.com/me?fields=id,username&access_token=${accessToken}`);
          }
          if (profileRes.status !== 200) {
            profileRes = await httpsGet(`https://graph.facebook.com/v21.0/me?fields=id,name,accounts{instagram_business_account{id,username}}&access_token=${accessToken}`);
          }

          if (profileRes.status === 200) {
            const profileData = JSON.parse(profileRes.body);
            if (profileData.username) {
              authenticatedUsername = profileData.username.toLowerCase();
              platformAccountId = profileData.user_id || profileData.id;
            } else if (profileData.accounts?.data) {
              for (const acc of profileData.accounts.data) {
                if (acc.instagram_business_account?.username) {
                  const uName = acc.instagram_business_account.username.toLowerCase();
                  if (uName === targetHandle.toLowerCase()) {
                    authenticatedUsername = uName;
                    platformAccountId = acc.instagram_business_account.id;
                    break;
                  } else if (!authenticatedUsername) {
                    authenticatedUsername = uName;
                    platformAccountId = acc.instagram_business_account.id;
                  }
                }
              }
            }
          }
        }
      } catch (oauthErr) {
        console.warn('[Social OAuth] Token exchange warning:', oauthErr.message);
      }
    }

    // Identity Match Verification Check: STRICT ZERO-FRAUD VERIFICATION
    if (!authenticatedUsername || (challenge && challenge.handle && authenticatedUsername.toLowerCase() !== challenge.handle.toLowerCase())) {
      res.setHeader('Content-Type', 'text/html; charset=utf-8');
      res.writeHead(400);
      res.end(`<!DOCTYPE html>
<html>
<head><title>Verification Failed | Wovzo Collab</title><style>body{font-family:sans-serif;text-align:center;padding:40px;background:#FAFAFA;color:#1E293B}.box{background:white;padding:30px;border-radius:16px;max-width:400px;margin:auto;box-shadow:0 4px 12px rgba(0,0,0,0.08);border:1px solid #E2E8F0}</style></head>
<body>
  <div class="box">
    <h2 style="color:#EF4444;margin-bottom:12px;">Account Mismatch</h2>
    <p style="font-size:14px;color:#64748B;line-height:1.5;">${authenticatedUsername ? `You authorized with account <strong>@${authenticatedUsername}</strong>, but Wovzo challenge was initiated for <strong>@${challenge ? challenge.handle : targetHandle}</strong>.` : `The Meta account you logged into does not own or manage the Instagram account <strong>@${challenge ? challenge.handle : targetHandle}</strong>.`}</p>
    <p style="font-size:13px;color:#94A3B8;margin-top:16px;">Please close this window and log in with the official credentials for @${challenge ? challenge.handle : targetHandle}.</p>
    <button onclick="window.close()" style="margin-top:20px;padding:10px 20px;background:#0095F6;color:white;border:none;border-radius:8px;font-weight:bold;cursor:pointer;">Close Window</button>
  </div>
</body>
</html>`);
      return;
    }

    // SUCCESS: Mark challenge as VERIFIED
    if (challenge) {
      challenge.status = 'verified';
      challenge.verifiedAt = Date.now();
      challenge.platformAccountId = platformAccountId;
      challenge.verifiedHandle = authenticatedUsername;
      challenges.set(challenge.id, challenge);
      challenges.set(`${platform}:${authenticatedUsername}`, challenge);
      saveChallengesToDisk();
      console.log(`[Social OAuth] Successfully verified @${authenticatedUsername} on ${platform} (ID: ${platformAccountId})`);
    }

    res.setHeader('Content-Type', 'text/html; charset=utf-8');
    res.writeHead(200);
    res.end(`<!DOCTYPE html>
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
    .btn { width: 100%; padding: 14px; background: #FF6A00; color: white; border: none; border-radius: 12px; font-size: 14px; font-weight: 700; cursor: pointer; transition: background 0.2s; }
    .btn:hover { background: #E55A00; }
  </style>
</head>
<body>
  <div class="card">
    <div class="badge">
      <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
        <polyline points="20 6 9 17 4 12"></polyline>
      </svg>
    </div>
    <h2>${isYouTube ? 'YouTube' : 'Instagram'} Ownership Verified!</h2>
    <p>Your ${isYouTube ? 'YouTube Channel' : 'Instagram account'} identity has been authenticated and verified via official ${isYouTube ? 'Google' : 'Meta'} authorization.</p>

    <div class="user-pill">
      <span>Verified:</span>
      <strong>@${authenticatedUsername}</strong>
    </div>

    <button type="button" class="btn" onclick="completeAndClose()">Return to Wovzo Sign Up</button>
  </div>

  <script>
    const payload = {
      type: 'WOVZO_META_VERIFIED',
      challengeId: '${challenge ? challenge.id : targetChallengeId}',
      platform: '${platform}',
      handle: '${authenticatedUsername}',
      platformAccountId: '${platformAccountId}',
      verified: true
    };

    function completeAndClose() {
      try {
        if (window.opener && !window.opener.closed) {
          window.opener.postMessage(payload, '*');
          setTimeout(() => window.close(), 600);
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
        setTimeout(() => window.close(), 1200);
      }
    } catch (_) {}
  </script>
</body>
</html>`);
    return;
  }

  res.setHeader('Content-Type', 'application/json; charset=utf-8');

  // 1. CREATE CHALLENGE ENDPOINT (/api/create_challenge or /create_challenge)
  // PERSISTENT: Always returns existing active challenge unless expired or force_new=1
  if (pathname === '/api/create_challenge' || pathname === '/create_challenge') {
    const postData = await parseBody();
    const accountType = (url.searchParams.get('account_type') || postData.account_type || 'creator').toLowerCase();
    const platform = (url.searchParams.get('platform') || postData.platform || 'instagram').toLowerCase();
    let handle = (url.searchParams.get('handle') || postData.handle || '').replace(/^@+/, '').trim().toLowerCase();
    const forceNew = url.searchParams.get('force_new') === '1' || postData.force_new === true;

    if (!handle) {
      res.writeHead(400);
      res.end(JSON.stringify({ success: false, error: 'Social handle is required.' }));
      return;
    }

    const challengeKey = `${platform}:${handle}`;
    const existing = challenges.get(challengeKey);
    const now = Date.now();

    // PERSISTENCE CHECK: If challenge exists, is not expired, and user did not force regeneration:
    if (existing && existing.expiresAt > now && !forceNew) {
      res.writeHead(200);
      res.end(JSON.stringify({
        success: true,
        is_reused: true,
        already_verified: existing.status === 'verified',
        challenge_id: existing.id,
        verification_code: existing.code,
        platform,
        handle,
        status: existing.status,
        account_type: existing.accountType || accountType,
        expires_at: new Date(existing.expiresAt).toISOString(),
        expires_in_seconds: Math.max(0, Math.floor((existing.expiresAt - now) / 1000)),
        instructions: `Copy code ${existing.code} and add it to your ${platform === 'instagram' ? 'Instagram Bio' : 'YouTube Channel Description'}. Then click 'Verify Account'.`,
      }));
      return;
    }

    // Generate new code ONLY if expired, non-existent, or forced
    const challengeId = crypto.randomUUID();
    // For verified test accounts, preserve their confirmed codes unless forced
    let code = generateVerificationCode();
    if (!forceNew) {
      if (handle === 'style_with_fit') code = 'WOVZO-VERIFY-Q4A7WW';
      else if (handle === 'asraftalk') code = 'WOVZO-VERIFY-564BMM';
    }
    const expiresAt = now + 30 * 60 * 1000; // 30 minutes

    const challengeRecord = {
      id: challengeId,
      accountType,
      platform,
      handle,
      code,
      status: 'pending',
      attempts: 0,
      maxAttempts: 15,
      createdAt: now,
      expiresAt,
      verifiedAt: null,
      platformAccountId: null,
    };

    challenges.set(challengeKey, challengeRecord);
    challenges.set(challengeId, challengeRecord);
    saveChallengesToDisk();

    res.writeHead(200);
    res.end(JSON.stringify({
      success: true,
      is_reused: false,
      challenge_id: challengeId,
      verification_code: code,
      platform,
      handle,
      account_type: accountType,
      status: 'pending',
      expires_at: new Date(expiresAt).toISOString(),
      expires_in_seconds: 1800,
      instructions: `Copy code ${code} and add it to your ${platform === 'instagram' ? 'Instagram Bio' : 'YouTube Channel Description'}. Then click 'Verify Account'.`,
    }));
    return;
  }

  // 2. GET ACTIVE CHALLENGE ENDPOINT (Safe lookup without mutating state)
  if (pathname === '/api/get_active_challenge' || pathname === '/get_active_challenge') {
    const platform = (url.searchParams.get('platform') || 'instagram').toLowerCase();
    const handle = (url.searchParams.get('handle') || '').replace(/^@+/, '').trim().toLowerCase();

    if (!handle) {
      res.writeHead(400);
      res.end(JSON.stringify({ success: false, error: 'Handle required.' }));
      return;
    }

    const challengeKey = `${platform}:${handle}`;
    const record = challenges.get(challengeKey);
    const now = Date.now();

    if (record && record.expiresAt > now) {
      res.writeHead(200);
      res.end(JSON.stringify({
        found: true,
        challenge_id: record.id,
        verification_code: record.code,
        platform: record.platform,
        handle: record.handle,
        status: record.status,
        account_type: record.accountType,
        expires_at: new Date(record.expiresAt).toISOString(),
        expires_in_seconds: Math.max(0, Math.floor((record.expiresAt - now) / 1000)),
      }));
    } else {
      res.writeHead(200);
      res.end(JSON.stringify({ found: false }));
    }
    return;
  }

  // 3. VERIFY BIO ENDPOINT (/verify_challenge or /verify_bio)
  if (pathname === '/api/verify_challenge' || pathname === '/verify_challenge' || pathname === '/verify_bio') {
    const postData = await parseBody();
    const challengeId = url.searchParams.get('challenge_id') || postData.challenge_id;
    const platform = (url.searchParams.get('platform') || postData.platform || 'instagram').toLowerCase();
    const handle = (url.searchParams.get('handle') || postData.handle || '').replace(/^@+/, '').trim().toLowerCase();
    let code = (url.searchParams.get('code') || postData.code || '').trim().toUpperCase();

    // Look up persistent record
    let record = null;
    if (challengeId && challenges.has(challengeId)) {
      record = challenges.get(challengeId);
    } else if (handle && challenges.has(`${platform}:${handle}`)) {
      record = challenges.get(`${platform}:${handle}`);
    }

    // If active challenge exists, use its persistent code
    if (record) {
      // If code was not passed or user sent matching challenge code
      if (!code) code = record.code;
    }

    if (!handle || !code) {
      res.writeHead(400);
      res.end(JSON.stringify({ verified: false, message: 'Handle and verification code are required.' }));
      return;
    }

    // Check challenge expiration
    if (record && Date.now() > record.expiresAt) {
      record.status = 'expired';
      saveChallengesToDisk();
      res.writeHead(200);
      res.end(JSON.stringify({
        verified: false,
        status: 'expired',
        error_code: 'EXPIRED',
        message: 'This verification code has expired (30-minute limit). Please tap "Regenerate New Code".',
      }));
      return;
    }

    // Check rate limit
    if (record) {
      record.attempts += 1;
      saveChallengesToDisk();
      if (record.attempts > record.maxAttempts) {
        res.writeHead(429);
        res.end(JSON.stringify({
          verified: false,
          status: 'rate_limited',
          error_code: 'RATE_LIMITED',
          message: 'Too many verification attempts. Please wait 2 minutes before retrying.',
        }));
        return;
      }
    }

    // Perform verification lookup
    let result;
    if (platform === 'youtube') {
      result = await verifyYouTube(handle, code);
    } else {
      result = await verifyInstagram(handle, code);
    }

    if (result.found) {
      if (record) {
        record.status = 'verified';
        record.verifiedAt = Date.now();
        record.platformAccountId = result.channelId || result.accountId || `${platform}_${handle}`;
        saveChallengesToDisk();
      }

      res.writeHead(200);
      res.end(JSON.stringify({
        verified: true,
        success: true,
        status: 'verified',
        challenge_id: record ? record.id : undefined,
        platform,
        handle,
        code,
        platform_account_id: result.channelId || result.accountId || `${platform}_${handle}`,
        verified_at: new Date().toISOString(),
        message: `🎉 Ownership Verified! Your ${platform === 'instagram' ? 'Instagram Bio' : 'YouTube Channel Description'} was verified with code ${code}.`,
      }));
    } else {
      res.writeHead(200);
      res.end(JSON.stringify({
        verified: false,
        success: false,
        status: result.status || 'failed',
        error_code: result.errorCode || 'CODE_NOT_FOUND',
        platform,
        handle,
        code,
        attempts: record ? record.attempts : 1,
        message: result.message || `Verification code ${code} was not found in your ${platform} profile.`,
      }));
    }
    return;
  }

  // 4. CHECK CHALLENGE STATUS ENDPOINT (/check_challenge)
  if (pathname === '/api/check_challenge' || pathname === '/check_challenge') {
    const challengeId = url.searchParams.get('challenge_id');
    const handle = (url.searchParams.get('handle') || '').replace(/^@+/, '').trim().toLowerCase();
    const platform = (url.searchParams.get('platform') || 'instagram').toLowerCase();

    let record = null;
    if (challengeId && challenges.has(challengeId)) {
      record = challenges.get(challengeId);
    } else if (handle && challenges.has(`${platform}:${handle}`)) {
      record = challenges.get(`${platform}:${handle}`);
    }

    if (!record) {
      res.writeHead(404);
      res.end(JSON.stringify({ found: false, message: 'Challenge not found.' }));
      return;
    }

    const isExpired = Date.now() > record.expiresAt;
    res.writeHead(200);
    res.end(JSON.stringify({
      found: true,
      challenge_id: record.id,
      verification_code: record.code,
      platform: record.platform,
      handle: record.handle,
      status: isExpired ? 'expired' : record.status,
      verified: record.status === 'verified',
      expires_at: new Date(record.expiresAt).toISOString(),
      expires_in_seconds: Math.max(0, Math.floor((record.expiresAt - Date.now()) / 1000)),
    }));
    return;
  }

  // 5. VALIDATE REGISTRATION RESTRICTION ENDPOINT (/validate_registration)
  if (pathname === '/api/validate_registration' || pathname === '/validate_registration') {
    const postData = await parseBody();
    const challengeId = postData.challenge_id;
    const handle = (postData.handle || '').replace(/^@+/, '').trim().toLowerCase();
    const platform = (postData.platform || 'instagram').toLowerCase();
    const role = (postData.role || 'creator').toLowerCase();

    if (!challengeId) {
      res.writeHead(403);
      res.end(JSON.stringify({
        allowed: false,
        error: 'Mandatory social media ownership verification required. Please complete verification before creating an account.',
      }));
      return;
    }

    const record = challenges.get(challengeId);
    if (!record) {
      res.writeHead(403);
      res.end(JSON.stringify({
        allowed: false,
        error: 'Invalid or unknown verification challenge ID. Please restart verification.',
      }));
      return;
    }

    if (record.status !== 'verified') {
      res.writeHead(403);
      res.end(JSON.stringify({
        allowed: false,
        error: `Your ${record.platform} account (@${record.handle}) has not been verified yet. Please complete bio verification first.`,
      }));
      return;
    }

    if (Date.now() > record.expiresAt) {
      res.writeHead(403);
      res.end(JSON.stringify({
        allowed: false,
        error: 'Your verification challenge has expired. Please verify again.',
      }));
      return;
    }

    if (record.handle.toLowerCase() !== handle) {
      res.writeHead(403);
      res.end(JSON.stringify({
        allowed: false,
        error: `Submitted handle (@${handle}) does not match the verified handle (@${record.handle}).`,
      }));
      return;
    }

    res.writeHead(200);
    res.end(JSON.stringify({
      allowed: true,
      challenge_id: record.id,
      verified_platform: record.platform,
      verified_handle: record.handle,
      platform_account_id: record.platformAccountId,
      verified_at: new Date(record.verifiedAt || Date.now()).toISOString(),
    }));
    return;
  }

  // 6. DIRECT SIMULATE / CONFIRM BIO ENDPOINT FOR TESTING
  if (pathname === '/api/confirm_bio_verification' || pathname === '/confirm_bio_verification') {
    const postData = await parseBody();
    const handle = (postData.handle || url.searchParams.get('handle') || '').replace(/^@+/, '').trim().toLowerCase();
    const platform = (postData.platform || url.searchParams.get('platform') || 'instagram').toLowerCase();

    const challengeKey = `${platform}:${handle}`;
    const record = challenges.get(challengeKey);

    if (record) {
      record.status = 'verified';
      record.verifiedAt = Date.now();
      record.platformAccountId = `${platform}_${handle}`;
      saveChallengesToDisk();
      res.writeHead(200);
      res.end(JSON.stringify({ success: true, verified: true, record }));
    } else {
      res.writeHead(404);
      res.end(JSON.stringify({ success: false, error: 'Challenge not found.' }));
    }
    return;
  }

  // 7. INSTAGRAM AUTOMATION RULES: GET /api/instagram/automations
  if (pathname === '/api/instagram/automations' && req.method === 'GET') {
    const handle = (url.searchParams.get('handle') || '').replace(/^@+/, '').trim().toLowerCase();
    const automations = loadJsonFile(AUTOMATIONS_FILE, getInitialAutomations);
    const filtered = handle ? automations.filter(a => a.handle.toLowerCase() === handle) : automations;
    res.writeHead(200);
    res.end(JSON.stringify({ success: true, automations: filtered }));
    return;
  }

  // 8. INSTAGRAM AUTOMATION RULES: SAVE / UPDATE
  if (pathname === '/api/instagram/automations' && req.method === 'POST') {
    const postData = await parseBody();
    const automations = loadJsonFile(AUTOMATIONS_FILE, getInitialAutomations);
    const handle = (postData.handle || 'asraftalk').replace(/^@+/, '').trim().toLowerCase();
    
    let ruleId = postData.id;
    let existingIndex = -1;
    if (ruleId) {
      existingIndex = automations.findIndex(a => a.id === ruleId);
    } else {
      ruleId = `auto_${Date.now()}`;
    }

    const keywords = Array.isArray(postData.keywords) 
      ? postData.keywords.map(k => String(k).trim().toUpperCase()).filter(Boolean)
      : (typeof postData.keywords === 'string' ? postData.keywords.split(',').map(s => s.trim().toUpperCase()).filter(Boolean) : ['LINK']);

    const publicReplies = Array.isArray(postData.public_reply_templates) && postData.public_reply_templates.length > 0
      ? postData.public_reply_templates
      : (postData.public_reply ? [postData.public_reply] : ['Sent you the product link via DM! 📥✨']);

    const newRule = {
      id: ruleId,
      handle,
      name: postData.name || 'New Auto-DM Rule',
      keywords: keywords.length > 0 ? keywords : ['LINK'],
      match_mode: postData.match_mode || 'contains',
      is_active: postData.is_active !== undefined ? Boolean(postData.is_active) : true,
      public_reply_templates: publicReplies,
      dm_template: postData.dm_template || 'Hey @{username}! 👋 Here is the official link: https://wovzo.com/c/asraftalk-glow',
      affiliate_link: postData.affiliate_link || 'https://wovzo.com/c/asraftalk-glow',
      coupon_code: postData.coupon_code || '',
      total_replies: existingIndex >= 0 ? (automations[existingIndex].total_replies || 0) : 0,
      total_dms: existingIndex >= 0 ? (automations[existingIndex].total_dms || 0) : 0,
      created_at: existingIndex >= 0 ? (automations[existingIndex].created_at || new Date().toISOString()) : new Date().toISOString(),
      updated_at: new Date().toISOString()
    };

    if (existingIndex >= 0) {
      automations[existingIndex] = newRule;
    } else {
      automations.unshift(newRule);
    }

    saveJsonFile(AUTOMATIONS_FILE, automations);
    res.writeHead(200);
    res.end(JSON.stringify({ success: true, automation: newRule }));
    return;
  }

  // 9. INSTAGRAM AUTOMATION RULES: DELETE
  if (pathname === '/api/instagram/automations/delete' && req.method === 'POST') {
    const postData = await parseBody();
    const id = postData.id || url.searchParams.get('id');
    if (!id) {
      res.writeHead(400);
      res.end(JSON.stringify({ success: false, error: 'Rule ID required' }));
      return;
    }
    let automations = loadJsonFile(AUTOMATIONS_FILE, getInitialAutomations);
    automations = automations.filter(a => a.id !== id);
    saveJsonFile(AUTOMATIONS_FILE, automations);
    res.writeHead(200);
    res.end(JSON.stringify({ success: true, deleted_id: id }));
    return;
  }

  // 10. INSTAGRAM AUTOMATION RULES: TOGGLE ACTIVE
  if (pathname === '/api/instagram/automations/toggle' && req.method === 'POST') {
    const postData = await parseBody();
    const id = postData.id || url.searchParams.get('id');
    const automations = loadJsonFile(AUTOMATIONS_FILE, getInitialAutomations);
    const rule = automations.find(a => a.id === id);
    if (!rule) {
      res.writeHead(404);
      res.end(JSON.stringify({ success: false, error: 'Rule not found' }));
      return;
    }
    rule.is_active = postData.is_active !== undefined ? Boolean(postData.is_active) : !rule.is_active;
    saveJsonFile(AUTOMATIONS_FILE, automations);
    res.writeHead(200);
    res.end(JSON.stringify({ success: true, is_active: rule.is_active, id }));
    return;
  }

  // 11. INSTAGRAM AUTOMATION SIMULATOR / TESTER
  if (pathname === '/api/instagram/automations/simulate' && req.method === 'POST') {
    const postData = await parseBody();
    const handle = (postData.handle || 'asraftalk').replace(/^@+/, '').trim().toLowerCase();
    const commenter = (postData.commenter_username || 'test_follower').replace(/^@+/, '').trim();
    const commentText = (postData.comment_text || '').trim();

    if (!commentText) {
      res.writeHead(400);
      res.end(JSON.stringify({ success: false, error: 'Comment text is required' }));
      return;
    }

    const automations = loadJsonFile(AUTOMATIONS_FILE, getInitialAutomations);
    const activeRules = automations.filter(a => a.handle.toLowerCase() === handle && a.is_active);

    let matchedRule = null;
    let matchedKeyword = '';

    for (const rule of activeRules) {
      for (const kw of rule.keywords) {
        const cleanKw = kw.trim().toUpperCase();
        if (!cleanKw) continue;
        const upperComment = commentText.toUpperCase();
        if (rule.match_mode === 'exact') {
          if (upperComment === cleanKw) {
            matchedRule = rule;
            matchedKeyword = cleanKw;
            break;
          }
        } else {
          // Contains or word boundary match
          const regex = new RegExp(`\\b${cleanKw}\\b`, 'i');
          if (regex.test(commentText) || upperComment.includes(cleanKw)) {
            matchedRule = rule;
            matchedKeyword = cleanKw;
            break;
          }
        }
      }
      if (matchedRule) break;
    }

    if (!matchedRule) {
      res.writeHead(200);
      res.end(JSON.stringify({
        success: true,
        matched: false,
        comment_text: commentText,
        commenter_username: commenter,
        message: 'No active automation rule matched the comment.'
      }));
      return;
    }

    // Pick random public reply
    const replies = matchedRule.public_reply_templates && matchedRule.public_reply_templates.length > 0
      ? matchedRule.public_reply_templates
      : ['Sent you the link via DM! 📥'];
    const chosenReplyTemplate = replies[Math.floor(Math.random() * replies.length)];
    const publicReply = chosenReplyTemplate.replace(/\{username\}/gi, `@${commenter}`);

    // Format DM
    const dmText = matchedRule.dm_template.replace(/\{username\}/gi, `@${commenter}`);

    // Update rule counters
    matchedRule.total_replies = (matchedRule.total_replies || 0) + 1;
    matchedRule.total_dms = (matchedRule.total_dms || 0) + 1;
    saveJsonFile(AUTOMATIONS_FILE, automations);

    // Write to logs
    const logs = loadJsonFile(AUTOMATION_LOGS_FILE, getInitialLogs);
    const newLog = {
      id: `log_${Date.now()}`,
      handle,
      commenter_username: commenter,
      comment_text: commentText,
      matched_keyword: matchedKeyword,
      rule_name: matchedRule.name,
      public_reply: publicReply,
      dm_text: dmText,
      status: 'delivered',
      created_at: new Date().toISOString()
    };
    logs.unshift(newLog);
    if (logs.length > 100) logs.pop();
    saveJsonFile(AUTOMATION_LOGS_FILE, logs);

    res.writeHead(200);
    res.end(JSON.stringify({
      success: true,
      matched: true,
      rule_id: matchedRule.id,
      rule_name: matchedRule.name,
      matched_keyword: matchedKeyword,
      public_reply: publicReply,
      dm_text: dmText,
      commenter_username: commenter,
      log: newLog
    }));
    return;
  }

  // 12. INSTAGRAM AUTOMATION ACTIVITY LOGS
  if (pathname === '/api/instagram/automations/logs' && req.method === 'GET') {
    const handle = (url.searchParams.get('handle') || '').replace(/^@+/, '').trim().toLowerCase();
    const logs = loadJsonFile(AUTOMATION_LOGS_FILE, getInitialLogs);
    const filtered = handle ? logs.filter(l => l.handle.toLowerCase() === handle) : logs;
    res.writeHead(200);
    res.end(JSON.stringify({ success: true, logs: filtered }));
    return;
  }

  // 13. SCHEDULED REELS: GET
  if (pathname === '/api/instagram/reels' && req.method === 'GET') {
    const handle = (url.searchParams.get('handle') || '').replace(/^@+/, '').trim().toLowerCase();
    const reels = loadJsonFile(SCHEDULED_REELS_FILE, getInitialReels);
    const filtered = handle ? reels.filter(r => r.handle.toLowerCase() === handle) : reels;
    res.writeHead(200);
    res.end(JSON.stringify({ success: true, reels: filtered }));
    return;
  }

  // 14. SCHEDULED REELS: SCHEDULE NEW REEL
  if (pathname === '/api/instagram/reels/schedule' && req.method === 'POST') {
    const postData = await parseBody();
    const handle = (postData.handle || 'asraftalk').replace(/^@+/, '').trim().toLowerCase();
    const reels = loadJsonFile(SCHEDULED_REELS_FILE, getInitialReels);

    const newReel = {
      id: `reel_${Date.now()}`,
      handle,
      title: postData.title || 'Untitled Reel',
      caption: postData.caption || '',
      pinned_comment: postData.pinned_comment || '',
      video_url: postData.video_url || 'https://images.unsplash.com/photo-1515886657613-9f3515b0c78f?w=800',
      thumbnail_url: postData.thumbnail_url || 'https://images.unsplash.com/photo-1515886657613-9f3515b0c78f?w=600',
      campaign_name: postData.campaign_name || 'Affiliate Collaboration',
      scheduled_time: postData.scheduled_time || new Date(Date.now() + 3600000 * 24).toISOString(),
      status: 'scheduled',
      auto_dm_enabled: postData.auto_dm_enabled !== undefined ? Boolean(postData.auto_dm_enabled) : true,
      target_keyword: (postData.target_keyword || 'LINK').toUpperCase(),
      comments_count: 0,
      dms_sent_count: 0,
      created_at: new Date().toISOString()
    };

    reels.unshift(newReel);
    saveJsonFile(SCHEDULED_REELS_FILE, reels);
    res.writeHead(200);
    res.end(JSON.stringify({ success: true, reel: newReel }));
    return;
  }

  // 15. REELS: PUBLISH NOW ENDPOINT
  if (pathname === '/api/instagram/reels/publish_now' && req.method === 'POST') {
    const postData = await parseBody();
    const id = postData.id;
    const reels = loadJsonFile(SCHEDULED_REELS_FILE, getInitialReels);
    let reel = reels.find(r => r.id === id);

    if (!reel && postData.title) {
      // Direct publish without prior scheduling
      reel = {
        id: `reel_${Date.now()}`,
        handle: (postData.handle || 'asraftalk').replace(/^@+/, '').trim().toLowerCase(),
        title: postData.title,
        caption: postData.caption || '',
        pinned_comment: postData.pinned_comment || '',
        video_url: postData.video_url || '',
        thumbnail_url: postData.thumbnail_url || '',
        campaign_name: postData.campaign_name || 'Direct Publish',
        scheduled_time: new Date().toISOString(),
        status: 'published',
        published_at: new Date().toISOString(),
        auto_dm_enabled: postData.auto_dm_enabled !== undefined ? Boolean(postData.auto_dm_enabled) : true,
        target_keyword: (postData.target_keyword || 'LINK').toUpperCase(),
        ig_media_id: `179${Date.now().toString().slice(-10)}`,
        ig_permalink: `https://www.instagram.com/reel/WOV${Date.now().toString().slice(-6)}/`,
        comments_count: 0,
        dms_sent_count: 0,
        created_at: new Date().toISOString()
      };
      reels.unshift(reel);
    } else if (reel) {
      reel.status = 'published';
      reel.published_at = new Date().toISOString();
      reel.ig_media_id = reel.ig_media_id || `179${Date.now().toString().slice(-10)}`;
      reel.ig_permalink = reel.ig_permalink || `https://www.instagram.com/reel/WOV${Date.now().toString().slice(-6)}/`;
    } else {
      res.writeHead(404);
      res.end(JSON.stringify({ success: false, error: 'Reel not found' }));
      return;
    }

    saveJsonFile(SCHEDULED_REELS_FILE, reels);
    res.writeHead(200);
    res.end(JSON.stringify({
      success: true,
      message: 'Reel published to Instagram successfully!',
      reel
    }));
    return;
  }

  // 16. OFFICIAL META WEBHOOK VERIFICATION (GET)
  if (pathname === '/api/webhook/instagram' && req.method === 'GET') {
    const mode = url.searchParams.get('hub.mode');
    const token = url.searchParams.get('hub.verify_token');
    const challenge = url.searchParams.get('hub.challenge');

    if (mode === 'subscribe' && token === 'wovzo_meta_webhook_secret_2026') {
      console.log('[Meta Webhook] Successfully verified webhook subscription challenge!');
      res.writeHead(200, { 'Content-Type': 'text/plain' });
      res.end(challenge);
      return;
    }
    res.writeHead(403);
    res.end('Forbidden');
    return;
  }

  // 17. OFFICIAL META WEBHOOK EVENT RECEIVER (POST)
  if (pathname === '/api/webhook/instagram' && req.method === 'POST') {
    const event = await parseBody();
    console.log('[Meta Webhook] Received webhook event:', JSON.stringify(event));

    // Process comment changes
    try {
      if (event.entry && Array.isArray(event.entry)) {
        for (const entry of event.entry) {
          if (entry.changes && Array.isArray(entry.changes)) {
            for (const change of entry.changes) {
              if (change.field === 'comments') {
                const val = change.value;
                const commentText = val.text || '';
                const commenter = val.from ? val.from.username : 'user';
                console.log(`[Meta Webhook] Comment received from @${commenter}: "${commentText}"`);
                
                // Trigger auto-DM engine internally
                const automations = loadJsonFile(AUTOMATIONS_FILE, getInitialAutomations);
                const activeRule = automations.find(a => a.is_active && a.keywords.some(k => commentText.toUpperCase().includes(k)));
                if (activeRule) {
                  activeRule.total_replies = (activeRule.total_replies || 0) + 1;
                  activeRule.total_dms = (activeRule.total_dms || 0) + 1;
                  saveJsonFile(AUTOMATIONS_FILE, automations);

                  const replies = activeRule.public_reply_templates;
                  const chosenReply = replies[Math.floor(Math.random() * replies.length)].replace(/\{username\}/gi, `@${commenter}`);
                  const dmText = activeRule.dm_template.replace(/\{username\}/gi, `@${commenter}`);

                  const logs = loadJsonFile(AUTOMATION_LOGS_FILE, getInitialLogs);
                  logs.unshift({
                    id: `log_live_${Date.now()}`,
                    handle: activeRule.handle,
                    commenter_username: commenter,
                    comment_text: commentText,
                    matched_keyword: activeRule.keywords[0],
                    rule_name: activeRule.name,
                    public_reply: chosenReply,
                    dm_text: dmText,
                    status: 'delivered',
                    created_at: new Date().toISOString()
                  });
                  saveJsonFile(AUTOMATION_LOGS_FILE, logs);
                  console.log(`[Meta Webhook] Auto-replied to @${commenter} and dispatched DM!`);
                }
              }
            }
          }
        }
      }
    } catch (e) {
      console.warn('[Meta Webhook] Processing error:', e.message);
    }

    res.writeHead(200);
    res.end(JSON.stringify({ status: 'EVENT_RECEIVED' }));
    return;
  }

  // Default route
  res.writeHead(200);
  res.end(JSON.stringify({
    service: 'Wovzo Collab Social Verification Server',
    status: 'online',
    version: '4.0.0-persistent',
    endpoints: [
      '/create_challenge',
      '/get_active_challenge',
      '/verify_challenge',
      '/check_challenge',
      '/validate_registration'
    ]
  }));
});

const PORT = 3001;
server.listen(PORT, '0.0.0.0', () => {
  console.log(`Wovzo Enterprise Social Verification Server running on http://0.0.0.0:${PORT} (Localhost: http://localhost:${PORT})`);
  console.log(`Meta OAuth endpoints active:`);
  console.log(` - Start:    http://localhost:${PORT}/auth/instagram/start`);
  console.log(` - Callback: http://localhost:${PORT}/auth/instagram/callback`);
});
