"use client";

import { useState, useEffect, useCallback } from "react";
import Link from "next/link";
import {
  Sparkles,
  MessageCircle,
  Video,
  Share2,
  ArrowRight,
  CheckCircle2,
  ExternalLink,
  RefreshCw,
  Send,
  Zap,
  ShieldCheck,
  AlertCircle,
  Trash2,
  Headphones,
  BarChart3,
  Upload,
} from "lucide-react";

const UPCOMING_FEATURES = [
  {
    icon: MessageCircle,
    title: "Instagram Comment-to-DM & Follow Gate",
    description:
      "Automatically reply to Reel comments, verify followers, and send tracked affiliate links in DMs.",
  },
  {
    icon: Video,
    title: "Reels Auto-Publish & Scheduler",
    description:
      "Queue videos with captions and campaign tags ahead of brand launch dates.",
  },
  {
    icon: Share2,
    title: "Facebook & YouTube Cross-Posting",
    description:
      "Upload one video and publish seamlessly across Instagram, Facebook Pages, and YouTube Shorts.",
  },
];

const API_AUTO = "https://wovzo.com/collab/instagram_automation.php";
const API_VERIFY = "https://wovzo.com/collab/verify_bio.php";
const API_CP = "https://wovzo.com/collab/cross_post_api.php";

