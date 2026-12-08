"use client";

import { useState, type ReactNode } from 'react';
import { Trigger as DialogTrigger, Close as DialogClose } from '@radix-ui/react-dialog';
import Link from 'next/link';
import { usePathname } from 'next/navigation';
import { useTheme } from 'next-themes';
import { ChevronDown, ChevronRight, Moon, Sun, User, Search, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
  DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel,
  DropdownMenuSeparator, DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

import { Dialog, DialogContent, DialogTitle, DialogDescription } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { destinationsFor } from './navigation';

const normalize = (value: string) => value.toLocaleLowerCase('vi')
  .normalize('NFD').replace(/\p{M}/gu, '').replaceAll('đ', 'd');

export function Topbar({ user, onLogout, navigation }: {
  user?: { name: string; email: string; role: string };
  onLogout: () => void;
  navigation: ReactNode;
}) {
  const [section, nested] = usePathname().split('/').filter(Boolean);
  const destinations = destinationsFor(user?.role);
  const label = destinations.find(({ href }) => href === '/' + section)?.name ?? 'Trang';
  const { resolvedTheme, setTheme } = useTheme();
  const [search, setSearch] = useState('');
  const matches = destinations.filter(({ name }) => normalize(name).includes(normalize(search.trim())));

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
      <Dialog onOpenChange={(open) => { if (!open) setSearch(''); }}>
        <DialogTrigger asChild>
          <Button variant="ghost" size="icon" aria-label="Tìm trang" className="shrink-0">
            <Search className="size-4" />
          </Button>
        </DialogTrigger>
        <DialogContent>
          <div className="flex items-center justify-between gap-3">
            <DialogTitle>Tìm trang</DialogTitle>
            <DialogClose asChild><Button variant="ghost" size="icon" aria-label="Đóng tìm trang"><X className="size-4" /></Button></DialogClose>
          </div>
          <DialogDescription className="sr-only">Tìm các trang bạn có quyền truy cập.</DialogDescription>
          <Input type="search" aria-label="Tên trang" placeholder="Ví dụ: Chấm công" value={search}
            onChange={(event) => setSearch(event.target.value)}
            ref={(input) => { input?.focus(); }} />
          {matches.length ? <ul className="max-h-72 space-y-1 overflow-y-auto">
            {matches.map(({ href, name, icon: Icon }) => <li key={href}>
              <DialogClose asChild><Link href={href} className="flex min-h-10 items-center gap-3 rounded-md px-3 text-sm hover:bg-accent focus-visible:outline-2 focus-visible:outline-ring">
                <Icon className="size-4" aria-hidden="true" />{name}
              </Link></DialogClose>
            </li>)}
          </ul> : <p role="status" className="text-sm text-muted-foreground">Không tìm thấy trang phù hợp.</p>}
        </DialogContent>
      </Dialog>
      <Button type="button" variant="ghost" size="icon" aria-label="Chuyển chế độ sáng hoặc tối"
        className="shrink-0" onClick={() => setTheme(resolvedTheme === 'dark' ? 'light' : 'dark')}>
        <Moon className="size-4 dark:hidden" />
        <Sun className="hidden size-4 dark:block" />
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
          <DropdownMenuItem asChild><Link href="/settings">Cài đặt giao diện</Link></DropdownMenuItem>
          <DropdownMenuItem className="text-danger" onSelect={onLogout}>Đăng xuất</DropdownMenuItem>
        </DropdownMenuContent>
      </DropdownMenu>
    </header>
  );
}
