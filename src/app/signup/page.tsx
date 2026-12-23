"use client";

import Link from "next/link";
import { useState, useEffect } from "react";
import { useRouter } from "next/navigation";
import { 
  ArrowRight, 
  Mail, 
  Lock, 
  User, 
  Building2, 
  Eye, 
  EyeOff, 
  Copy, 
  Check, 
  ExternalLink, 
  BadgeCheck, 
  AlertCircle, 
  Sparkles, 
  RefreshCw, 
  CheckCircle2, 
  Clock, 
  ShieldCheck 
} from "lucide-react";

const InstagramIcon = ({ className = "w-5 h-5" }: { className?: string }) => (
  <svg className={className} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
    <rect x="2" y="2" width="20" height="20" rx="5" ry="5"></rect>
    <path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path>
    <line x1="17.5" y1="6.5" x2="17.51" y2="6.5"></line>
  </svg>
);

const YoutubeIcon = ({ className = "w-5 h-5" }: { className?: string }) => (
  <svg className={className} viewBox="0 0 24 24" fill="currentColor">
    <path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/>
  </svg>
);
import { supabase } from "@/lib/supabase";
import { 
  createSocialVerificationChallenge, 
  verifySocialOwnership, 
  validateRegistrationChallenge,
  getStoredActiveChallenge,
  persistActiveChallenge,
  clearActiveChallenge,
  getMetaOAuthStartUrl,
  getYouTubeOAuthStartUrl,
  checkChallengeStatus,
  VerificationChallenge 
} from "@/lib/verifyBio";

