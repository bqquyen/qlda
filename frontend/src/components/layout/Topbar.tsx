"use client";

import type { ReactNode } from 'react';
import Link from 'next/link';
import { usePathname } from 'next/navigation';
import { useTheme } from 'next-themes';
import { Bell, ChevronDown, ChevronRight, Moon, Sun, User, Search } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
  DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel,
  DropdownMenuSeparator, DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

const labels: Record<string, string> = {
  dashboard: 'Tổng quan', employees: 'Nhân viên', stores: 'Cửa hàng',
  positions: 'Chức vụ', shifts: 'Ca làm', schedules: 'Lịch làm việc',
  attendance: 'Chấm công', leaves: 'Nghỉ phép', exchanges: 'Đổi ca',
  payroll: 'Bảng lương', reports: 'Báo cáo', settings: 'Cài đặt', profile: 'Hồ sơ cá nhân',
};

export function Topbar({ user, onLogout, navigation }: {
  user?: { name: string; email: string; role: string };
  onLogout: () => void;
  navigation: ReactNode;
}) {
  const [section, nested] = usePathname().split('/').filter(Boolean);
  const label = section === 'schedules' && user?.role === 'employee' ? 'Lịch làm việc của tôi' : labels[section];
  const { resolvedTheme, setTheme } = useTheme();

  return (
    <header className="flex h-16 shrink-0 items-center gap-2 border-b border-border bg-card px-3 md:gap-4 md:px-6">
      {navigation}
      <nav aria-label="Đường dẫn" className="flex min-w-0 flex-1 items-center gap-2 text-sm">
        {section !== 'dashboard' && (
          <>
            <Link href="/dashboard" className="hidden shrink-0 text-muted-foreground hover:text-brand-ink sm:inline">Tổng quan</Link>
            <ChevronRight className="hidden size-4 shrink-0 text-muted-foreground sm:block" />
          </>
        )}
        {nested ? (
          <>
            <Link href={'/' + section} className="truncate text-muted-foreground hover:text-brand-ink">{label}</Link>
            <ChevronRight className="size-4 shrink-0 text-muted-foreground" />
            <span aria-current="page" className="truncate font-medium">{nested === 'create' ? 'Thêm mới' : 'Chỉnh sửa'}</span>
          </>
        ) : <span aria-current="page" className="truncate font-medium">{label}</span>}
      </nav>
      <div className="hidden items-center gap-1 text-muted-foreground xl:flex">
        <Search className="size-4" />
        <input type="search" aria-label="Tìm kiếm" placeholder="Tìm kiếm..." className="h-8 w-28 rounded-md bg-background px-2 text-sm focus-visible:outline-ring" />
      </div>
      <Button type="button" variant="ghost" size="icon" aria-label="Chuyển chế độ sáng hoặc tối"
        className="shrink-0" onClick={() => setTheme(resolvedTheme === 'dark' ? 'light' : 'dark')}>
        <Moon className="size-4 dark:hidden" />
        <Sun className="hidden size-4 dark:block" />
      </Button>
      <Button variant="ghost" size="icon" className="hidden shrink-0 sm:inline-flex" aria-label="Thông báo">
        <Bell className="size-4" />
      </Button>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button variant="ghost" aria-label="Tài khoản" className="shrink-0 gap-2 px-2">
            <span className="grid size-7 place-items-center rounded-md bg-accent text-accent-foreground">
              <User className="size-4" />
            </span>
            <span className="hidden max-w-40 truncate md:inline">{user?.name}</span>
            <ChevronDown className="hidden size-3 text-muted-foreground sm:block" />
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" className="w-52">
          <DropdownMenuLabel>
            <span className="block truncate">{user?.name ?? 'Tài khoản'}</span>
            <span className="block truncate text-xs font-normal text-muted-foreground">{user?.email}</span>
          </DropdownMenuLabel>
          <DropdownMenuSeparator />
          <DropdownMenuItem asChild>
            <Link href="/profile" className="flex items-center gap-2">
              <User className="size-4" /> Hồ sơ cá nhân
            </Link>
          </DropdownMenuItem>
          <DropdownMenuItem className="text-danger" onSelect={onLogout}>Đăng xuất</DropdownMenuItem>
        </DropdownMenuContent>
      </DropdownMenu>
    </header>
  );
}
