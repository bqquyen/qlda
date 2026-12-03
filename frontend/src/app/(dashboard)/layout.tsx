"use client";

import * as React from 'react';
import { useRouter } from 'next/navigation';
import { DashboardLayout } from '@/components/layout/DashboardLayout';
import { useQueryClient } from '@tanstack/react-query';
import { api, apiError } from '@/lib/api';

interface DashboardLayoutProps {
  children: React.ReactNode;
}

export default function DashboardGroupLayout({
  children,
}: DashboardLayoutProps) {
  const router = useRouter();
  const queryClient = useQueryClient();
  const [error, setError] = React.useState('');
  const [user, setUser] = React.useState<{
    name: string;
    email: string;
    role: string;
  } | undefined>(undefined);
  const [isLoading, setIsLoading] = React.useState(true);

  React.useEffect(() => {
    const fetchUser = async () => {
      try {
        const response = await api.get('/api/auth/user');
        setUser({
          name: response.data.user.name,
          email: response.data.user.email,
          role: response.data.user.role.slug,
        });
      } catch (error) {
        setError(apiError(error));
      } finally {
        setIsLoading(false);
      }
    };
    fetchUser();

    const onUnauthorized = () => {
      queryClient.clear();
      router.replace('/login');
    };

    window.addEventListener('auth:unauthorized', onUnauthorized);
    return () => {
      window.removeEventListener('auth:unauthorized', onUnauthorized);
    };
  }, [router, queryClient]);

  const onLogout = async () => {
    try {
      await api.post('/api/auth/logout');
      queryClient.clear();
      router.replace('/login');
    } catch (error) {
      setError(apiError(error));
    }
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

  if (!user) return <p role="alert" className="p-6">{error || 'Đang xác thực...'}</p>;

  return (
    <DashboardLayout user={user} onLogout={onLogout}>
      {error && <p role="alert">{error}</p>}
      {children}
    </DashboardLayout>
  );
}