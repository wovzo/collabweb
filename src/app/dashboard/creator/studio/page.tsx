"use client";

import Link from "next/link";
import { Sparkles, MessageCircle, Video, Share2, ArrowRight } from "lucide-react";

const UPCOMING_FEATURES = [
  {
    icon: MessageCircle,
    title: "Instagram Comment-to-DM & Follow Gate",
    description: "Automatically reply to Reel comments, verify followers, and send tracked affiliate links in DMs.",
  },
  {
    icon: Video,
    title: "Reels Auto-Publish & Scheduler",
    description: "Queue videos with captions and campaign tags ahead of brand launch dates.",
  },
  {
    icon: Share2,
    title: "Facebook & YouTube Cross-Posting",
    description: "Upload one video and publish seamlessly across Instagram, Facebook Pages, and YouTube Shorts.",
  },
];

export default function CreatorStudioComingSoonPage() {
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
