import type { Metadata } from 'next';

export const metadata: Metadata = {
  title: 'A Choén HRM - Đăng nhập',
  description: 'Hệ thống quản lý nhân sự nội bộ',
};

export default function AuthLayout({ children }: { children: React.ReactNode }) {
  return children;
}