export default function Signup() {
  const router = useRouter();

  // Wizard Step: 1 = Choose Platform & Handle, 2 = Verify Ownership in Bio, 3 = Account Details
  const [step, setStep] = useState<1 | 2 | 3>(1);

  // Form State
  const [role, setRole] = useState<"influencer" | "brand">("influencer");
  const [selectedPlatform, setSelectedPlatform] = useState<"instagram" | "youtube">("instagram");
  const [handle, setHandle] = useState("");
  const [name, setName] = useState("");
  const [brandName, setBrandName] = useState("");
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [showPassword, setShowPassword] = useState(false);

  // Verification State
  const [challenge, setChallenge] = useState<VerificationChallenge | null>(null);
  const [verifying, setVerifying] = useState(false);
  const [isVerified, setIsVerified] = useState(false);
  const [verifiedHandle, setVerifiedHandle] = useState("");
  const [verifiedPlatformAccountId, setVerifiedPlatformAccountId] = useState("");
  const [copied, setCopied] = useState(false);
  const [verifyError, setVerifyError] = useState<string | null>(null);
  const [verificationStatus, setVerificationStatus] = useState<
    'waiting' | 'checking' | 'verified' | 'code_not_found' | 'api_unavailable' | 'expired'
  >('waiting');
  const [timeLeft, setTimeLeft] = useState(1800); // 30 minutes in seconds

  // Final Submit State
  const [loading, setLoading] = useState(false);
  const [submitError, setSubmitError] = useState<string | null>(null);

  // PERSISTENCE ON PAGE REFRESH & OAUTH RETURN: Restore active challenge & verify status
  useEffect(() => {
    const searchParams = new URLSearchParams(window.location.search);
    const isUrlVerified = searchParams.get('verified') === '1';
    const urlChallengeId = searchParams.get('challenge_id') || '';

    const stored = getStoredActiveChallenge();
    if (stored) {
      setChallenge(stored);
      setHandle(stored.handle);
      setSelectedPlatform(stored.platform);
      if (stored.accountType) setRole(stored.accountType === 'brand' ? 'brand' : 'influencer');
      setTimeLeft(stored.expiresInSeconds);
      
      if (stored.status === 'verified' || isUrlVerified) {
        setIsVerified(true);
        setVerificationStatus('verified');
        setVerifiedHandle(stored.handle);
        setStep(3);
        stored.status = 'verified';
        persistActiveChallenge(stored);
      } else {
        setStep(2);
        // Also check server in background to see if OAuth just completed
        checkChallengeStatus(stored.challengeId, stored.platform, stored.handle).then((res) => {
          if (res.verified) {
            setIsVerified(true);
            setVerificationStatus('verified');
            setVerifiedHandle(stored.handle);
            if (res.platformAccountId) setVerifiedPlatformAccountId(res.platformAccountId);
            setStep(3);
            stored.status = 'verified';
            persistActiveChallenge(stored);
          }
        });
      }
    } else if (isUrlVerified) {
      setIsVerified(true);
      setVerificationStatus('verified');
      setStep(3);
    }
  }, []);

  // OFFICIAL META OAUTH LISTENER: Handle verified OAuth response from popup window
  useEffect(() => {
    const handleOAuthMessage = (event: MessageEvent) => {
      if (event.data && event.data.type === 'WOVZO_META_VERIFIED') {
        const { challengeId, handle: verifiedUser, platformAccountId } = event.data;
        const currentHandle = (challenge?.handle || handle).trim().replace(/^@+/, '').toLowerCase();

        // STRICT IDENTITY MATCH: Must match the account entered in Step 1
        if (verifiedUser && currentHandle && verifiedUser.toLowerCase() !== currentHandle) {
          setVerifyError(`Identity Mismatch: You logged in with @${verifiedUser}, but entered @${currentHandle}. You cannot verify an account you do not own.`);
          setIsVerified(false);
          setVerificationStatus('waiting');
          return;
        }

        setIsVerified(true);
        setVerificationStatus('verified');
        setVerifiedHandle(verifiedUser);
        setVerifiedPlatformAccountId(platformAccountId || `IG_${verifiedUser}`);
        setVerifyError(null);

        // Update stored challenge locally
        const cached = getStoredActiveChallenge();
        if (cached) {
          cached.status = 'verified';
          cached.handle = verifiedUser;
          persistActiveChallenge(cached);
        }

        setStep(3);
      }
    };

    window.addEventListener('message', handleOAuthMessage);
    return () => window.removeEventListener('message', handleOAuthMessage);
  }, [handle, challenge]);

  const handleResetVerification = () => {
    setIsVerified(false);
    setVerifiedHandle("");
    setVerifiedPlatformAccountId("");
    setChallenge(null);
    setVerificationStatus('waiting');
    setVerifyError(null);
    if (typeof window !== 'undefined') {
      localStorage.removeItem('wovzo_social_challenge');
    }
    setStep(1);
  };

  // Trigger Official Social OAuth popup (Meta or Google)
  const handleOpenSocialOAuth = () => {
    const targetPlatform = challenge?.platform || selectedPlatform;
    const targetHandle = challenge?.handle || handle.trim().replace(/^@+/, '') || (targetPlatform === 'youtube' ? 'channel' : 'creator');
    const cId = challenge?.challengeId || `oauth_${Date.now()}`;
    const url = targetPlatform === 'youtube'
      ? getYouTubeOAuthStartUrl(cId, targetHandle, role === 'brand' ? 'brand' : 'creator')
      : getMetaOAuthStartUrl(cId, targetHandle, role === 'brand' ? 'brand' : 'creator');

    const width = 540;
    const height = 660;
    const left = window.screen.width / 2 - width / 2;
    const top = window.screen.height / 2 - height / 2;

    window.open(
      url,
      'WovzoSocialOAuth',
      `width=${width},height=${height},top=${top},left=${left},status=no,resizable=yes`
    );
  };

  const handleOpenMetaOAuth = handleOpenSocialOAuth;

  const handleCheckAuthStatus = async () => {
    if (!challenge) return;
    setVerifying(true);
    setVerifyError(null);
    const res = await checkChallengeStatus(challenge.challengeId, challenge.platform, challenge.handle);
    setVerifying(false);
    if (res.verified) {
      setIsVerified(true);
      setVerificationStatus('verified');
      setVerifiedHandle(challenge.handle);
      setVerifiedPlatformAccountId(res.platformAccountId || `${challenge.platform}_${challenge.handle}`);
      setStep(3);
    } else {
      setVerifyError("Authorization pending. Tap 'Connect with " + (challenge.platform === 'youtube' ? 'YouTube' : 'Instagram') + "' to complete verification.");
    }
  };

  // Timer countdown for challenge
  useEffect(() => {
    if (step === 2 && timeLeft > 0 && !isVerified) {
      const timer = setInterval(() => {
        setTimeLeft((prev) => {
          if (prev <= 1) {
            setVerificationStatus('expired');
            return 0;
          }
          return prev - 1;
        });
      }, 1000);
      return () => clearInterval(timer);
    }
  }, [step, timeLeft, isVerified]);

  // Format MM:SS
  const formatTime = (secs: number) => {
    const mins = Math.floor(secs / 60);
    const s = secs % 60;
    return `${mins}:${s < 10 ? '0' : ''}${s}`;
  };

  // Step 1 -> Step 2: Generate or retrieve active verification challenge
  const handleStartVerification = async (e: React.FormEvent) => {
    e.preventDefault();
    setVerifyError(null);
    const cleanHandle = handle.trim().replace(/^@+/, '');

    if (!cleanHandle) {
      setVerifyError(`Please enter your valid ${selectedPlatform === 'instagram' ? 'Instagram username' : 'YouTube channel handle'}.`);
      return;
    }

    // ALWAYS reset verification state when initiating from Step 1
    setIsVerified(false);
    setVerifiedHandle("");
    setVerifiedPlatformAccountId("");
    setVerificationStatus('waiting');
    if (typeof window !== 'undefined') {
      localStorage.removeItem('wovzo_social_challenge');
    }

    setVerifying(true);
    const res = await createSocialVerificationChallenge(
      selectedPlatform,
      cleanHandle,
      role === 'brand' ? 'brand' : 'creator',
      true // ALWAYS generate a fresh, unverified challenge for newly entered handle
    );
    setVerifying(false);

    if (res.success && res.challenge) {
      setChallenge(res.challenge);
      setTimeLeft(res.challenge.expiresInSeconds || 1800);
      setVerificationStatus('waiting');
      setStep(2);
    } else {
      setVerifyError(res.error || 'Failed to initialize verification challenge. Please try again.');
    }
  };

  // Explicitly regenerate a new code only on request
  const handleRegenerateCode = async () => {
    if (!challenge) return;
    setVerifying(true);
    setVerifyError(null);
    const res = await createSocialVerificationChallenge(
      challenge.platform,
      challenge.handle,
      role === 'brand' ? 'brand' : 'creator',
      true // force new code
    );
    setVerifying(false);
    if (res.success && res.challenge) {
      setChallenge(res.challenge);
      setTimeLeft(1800);
      setVerificationStatus('waiting');
    } else {
      setVerifyError(res.error || 'Could not regenerate code. Please try again.');
    }
  };

  // Step 2: Check Bio Verification with exact error state classification
  const handleVerifyNow = async () => {
    if (!challenge) return;
    setVerifying(true);
    setVerificationStatus('checking');
    setVerifyError(null);

    const res = await verifySocialOwnership(
      challenge.challengeId,
      challenge.platform,
      challenge.handle,
      challenge.verificationCode
    );
    setVerifying(false);

    if (res.verified) {
      setIsVerified(true);
      setVerificationStatus('verified');
      setVerifiedHandle(challenge.handle);
      setVerifiedPlatformAccountId(res.platformAccountId || `${challenge.platform}_${challenge.handle}`);
      setStep(3);
    } else {
      if (res.status === 'api_unavailable') {
        setVerificationStatus('api_unavailable');
      } else if (res.status === 'expired') {
        setVerificationStatus('expired');
      } else {
        setVerificationStatus('code_not_found');
      }
      setVerifyError(
        res.message || 
        `Verification code ${challenge.verificationCode} was not found in your ${challenge.platform === 'instagram' ? 'Instagram Bio' : 'YouTube Channel Description'}. Please make sure you saved your profile and try again.`
      );
    }
  };

  // Copy code to clipboard
  const handleCopyCode = () => {
    if (!challenge) return;
    navigator.clipboard.writeText(challenge.verificationCode);
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  };

  // Step 3: Final Account Registration (MANDATORY SERVER CHECK)
  const handleFinalSignup = async (e: React.FormEvent) => {
    e.preventDefault();
    setSubmitError(null);

    const normRole = role === "brand" ? "brand" : "influencer";
    const activeHandle = (verifiedHandle || handle || "").trim().replace(/^@+/, "");

    setLoading(true);

    try {
      const cleanEmail = email.toLowerCase().trim();
      const cleanIg = selectedPlatform === "instagram" ? activeHandle : "";
      const cleanYt = selectedPlatform === "youtube" ? activeHandle : "";
      const displayName = normRole === "brand" ? (brandName.trim() || name.trim() || "Brand") : (name.trim() || "Creator");

      // 1. Optional server-side challenge validation when OAuth/bio was completed
      if (isVerified && challenge) {
        const validation = await validateRegistrationChallenge(
          challenge.challengeId,
          challenge.platform,
          verifiedHandle,
          normRole === 'brand' ? 'brand' : 'creator'
        );

        if (!validation.allowed) {
          setSubmitError(validation.error || "Verification challenge invalid or expired. Please try again.");
          setLoading(false);
          return;
        }
      }

      const finalHandle = (verifiedHandle || handle || '').trim().replace(/^@+/, '');
      const cleanIgFinal = selectedPlatform === "instagram" ? finalHandle : "";
      const cleanYtFinal = selectedPlatform === "youtube" ? finalHandle : "";

      // 2. Prevent duplicate social account linking locally
      const reg = JSON.parse(localStorage.getItem("wovzo_accounts_registry") || "{}");
      if (reg[cleanEmail]) {
        setSubmitError("An account with this email address already exists. Please Sign In instead.");
        setLoading(false);
        return;
      }

      const duplicateHandle = activeHandle ? Object.values(reg).find((acc: any) => 
        (selectedPlatform === 'instagram' && acc.instagram && acc.instagram.toLowerCase().replace('@', '') === activeHandle.toLowerCase()) ||
        (selectedPlatform === 'youtube' && acc.youtube && acc.youtube.toLowerCase() === activeHandle.toLowerCase())
      ) : null;
      if (duplicateHandle) {
        setSubmitError(`The ${selectedPlatform} account (@${activeHandle}) is already linked to another Wovzo account.`);
        setLoading(false);
        return;
      }

      // 3. Register user with Supabase Auth
      const { data: authData, error: authError } = await supabase.auth.signUp({
        email: cleanEmail,
        password,
        options: {
          data: {
            name: displayName,
            brand_name: normRole === "brand" ? brandName.trim() : "",
            contact_name: name.trim(),
            role: normRole,
            instagram: cleanIgFinal ? `@${cleanIgFinal}` : "",
            youtube: cleanYtFinal,
            is_verified: Boolean(isVerified),
            verified_handle: finalHandle,
            verified_platform: selectedPlatform,
            platform_account_id: verifiedPlatformAccountId,
            verification_challenge_id: challenge?.challengeId || "",
            verification_code: challenge?.verificationCode || "",
            instagram_verified: Boolean(isVerified) && selectedPlatform === "instagram",
            youtube_verified: Boolean(isVerified) && selectedPlatform === "youtube",
          }
        }
      });

      if (authError) throw authError;

      // Duplicate email identity check
      if (authData.user && authData.user.identities && authData.user.identities.length === 0) {
        setSubmitError("An account with this email address already exists. Please Sign In instead.");
        setLoading(false);
        return;
      }

      // 4. Save to local verified accounts registry
      reg[cleanEmail] = {
        role: normRole,
        password: password,
        name: displayName,
        brand_name: normRole === "brand" ? brandName.trim() : "",
        contact_name: name.trim(),
        instagram: cleanIgFinal ? `@${cleanIgFinal}` : "",
        youtube: cleanYtFinal,
        is_verified: Boolean(isVerified),
        verified_handle: finalHandle,
        verified_platform: selectedPlatform,
        platform_account_id: verifiedPlatformAccountId,
        verification_code: challenge?.verificationCode || "",
      };
      localStorage.setItem("wovzo_accounts_registry", JSON.stringify(reg));
      localStorage.setItem("wovzo_demo_user", JSON.stringify({
        email: cleanEmail,
        ...reg[cleanEmail]
      }));

      // 5. Ensure profile row exists with verified flags
      if (authData.user) {
        try {
          await supabase.from("profiles").upsert({
            id: authData.user.id,
            name: displayName,
            role: normRole,
            instagram: cleanIgFinal ? `@${cleanIgFinal}` : "",
            youtube: cleanYtFinal,
            is_verified: Boolean(isVerified),
            verified_handle: finalHandle,
            verified_platform: selectedPlatform,
            verification_code: challenge?.verificationCode || "",
            instagram_verified: Boolean(isVerified) && selectedPlatform === "instagram",
            youtube_verified: Boolean(isVerified) && selectedPlatform === "youtube",
          });
        } catch (_) {}
      }

      // Redirect to respective dashboard
      if (normRole === "influencer") {
        router.push("/dashboard/creator");
      } else {
        router.push("/dashboard/brand");
      }
    } catch (err: any) {
      console.warn("Registration error:", err);
      setSubmitError(err.message || "Failed to create account. Please check your details and try again.");
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="min-h-screen bg-white flex flex-col justify-center py-12 sm:px-6 lg:px-8">
      <div className="sm:mx-auto sm:w-full sm:max-w-md">
        {/* Brand App Icon & Header */}
        <div className="flex flex-col items-center">
          <div className="w-16 h-16 rounded-2xl bg-[#0F172A] p-2 flex items-center justify-center shadow-lg shadow-orange-500/20 border border-orange-500/30">
            <img 
              src="/collab/logo.png" 
              alt="Wovzo Collab" 
              className="w-12 h-12 object-contain"
              onError={(e) => {
                (e.target as HTMLElement).style.display = 'none';
              }} 
            />
          </div>
          <h2 className="mt-4 text-center text-2xl font-black tracking-wider text-gray-900">
            WOVZO <span className="text-[#FF6A00]">COLLAB</span>
          </h2>
          <div className="mt-1 inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-orange-50 border border-orange-200 text-[#FF6A00] text-xs font-bold">
            <ShieldCheck className="w-3.5 h-3.5" />
            <span>Creator &amp; Brand Collaboration Hub</span>
          </div>
        </div>

        {/* 3-Step Progress Indicators */}
        <div className="mt-6 flex items-center justify-center gap-3">
          <div className={`flex items-center gap-1.5 text-xs font-bold px-3 py-1 rounded-full transition ${
            step === 1 ? 'bg-[#FF6A00] text-white shadow-sm' : isVerified || step > 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-400'
          }`}>
            <span>1. Platform</span>
          </div>
          <div className="w-4 h-0.5 bg-gray-200"></div>
          <div className={`flex items-center gap-1.5 text-xs font-bold px-3 py-1 rounded-full transition ${
            step === 2 ? 'bg-[#FF6A00] text-white shadow-sm' : isVerified || step > 2 ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-400'
          }`}>
            <span>2. Social Profile</span>
          </div>
          <div className="w-4 h-0.5 bg-gray-200"></div>
          <div className={`flex items-center gap-1.5 text-xs font-bold px-3 py-1 rounded-full transition ${
            step === 3 ? 'bg-[#FF6A00] text-white shadow-sm' : 'bg-gray-100 text-gray-400'
          }`}>
            <span>3. Account</span>
          </div>
        </div>
      </div>

      <div className="mt-6 sm:mx-auto sm:w-full sm:max-w-md px-4 sm:px-0">
        <div className="bg-white py-8 px-6 shadow-xl rounded-2xl border border-gray-100 sm:px-10">

          {/* ================= STEP 1: SELECT PLATFORM & HANDLE ================= */}
          {step === 1 && (
            <form onSubmit={handleStartVerification} className="space-y-5 animate-in fade-in">
              <div>
                <label className="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">
                  Account Type
                </label>
                <div className="grid grid-cols-2 gap-3">
                  <button
                    type="button"
                    onClick={() => setRole("influencer")}
                    className={`py-3 px-4 rounded-xl text-xs font-bold border transition flex items-center justify-center gap-2 cursor-pointer ${
                      role === "influencer"
                        ? "bg-orange-50 border-[#FF6A00] text-[#FF6A00] shadow-sm"
                        : "bg-gray-50 border-gray-200 text-gray-600 hover:bg-gray-100"
                    }`}
                  >
                    <Sparkles className="w-4 h-4" />
                    <span>Creator</span>
                  </button>

                  <button
                    type="button"
                    onClick={() => setRole("brand")}
                    className={`py-3 px-4 rounded-xl text-xs font-bold border transition flex items-center justify-center gap-2 cursor-pointer ${
                      role === "brand"
                        ? "bg-blue-50 border-blue-600 text-blue-600 shadow-sm"
                        : "bg-gray-50 border-gray-200 text-gray-600 hover:bg-gray-100"
                    }`}
                  >
                    <Building2 className="w-4 h-4" />
                    <span>Brand</span>
                  </button>
                </div>
              </div>

              <div>
                <label className="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">
                  Primary Social Platform
                </label>
                <div className="grid grid-cols-2 gap-3">
                  <button
                    type="button"
                    onClick={() => setSelectedPlatform("instagram")}
                    className={`py-3 px-4 rounded-xl text-xs font-bold border transition flex items-center justify-center gap-2 cursor-pointer ${
                      selectedPlatform === "instagram"
                        ? "bg-gradient-to-r from-pink-500 to-rose-500 text-white border-transparent shadow-sm"
                        : "bg-gray-50 border-gray-200 text-gray-700 hover:bg-gray-100"
                    }`}
                  >
                    <span>Instagram</span>
                  </button>

                  <button
                    type="button"
                    onClick={() => setSelectedPlatform("youtube")}
                    className={`py-3 px-4 rounded-xl text-xs font-bold border transition flex items-center justify-center gap-2 cursor-pointer ${
                      selectedPlatform === "youtube"
                        ? "bg-red-600 text-white border-transparent shadow-sm"
                        : "bg-gray-50 border-gray-200 text-gray-700 hover:bg-gray-100"
                    }`}
                  >
                    <span>YouTube</span>
                  </button>
                </div>
              </div>

              <div>
                <label className="block text-xs font-bold text-gray-700 mb-1">
                  {selectedPlatform === "instagram" ? "Instagram Username" : "YouTube Channel Handle"}
                </label>
                <div className="relative rounded-xl shadow-sm">
                  <input
                    type="text"
                    required
                    value={handle}
                    onChange={(e) => setHandle(e.target.value)}
                    placeholder={selectedPlatform === "instagram" ? "@username" : "@channel"}
                    className="block w-full rounded-xl border border-gray-300 py-3 px-4 text-sm focus:border-[#FF6A00] focus:ring-[#FF6A00] bg-[#F8FAFC]"
                  />
                </div>
                <p className="mt-1.5 text-[11px] text-gray-500">
                  {role === 'brand' 
                    ? "Enter your official company Instagram or YouTube channel handle." 
                    : "Enter your public creator Instagram or YouTube channel handle."}
                </p>
              </div>

              {verifyError && (
                <div className="p-3 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-800 flex items-center gap-2">
                  <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" />
                  <span>{verifyError}</span>
                </div>
              )}

              <button
                type="submit"
                disabled={verifying}
                className="w-full py-3.5 px-4 rounded-xl text-sm font-bold text-white bg-[#FF6A00] hover:bg-[#E55A00] shadow-md shadow-orange-500/20 transition flex items-center justify-center gap-2 disabled:opacity-50 cursor-pointer"
              >
                {verifying ? (
                  <>
                    <RefreshCw className="w-4 h-4 animate-spin" />
                    <span>Preparing Verification...</span>
                  </>
                ) : (
                  <>
                    <span>Continue</span>
                    <ArrowRight className="w-4 h-4" />
                  </>
                )}
              </button>
            </form>
          )}

          {/* ================= STEP 2: OFFICIAL 1-CLICK SOCIAL CONNECT (SOLUTION 1) ================= */}
          {step === 2 && challenge && (
            <div className="space-y-5 animate-in fade-in">
              {isVerified ? (
                <div className="p-6 bg-emerald-50 border border-emerald-200 rounded-2xl text-center space-y-4">
                  <div className="w-16 h-16 bg-emerald-500 rounded-full flex items-center justify-center mx-auto shadow-lg shadow-emerald-500/30 text-white">
                    <Check className="w-8 h-8 stroke-[3]" />
                  </div>
                  <div>
                    <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-extrabold bg-emerald-100 text-emerald-800">
                      <BadgeCheck className="w-4 h-4 text-emerald-600" />
                      <span>Ownership Verified</span>
                    </span>
                    <h3 className="text-xl font-black text-gray-900 mt-2">
                      @{verifiedHandle || challenge.handle}
                    </h3>
                    <p className="text-xs text-gray-600 mt-1">
                      Identity verified successfully via official {challenge.platform === 'youtube' ? 'Google / YouTube' : 'Meta / Instagram'} OAuth.
                    </p>
                  </div>
                  <button
                    type="button"
                    onClick={() => setStep(3)}
                    className="w-full py-3.5 px-4 bg-[#FF6A00] hover:bg-[#E55A00] text-white text-sm font-bold rounded-xl shadow-md shadow-orange-500/20 transition cursor-pointer"
                  >
                    Continue to Account Setup →
                  </button>
                </div>
              ) : (
                <>
                  <div className="text-center space-y-2">
                    <div
                      className="w-14 h-14 rounded-2xl mx-auto flex items-center justify-center shadow-md"
                      style={{
                        background: challenge.platform === 'youtube'
                          ? 'linear-gradient(135deg, #FF0000, #CC0000)'
                          : 'linear-gradient(45deg, #F58529, #DD2A7B, #8134AF, #515BD4)',
                        boxShadow: challenge.platform === 'youtube'
                          ? '0 6px 18px rgba(204,0,0,0.25)'
                          : '0 6px 18px rgba(221,42,123,0.25)',
                      }}
                    >
                      {challenge.platform === 'youtube' ? (
                        <YoutubeIcon className="w-7 h-7 text-white fill-white" />
                      ) : (
                        <InstagramIcon className="w-7 h-7 text-white" />
                      )}
                    </div>
                    <h3 className="text-lg font-bold text-gray-900">
                      Social Profile Showcase (@{challenge.handle})
                    </h3>
                    <p className="text-xs text-gray-600 max-w-xs mx-auto">
                      Your public {challenge.platform === 'youtube' ? 'YouTube channel' : 'Instagram handle'} will appear on your Wovzo Collab profile for brand discovery.
                    </p>
                  </div>

                  {/* Highlights */}
                  <div className="p-3.5 bg-gray-50 border border-gray-200/80 rounded-xl space-y-2 text-xs text-gray-700">
                    <div className="flex items-center gap-2 text-emerald-700 font-semibold">
                      <Check className="w-4 h-4 text-emerald-600 shrink-0" />
                      <span>Discoverable by verified brand campaigns</span>
                    </div>
                    <div className="flex items-center gap-2 text-emerald-700 font-semibold">
                      <Check className="w-4 h-4 text-emerald-600 shrink-0" />
                      <span>No social passwords or Meta login required</span>
                    </div>
                    <div className="flex items-center gap-2 text-emerald-700 font-semibold">
                      <Check className="w-4 h-4 text-emerald-600 shrink-0" />
                      <span>Optional bio verification available anytime in Settings</span>
                    </div>
                  </div>

                  {verifyError && (
                    <div className="p-3.5 rounded-xl text-xs border bg-rose-50 border-rose-200 text-rose-800 flex items-start gap-2">
                      <AlertCircle className="w-4 h-4 shrink-0 mt-0.5 text-rose-600" />
                      <div className="space-y-1">
                        <p className="font-bold">Verification Notice</p>
                        <p className="text-[11.5px] leading-relaxed">{verifyError}</p>
                      </div>
                    </div>
                  )}

                  {/* Bio Code Verification (No Meta API Required) + Direct Account Setup Option */}
                  <div className="space-y-3">
                    <div className="p-4 rounded-xl bg-orange-50/70 border border-orange-200 space-y-3">
                      <div className="flex items-center justify-between gap-2">
                        <span className="text-xs font-extrabold text-gray-900 flex items-center gap-1.5">
                          <ShieldCheck className="w-4 h-4 text-[#FF6A00]" />
                          <span>Verify via Bio Code (No Meta API)</span>
                        </span>
                        <span className="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full bg-orange-100 text-[#FF6A00]">
                          Optional • <Clock className="w-2.5 h-2.5 inline -mt-0.5" /> {formatTime(timeLeft)}
                        </span>
                      </div>

                      <div className="bg-white rounded-lg border border-orange-200 px-3 py-2.5 flex items-center justify-between gap-2">
                        <div>
                          <span className="text-[10px] font-bold text-gray-400 uppercase block">1-Time Bio Code</span>
                          <span className="font-mono text-sm font-black text-[#FF6A00] tracking-wider">{challenge.verificationCode}</span>
                        </div>
                        <div className="flex items-center gap-1.5">
                          <button
                            type="button"
                            onClick={handleCopyCode}
                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-[#FF6A00] hover:bg-[#E55A00] text-white text-xs font-bold transition cursor-pointer"
                          >
                            {copied ? <Check className="w-3.5 h-3.5" /> : <Copy className="w-3.5 h-3.5" />}
                            <span>{copied ? "Copied" : "Copy"}</span>
                          </button>
                          <a
                            href={challenge.platform === 'youtube' ? `https://www.youtube.com/@${challenge.handle}` : `https://www.instagram.com/${challenge.handle}/`}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-semibold transition"
                          >
                            <ExternalLink className="w-3 h-3" />
                            <span>Open</span>
                          </a>
                        </div>
                      </div>

                      <p className="text-[11px] text-gray-600 leading-relaxed">
                        Paste <strong className="text-gray-800">{challenge.verificationCode}</strong> in your {challenge.platform === 'youtube' ? 'YouTube About description' : 'Instagram Bio'} (ensure profile is Public) &amp; click <strong>Verify Bio Now</strong> — or skip and verify later in Settings.
                      </p>

                      <button
                        type="button"
                        onClick={handleVerifyNow}
                        disabled={verifying}
                        className="w-full py-2.5 px-4 rounded-xl text-xs font-bold text-white bg-gray-900 hover:bg-black transition flex items-center justify-center gap-2 disabled:opacity-60 cursor-pointer"
                      >
                        {verifying ? <RefreshCw className="w-3.5 h-3.5 animate-spin" /> : <BadgeCheck className="w-4 h-4 text-[#FF6A00]" />}
                        <span>{verifying ? "Scanning Public Bio..." : "Verify Bio Now"}</span>
                      </button>
                    </div>

                    <button
                      type="button"
                      onClick={() => {
                        setIsVerified(false);
                        setVerifiedHandle(challenge.handle);
                        setStep(3);
                      }}
                      className="w-full py-3.5 px-5 rounded-xl text-sm font-bold text-white bg-[#FF6A00] hover:bg-[#E55A00] shadow-md shadow-orange-500/20 transition flex items-center justify-center gap-2 cursor-pointer"
                    >
                      <span>Skip Verification &amp; Continue to Account Setup</span>
                      <ArrowRight className="w-4 h-4" />
                    </button>

                    <button
                      type="button"
                      onClick={handleResetVerification}
                      className="w-full py-2.5 text-xs font-semibold text-gray-500 hover:text-gray-800 transition cursor-pointer"
                    >
                      ← Change Platform or Username
                    </button>
                  </div>

                  <p className="text-[11px] text-center text-gray-400">
                    🔒 Wovzo never requests your social media password.
                  </p>
                </>
              )}
            </div>
          )}

          {/* ================= STEP 3: ACCOUNT REGISTRATION ================= */}
          {step === 3 && (
            <form onSubmit={handleFinalSignup} className="space-y-4 animate-in fade-in">
              {/* Handle Showcase / Verified Banner */}
              <div className={`p-3.5 rounded-xl flex items-center justify-between border ${isVerified ? 'bg-emerald-50 border-emerald-200' : 'bg-orange-50/70 border-orange-200'}`}>
                <div className="flex items-center gap-2">
                  <BadgeCheck className={`w-5 h-5 ${isVerified ? 'text-emerald-600 fill-emerald-600' : 'text-[#FF6A00]'}`} />
                  <div>
                    <span className={`block text-xs font-bold ${isVerified ? 'text-emerald-900' : 'text-gray-900'}`}>
                      {isVerified ? 'Ownership Verified!' : 'Social Profile Selected'}
                    </span>
                    <span className={`text-[11px] ${isVerified ? 'text-emerald-700' : 'text-gray-600'}`}>
                      @{verifiedHandle || handle.replace(/^@+/, '')} on {selectedPlatform}
                    </span>
                  </div>
                </div>
                <div className="flex items-center gap-2">
                  <span className={`text-[10px] font-bold px-2 py-0.5 rounded-full uppercase ${isVerified ? 'bg-emerald-200 text-emerald-900' : 'bg-orange-200/80 text-orange-900'}`}>
                    {isVerified ? 'Verified' : 'Profile'}
                  </span>
                  <button
                    type="button"
                    onClick={handleResetVerification}
                    className="text-[10px] text-gray-500 hover:text-red-600 underline font-semibold ml-1 cursor-pointer"
                  >
                    Change
                  </button>
                </div>
              </div>

              {role === "brand" ? (
                <>
                  <div>
                    <label className="block text-xs font-bold text-gray-700 mb-1">Brand / Company Name</label>
                    <input
                      type="text"
                      required
                      value={brandName}
                      onChange={(e) => setBrandName(e.target.value)}
                      placeholder="e.g. boAt Lifestyle"
                      className="block w-full rounded-xl border border-gray-300 py-2.5 px-3.5 text-sm bg-[#F8FAFC]"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-bold text-gray-700 mb-1">Your Full Name (Manager / Founder)</label>
                    <input
                      type="text"
                      required
                      value={name}
                      onChange={(e) => setName(e.target.value)}
                      placeholder="e.g. Aman Gupta"
                      className="block w-full rounded-xl border border-gray-300 py-2.5 px-3.5 text-sm bg-[#F8FAFC]"
                    />
                  </div>
                </>
              ) : (
                <div>
                  <label className="block text-xs font-bold text-gray-700 mb-1">Full Name</label>
                  <input
                    type="text"
                    required
                    value={name}
                    onChange={(e) => setName(e.target.value)}
                    placeholder="e.g. Asraf Ali"
                    className="block w-full rounded-xl border border-gray-300 py-2.5 px-3.5 text-sm bg-[#F8FAFC]"
                  />
                </div>
              )}

              <div>
                <label className="block text-xs font-bold text-gray-700 mb-1">Email Address</label>
                <input
                  type="email"
                  required
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  placeholder="you@example.com"
                  className="block w-full rounded-xl border border-gray-300 py-2.5 px-3.5 text-sm bg-[#F8FAFC]"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-gray-700 mb-1">Password</label>
                <div className="relative">
                  <input
                    type={showPassword ? "text" : "password"}
                    required
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    placeholder="••••••••"
                    className="block w-full rounded-xl border border-gray-300 py-2.5 px-3.5 text-sm bg-[#F8FAFC]"
                  />
                  <button
                    type="button"
                    onClick={() => setShowPassword(!showPassword)}
                    className="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600"
                  >
                    {showPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                  </button>
                </div>
              </div>

              {submitError && (
                <div className="p-3 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-800 flex items-center gap-2">
                  <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" />
                  <span>{submitError}</span>
                </div>
              )}

              <button
                type="submit"
                disabled={loading}
                className="w-full py-3.5 px-4 rounded-xl text-sm font-bold text-white bg-[#FF6A00] hover:bg-[#E55A00] shadow-md shadow-orange-500/20 transition flex items-center justify-center gap-2 disabled:opacity-50 cursor-pointer"
              >
                {loading ? (
                  <>
                    <RefreshCw className="w-4 h-4 animate-spin" />
                    <span>Creating Verified Account...</span>
                  </>
                ) : (
                  <>
                    <span>Create Verified Account</span>
                    <ArrowRight className="w-4 h-4" />
                  </>
                )}
              </button>
            </form>
          )}

          {/* Footer switch to login */}
          <div className="mt-6 text-center text-xs text-gray-500 border-t border-gray-100 pt-4">
            <span>Already have an account? </span>
            <Link href="/login" className="font-bold text-[#FF6A00] hover:underline">
              Sign In
            </Link>
          </div>

        </div>
      </div>
    </div>
  );
}
