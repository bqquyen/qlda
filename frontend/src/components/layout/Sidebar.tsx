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
} from 'lucide-react';
import { cn } from '@/lib/utils';

interface SidebarProps {
  user?: {
    name: string;
    email: string;
    role: string;
  };
  onLogout: () => void;
  isCollapsed?: boolean;
  setIsCollapsed?: (collapsed: boolean) => void;
  isDesktop?: boolean;
  isMobileDrawer?: boolean;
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
  user,
  onLogout,
  isDesktop = false,
  isMobileDrawer = false,
}: SidebarProps) {
  const pathname = usePathname();

  return (
    <div className="flex flex-col h-full">
      <div className="flex items-center justify-between h-14 border-b border-border px-4 shrink-0">
        <div className="flex items-center gap-2">
          <div className="w-8 h-8 rounded-lg bg-primary flex items-center justify-center">
            <span className="text-white font-bold text-xs">AC</span>
          </div>
          <span className="font-semibold text-lg tracking-tight">
            A Choén HRM
          </span>
        </div>
      </div>

      <nav className="flex-1 overflow-y-auto space-y-1 px-2 py-4">
        {navItems.filter((item) => user?.role !== 'employee' || !['/employees', '/stores', '/positions', '/shifts', '/reports'].includes(item.href)).map((item) => {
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
              {item.icon && (
                <item.icon
                  className={cn(
                    'h-5 w-5 shrink-0',
                    isActive ? 'text-primary' : 'text-muted-foreground',
                  )}
                />
              )}
              {isActive ? (
                <span className="font-medium">{item.name}</span>
              ) : (
                <span>{item.name}</span>
              )}
            </Link>
          );
        })}
      </nav>

      {!isDesktop && !isMobileDrawer && (
        <div className="p-4 border-t border-border">
          <div className="space-y-3">
            <div className="flex items-center gap-3 px-2">
              <div className="w-8 h-8 rounded-full bg-primary/20 flex items-center justify-center overflow-hidden">
                {user?.name?.charAt(0) || 'AC'}
              </div>
              <div className="flex-1 min-w-0">
                <p className="text-sm font-medium truncate">{user?.name}</p>
                <p className="text-xs text-muted-foreground truncate">
                  {user?.role && user?.role.charAt(0).toUpperCase() + ' ' + user?.role?.slice(1)}
                </p>
              </div>
            </div>
          </div>
          <button
            onClick={onLogout}
            className="w-full flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium text-destructive hover:bg-destructive/10"
          >
            <LogOut className="h-4 w-4" />
            <span>Đăng xuất</span>
          </button>
        </div>
      )}
    </div>
  );
}

