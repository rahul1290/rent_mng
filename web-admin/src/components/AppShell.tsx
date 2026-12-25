'use client';

import React, { useEffect, useState } from 'react';
import Image from 'next/image';
import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import {
  Building2,
  DoorClosed,
  Users,
  ArrowLeftRight,
  Gauge,
  Zap,
  FileText,
  IndianRupee,
  Wallet,
  BarChart3,
  Settings,
  LayoutDashboard,
  LogOut,
  Menu,
  X,
} from 'lucide-react';
import { apiRequest, getAuthToken, setAuthToken } from '@/services/api';
import type { User } from '@/types';

const NAV_ITEMS = [
  { href: '/', label: 'Dashboard', icon: LayoutDashboard },
  { href: '/properties', label: 'Properties', icon: Building2 },
  { href: '/rooms', label: 'Rooms', icon: DoorClosed },
  { href: '/tenants', label: 'Tenants', icon: Users },
  { href: '/tenancies', label: 'Tenancy Management', icon: ArrowLeftRight },
  { href: '/meter-readings', label: 'Meter Readings', icon: Gauge },
  { href: '/electricity-rates', label: 'Electricity Rates', icon: Zap },
  { href: '/bills', label: 'Monthly Bills', icon: FileText },
  { href: '/payments', label: 'Payments', icon: IndianRupee },
  { href: '/advances', label: 'Advance Management', icon: Wallet },
  { href: '/reports', label: 'Reports', icon: BarChart3 },
  { href: '/settings', label: 'Settings', icon: Settings },
];

export function AppShell({ children }: { children: React.ReactNode }) {
  const pathname = usePathname();
  const router = useRouter();
  const [user, setUser] = useState<User | null>(null);
  const [sidebarOpen, setSidebarOpen] = useState(false);

  useEffect(() => {
    const token = getAuthToken();
    if (!token) {
      router.replace('/login');
      return;
    }
    apiRequest<User>('/profile')
      .then(setUser)
      .catch(() => {
        setAuthToken(null);
        router.replace('/login');
      });
  }, [router]);

  async function handleLogout() {
    try {
      await apiRequest('/logout', { method: 'POST' });
    } catch {
      // ignore network errors during logout
    }
    setAuthToken(null);
    router.replace('/login');
  }

  return (
    <div className="min-h-screen flex bg-slate-50">
      {sidebarOpen && (
        <div
          className="fixed inset-0 bg-slate-900/40 z-30 lg:hidden"
          onClick={() => setSidebarOpen(false)}
        />
      )}

      <aside
        className={`fixed inset-y-0 left-0 z-40 w-64 bg-white border-r border-slate-200 flex flex-col transition-transform duration-200 lg:static lg:translate-x-0 ${
          sidebarOpen ? 'translate-x-0' : '-translate-x-full'
        }`}
      >
        <div className="h-16 px-6 flex items-center justify-between border-b border-slate-100">
          <Link href="/" className="flex items-center gap-2.5">
            <Image
              src="/logo.png"
              alt="Rental Manager"
              width={32}
              height={32}
              className="w-8 h-8 rounded-lg object-cover"
            />
            <div>
              <p className="text-sm font-bold text-slate-900 leading-tight">Rental Manager</p>
              <p className="text-[11px] text-slate-400">Admin Console</p>
            </div>
          </Link>
          <button
            type="button"
            onClick={() => setSidebarOpen(false)}
            className="lg:hidden p-1 text-slate-500"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        <nav className="flex-1 p-3 space-y-1 overflow-y-auto">
          {NAV_ITEMS.map((item) => {
            const Icon = item.icon;
            const active =
              item.href === '/'
                ? pathname === '/'
                : pathname === item.href || pathname.startsWith(item.href + '/');
            return (
              <Link
                key={item.href}
                href={item.href}
                onClick={() => setSidebarOpen(false)}
                className={`flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-colors ${
                  active
                    ? 'bg-indigo-50 text-indigo-700'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                }`}
              >
                <Icon className={`w-4 h-4 ${active ? 'text-indigo-600' : 'text-slate-400'}`} />
                {item.label}
              </Link>
            );
          })}
        </nav>

        <div className="p-4 border-t border-slate-100">
          <div className="mb-3 px-2">
            <p className="text-xs font-semibold text-slate-900 truncate">{user?.name || 'Owner'}</p>
            <p className="text-[11px] text-slate-500 truncate">{user?.email || user?.mobile}</p>
          </div>
          <button
            type="button"
            onClick={handleLogout}
            className="w-full flex items-center gap-2 px-3 py-2 rounded-xl text-sm font-medium text-rose-600 hover:bg-rose-50 transition-colors"
          >
            <LogOut className="w-4 h-4" />
            Sign Out
          </button>
        </div>
      </aside>

      <div className="flex-1 flex flex-col min-w-0">
        <header className="h-16 bg-white border-b border-slate-200 px-4 lg:px-8 flex items-center justify-between">
          <div className="flex items-center gap-3">
            <button
              type="button"
              onClick={() => setSidebarOpen(true)}
              className="lg:hidden p-2 rounded-lg text-slate-600 hover:bg-slate-100"
            >
              <Menu className="w-5 h-5" />
            </button>
            <h1 className="text-base font-semibold text-slate-800">
              {NAV_ITEMS.find((i) =>
                i.href === '/' ? pathname === '/' : pathname.startsWith(i.href)
              )?.label || 'Rental Manager'}
            </h1>
          </div>
          <div className="text-xs text-slate-500">
            Centralized Rent &amp; Electricity Management
          </div>
        </header>

        <main className="flex-1 p-4 lg:p-8 max-w-7xl w-full mx-auto">{children}</main>
      </div>
    </div>
  );
}
