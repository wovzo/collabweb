import type { Metadata } from "next";
import React from "react";
import { LegalShell, LegalSection } from "@/components/LegalShell";

export const metadata: Metadata = {
  title: "Privacy Policy | Wovzo Collab",
  description:
    "Read Wovzo Collab's Privacy Policy to understand how we collect, use, store, protect, and delete personal and Instagram API data.",
};

const PRIVACY_SECTIONS: LegalSection[] = [
  {
    id: "who-this-applies-to",
    title: "1. Who This Policy Applies To",
    shortTitle: "1. Scope",
    body: (
      <>
        <p>
          This Privacy Policy describes how <strong>Wovzo Collab</strong> collects,
          processes, stores, shares, and protects personal data belonging to:
        </p>
        <ul className="list-disc pl-5 space-y-1.5">
          <li>
            <strong>Creators:</strong> Influencers and UGC creators registering
            profiles, rate cards, portfolios, and brand collaborations.
          </li>
          <li>
            <strong>Brands:</strong> Businesses creating campaigns, reviewing creator
            applications, and managing escrow payments.
          </li>
          <li>
            <strong>Visitors &amp; Support Users:</strong> Anyone browsing our pages,
            clicking tracked Auto-DM links, or contacting support.
          </li>
        </ul>
        <p>
          This Policy is designed in alignment with India&rsquo;s Digital Personal
          Data Protection Act, 2023 (DPDP Act) and the Information Technology Act,
          2000.
        </p>
      </>
    ),
  },
  {
    id: "information-we-collect",
    title: "2. Information We Collect",
    shortTitle: "2. Data Collected",
    body: (
      <div className="space-y-4">
        <div>
          <h3 className="font-bold text-slate-900 mb-1">
            A. Account &amp; Verification Information
          </h3>
          <p>
            Full name, email address, phone number (with country code), hashed/stored
            credentials, account role (Creator or Brand), email OTP verification
            status, and optional social bio verification records.
          </p>
        </div>
        <div>
          <h3 className="font-bold text-slate-900 mb-1">
            B. Creator Profile &amp; Rate Card Details
          </h3>
          <p>
            Creator tier (UGC, Nano, Micro, Macro), content categories/niches, city,
            spoken languages, short bio, follower range, service packages &amp; INR
            rates, delivery timeline, add-ons, and portfolio sample URLs.
          </p>
        </div>
        <div>
          <h3 className="font-bold text-slate-900 mb-1">
            C. Brand &amp; Campaign Information
          </h3>
          <p>
            Company/brand name, website, campaign briefs, budgets, deliverable
            approvals, and campaign messages.
          </p>
        </div>
        <div>
          <h3 className="font-bold text-slate-900 mb-1">
            D. Payout &amp; Transaction Information
          </h3>
          <p>
            Creator UPI ID or bank account payout details (account holder name, bank
            name, account number, IFSC code), withdrawal request history, and Brand
            escrow deposit references.
          </p>
        </div>
        <div>
          <h3 className="font-bold text-slate-900 mb-1">
            E. Creator Studio &amp; Automation Tools (Coming Soon)
          </h3>
          <p>
            When a Creator explicitly connects their Instagram Business/Creator
            account via Meta OAuth, we store the authorized Instagram User ID,
            handle, encrypted/protected access token (up to 60 days, auto-refreshed
            per user permission), media/reel metadata, automation keyword rules,
            comment reply logs, link click counts, and email leads voluntarily shared
            by commenters in DM Lead Gates.
          </p>
        </div>
        <div>
          <h3 className="font-bold text-slate-900 mb-1">
            F. Technical &amp; Usage Information
          </h3>
          <p>
            IP address, device/browser headers, timestamps, referral redirects, and
            diagnostic error logs used to maintain security and uptime.
          </p>
        </div>
      </div>
    ),
  },
  {
    id: "how-we-use-data",
    title: "3. How We Use Your Information",
    shortTitle: "3. How We Use Data",
    body: (
      <ul className="list-disc pl-5 space-y-1.5">
        <li>Create and verify Creator and Brand accounts (Email OTP &amp; Social ownership).</li>
        <li>Display Creator storefronts, rate cards, and niches to Brands.</li>
        <li>Manage campaign applications, approvals, escrow billing, and UPI/bank payouts.</li>
        <li>Execute Creator-configured Instagram comment replies, follow-verification checks, and Auto-DMs strictly via official Meta APIs.</li>
        <li>Prevent spam, fake accounts, unauthorized access, and payment fraud.</li>
        <li>Comply with tax, accounting, and legal obligations.</li>
      </ul>
    ),
  },
  {
    id: "legal-basis",
    title: "4. Legal Basis & Consent",
    shortTitle: "4. Legal Basis",
    body: (
      <p>
        We process personal data based on your explicit consent (for example,
        accepting these Terms during signup or granting Instagram permissions via Meta
        OAuth), necessity to perform campaign and wallet services you request, and
        compliance with Indian legal obligations.
      </p>
    ),
  },
  {
    id: "how-we-share",
    title: "5. How We Share Information",
    shortTitle: "5. Sharing Data",
    body: (
      <>
        <p className="font-semibold text-slate-900">
          We never sell your personal information or Instagram data to data brokers
          or advertisers.
        </p>
        <div className="space-y-3 mt-2">
          <div>
            <h3 className="font-bold text-slate-900">A. Between Creators &amp; Brands</h3>
            <p>
              Profile details, niches, rates, campaign briefs, deliverables, and chat
              messages are shared between matched Creators and Brands to fulfill
              collaborations.
            </p>
          </div>
          <div>
            <h3 className="font-bold text-slate-900">B. Service Providers &amp; APIs</h3>
            <p>
              Cloud/cPanel hosting, transactional email delivery, Meta Instagram Graph
              API, and payment processors strictly to operate Platform features.
            </p>
          </div>
          <div>
            <h3 className="font-bold text-slate-900">C. Legal &amp; Safety Compliance</h3>
            <p>
              When required by valid legal process, fraud investigations, or to protect
              user safety and enforce our Terms.
            </p>
          </div>
        </div>
      </>
    ),
  },
  {
    id: "meta-instagram-data",
    title: "6. Meta / Instagram API Usage & Data Deletion",
    shortTitle: "6. Meta API & Deletion",
    body: (
      <>
        <p>
          Wovzo Collab requests only the Instagram Business permissions needed for
          features you enable (such as <code>instagram_business_basic</code>,{" "}
          <code>instagram_business_manage_comments</code>, and{" "}
          <code>instagram_business_manage_messages</code>).
        </p>
        <ul className="list-disc pl-5 space-y-1.5">
          <li>
            <strong>Follow Gate Checks:</strong> When a commenter interacts with a
            Follow Gate DM, we query Meta&rsquo;s{" "}
            <code>is_user_follow_business</code> field solely to verify whether to
            unlock the creator&rsquo;s requested DM.
          </li>
          <li>
            <strong>Revoke Access Instantly:</strong> Click the 3-dot menu &rarr;{" "}
            <em>Disconnect Instagram</em> inside Instagram Studio, or remove Wovzo
            under Instagram &rarr; Settings &rarr; Apps and Websites. All stored OAuth
            tokens are immediately erased from our server.
          </li>
        </ul>
      </>
    ),
  },
  {
    id: "cookies-security-retention",
    title: "7. Cookies, Data Security & Retention",
    shortTitle: "7. Security & Retention",
    body: (
      <>
        <p>
          We use HTTPS encryption in transit, server-side OTP checks, token
          expiration checks, and access controls to safeguard your data. No internet
          transmission is 100% immune from risk, so please keep your password private.
        </p>
        <p>
          We retain account, collaboration, and payout records as long as your
          account is active or required for dispute resolution, tax compliance, and
          fraud prevention. Temporary OTP codes auto-expire within minutes.
        </p>
      </>
    ),
  },
  {
    id: "your-rights-deletion",
    title: "8. Your Privacy Rights & Account Deletion",
    shortTitle: "8. Rights & Deletion",
    body: (
      <>
        <p>
          Under India&rsquo;s DPDP Act, 2023, you have the right to access, correct,
          update, withdraw consent for, or request deletion of your personal data.
        </p>
        <p>
          To delete your Wovzo Collab account or request full data erasure, email{" "}
          <a
            href="mailto:support@wovzo.com?subject=Privacy%20%2F%20Data%20Deletion%20Request%20-%20Wovzo%20Collab"
            className="text-[#FF6A00] font-semibold hover:underline"
          >
            support@wovzo.com
          </a>{" "}
          with subject{" "}
          <strong>Privacy / Data Deletion Request &ndash; Wovzo Collab</strong> from
          your registered email. Note that completed financial/invoice records may be
          retained where legally mandated.
        </p>
      </>
    ),
  },
  {
    id: "children-and-third-party",
    title: "9. Children's Privacy & External Links",
    shortTitle: "9. Children & Links",
    body: (
      <p>
        Wovzo Collab is not intended for individuals under 13 (or under 18 without
        parental/guardian authorization where applicable). Our Platform may link to
        external portfolio URLs, brand websites, Instagram profiles, or YouTube
        channels governed by their own privacy policies.
      </p>
    ),
  },
  {
    id: "grievance-contact",
    title: "10. Grievance Officer & Contact Us",
    shortTitle: "10. Contact Us",
    body: (
      <div className="rounded-2xl border border-slate-200 bg-slate-50 p-5">
        <div className="font-bold text-slate-900 mb-1">
          Wovzo Collab Grievance &amp; Privacy Desk
        </div>
        <p className="text-sm text-slate-600 mb-2">
          For any privacy questions, consent withdrawal, DPDP grievance redressal, or
          data deletion requests:
        </p>
        <div className="text-sm text-slate-700 space-y-1">
          <div>
            Email:{" "}
            <a
              href="mailto:support@wovzo.com"
              className="text-[#FF6A00] font-semibold hover:underline"
            >
              support@wovzo.com
            </a>
          </div>
          <div>
            Website:{" "}
            <a
              href="https://wovzo.com/collab/"
              className="text-[#FF6A00] font-semibold hover:underline"
            >
              https://wovzo.com/collab/
            </a>
          </div>
        </div>
      </div>
    ),
  },
];

export default function PrivacyPolicyPage() {
  return (
    <LegalShell
      activePage="privacy"
      title="Privacy Policy"
      subtitle="This Privacy Policy explains how Wovzo Collab collects, uses, stores, protects, and deletes your account, creator profile, payout, and Instagram API information."
      effectiveDate="December 14, 2026"
      lastUpdated="December 14, 2026"
      sections={PRIVACY_SECTIONS}
    />
  );
}
