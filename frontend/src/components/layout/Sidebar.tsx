"use client";

import * as React from 'react';
import Link from 'next/link';
import { usePathname } from 'next/navigation';
import {
  LayoutDashboard,
  Users,
  Store,
  Briefcase,
  Clock,
  Calendar,
  FileCheck,
  CreditCard,
  BarChart3,
  Settings,
  LogOut,
  ChevronLeft,
  ChevronRight,
} from 'lucide-react';
import { cn } from '@/lib/utils';

interface SidebarProps {
  isCollapsed: boolean;
  setIsCollapsed: (collapsed: boolean) => void;
  user?: {
    name: string;
    email: string;
    role: string;
  };
  onLogout: () => void;
}

const navItems = [
  { name: 'Tổng quan', href: '/dashboard', icon: LayoutDashboard },
  { name: 'Nhân viên', href: '/employees', icon: Users },
  { name: 'Cửa hàng', href: '/stores', icon: Store },
  { name: 'Chức vụ', href: '/positions', icon: Briefcase },
  { name: 'Ca làm', href: '/shifts', icon: Clock },
  { name: 'Lịch làm việc', href: '/schedules', icon: Calendar },
  { name: 'Chấm công', href: '/attendance', icon: FileCheck },
  { name: 'Nghỉ phép', href: '/leaves', icon: Calendar },
  { name: 'Đổi ca', href: '/exchanges', icon: Clock },
  { name: 'Bảng lương', href: '/payroll', icon: CreditCard },
  { name: 'Báo cáo', href: '/reports', icon: BarChart3 },
  { name: 'Cài đặt', href: '/settings', icon: Settings },
];

export function Sidebar({
  isCollapsed,
  setIsCollapsed,
  user,
  onLogout,
}: SidebarProps) {
  const pathname = usePathname();

  return (
    <aside
      className={cn(
        'fixed left-0 top-0 bottom-0 z-50 flex flex-col border-r border-[var(--border)] bg-background transition-all duration-300',
        isCollapsed ? 'w-16' : 'w-64',
      )}
    >
      <div className="flex items-center justify-between h-14 border-b border-[var(--border)] px-4 shrink-0">
        {!isCollapsed && (
          <div className="flex items-center gap-2">
            <div className="w-8 h-8 rounded-lg bg-primary flex items-center justify-center">
              <span className="text-white font-bold text-xs">AC</span>
            </div>
            <span className="font-semibold text-lg tracking-tight">
              A Choén HRM
            </span>
          </div>
        )}
        <button
          onClick={() => setIsCollapsed(!isCollapsed)}
          aria-label="Toggle sidebar"
          className="rounded-md p-2 hover:bg-accent"
        >
          {isCollapsed ? (
            <ChevronRight className="h-5 w-5" />
          ) : (
            <ChevronLeft className="h-5 w-5" />
          )}
        </button>
      </div>

      <nav className="flex-1 overflow-y-auto space-y-1 px-2 py-4">
        {navItems.map((item) => {
          const isActive = pathname === item.href || pathname?.startsWith(item.href + '/');
          return (
            <Link
              key={item.name}
              href={item.href}
              className={cn(
                'flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium transition-colors',
                isActive
                  ? 'bg-primary/10 text-primary border border-primary/20'
                  : 'text-foreground hover:bg-accent',
              )}
            >
              {isCollapsed ? (
                <item.icon className={cn('h-5 w-5', isActive ? 'text-primary' : '')} />
              ) : (
                <>
                  <item.icon className={cn('h-5 w-5', isActive ? 'text-primary' : '')} />
                  <span>{item.name}</span>
                </>
              )}
            </Link>
          );
        })}
      </nav>

      <div className="p-4 border-t border-[var(--border)]">
        {!isCollapsed && user && (
          <div className="space-y-3">
            <div className="flex items-center gap-3 px-2">
              <div className="w-8 h-8 rounded-full bg-primary/20 flex items-center justify-center overflow-hidden">
                {user.name.charAt(0)}
              </div>
              <div className="flex-1 min-w-0">
                <p className="text-sm font-medium truncate">{user.name}</p>
                <p className="text-xs text-muted-foreground truncate">
                  {user.role.charAt(0).toUpperCase() + user.role.slice(1)}
                </p>
              </div>
            </div>
          </div>
        )}
        <button
          onClick={onLogout}
          className="w-full flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium text-destructive hover:bg-destructive/10"
        >
          <LogOut className="h-4 w-4" />
          {!isCollapsed && <span>Đăng xuất</span>}
        </button>
      </div>
    </aside>
  );
}