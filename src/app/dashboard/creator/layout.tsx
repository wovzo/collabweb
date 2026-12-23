"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { 
  LayoutDashboard, 
  Search, 
  Briefcase, 
  MessageSquare, 
  Wallet,
  Sparkles,
  Settings, 
  LogOut 
} from "lucide-react";
import { supabase } from "@/lib/supabase";
import NotificationBell from "@/components/NotificationBell";

export default function CreatorDashboardLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  const pathname = usePathname();
  const router = useRouter();

  const handleLogout = async () => {
    await supabase.auth.signOut();
    router.push("/login");
  };

  return (
    <div className="min-h-screen bg-slate-50 flex font-[family-name:var(--font-geist-sans)]">
      {/* Sidebar */}
      <aside className="w-64 bg-white border-r border-gray-200 flex-col hidden md:flex">
        <Link href="/dashboard/creator" className="p-6 flex items-center gap-2">
          <img src="/collab/logo.png" alt="Wovzo" className="h-7 object-contain" />
          <span className="text-xs font-bold uppercase tracking-widest px-1.5 py-0.5 bg-orange-50 rounded border border-orange-200 text-[#FF6A00]">Creator</span>
        </Link>
        
        <nav className="flex-1 px-4 space-y-1 mt-2">
          <Link href="/dashboard/creator" className={`flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition ${pathname === '/dashboard/creator' ? 'bg-orange-50 text-[#FF6A00] font-semibold' : 'text-gray-600 hover:bg-gray-50'}`}>
            <LayoutDashboard className="w-5 h-5" />
            Dashboard
          </Link>
          <Link href="/dashboard/creator/explore" className={`flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition ${pathname.includes('/explore') ? 'bg-orange-50 text-[#FF6A00] font-semibold' : 'text-gray-600 hover:bg-gray-50'}`}>
            <Search className="w-5 h-5" />
            Find Campaigns
          </Link>
          <Link href="/dashboard/creator/applications" className={`flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition ${pathname.includes('/applications') ? 'bg-orange-50 text-[#FF6A00] font-semibold' : 'text-gray-600 hover:bg-gray-50'}`}>
            <Briefcase className="w-5 h-5" />
            My Applications
          </Link>
          <Link href="/dashboard/creator/wallet" className={`flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition ${pathname.includes('/wallet') ? 'bg-orange-50 text-[#FF6A00] font-semibold' : 'text-gray-600 hover:bg-gray-50'}`}>
            <Wallet className="w-5 h-5" />
            Earnings & Wallet
          </Link>
          <Link href="/dashboard/creator/messages" className={`flex items-center gap-3 px-3 py-2.5 rounded-lg font-medium transition ${pathname.includes('/messages') ? 'bg-orange-50 text-[#FF6A00] font-semibold' : 'text-gray-600 hover:bg-gray-50'}`}>
            <MessageSquare className="w-5 h-5" />
            Messages
          </Link>
          <Link href="/dashboard/creator/studio" className={`flex items-center justify-between gap-2 px-3 py-2.5 rounded-lg font-medium transition ${pathname.includes('/studio') ? 'bg-orange-50 text-[#FF6A00] font-semibold' : 'text-gray-600 hover:bg-gray-50'}`}>
            <span className="flex items-center gap-3">
              <Sparkles className="w-5 h-5" />
              Automate Studio
            </span>
            <span className="text-[10px] font-bold uppercase px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">Soon</span>
          </Link>
        </nav>
        
        <div className="p-4 border-t border-gray-200">
          <Link href="/dashboard/creator/settings" className={`flex items-center gap-3 px-3 py-2 rounded-lg font-medium transition ${pathname.includes('/settings') ? 'bg-orange-50 text-[#FF6A00] font-semibold' : 'text-gray-600 hover:bg-gray-50'}`}>
            <Settings className="w-5 h-5" />
            Settings
          </Link>
          <button onClick={handleLogout} className="w-full flex items-center gap-3 px-3 py-2 text-red-600 hover:bg-red-50 rounded-lg font-medium transition mt-1">
            <LogOut className="w-5 h-5" />
            Logout
          </button>
        </div>
      </aside>

      {/* Main Content */}
      <main className="flex-1 overflow-auto flex flex-col">
        {/* Top Header */}
        <header className="bg-white border-b border-gray-100 px-6 py-3 flex items-center justify-between sticky top-0 z-30">
          <div className="flex items-center gap-2">
            <div className="md:hidden flex items-center gap-2">
              <img src="/collab/logo.png" alt="Wovzo" className="h-6 object-contain" />
              <span className="text-xs font-bold uppercase tracking-widest px-1.5 py-0.5 bg-orange-50 rounded border border-orange-200 text-[#FF6A00]">Creator</span>
            </div>
          </div>
          <div className="flex items-center gap-3 ml-auto">
            <NotificationBell role="creator" />
          </div>
        </header>
        
        <div className="p-6 md:p-8 max-w-7xl mx-auto flex-1 w-full">
          {children}
        </div>
      </main>
    </div>
  );
}
