'use client';

import Link from 'next/link';
import { useTheme } from 'next-themes';
import { Monitor, Moon, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';

const preferences = [
  { value: 'light', label: 'Sáng', icon: Sun },
  { value: 'dark', label: 'Tối', icon: Moon },
  { value: 'system', label: 'Theo thiết bị', icon: Monitor },
];

export default function SettingsPage() {
  const { theme, setTheme } = useTheme();

  return (
    <div className="space-y-6">
      <PageHeader title="Cài đặt giao diện" />
      <section className="space-y-4 rounded-xl border bg-card p-5" aria-labelledby="appearance">
        <div>
          <h2 id="appearance" className="font-semibold">Chế độ màu</h2>
          <p className="mt-1 text-sm text-muted-foreground">Tùy chọn được lưu trên trình duyệt này.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          {preferences.map(({ value, label, icon: Icon }) => (
            <Button key={value} variant={theme === value ? 'default' : 'outline'}
              aria-pressed={theme === value} onClick={() => setTheme(value)}>
              <Icon className="size-4" aria-hidden="true" />{label}
            </Button>
          ))}
        </div>
      </section>
      <section className="space-y-3 rounded-xl border bg-card p-5" aria-labelledby="account-settings">
        <h2 id="account-settings" className="font-semibold">Tài khoản</h2>
        <Button asChild variant="outline"><Link href="/change-password">Đổi mật khẩu</Link></Button>
      </section>
    </div>
  );
}
