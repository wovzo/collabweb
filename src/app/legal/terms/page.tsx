import type { Metadata } from "next";
import React from "react";
import { LegalShell, LegalSection } from "@/components/LegalShell";

export const metadata: Metadata = {
  title: "Terms of Service | Wovzo Collab",
  description:
    "Read the Terms of Service for Wovzo Collab — the creator marketplace and Instagram automation platform connecting brands and creators.",
};

const TERMS_SECTIONS: LegalSection[] = [
  {
    id: "introduction",
    title: "1. Introduction and Acceptance",
    shortTitle: "1. Introduction",
    body: (
      <>
        <p>
          These Terms of Service (&ldquo;Terms&rdquo;) govern your access to and use
          of the <strong>Wovzo Collab</strong> website, Android mobile application,
          creator marketplace, escrow billing workflow, and Instagram automation tools
          (collectively, the &ldquo;Platform&rdquo;).
        </p>
        <p>
          By creating an account, verifying your email or social handle, applying to
          campaigns, funding brand escrow, or enabling Instagram automations, you agree
          to be bound by these Terms and our Privacy Policy. If you are registering on
          behalf of a company or brand, you confirm you have authority to bind that
          organization.
        </p>
      </>
    ),
  },
  {
    id: "definitions",
    title: "2. Key Definitions",
    shortTitle: "2. Key Definitions",
    body: (
      <div className="overflow-x-auto rounded-xl border border-slate-200">
        <table className="w-full text-left text-sm border-collapse">
          <thead className="bg-slate-50 border-b border-slate-200">
            <tr>
              <th className="py-3 px-4 font-bold text-slate-900">Term</th>
              <th className="py-3 px-4 font-bold text-slate-900">Meaning</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-200">
            <tr>
              <td className="py-3 px-4 font-semibold text-slate-900">Creator</td>
              <td className="py-3 px-4">
                An independent UGC creator, influencer, or content producer offering
                packages, Reels, Stories, or deliverables through Wovzo Collab.
              </td>
            </tr>
            <tr>
              <td className="py-3 px-4 font-semibold text-slate-900">Brand</td>
              <td className="py-3 px-4">
                A business, advertiser, or organization posting campaigns, reviewing
                creators, funding escrow, and commissioning deliverables.
              </td>
            </tr>
            <tr>
              <td className="py-3 px-4 font-semibold text-slate-900">Campaign / Order</td>
              <td className="py-3 px-4">
                A collaboration agreement between a Brand and a Creator defining
                deliverables, rates, timelines, and brief requirements.
              </td>
            </tr>
            <tr>
              <td className="py-3 px-4 font-semibold text-slate-900">Deliverables</td>
              <td className="py-3 px-4">
                Reels, short videos, UGC clips, photos, stories, or captions produced
                by a Creator pursuant to a Campaign brief.
              </td>
            </tr>
            <tr>
              <td className="py-3 px-4 font-semibold text-slate-900">Escrow Balance</td>
              <td className="py-3 px-4">
                Campaign funds deposited by a Brand and held pending Creator
                submission and Brand deliverable approval.
              </td>
            </tr>
            <tr>
              <td className="py-3 px-4 font-semibold text-slate-900">Usage Rights</td>
              <td className="py-3 px-4">
                The specific organic, paid-ads, duration, or territorial license
                granted by a Creator to a Brand for submitted Deliverables.
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    ),
  },
  {
    id: "eligibility-and-accounts",
    title: "3. Eligibility and Account Registration",
    shortTitle: "3. Eligibility & Accounts",
    body: (
      <>
        <p>
          You must be legally capable of entering into a binding contract under
          applicable Indian law (and at least 18 years old, or acting with verifiable
          parent/guardian consent where permitted above age 13) to register and use
          paid collaboration features.
        </p>
        <ul className="list-disc pl-5 space-y-1.5">
          <li>
            You must verify your email address via one-time passcode (OTP) and provide
            truthful profile, pricing, location, and payout details.
          </li>
          <li>
            One social handle may only be linked to its rightful owner. Fake accounts,
            impersonation, or manipulated metrics are strictly prohibited.
          </li>
          <li>
            You are responsible for keeping your password, Meta OAuth connections,
            and payout account details secure.
          </li>
        </ul>
      </>
    ),
  },
  {
    id: "marketplace-role",
    title: "4. Marketplace Role of Wovzo Collab",
    shortTitle: "4. Marketplace Role",
    body: (
      <>
        <p>
          Wovzo Collab operates strictly as a technology platform and marketplace
          facilitating discovery, messaging, deliverable workflows, and payout
          tracking between independent Creators and Brands. Wovzo Collab is not an
          employer, talent agency, partner, or joint venture of any Creator or Brand.
        </p>
        <p>
          Wovzo Collab does not guarantee specific campaign approvals, sales
          conversions, return on ad spend (ROAS), views, or follower growth.
        </p>
      </>
    ),
  },
  {
    id: "brand-briefs",
    title: "5. Brand Briefs, Orders, and Responsibilities",
    shortTitle: "5. Brand Briefs",
    body: (
      <ul className="list-disc pl-5 space-y-1.5">
        <li>
          Brands must provide clear, lawful campaign briefs specifying deliverables,
          budget, talking points, timeline, and any required usage rights prior to
          accepting a Creator.
        </li>
        <li>
          Brands warrant that product samples, brand assets, trademarks, and claims
          shared with Creators are accurate and non-infringing.
        </li>
      </ul>
    ),
  },
  {
    id: "payments-and-payouts",
    title: "6. Payments, Escrow, and Creator Payouts",
    shortTitle: "6. Payments & Payouts",
    body: (
      <>
        <p>
          Brands fund campaign budgets into escrow before Deliverables are approved.
          Once a Creator submits Deliverables and the Brand marks them approved, the
          agreed fee is credited to the Creator&rsquo;s Wovzo Wallet for withdrawal
          via UPI or bank transfer (minimum withdrawal thresholds and verification
          checks apply).
        </p>
        <p>
          Each party is solely responsible for reporting and paying applicable taxes
          (including GST or income taxes) unless Wovzo Collab is legally required to
          deduct or remit withholding taxes.
        </p>
      </>
    ),
  },
  {
    id: "refunds-and-disputes",
    title: "7. Refunds, Cancellations, and Disputes",
    shortTitle: "7. Refunds & Disputes",
    body: (
      <>
        <p>
          Cancellation or refund requests are evaluated based on order records, brief
          compliance, communication logs, and delivered media. Full or partial
          refunds apply where a Creator fails to deliver within the agreed timeline
          or materially misses clear brief requirements.
        </p>
        <p>
          Subjective preference or ad performance alone does not qualify for a refund
          when Deliverables satisfy the written brief. Both parties must submit
          dispute evidence within a reasonable review window through Wovzo Collab.
        </p>
      </>
    ),
  },
  {
    id: "reviews-and-revisions",
    title: "8. Revisions and Acceptance",
    shortTitle: "8. Revisions & Acceptance",
    body: (
      <p>
        Revisions must remain within the original brief scope. Major changes to
        scripts, products, reshoot concepts, or additional deliverables require mutual
        written agreement and extra compensation. Deliverables are deemed accepted
        upon Brand approval in the app or use of the submitted content.
      </p>
    ),
  },
  {
    id: "intellectual-property",
    title: "9. Usage Rights and Intellectual Property",
    shortTitle: "9. IP & Usage Rights",
    body: (
      <p>
        Creators retain ownership of their pre-existing content, likeness, and raw
        footage unless expressly transferred in writing. Upon full payout clearance,
        the Brand receives the organic/campaign license agreed in the brief. Paid
        whitelisting, perpetual worldwide exclusivity, or out-of-scope commercial
        use requires explicit add-on agreement.
      </p>
    ),
  },
  {
    id: "instagram-automation-rules",
    title: "10. Instagram API & Auto-DM Rules",
    shortTitle: "10. Instagram Auto-DM",
    body: (
      <>
        <p>
          Wovzo Collab connects exclusively via official Meta / Instagram Graph APIs
          authorized by the Creator. By enabling Auto-DM rules, Follow Gates, Email
          Lead Gates, or Reel Publishing, you agree that:
        </p>
        <ul className="list-disc pl-5 space-y-1.5">
          <li>
            You will comply with Meta Platform Terms, Instagram Community Guidelines,
            and anti-spam messaging rules (including the 24-hour messaging window and
            7-day private reply policy).
          </li>
          <li>
            You will not send unsolicited bulk spam, misleading affiliate claims,
            prohibited products, or deceptive follow/lead prompts.
          </li>
          <li>
            You may revoke Instagram access anytime via Profile / Instagram Studio
            (&ldquo;Disconnect&rdquo;) or inside Instagram&rsquo;s Apps &amp;
            Websites settings.
          </li>
        </ul>
      </>
    ),
  },
  {
    id: "prohibited-conduct",
    title: "11. Platform Restrictions & Off-Platform Circumvention",
    shortTitle: "11. Restrictions",
    body: (
      <ul className="list-disc pl-5 space-y-1.5">
        <li>
          Do not scrape, reverse-engineer, bypass OTP or ownership verification, or
          interfere with Platform security.
        </li>
        <li>
          Do not bypass Wovzo Collab escrow or platform billing for collaborations
          discovered or initiated through the Platform.
        </li>
        <li>
          Do not upload malware, defamatory content, false product health claims, or
          unauthorized personal data of third parties.
        </li>
      </ul>
    ),
  },
  {
    id: "suspension-termination",
    title: "12. Suspension and Termination",
    shortTitle: "12. Suspension",
    body: (
      <p>
        Wovzo Collab may suspend or terminate accounts, pause automations, or hold
        payouts where fraud, impersonation, Meta policy violations, chargebacks, or
        material breaches of these Terms are detected.
      </p>
    ),
  },
  {
    id: "disclaimers-liability",
    title: "13. Disclaimers & Limitation of Liability",
    shortTitle: "13. Liability",
    body: (
      <p>
        The Platform is provided on an &ldquo;as is&rdquo; and &ldquo;as
        available&rdquo; basis without warranties of uninterrupted third-party API
        availability (such as Meta or Google uptime). To the maximum extent
        permitted by law, Wovzo Collab is not liable for indirect, incidental, or
        consequential damages, and aggregate liability is capped at platform fees
        received for the disputed transaction.
      </p>
    ),
  },
  {
    id: "indemnity",
    title: "14. Indemnity",
    shortTitle: "14. Indemnity",
    body: (
      <p>
        You agree to indemnify and hold harmless Wovzo Collab and its operators from
        claims, damages, or regulatory fines arising out of your content, product
        claims, automated DM copy, copyright infringement, or breach of these Terms.
      </p>
    ),
  },
  {
    id: "governing-law",
    title: "15. Governing Law and Dispute Resolution",
    shortTitle: "15. Governing Law",
    body: (
      <p>
        These Terms are governed by the laws of India, including the Information
        Technology Act, 2000 and applicable commercial statutes. Subject to applicable
        consumer protection laws, courts in India shall have jurisdiction over
        disputes arising from these Terms.
      </p>
    ),
  },
  {
    id: "changes-and-contact",
    title: "16. Updates & Contact Information",
    shortTitle: "16. Contact",
    body: (
      <>
        <p>
          We may update these Terms periodically by updating the &ldquo;Last
          Updated&rdquo; date above. Continued use of Wovzo Collab after updates
          take effect constitutes acceptance.
        </p>
        <div className="rounded-2xl border border-slate-200 bg-slate-50 p-5 mt-3">
          <div className="font-bold text-slate-900 mb-1">
            Wovzo Collab Support &amp; Legal
          </div>
          <div className="text-sm text-slate-600 space-y-1">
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
      </>
    ),
  },
];

export default function TermsOfServicePage() {
  return (
    <LegalShell
      activePage="terms"
      title="Terms of Service"
      subtitle="These Terms of Service govern your access to and use of the Wovzo Collab creator marketplace, wallet payouts, and Instagram automation tools. Please read them carefully before creating an account."
      effectiveDate="December 14, 2026"
      lastUpdated="December 14, 2026"
      sections={TERMS_SECTIONS}
    />
  );
}
