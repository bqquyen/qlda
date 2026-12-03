"use client";

import * as React from 'react';
import { Sidebar } from '@/components/layout/Sidebar';
import { Topbar } from '@/components/layout/Topbar';
import { useTheme } from 'next-themes';
import { cn } from '@/lib/utils';

interface DashboardLayoutProps {
  children: React.ReactNode;
  user?: {
    name: string;
    email: string;
    role: string;
  };
  onLogout: () => void;
}

export function DashboardLayout({
  children,
  user,
  onLogout,
}: DashboardLayoutProps) {
  const [isSidebarOpen, setIsSidebarOpen] = React.useState(false);
  const { theme, setTheme } = useTheme();

  return (
    <div className='flex h-screen bg-background overflow-hidden'>
      {/* Desktop sidebar: part of flex flow, never overlaps content */}
      <aside
        className='hidden lg:flex flex-col w-64 border-r border-border shrink-0 bg-sidebar text-sidebar-foreground'
      >
        <Sidebar user={user} onLogout={onLogout} isDesktop />
      </aside>

      {/* Mobile sidebar backdrop */}
      {isSidebarOpen && (
        <div
          className='lg:hidden fixed inset-0 z-40 bg-black/40 backdrop-blur-sm'
          onClick={() => setIsSidebarOpen(false)}
          aria-hidden='true'
        />
      )}

      <div className='flex-1 flex flex-col min-w-0 relative'>
        <Topbar
          user={user}
          onLogout={onLogout}
          onThemeChange={(t) => setTheme(t)}
          theme={theme as 'light' | 'dark'}
        />
        <main className='flex-1 overflow-y-auto p-4 md:p-6'>
          {children}
        </main>
      </div>

      {/* Mobile sidebar drawer */}
      <aside
        className={cn(
          'lg:hidden fixed left-0 top-0 bottom-0 z-50 w-64 bg-sidebar text-sidebar-foreground border-r border-border transform transition-transform duration-300 ease-in-out',
          isSidebarOpen ? 'translate-x-0' : '-translate-x-full',
        )}
      >
        <div className='flex items-center justify-between h-14 border-b border-border px-4 shrink-0'>
          <h2 className='font-bold text-lg tracking-tighter text-primary'>A Choén</h2>
          <button
            onClick={() => setIsSidebarOpen(false)}
            className='rounded-md p-2 hover:bg-primary/10 hover:text-primary'
            aria-label='Đóng menu'
          >
            <svg className='h-5 w-5' fill='none' viewBox='0 0 24 24' stroke='currentColor'>
              <path strokeLinecap='round' strokeLinejoin='round' strokeWidth='1' d='M6 18L18 6M6 6l12 12' />
            </svg>
          </button>
        </div>
        <Sidebar user={user} onLogout={onLogout} isMobileDrawer />
      </aside>
    </div>
  );
}
