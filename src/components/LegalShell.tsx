import Link from "next/link";
import React from "react";

export interface LegalSection {
  id: string;
  title: string;
  shortTitle?: string;
  body: React.ReactNode;
}

interface LegalShellProps {
  activePage: "terms" | "privacy";
  title: string;
  subtitle: string;
  effectiveDate: string;
  lastUpdated: string;
  sections: LegalSection[];
}

export function LegalShell({
  activePage,
  title,
  subtitle,
  effectiveDate,
  lastUpdated,
  sections,
}: LegalShellProps) {
  return (
    <div id="main-content" className="min-h-screen flex flex-col bg-white text-[#0f172a]">
      {/* Floating Sticky Pill Header (GoCollab-inspired editorial style in Wovzo palette) */}
      <header className="sticky top-0 z-40 px-4 pt-3 pb-2 bg-white/80 backdrop-blur-md">
        <div className="mx-auto max-w-6xl rounded-full border border-slate-200/90 bg-white/95 px-4 sm:px-6 py-2.5 shadow-sm flex items-center justify-between gap-4">
          <Link href="/" className="flex items-center gap-2.5 shrink-0">
            <img
              src="/collab/logo.png"
              alt="Wovzo Collab"
              className="h-8 w-8 rounded-lg object-contain"
            />
            <span className="font-extrabold tracking-tight text-base sm:text-lg text-[#0f172a]">
              WOVZO <span className="text-[#FF6A00]">COLLAB</span>
            </span>
          </Link>

          <nav className="hidden md:flex items-center gap-6 text-sm font-semibold">
            <Link
              href="/legal/terms/"
              className={
                activePage === "terms"
                  ? "text-[#FF6A00]"
                  : "text-slate-600 hover:text-[#FF6A00] transition-colors"
              }
            >
              Terms of Service
            </Link>
            <Link
              href="/legal/privacy/"
              className={
                activePage === "privacy"
                  ? "text-[#FF6A00]"
                  : "text-slate-600 hover:text-[#FF6A00] transition-colors"
              }
            >
              Privacy Policy
            </Link>
            <Link
              href="/signup/"
              className="text-slate-600 hover:text-[#FF6A00] transition-colors"
            >
              For Creators &amp; Brands
            </Link>
          </nav>

          <div className="flex items-center gap-2">
            <a
              href="https://wovzo.com/collab/wovzo-collab.apk"
              className="rounded-full border border-slate-300 bg-white px-4 py-1.5 text-xs sm:text-sm font-bold text-slate-800 hover:border-[#FF6A00] hover:text-[#FF6A00] transition-colors"
            >
              Get App
            </a>
          </div>
        </div>
      </header>

      {/* Main Content + Right Sticky Table of Contents */}
      <main className="flex-1 mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8 py-10 sm:py-14">
        <div className="mb-10">
          <div className="inline-flex items-center gap-2 rounded-full bg-orange-50 border border-orange-200 px-3 py-1 text-xs font-bold text-[#c2410c] mb-4">
            Wovzo Collab Legal Center
          </div>
          <h1 className="text-3xl sm:text-5xl font-black tracking-tight text-[#0f172a]">
            {title}
          </h1>
          <div className="my-5 h-px w-full bg-slate-200" />
          <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs sm:text-sm font-medium text-slate-500 mb-4">
            <span>Effective Date: {effectiveDate}</span>
            <span>&middot;</span>
            <span>Last Updated: {lastUpdated}</span>
          </div>
          <p className="text-base sm:text-lg text-slate-600 leading-relaxed max-w-3xl">
            {subtitle}
          </p>
        </div>

        {/* Mobile Quick Switch & TOC */}
        <div className="lg:hidden mb-8 rounded-2xl border border-slate-200 bg-slate-50 p-4">
          <div className="flex gap-2 mb-3">
            <Link
              href="/legal/terms/"
              className={`flex-1 text-center rounded-xl py-2 text-xs font-bold ${
                activePage === "terms"
                  ? "bg-[#FF6A00] text-white"
                  : "bg-white text-slate-700 border border-slate-200"
              }`}
            >
              Terms of Service
            </Link>
            <Link
              href="/legal/privacy/"
              className={`flex-1 text-center rounded-xl py-2 text-xs font-bold ${
                activePage === "privacy"
                  ? "bg-[#FF6A00] text-white"
                  : "bg-white text-slate-700 border border-slate-200"
              }`}
            >
              Privacy Policy
            </Link>
          </div>
          <div className="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">
            Contents
          </div>
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
            {sections.map((sec) => (
              <a
                key={sec.id}
                href={`#${sec.id}`}
                className="text-xs font-medium text-slate-600 hover:text-[#FF6A00] truncate py-0.5"
              >
                {sec.shortTitle || sec.title}
              </a>
            ))}
          </div>
        </div>

        <div className="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_270px] gap-10 items-start">
          {/* Left Article Column */}
          <article className="min-w-0">
            {sections.map((sec) => (
              <section
                key={sec.id}
                id={sec.id}
                className="scroll-mt-24 mb-10 last:mb-0"
              >
                <h2 className="text-xl sm:text-2xl font-extrabold text-[#0f172a] pb-2.5 mb-4 border-b border-slate-200">
                  {sec.title}
                </h2>
                <div className="space-y-3 text-sm sm:text-[15px] leading-relaxed text-slate-700">
                  {sec.body}
                </div>
              </section>
            ))}
          </article>

          {/* Right Sticky Sidebar Table of Contents */}
          <aside className="hidden lg:block sticky top-24">
            <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
              <div className="text-xs font-extrabold uppercase tracking-wider text-slate-400 mb-3">
                Content
              </div>
              <nav className="flex flex-col space-y-2 max-h-[70vh] overflow-y-auto pr-1">
                {sections.map((sec) => (
                  <a
                    key={sec.id}
                    href={`#${sec.id}`}
                    className="text-[13px] leading-snug font-medium text-slate-600 hover:text-[#FF6A00] transition-colors"
                  >
                    {sec.shortTitle || sec.title}
                  </a>
                ))}
              </nav>
            </div>
          </aside>
        </div>
      </main>

      {/* Soft Blush/Warm Footer matching GoCollab legal footer structure */}
      <footer className="bg-[#fff9f5] border-t border-orange-100 text-slate-700 mt-14">
        <div className="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 py-12">
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-8 pb-10">
            <div>
              <div className="font-black text-lg text-[#0f172a] mb-3">
                WOVZO <span className="text-[#FF6A00]">COLLAB</span>
              </div>
              <p className="text-xs leading-relaxed text-slate-600">
                Wovzo Collab is an influencer &amp; UGC creator marketplace and
                Instagram automation platform facilitating creator discovery,
                campaign management, escrow payouts, and official Meta API
                engagement workflows.
              </p>
            </div>

            <div>
              <h3 className="text-[11px] font-bold uppercase tracking-widest text-slate-400 mb-3">
                Platform
              </h3>
              <ul className="space-y-2 text-sm">
                <li>
                  <Link href="/" className="hover:text-[#FF6A00] transition-colors">
                    Wovzo Collab Home
                  </Link>
                </li>
                <li>
                  <Link href="/signup/" className="hover:text-[#FF6A00] transition-colors">
                    Creator &amp; Brand Sign Up
                  </Link>
                </li>
                <li>
                  <a
                    href="https://wovzo.com/collab/wovzo-collab.apk"
                    className="hover:text-[#FF6A00] transition-colors"
                  >
                    Download Android App
                  </a>
                </li>
              </ul>
            </div>

            <div>
              <h3 className="text-[11px] font-bold uppercase tracking-widest text-slate-400 mb-3">
                Contact &amp; Support
              </h3>
              <ul className="space-y-2 text-sm">
                <li>
                  <a
                    href="mailto:support@wovzo.com"
                    className="hover:text-[#FF6A00] transition-colors font-medium"
                  >
                    support@wovzo.com
                  </a>
                </li>
                <li>
                  <a
                    href="https://wovzo.com/collab/"
                    className="hover:text-[#FF6A00] transition-colors"
                  >
                    wovzo.com/collab
                  </a>
                </li>
              </ul>
            </div>

            <div>
              <h3 className="text-[11px] font-bold uppercase tracking-widest text-slate-400 mb-3">
                Policies
              </h3>
              <ul className="space-y-2 text-sm">
                <li>
                  <Link
                    href="/legal/privacy/"
                    className="hover:text-[#FF6A00] transition-colors"
                  >
                    Privacy Policy
                  </Link>
                </li>
                <li>
                  <Link
                    href="/legal/terms/"
                    className="hover:text-[#FF6A00] transition-colors"
                  >
                    Terms of Service
                  </Link>
                </li>
                <li>
                  <Link
                    href="/legal/terms/#refunds-and-disputes"
                    className="hover:text-[#FF6A00] transition-colors"
                  >
                    Refund &amp; Cancellation Policy
                  </Link>
                </li>
                <li>
                  <Link
                    href="/legal/privacy/#meta-instagram-data"
                    className="hover:text-[#FF6A00] transition-colors"
                  >
                    Instagram API &amp; Data Deletion
                  </Link>
                </li>
              </ul>
            </div>
          </div>

          <div className="border-t border-orange-200/70 pt-6 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 text-xs text-slate-500">
            <div>
              &copy; {new Date().getFullYear()} Wovzo Collab. All rights reserved.
            </div>
            <p className="max-w-xl">
              Operated in India under the Information Technology Act, 2000;
              Digital Personal Data Protection Act, 2023 (DPDP Act); Copyright
              Act, 1957; and applicable e-commerce and consumer regulations.
            </p>
            <a
              href="#main-content"
              className="font-bold text-[#FF6A00] hover:underline shrink-0"
            >
              &uarr; Back to top
            </a>
          </div>
        </div>
      </footer>
    </div>
  );
}
