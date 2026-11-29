"use client";

import * as React from 'react';
import { useRouter } from 'next/navigation';
import { DashboardLayout } from '@/components/layout/DashboardLayout';
import { api } from '@/lib/api';

interface DashboardLayoutProps {
  children: React.ReactNode;
}

export default function DashboardGroupLayout({
  children,
}: DashboardLayoutProps) {
  const router = useRouter();
  const [user, setUser] = React.useState<{
    name: string;
    email: string;
    role: string;
  } | undefined>(undefined);
  const [isLoading, setIsLoading] = React.useState(true);

  React.useEffect(() => {
    const fetchUser = async () => {
      try {
        const response = await api.get('/auth/user');
        setUser({
          name: response.data.user.name,
          email: response.data.user.email,
          role: response.data.user.role.slug,
        });
      } catch {
        // User not authenticated, will be handled by middleware
      } finally {
        setIsLoading(false);
      }
    };
    fetchUser();

    const onUnauthorized = () => {
      router.push('/login');
    };

    window.addEventListener('auth:unauthorized', onUnauthorized);
    return () => {
      window.removeEventListener('auth:unauthorized', onUnauthorized);
    };
  }, [router]);

  const onLogout = async () => {
    try {
      await api.post('/auth/logout');
    } catch {
      // ignore
    }
    router.push('/login');
  };

  if (isLoading) {
    return (
      <div className="flex h-screen items-center justify-center bg-background">
        <div className="flex flex-col items-center gap-4">
          <div className="h-8 w-8 rounded-full bg-primary animate-pulse" />
          <p className="text-sm text-muted-foreground">Đang tải...</p>
        </div>
      </div>
    );
  }

  return (
    <DashboardLayout user={user} onLogout={onLogout}>
      {children}
    </DashboardLayout>
  );
}