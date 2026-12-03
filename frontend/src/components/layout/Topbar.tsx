"use client";

import * as React from 'react';
import Link from 'next/link';
import { Search, Bell, Moon, Sun, Menu, User } from 'lucide-react';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

interface TopbarProps {
  isCollapsed?: boolean;
  setIsCollapsed?: (collapsed: boolean) => void;
  user?: {
    name: string;
    email: string;
    role: string;
  };
  onLogout: () => void;
  onThemeChange: (theme: 'light' | 'dark') => void;
  theme: 'light' | 'dark';
}

export function Topbar({
  isCollapsed,
  setIsCollapsed,
  user,
  onLogout,
  onThemeChange,
  theme,
}: TopbarProps) {
  return (
    <header className='sticky top-0 z-40 flex h-14 items-center border-b border-border bg-background/90 backdrop-blur px-4 shrink-0'>
      <div className='flex items-center gap-4'>
        <button
          onClick={() => setIsCollapsed?.(!isCollapsed)}
          aria-label='Thu gọn menu'
          className='rounded-md p-2 hover:bg-accent md:hidden'
        >
          <Menu className='h-5 w-5' />
        </button>

        <div className='flex-1 hidden md:flex'>
          <div className='relative'>
            <Search className='absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground' />
            <input
              type='text'
              placeholder='Tìm kiếm...'
              className='h-9 pl-9 pr-3 text-sm border border-input rounded-md bg-background focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50'
            />
          </div>
        </div>

        <div className='flex items-center gap-2'>
          <button
            onClick={() => onThemeChange(theme === 'light' ? 'dark' : 'light')}
            aria-label='Chuyển chế độ tối'
            className='rounded-md p-2 hover:bg-accent'
          >
            {theme === 'light' ? (
              <Moon className='h-5 w-5' />
            ) : (
              <Sun className='h-5 w-5' />
            )}
          </button>

          <button className='hidden sm:flex items-center gap-2 rounded-md px-3 py-1.5 text-sm font-medium bg-secondary text-secondary-foreground hover:bg-secondary/80'>
            <Bell className='h-4 w-4' />
            <span>Thông báo</span>
          </button>
        </div>

        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <button className='flex items-center gap-2 rounded-full bg-primary text-primary-foreground px-2.5 py-1.5'>
              <div className='h-6 w-6 rounded-full bg-primary/20 flex items-center justify-center overflow-hidden'>
                <User className='h-3 w-3 text-primary-foreground' />
              </div>
              {!isCollapsed && user && (
                <div className='hidden md:flex flex-col items-end leading-none'>
                  <span className='text-sm font-semibold text-foreground'>{user.name}</span>
                  <span className='text-xs text-muted-foreground'>
                    {user.role.charAt(0).toUpperCase() + user.role.slice(1)}
                  </span>
                </div>
              )}
            </button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align='end' className='w-48'>
            <DropdownMenuLabel className='font-normal text-xs uppercase tracking-wider text-muted-foreground'>
              Tài khoản
            </DropdownMenuLabel>
            <DropdownMenuItem>
              <Link
                href='/profile'
                className='flex items-center gap-2'
              >
                <User className='h-4 w-4' />
                Hồ sơ cá nhân
              </Link>
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuItem className='text-destructive' onSelect={onLogout}>
              Đăng xuất
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
      </div>
    </header>
  );
}