export default function CreatorStudioPage() {
  const [reviewMode, setReviewMode] = useState(false);
  const [handle, setHandle] = useState("wovzo_reviewer");
  const [userEmail, setUserEmail] = useState("meta.reviewer@wovzo.com");

  // Live API states (Reviewer Mode)
  const [loading, setLoading] = useState(false);
  const [igConnected, setIgConnected] = useState(false);
  const [igUserId, setIgUserId] = useState("");
  const [fbConnected, setFbConnected] = useState(false);
  const [fbPageName, setFbPageName] = useState("");
  const [fbPages, setFbPages] = useState<any[]>([]);
  const [fbSelectedPageId, setFbSelectedPageId] = useState("");
  const [rules, setRules] = useState<any[]>([]);
  const [reels, setReels] = useState<any[]>([]);
  const [logs, setLogs] = useState<any[]>([]);
  const [statusNotice, setStatusNotice] = useState<string>("");

  // Rule form
  const [ruleName, setRuleName] = useState("Product Link Auto-DM");
  const [keyword, setKeyword] = useState("LINK");
  const [dmTemplate, setDmTemplate] = useState(
    "Hey! Thanks for commenting. Here is your verified Wovzo Collab product link:"
  );
  const [affiliateLink, setAffiliateLink] = useState("https://wovzo.com/collab");
  const [savingRule, setSavingRule] = useState(false);

  // Cross-post / Reel publish form
  const [videoTitle, setVideoTitle] = useState("Wovzo Creator Collab Launch Reel");
  const [videoCaption, setVideoCaption] = useState(
    "Excited to collaborate with top brands on Wovzo Collab! #CreatorEconomy"
  );
  const [videoUrl, setVideoUrl] = useState("");
  const [publishIg, setPublishIg] = useState(true);
  const [publishFb, setPublishFb] = useState(false);
  const [publishing, setPublishing] = useState(false);
  const [uploadingVideo, setUploadingVideo] = useState(false);
  const [uploadProgress, setUploadProgress] = useState(0);
  const [publishResult, setPublishResult] = useState<string>("");

  // Human Agent Support Inbox state
  const [supportThreads, setSupportThreads] = useState<any[]>([]);
  const [selectedThread, setSelectedThread] = useState<any>(null);
  const [humanReplyText, setHumanReplyText] = useState("");
  const [sendingHumanReply, setSendingHumanReply] = useState(false);
  const [syncingInbox, setSyncingInbox] = useState(false);

  // Insights state (instagram_business_manage_insights)
  const [insightsProfile, setInsightsProfile] = useState<any>(null);
  const [insightsMetrics, setInsightsMetrics] = useState<any[]>([]);
  const [loadingInsights, setLoadingInsights] = useState(false);
  const [insightsNotice, setInsightsNotice] = useState<string>("");

  useEffect(() => {
    if (typeof window === "undefined") return;
    const params = new URLSearchParams(window.location.search);
    let isReviewer = params.get("mode") === "review";
    let resolvedHandle = (params.get("handle") || "").replace(/^@+/, "").toLowerCase();
    let resolvedEmail = "";

    try {
      if (resolvedHandle) {
        localStorage.setItem("wovzo_studio_handle", resolvedHandle);
      } else {
        resolvedHandle = (localStorage.getItem("wovzo_studio_handle") || "").replace(/^@+/, "").toLowerCase();
      }
      const demo = JSON.parse(localStorage.getItem("wovzo_demo_user") || "{}");
      const em = (demo.email || "").toLowerCase().trim();
      if (em === "meta.reviewer@wovzo.com" || demo.is_reviewer === true) {
        isReviewer = true;
      }
      if (!resolvedHandle && (demo.verified_handle || demo.instagram)) {
        resolvedHandle = String(demo.verified_handle || demo.instagram)
          .replace(/^@+/, "")
          .toLowerCase();
      }
      if (em) resolvedEmail = em;
    } catch (_) {}

    if (resolvedHandle) setHandle(resolvedHandle);
    if (resolvedEmail) setUserEmail(resolvedEmail);
    setReviewMode(isReviewer);
  }, []);

  const cleanHandle = handle.trim().replace(/^@+/, "").toLowerCase() || "wovzo_reviewer";

  const loadStudioState = useCallback(async () => {
    if (!reviewMode) return;
    setLoading(true);
    try {
      const [autoRes, connRes, reelsRes, logsRes, inboxRes] = await Promise.all([
        fetch(`${API_AUTO}?action=get_automations&handle=${encodeURIComponent(cleanHandle)}`).then((r) => r.json()).catch(() => null),
        fetch(`${API_CP}?action=get_social_connections&handle=${encodeURIComponent(cleanHandle)}&user_email=${encodeURIComponent(userEmail)}`).then((r) => r.json()).catch(() => null),
        fetch(`${API_AUTO}?action=get_reels&handle=${encodeURIComponent(cleanHandle)}`).then((r) => r.json()).catch(() => null),
        fetch(`${API_AUTO}?action=get_logs&handle=${encodeURIComponent(cleanHandle)}`).then((r) => r.json()).catch(() => null),
        fetch(`${API_AUTO}?action=get_support_inbox&handle=${encodeURIComponent(cleanHandle)}`).then((r) => r.json()).catch(() => null),
      ]);

      if (autoRes?.success) {
        setIgConnected(Boolean(autoRes.ig_connected));
        setIgUserId(autoRes.ig_user_id || "");
        setRules(Array.isArray(autoRes.automations) ? autoRes.automations : []);
      }
      if (connRes?.success) {
        if (connRes.instagram?.connected) {
          setIgConnected(true);
          if (connRes.instagram.ig_user_id) setIgUserId(connRes.instagram.ig_user_id);
        }
        setFbConnected(Boolean(connRes.facebook?.connected));
        setFbPageName(connRes.facebook?.selected_page_name || "");
        setFbSelectedPageId(connRes.facebook?.selected_page_id || "");
        setFbPages(Array.isArray(connRes.facebook?.pages) ? connRes.facebook.pages : []);
      }
      if (reelsRes?.success && Array.isArray(reelsRes.reels)) {
        setReels(reelsRes.reels);
      }
      if (logsRes?.success && Array.isArray(logsRes.logs)) {
        setLogs(logsRes.logs);
      }
      if (inboxRes?.success && Array.isArray(inboxRes.threads)) {
        setSupportThreads(inboxRes.threads);
        if (inboxRes.threads.length > 0 && !selectedThread) {
          setSelectedThread(inboxRes.threads[0]);
        }
      }
    } finally {
      setLoading(false);
    }
  }, [reviewMode, cleanHandle, userEmail]);

  useEffect(() => {
    if (reviewMode) {
      loadStudioState();
    }
  }, [reviewMode, loadStudioState]);

  const returnStudioUrl =
    typeof window !== "undefined"
      ? `${window.location.origin}/collab/dashboard/creator/studio/?mode=review&handle=${encodeURIComponent(cleanHandle)}`
      : "https://wovzo.com/collab/dashboard/creator/studio/?mode=review";

  const handleConnectInstagram = () => {
    const url = `${API_VERIFY}?action=auth_ig_automation&handle=${encodeURIComponent(cleanHandle)}&account_type=creator&source=web&return_url=${encodeURIComponent(returnStudioUrl)}`;
    window.location.href = url;
  };

  const handleConnectFacebook = () => {
    const url = `${API_CP}?action=auth_facebook_start&handle=${encodeURIComponent(cleanHandle)}&user_email=${encodeURIComponent(userEmail)}&source=web&return_url=${encodeURIComponent(returnStudioUrl)}`;
    window.location.href = url;
  };

  const handleDisconnectIg = async () => {
    await fetch(`${API_AUTO}?action=disconnect_ig&handle=${encodeURIComponent(cleanHandle)}`, { method: "POST" }).catch(() => null);
    setStatusNotice("Instagram OAuth token disconnected.");
    loadStudioState();
  };

  const handleDisconnectFb = async () => {
    await fetch(`${API_CP}?action=disconnect_facebook&handle=${encodeURIComponent(cleanHandle)}&user_email=${encodeURIComponent(userEmail)}`, { method: "POST" }).catch(() => null);
    setStatusNotice("Facebook Page OAuth token disconnected.");
    loadStudioState();
  };

  const handleSaveRule = async (e: React.FormEvent) => {
    e.preventDefault();
    setSavingRule(true);
    setStatusNotice("");
    try {
      const res = await fetch(`${API_AUTO}?action=save_automation&handle=${encodeURIComponent(cleanHandle)}`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          action: "save_automation",
          handle: cleanHandle,
          name: ruleName,
          keywords: keyword.split(",").map((k) => k.trim()).filter(Boolean),
          dm_template: dmTemplate,
          affiliate_link: affiliateLink,
          auto_reply_enabled: true,
          public_reply_templates: ["Sent you the details via DM!"],
          is_active: true,
        }),
      });
      const data = await res.json();
      if (data.success) {
        setStatusNotice(`Saved Auto-DM rule "${ruleName}" for trigger "${keyword}".`);
        loadStudioState();
      } else {
        setStatusNotice(data.error || "Failed to save rule.");
      }
    } catch (_) {
      setStatusNotice("Network error while saving rule.");
    } finally {
      setSavingRule(false);
    }
  };

  const handleDeleteRule = async (id: string) => {
    await fetch(`${API_AUTO}?action=delete_automation&handle=${encodeURIComponent(cleanHandle)}&id=${encodeURIComponent(id)}`, {
      method: "POST",
    }).catch(() => null);
    loadStudioState();
  };

  const handleLocalVideoUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    e.target.value = "";
    if (!file) return;
    setUploadingVideo(true);
    setUploadProgress(0);
    setPublishResult("");
    try {
      const extMatch = file.name.toLowerCase().match(/\.(mp4|mov|webm)$/);
      const ext = extMatch ? extMatch[1] : "mp4";
      const uploadId = `web_${Date.now()}_${Math.random().toString(36).slice(2, 8)}`;
      const chunkSize = 512 * 1024;
      const totalChunks = Math.max(1, Math.ceil(file.size / chunkSize));

      let uploadedUrl = "";
      for (let i = 0; i < totalChunks; i++) {
        const slice = file.slice(i * chunkSize, Math.min(file.size, (i + 1) * chunkSize));
        const buf = await slice.arrayBuffer();
        const bytes = new Uint8Array(buf);
        let binary = "";
        for (let b = 0; b < bytes.length; b++) {
          binary += String.fromCharCode(bytes[b]);
        }
        const b64 = btoa(binary);
        const res = await fetch(`${API_CP}?action=upload_video_chunk&handle=${encodeURIComponent(cleanHandle)}`, {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({
            action: "upload_video_chunk",
            upload_id: uploadId,
            chunk_index: i,
            total_chunks: totalChunks,
            ext,
            data: b64,
          }),
        });
        const data = await res.json();
        if (!data?.success) {
          throw new Error(data?.error || "Chunk upload failed.");
        }
        setUploadProgress(Math.round(((i + 1) / totalChunks) * 100));
        if (data.completed && data.url) {
          uploadedUrl = data.url;
        }
      }
      if (uploadedUrl) {
        setVideoUrl(uploadedUrl);
        setStatusNotice(`Uploaded "${file.name}" ready for Instagram Reel publishing.`);
      }
    } catch (err: any) {
      setPublishResult(`Video upload error: ${err?.message || "failed"}`);
    } finally {
      setUploadingVideo(false);
    }
  };

  const handleCrossPublish = async (e: React.FormEvent) => {
    e.preventDefault();
    const targets: string[] = [];
    if (publishIg) targets.push("instagram");
    if (publishFb) targets.push("facebook");
    if (!videoUrl.trim() || targets.length === 0) {
      setPublishResult("Enter a public HTTPS .mp4 URL and select Instagram and/or Facebook Page.");
      return;
    }
    setPublishing(true);
    setPublishResult("");
    try {
      const res = await fetch(`${API_CP}?action=cross_publish&handle=${encodeURIComponent(cleanHandle)}&user_email=${encodeURIComponent(userEmail)}`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          action: "cross_publish",
          handle: cleanHandle,
          user_email: userEmail,
          title: videoTitle,
          caption: videoCaption,
          video_url: videoUrl.trim(),
          targets,
        }),
      });
      const data = await res.json();
      const igRes = data?.results?.instagram;
      if (igRes?.pending && igRes?.creation_id) {
        setPublishResult(`Instagram container ${igRes.creation_id} processing (${igRes.status_code || "IN_PROGRESS"})... waiting for FINISHED`);
        let finalIg = igRes;
        for (let attempt = 0; attempt < 20; attempt++) {
          await new Promise((r) => setTimeout(r, 3000));
          const pollRes = await fetch(
            `${API_CP}?action=poll_ig_publish&handle=${encodeURIComponent(cleanHandle)}&user_email=${encodeURIComponent(userEmail)}`,
            {
              method: "POST",
              headers: { "Content-Type": "application/json" },
              body: JSON.stringify({
                action: "poll_ig_publish",
                handle: cleanHandle,
                creation_id: igRes.creation_id,
              }),
            }
          ).then((r) => r.json()).catch(() => null);
          if (!pollRes) continue;
          if (!pollRes.pending) {
            finalIg = pollRes;
            break;
          }
          setPublishResult(`Instagram processing (${pollRes.status_code || "IN_PROGRESS"})... attempt ${attempt + 1}/20`);
        }
        const merged = { ...(data.results || {}), instagram: finalIg };
        setPublishResult(JSON.stringify(merged, null, 2));
        if (finalIg?.success) {
          setStatusNotice("Reel published live on Instagram!");
          loadStudioState();
        }
      } else {
        setPublishResult(JSON.stringify(data.results || data, null, 2));
        if (igRes?.success) {
          setStatusNotice("Reel published live on Instagram!");
          loadStudioState();
        }
      }
    } catch (err: any) {
      setPublishResult(`Publish error: ${err?.message || "network error"}`);
    } finally {
      setPublishing(false);
    }
  };

  const handleSyncSupportInbox = async () => {
    setSyncingInbox(true);
    try {
      const data = await fetch(`${API_AUTO}?action=get_support_inbox&sync=1&handle=${encodeURIComponent(cleanHandle)}`).then((r) => r.json());
      if (data?.success && Array.isArray(data.threads)) {
        setSupportThreads(data.threads);
        if (data.threads.length > 0) {
          setSelectedThread(data.threads[0]);
        }
        setStatusNotice(`Support Inbox synced (${data.threads.length} customer conversation(s)).`);
      }
    } catch (_) {
      setStatusNotice("Could not sync Instagram Support Inbox.");
    } finally {
      setSyncingInbox(false);
    }
  };

  const handleSendHumanReply = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedThread || !humanReplyText.trim()) return;
    setSendingHumanReply(true);
    setStatusNotice("");
    try {
      const res = await fetch(`${API_AUTO}?action=send_human_reply&handle=${encodeURIComponent(cleanHandle)}`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          action: "send_human_reply",
          handle: cleanHandle,
          recipient_id: selectedThread.sender_id,
          message: humanReplyText.trim(),
          agent_name: "Wovzo Support Agent",
        }),
      });
      const data = await res.json();
      if (data.success && data.thread) {
        setSelectedThread(data.thread);
        setSupportThreads((prev) => prev.map((t) => (t.thread_key === data.thread.thread_key ? data.thread : t)));
        setHumanReplyText("");
        setStatusNotice(`Manual Human Agent reply delivered via ${data.used_tag}.`);
      } else {
        setStatusNotice(data.error || "Failed to send manual support reply.");
      }
    } catch (_) {
      setStatusNotice("Network error while sending Human Agent reply.");
    } finally {
      setSendingHumanReply(false);
    }
  };

  const handleToggleTicketStatus = async (thread: any) => {
    const nextStatus = thread.status === "open" ? "resolved" : "open";
    try {
      const res = await fetch(`${API_AUTO}?action=update_ticket_status&handle=${encodeURIComponent(cleanHandle)}`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          action: "update_ticket_status",
          handle: cleanHandle,
          thread_key: thread.thread_key,
          status: nextStatus,
        }),
      });
      const data = await res.json();
      if (data.success && data.thread) {
        setSelectedThread(data.thread);
        setSupportThreads((prev) => prev.map((t) => (t.thread_key === data.thread.thread_key ? data.thread : t)));
      }
    } catch (_) {}
  };

  const handleFetchInsights = async () => {
    setLoadingInsights(true);
    setInsightsNotice("");
    try {
      const data = await fetch(`${API_AUTO}?action=get_insights&handle=${encodeURIComponent(cleanHandle)}`).then((r) => r.json());
      if (data.success) {
        setInsightsProfile(data.profile || null);
        setInsightsMetrics(Array.isArray(data.metrics) ? data.metrics : []);
        if (data.insights_error) {
          setInsightsNotice(data.insights_error);
        }
      } else {
        setInsightsNotice(data.error || "Connect Instagram first to load Insights.");
      }
    } catch (_) {
      setInsightsNotice("Could not fetch Instagram Insights.");
    } finally {
      setLoadingInsights(false);
    }
  };

  if (!reviewMode) {
    return (
      <div className="max-w-3xl mx-auto py-8 px-4">
        <div className="bg-white rounded-3xl border border-gray-200 shadow-sm p-8 text-center">
          <div className="w-16 h-16 rounded-2xl bg-gradient-to-br from-[#FF6A00] to-[#FF8E3C] text-white flex items-center justify-center mx-auto shadow-lg shadow-orange-500/25">
            <Sparkles className="w-8 h-8" />
          </div>

          <span className="inline-block mt-5 px-3 py-1 rounded-full text-[11px] font-extrabold uppercase tracking-wider bg-orange-50 text-[#FF6A00] border border-orange-200">
            Next Update • Coming Soon
          </span>

          <h1 className="text-2xl sm:text-3xl font-black text-gray-900 mt-3 tracking-tight">
            Creator Studio &amp; Automation
          </h1>
          <p className="text-sm text-gray-600 mt-2 max-w-xl mx-auto leading-relaxed">
            Instagram Auto-DM, Reel Scheduling, and Multi-Platform Cross-Posting for Facebook &amp; YouTube are on hold for our upcoming update. Right now, discover verified Brand Collaborations and manage your earnings directly on Wovzo Collab.
          </p>

          <div className="mt-7 space-y-3 text-left">
            {UPCOMING_FEATURES.map((item) => {
              const Icon = item.icon;
              return (
                <div
                  key={item.title}
                  className="flex items-start gap-3.5 p-4 rounded-2xl bg-slate-50 border border-slate-200/80"
                >
                  <div className="w-10 h-10 rounded-xl bg-white border border-gray-200 flex items-center justify-center shrink-0 text-[#FF6A00]">
                    <Icon className="w-5 h-5" />
                  </div>
                  <div className="flex-1 min-w-0">
                    <div className="flex items-center justify-between gap-2 flex-wrap">
                      <h3 className="text-sm font-bold text-gray-900">{item.title}</h3>
                      <span className="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full bg-gray-200/80 text-gray-600">
                        Coming Soon
                      </span>
                    </div>
                    <p className="text-xs text-gray-600 mt-1">{item.description}</p>
                  </div>
                </div>
              );
            })}
          </div>

          <div className="mt-7">
            <Link
              href="/dashboard/creator/explore"
              className="inline-flex items-center justify-center gap-2 px-6 py-3.5 rounded-xl bg-[#FF6A00] hover:bg-[#E55A00] text-white text-sm font-bold shadow-md shadow-orange-500/20 transition"
            >
              <span>Explore Brand Campaigns</span>
              <ArrowRight className="w-4 h-4" />
            </Link>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="max-w-5xl mx-auto py-6 px-4 space-y-6">
      {/* Header */}
      <div className="bg-white rounded-2xl border border-orange-200 p-6 shadow-sm flex flex-wrap items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <span className="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold uppercase bg-orange-100 text-[#FF6A00]">
              Meta App Review Mode
            </span>
            <span className="text-xs text-gray-500 font-mono">@{cleanHandle}</span>
          </div>
          <h1 className="text-2xl font-black text-gray-900 mt-1.5">
            Wovzo Creator Studio — Instagram &amp; Facebook Graph API
          </h1>
          <p className="text-xs text-gray-600 mt-1">
            Official OAuth connection, Comment-to-DM automation, Reels sync, and Facebook Page publishing.
          </p>
        </div>
        <button
          type="button"
          onClick={loadStudioState}
          className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold hover:bg-black cursor-pointer"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${loading ? "animate-spin" : ""}`} />
          <span>Sync Graph API</span>
        </button>
      </div>

      {statusNotice && (
        <div className="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center gap-2">
          <CheckCircle2 className="w-4 h-4 shrink-0" />
          <span>{statusNotice}</span>
        </div>
      )}

      {/* OAuth Connections Row */}
      <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div className="bg-white rounded-2xl border border-gray-200 p-5 space-y-3 shadow-sm">
          <div className="flex items-center justify-between">
            <h2 className="text-sm font-extrabold text-gray-900">1. Instagram Professional OAuth</h2>
            {igConnected ? (
              <span className="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">
                Connected ({igUserId || cleanHandle})
              </span>
            ) : (
              <span className="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-gray-100 text-gray-600">
                Not Connected
              </span>
            )}
          </div>
          <p className="text-xs text-gray-600">
            Requests <code className="bg-gray-100 px-1 rounded">instagram_business_basic</code>,{" "}
            <code className="bg-gray-100 px-1 rounded">instagram_business_manage_comments</code>,{" "}
            <code className="bg-gray-100 px-1 rounded">instagram_business_manage_messages</code>, and{" "}
            <code className="bg-gray-100 px-1 rounded">instagram_business_content_publish</code>.
          </p>
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={handleConnectInstagram}
              className="flex-1 py-2.5 px-4 rounded-xl bg-gradient-to-r from-[#E1306C] to-[#F77737] text-white text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer"
            >
              <ExternalLink className="w-3.5 h-3.5" />
              <span>{igConnected ? "Reconnect Instagram OAuth" : "Connect Instagram (Meta OAuth)"}</span>
            </button>
            {igConnected && (
              <button
                type="button"
                onClick={handleDisconnectIg}
                className="py-2.5 px-3 rounded-xl border border-rose-200 text-rose-600 text-xs font-bold hover:bg-rose-50 cursor-pointer"
              >
                Disconnect
              </button>
            )}
          </div>
        </div>

        <div className="bg-white rounded-2xl border border-gray-200 p-5 space-y-3 shadow-sm">
          <div className="flex items-center justify-between">
            <h2 className="text-sm font-extrabold text-gray-900">2. Facebook Page OAuth</h2>
            {fbConnected ? (
              <span className="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-100 text-blue-800">
                Page: {fbPageName || fbSelectedPageId}
              </span>
            ) : (
              <span className="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-gray-100 text-gray-600">
                Not Connected
              </span>
            )}
          </div>
          <p className="text-xs text-gray-600">
            Requests <code className="bg-gray-100 px-1 rounded">pages_show_list</code>,{" "}
            <code className="bg-gray-100 px-1 rounded">pages_read_engagement</code>, and{" "}
            <code className="bg-gray-100 px-1 rounded">pages_manage_posts</code>.
          </p>
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={handleConnectFacebook}
              className="flex-1 py-2.5 px-4 rounded-xl bg-[#1877F2] hover:bg-[#166FE5] text-white text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer"
            >
              <ExternalLink className="w-3.5 h-3.5" />
              <span>{fbConnected ? "Reconnect Facebook Page" : "Connect Facebook Page"}</span>
            </button>
            {fbConnected && (
              <button
                type="button"
                onClick={handleDisconnectFb}
                className="py-2.5 px-3 rounded-xl border border-rose-200 text-rose-600 text-xs font-bold hover:bg-rose-50 cursor-pointer"
              >
                Disconnect
              </button>
            )}
          </div>
          {fbPages.length > 0 && (
            <div className="text-[11px] text-gray-600">
              Active Page: <strong>{fbPageName}</strong> ({fbPages.length} page(s) available)
            </div>
          )}
        </div>
      </div>

      {/* Auto-DM Keyword Rule + Cross-Post Publish */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <form onSubmit={handleSaveRule} className="bg-white rounded-2xl border border-gray-200 p-5 space-y-3 shadow-sm">
          <div className="flex items-center gap-2">
            <Zap className="w-4 h-4 text-[#FF6A00]" />
            <h3 className="text-sm font-extrabold text-gray-900">Comment-to-DM Automation Rule</h3>
          </div>
          <input
            type="text"
            value={ruleName}
            onChange={(e) => setRuleName(e.target.value)}
            placeholder="Rule Name"
            className="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs"
          />
          <input
            type="text"
            value={keyword}
            onChange={(e) => setKeyword(e.target.value)}
            placeholder="Trigger Keyword (e.g. LINK, PRICE)"
            className="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs"
          />
          <textarea
            rows={2}
            value={dmTemplate}
            onChange={(e) => setDmTemplate(e.target.value)}
            placeholder="Auto-DM Message"
            className="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs"
          />
          <input
            type="url"
            value={affiliateLink}
            onChange={(e) => setAffiliateLink(e.target.value)}
            placeholder="CTA Button URL"
            className="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs"
          />
          <button
            type="submit"
            disabled={savingRule}
            className="w-full py-2.5 rounded-xl bg-[#FF6A00] hover:bg-[#E55A00] text-white text-xs font-bold cursor-pointer"
          >
            {savingRule ? "Saving Rule..." : "Save Comment-to-DM Rule"}
          </button>

          {rules.length > 0 && (
            <div className="pt-2 border-t border-gray-100 space-y-2">
              <div className="text-[11px] font-bold text-gray-500 uppercase">Saved Rules ({rules.length})</div>
              {rules.slice(0, 4).map((r) => (
                <div key={r.id} className="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-slate-200 text-xs">
                  <div>
                    <div className="font-bold text-gray-900">{r.name}</div>
                    <div className="text-[11px] text-gray-500">
                      Trigger: {(r.keywords || []).join(", ")}
                    </div>
                  </div>
                  <button
                    type="button"
                    onClick={() => handleDeleteRule(r.id)}
                    className="p-1.5 text-rose-500 hover:bg-rose-50 rounded-lg cursor-pointer"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                  </button>
                </div>
              ))}
            </div>
          )}
        </form>

        <form onSubmit={handleCrossPublish} className="bg-white rounded-2xl border border-gray-200 p-5 space-y-3 shadow-sm">
          <div className="flex items-center gap-2">
            <Share2 className="w-4 h-4 text-[#1877F2]" />
            <h3 className="text-sm font-extrabold text-gray-900">Publish Reel / Cross-Post to Page</h3>
          </div>
          <input
            type="text"
            value={videoTitle}
            onChange={(e) => setVideoTitle(e.target.value)}
            placeholder="Video Title"
            className="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs"
          />
          <textarea
            rows={2}
            value={videoCaption}
            onChange={(e) => setVideoCaption(e.target.value)}
            placeholder="Caption"
            className="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs"
          />
          <input
            type="url"
            value={videoUrl}
            onChange={(e) => setVideoUrl(e.target.value)}
            placeholder="Public HTTPS .mp4 Video URL (or upload below)"
            className="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs"
          />
          <div className="flex flex-wrap items-center gap-2">
            <label className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 text-[11px] font-bold cursor-pointer">
              <Upload className="w-3.5 h-3.5" />
              <span>{uploadingVideo ? `Uploading ${uploadProgress}%...` : "Upload .mp4 Video"}</span>
              <input
                type="file"
                accept="video/mp4,video/quicktime,.mp4,.mov"
                onChange={handleLocalVideoUpload}
                disabled={uploadingVideo}
                className="hidden"
              />
            </label>
            <button
              type="button"
              onClick={() => setVideoUrl("https://wovzo.com/collab/sample-reel.mp4?v=2")}
              className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-orange-50 hover:bg-orange-100 text-[#FF6A00] border border-orange-200 text-[11px] font-bold cursor-pointer"
            >
              <span>Use Sample Wovzo Reel (.mp4)</span>
            </button>
          </div>
          <div className="flex items-center gap-4 text-xs font-semibold text-gray-700">
            <label className="inline-flex items-center gap-1.5 cursor-pointer">
              <input type="checkbox" checked={publishIg} onChange={(e) => setPublishIg(e.target.checked)} />
              <span>Instagram Reels</span>
            </label>
            <label className="inline-flex items-center gap-1.5 cursor-pointer">
              <input type="checkbox" checked={publishFb} onChange={(e) => setPublishFb(e.target.checked)} />
              <span>Facebook Page</span>
            </label>
          </div>
          <button
            type="submit"
            disabled={publishing}
            className="w-full py-2.5 rounded-xl bg-slate-900 hover:bg-black text-white text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer"
          >
            <Send className="w-3.5 h-3.5" />
            <span>{publishing ? "Publishing via Graph API..." : "Publish Now"}</span>
          </button>
          {publishResult && (
            <pre className="p-2.5 rounded-xl bg-slate-50 border border-slate-200 text-[11px] overflow-x-auto text-gray-700">
              {publishResult}
            </pre>
          )}
        </form>
      </div>

      {/* Human Agent Live Support DM Inbox + Account Insights */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div className="bg-white rounded-2xl border border-gray-200 p-5 space-y-3 shadow-sm">
          <div className="flex items-center justify-between gap-2">
            <div className="flex items-center gap-2">
              <Headphones className="w-4 h-4 text-[#A13B00]" />
              <div>
                <h3 className="text-sm font-extrabold text-gray-900">
                  Live Support Inbox (Human Agent • 7-Day Window)
                </h3>
                <p className="text-[11px] text-gray-500">
                  100% manual human customer support replies via <code className="bg-gray-100 px-1 rounded">tag: HUMAN_AGENT</code> — zero bot automation.
                </p>
              </div>
            </div>
            <button
              type="button"
              onClick={handleSyncSupportInbox}
              disabled={syncingInbox}
              className="px-3 py-1.5 rounded-lg bg-[#FFF1EC] text-[#A13B00] border border-[#E0C0B4] text-[11px] font-bold hover:bg-[#FFE9E2] cursor-pointer"
            >
              {syncingInbox ? "Syncing..." : "Sync DMs"}
            </button>
          </div>

          {supportThreads.length === 0 ? (
            <div className="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs text-gray-600">
              No customer support DMs received yet. Send a DM to connected Instagram account <strong>@{cleanHandle}</strong> and click <strong>Sync DMs</strong> to reply manually as a Human Support Agent.
            </div>
          ) : (
            <div className="space-y-3">
              <div className="flex gap-2 overflow-x-auto pb-1">
                {supportThreads.map((t) => (
                  <button
                    key={t.thread_key}
                    type="button"
                    onClick={() => setSelectedThread(t)}
                    className={`shrink-0 px-3 py-1.5 rounded-xl border text-xs font-bold cursor-pointer ${
                      selectedThread?.thread_key === t.thread_key
                        ? "bg-[#A13B00] text-white border-[#A13B00]"
                        : "bg-slate-50 text-gray-700 border-gray-200"
                    }`}
                  >
                    @{t.sender_name} ({t.status || "open"})
                  </button>
                ))}
              </div>

              {selectedThread && (
                <div className="border border-gray-200 rounded-xl p-3 space-y-2.5 bg-slate-50">
                  <div className="flex items-center justify-between">
                    <span className="text-xs font-bold text-gray-900">
                      Ticket: @{selectedThread.sender_name}
                    </span>
                    <button
                      type="button"
                      onClick={() => handleToggleTicketStatus(selectedThread)}
                      className="text-[11px] font-bold px-2 py-0.5 rounded bg-white border border-gray-300 text-gray-700 cursor-pointer"
                    >
                      {selectedThread.status === "open" ? "Mark Resolved" : "Reopen Ticket"}
                    </button>
                  </div>
                  <div className="max-h-40 overflow-y-auto space-y-1.5">
                    {(selectedThread.messages || []).map((m: any) => (
                      <div
                        key={m.id}
                        className={`p-2 rounded-lg text-xs ${
                          m.sender === "agent"
                            ? "bg-orange-100 text-gray-900 ml-6"
                            : "bg-white border border-gray-200 text-gray-800 mr-6"
                        }`}
                      >
                        <div className="text-[10px] font-bold text-gray-500 mb-0.5">
                          {m.sender === "agent" ? `Support Agent (${m.tag || "HUMAN_AGENT"})` : `@${selectedThread.sender_name}`}
                        </div>
                        <div>{m.text}</div>
                      </div>
                    ))}
                  </div>
                  <form onSubmit={handleSendHumanReply} className="flex gap-2">
                    <input
                      type="text"
                      value={humanReplyText}
                      onChange={(e) => setHumanReplyText(e.target.value)}
                      placeholder="Type manual human support reply..."
                      className="flex-1 rounded-lg border border-gray-300 px-3 py-1.5 text-xs bg-white"
                    />
                    <button
                      type="submit"
                      disabled={sendingHumanReply || !humanReplyText.trim()}
                      className="px-3 py-1.5 rounded-lg bg-[#A13B00] hover:bg-[#8E3400] text-white text-xs font-bold disabled:opacity-50 cursor-pointer"
                    >
                      {sendingHumanReply ? "Sending..." : "Reply"}
                    </button>
                  </form>
                </div>
              )}
            </div>
          )}
        </div>

        <div className="bg-white rounded-2xl border border-gray-200 p-5 space-y-3 shadow-sm">
          <div className="flex items-center justify-between gap-2">
            <div className="flex items-center gap-2">
              <BarChart3 className="w-4 h-4 text-[#006192]" />
              <div>
                <h3 className="text-sm font-extrabold text-gray-900">
                  Account Insights (instagram_business_manage_insights)
                </h3>
                <p className="text-[11px] text-gray-500">
                  Live Graph API reach, profile views, and creator engagement analytics.
                </p>
              </div>
            </div>
            <button
              type="button"
              onClick={handleFetchInsights}
              disabled={loadingInsights}
              className="px-3 py-1.5 rounded-lg bg-[#E7F2FF] text-[#003350] border border-blue-200 text-[11px] font-bold hover:bg-blue-100 cursor-pointer"
            >
              {loadingInsights ? "Loading..." : "Fetch Insights"}
            </button>
          </div>

          {insightsNotice && (
            <div className="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-[11.5px] text-amber-900">
              {insightsNotice}
            </div>
          )}

          {insightsProfile && (
            <div className="grid grid-cols-3 gap-2">
              <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 text-center">
                <div className="text-sm font-black text-gray-900">{insightsProfile.followers_count ?? "—"}</div>
                <div className="text-[10px] text-gray-500 uppercase font-bold">Followers</div>
              </div>
              <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 text-center">
                <div className="text-sm font-black text-gray-900">{insightsProfile.media_count ?? "—"}</div>
                <div className="text-[10px] text-gray-500 uppercase font-bold">Posts / Reels</div>
              </div>
              <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 text-center">
                <div className="text-sm font-black text-gray-900">@{insightsProfile.username || cleanHandle}</div>
                <div className="text-[10px] text-gray-500 uppercase font-bold">Account</div>
              </div>
            </div>
          )}

          {insightsMetrics.length > 0 ? (
            <div className="grid grid-cols-2 gap-2">
              {insightsMetrics.map((m) => (
                <div key={m.name} className="p-3 rounded-xl bg-blue-50/60 border border-blue-200">
                  <div className="text-base font-black text-[#003350]">{m.value}</div>
                  <div className="text-[11px] font-semibold text-gray-600">{m.title}</div>
                </div>
              ))}
            </div>
          ) : (
            <div className="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs text-gray-600">
              Click <strong>Fetch Insights</strong> after connecting Instagram to inspect real reach &amp; engagement metrics via Meta Graph API.
            </div>
          )}
        </div>
      </div>

      {/* Synced Reels & Activity Logs */}
      <div className="bg-white rounded-2xl border border-gray-200 p-5 space-y-3 shadow-sm">
        <div className="flex items-center justify-between">
          <div className="flex items-center gap-2">
            <ShieldCheck className="w-4 h-4 text-emerald-600" />
            <h3 className="text-sm font-extrabold text-gray-900">
              Synced Instagram Media ({reels.length}) &amp; Delivery Logs ({logs.length})
            </h3>
          </div>
          <Link
            href="/data_deletion.php"
            className="text-xs font-semibold text-[#FF6A00] hover:underline"
          >
            User Data Deletion Policy →
          </Link>
        </div>
        {reels.length === 0 ? (
          <div className="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs text-gray-600 flex items-center gap-2">
            <AlertCircle className="w-4 h-4 text-amber-500 shrink-0" />
            <span>
              Connect an Instagram Professional account above and click Sync Graph API to load live media for Auto-DM triggers.
            </span>
          </div>
        ) : (
          <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
            {reels.slice(0, 6).map((r) => (
              <div key={r.id} className="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1">
                <div className="font-bold text-gray-900 truncate">{r.caption || r.id}</div>
                <div className="text-[11px] text-gray-500">Type: {r.media_type || "REELS"}</div>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
