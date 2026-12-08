"use client";

import * as React from 'react';
import * as Drawer from '@radix-ui/react-dialog';
import { Menu, PanelLeftClose, PanelLeftOpen } from 'lucide-react';
import { Sidebar } from '@/components/layout/Sidebar';
import { Topbar } from '@/components/layout/Topbar';
import { cn } from '@/lib/utils';
import { Button } from '@/components/ui/button';

interface DashboardLayoutProps {
  children: React.ReactNode;
  user?: { name: string; email: string; role: string };
  onLogout: () => void;
}

export function DashboardLayout({ children, user, onLogout }: DashboardLayoutProps) {
  const [open, setOpen] = React.useState(false);
  const [compact, setCompact] = React.useState(false);

  React.useEffect(() => {
    const desktop = window.matchMedia('(min-width: 64rem)');
    const closeOnDesktop = () => {
      if (desktop.matches) setOpen(false);
    };
    desktop.addEventListener('change', closeOnDesktop);
    return () => desktop.removeEventListener('change', closeOnDesktop);
  }, []);

  return (
    <div className="flex h-dvh overflow-hidden bg-background">
      <a href="#main-content" className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-md focus:bg-card focus:p-3">Đến nội dung chính</a>
      <aside id="desktop-sidebar" className={cn("hidden shrink-0 lg:block", compact ? "w-[4.75rem]" : "w-60")}>
        <Sidebar role={user?.role} compact={compact} />
      </aside>
      <Drawer.Root open={open} onOpenChange={setOpen}>
        <div className="flex min-w-0 flex-1 flex-col">
          <Topbar user={user} onLogout={onLogout} navigation={<>
            <Button variant="ghost" size="icon" className="hidden shrink-0 lg:inline-flex"
              aria-controls="desktop-sidebar" aria-expanded={!compact}
              aria-label={compact ? "Mở rộng thanh bên" : "Thu gọn thanh bên"}
              onClick={() => setCompact(!compact)}>
              {compact ? <PanelLeftOpen className="size-5" /> : <PanelLeftClose className="size-5" />}
            </Button>
            <Drawer.Trigger asChild>
              <Button variant="ghost" size="icon" className="shrink-0 lg:hidden" aria-label="Mở menu">
                <Menu className="size-5" />
              </Button>
            </Drawer.Trigger>
          </>
          } />
          <main id="main-content" tabIndex={-1} className="min-w-0 flex-1 overflow-auto p-4 md:p-6 xl:p-8">
            <div className="mx-auto max-w-7xl">{children}</div>
          </main>
        </div>
        <Drawer.Portal>
          <Drawer.Overlay className="fixed inset-0 z-50 bg-black/40 lg:hidden" />
          <Drawer.Content className="fixed inset-y-0 left-0 z-50 w-64 outline-none lg:hidden" aria-describedby={undefined}>
            <Drawer.Title className="sr-only">Điều hướng chính</Drawer.Title>
            <Sidebar role={user?.role} onClose={() => setOpen(false)} />
          </Drawer.Content>
        </Drawer.Portal>
      </Drawer.Root>
    </div>
  );
}
