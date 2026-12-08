"use client";

import Link from 'next/link';
import { usePathname } from 'next/navigation';
import {
  LayoutDashboard, Users, Store, Briefcase, Clock, Calendar, FileCheck,
  CreditCard, BarChart3, Settings, ArrowLeftRight, CalendarOff, X,
} from 'lucide-react';
import { cn } from '@/lib/utils';

const groups = [
  { items: [{ name: 'Tổng quan', href: '/dashboard', icon: LayoutDashboard }] },
  {
    label: 'Nhân sự',
    items: [
      { name: 'Nhân viên', href: '/employees', icon: Users, management: true },
      { name: 'Cửa hàng', href: '/stores', icon: Store, management: true },
      { name: 'Chức vụ', href: '/positions', icon: Briefcase, management: true },
      { name: 'Ca làm', href: '/shifts', icon: Clock, management: true },
      { name: 'Lịch làm việc', href: '/schedules', icon: Calendar },
    ],
  },
  {
    label: 'Nghiệp vụ',
    items: [
      { name: 'Chấm công', href: '/attendance', icon: FileCheck },
      { name: 'Nghỉ phép', href: '/leaves', icon: CalendarOff },
      { name: 'Đổi ca', href: '/exchanges', icon: ArrowLeftRight },
      { name: 'Bảng lương', href: '/payroll', icon: CreditCard },
      { name: 'Báo cáo', href: '/reports', icon: BarChart3, management: true },
      { name: 'Cài đặt', href: '/settings', icon: Settings },
    ],
  },
];

export function Sidebar({ role, onClose }: { role?: string; onClose?: () => void }) {
  const pathname = usePathname();

  return (
    <div className="flex h-full flex-col bg-sidebar text-sidebar-foreground">
      <div className="flex h-16 shrink-0 items-center gap-3 border-b border-sidebar-border px-5">
        <span className="grid size-9 place-items-center rounded-md bg-sidebar-border text-sm font-bold text-primary">AC</span>
        <span className="flex-1 text-lg font-semibold tracking-tight">A Choén HRM</span>
        {onClose && (
          <button type="button" onClick={onClose} aria-label="Đóng menu" className="rounded-md p-2 hover:bg-sidebar-border">
            <X className="size-5" />
          </button>
        )}
      </div>
      <nav aria-label="Điều hướng chính" className="flex-1 space-y-5 overflow-y-auto px-3 py-5">
        {groups.map(({ label, items }) => (
          <div key={label ?? 'overview'} className="space-y-1">
            {label && <p className="px-3 pb-1 text-xs font-semibold uppercase tracking-wider text-sidebar-muted">{label}</p>}
            {items.filter((item) => (role !== 'employee' || !('management' in item && item.management))
              && (role !== 'manager' || item.href !== '/payroll')).map(({ name, href, icon: Icon }) => {
              const active = pathname === href || pathname.startsWith(href + '/');
              return (
                <Link key={href} href={href} onNavigate={onClose}
                  aria-current={active ? 'page' : undefined}
                  className={cn('flex items-center gap-3 rounded-md px-3 py-2.5 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                    active ? 'bg-sidebar-active text-sidebar-active-foreground' : 'text-sidebar-muted hover:bg-sidebar-border hover:text-sidebar-foreground')}>
                  <Icon className="size-[18px] shrink-0" />
                  {href === '/schedules' && role === 'employee' ? 'Lịch làm việc của tôi' : name}
                </Link>
              );
            })}
          </div>
        ))}
      </nav>
    </div>
  );
}
