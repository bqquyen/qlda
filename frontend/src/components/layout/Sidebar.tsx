"use client";

import Link from 'next/link';
import { usePathname } from 'next/navigation';
import { X } from 'lucide-react';
import { navigationFor } from './navigation';
import { cn } from '@/lib/utils';

export function Sidebar({ role, onClose, compact }: { role?: string; onClose?: () => void; compact?: boolean }) {
  const pathname = usePathname();

  return (
    <div className="flex h-full flex-col bg-sidebar text-sidebar-foreground">
      <div className={cn("flex h-16 shrink-0 items-center gap-3 border-b border-sidebar-border px-5", compact && "justify-center px-2")}>
        <span className="grid size-9 place-items-center rounded-md bg-sidebar-border text-sm font-bold text-primary">AC</span>
        <span className={cn("flex-1 text-lg font-semibold tracking-tight", compact && "sr-only")}>A Choén HRM</span>
        {onClose && (
          <button type="button" onClick={onClose} aria-label="Đóng menu" className="rounded-md p-2 hover:bg-sidebar-border">
            <X className="size-5" />
          </button>
        )}
      </div>
      <nav aria-label="Điều hướng chính" className="flex-1 space-y-5 overflow-y-auto px-3 py-5">
        {navigationFor(role).map(({ label, items }) => (
          <div key={label ?? 'overview'} className="space-y-1">
            {label && !compact && <p className="px-3 pb-1 text-xs font-semibold uppercase tracking-wider text-sidebar-muted">{label}</p>}
            {items.map(({ name, href, icon: Icon }) => {
              const active = pathname === href || pathname.startsWith(href + '/');
              return (
                <Link key={href} href={href} onNavigate={onClose}
                  title={compact ? name : undefined}
                  aria-current={active ? 'page' : undefined}
                  className={cn('flex items-center gap-3 rounded-md px-3 py-2.5 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                    compact && 'justify-center px-2',
                    active ? 'bg-sidebar-active text-sidebar-active-foreground' : 'text-sidebar-muted hover:bg-sidebar-border hover:text-sidebar-foreground')}>
                  <Icon className="size-[18px] shrink-0" />
                  <span className={cn(compact && "sr-only")}>{name}</span>
                </Link>
              );
            })}
          </div>
        ))}
      </nav>
    </div>
  );
}
