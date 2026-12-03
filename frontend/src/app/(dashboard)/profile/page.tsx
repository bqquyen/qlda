"use client";

import * as React from 'react';
import { useProfile, useProfileMutations } from '@/hooks/profile/useProfile';
import { PageHeader } from '@/components/ui/page-header';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { useToast } from '@/hooks/use-toast';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { apiError } from '@/lib/api';

export default function ProfilePage() {
  const { showToast } = useToast();
  const { data, isLoading, isError, error } = useProfile();
  const { updateProfile } = useProfileMutations();

  const form = useForm({
    resolver: zodResolver(z.object({
      name: z.string().min(1),
      email: z.string().email(),
      phone: z.string().optional(),
      address: z.string().optional(),
    })),
    values: {
      name: data?.data?.name || '',
      email: data?.data?.email || '',
      phone: data?.data?.employee?.phone || '',
      address: data?.data?.employee?.address || '',
    },
  });

  const onSubmit = async (data: { name: string; email: string; phone?: string; address?: string; date_of_birth?: string }) => {
    try {
      await updateProfile(data);
      showToast({ title: 'Cập nhật thành công', variant: 'success' });
    } catch (e) {
      const err = e as { response?: { data?: { message: string } } };
      showToast({ title: err.response?.data?.message || 'Lỗi', variant: 'destructive' });
    }
  };

  if (isError) return <p role="alert">{apiError(error)}</p>;

  if (isLoading) {
    return <div className="flex items-center justify-center h-64">Đang tải...</div>;
  }

  const u = data?.data;
  const e = u?.employee;

  return (
    <div className="space-y-6">
      <PageHeader title="Hồ sơ cá nhân" />

      <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
        <Card>
          <CardHeader><CardTitle>Thông tin cá nhân</CardTitle></CardHeader>
          <CardContent className="space-y-3">
            <div className="flex items-center gap-4">
              <span className="w-24 text-muted-foreground">Họ tên:</span>
              <span className="text-sm">{u?.name}</span>
            </div>
            <div className="flex items-center gap-4">
              <span className="w-24 text-muted-foreground">Email:</span>
              <span className="text-sm">{u?.email}</span>
            </div>
            <div className="flex items-center gap-4">
              <span className="w-24 text-muted-foreground">Vai trò:</span>
              <Badge variant="secondary">{u?.role?.name}</Badge>
            </div>
            {e && (
              <div className="flex items-center gap-4">
                <span className="w-24 text-muted-foreground">Mã nhân viên:</span>
                <span className="text-sm">{e.employee_code}</span>
              </div>
            )}
            {e && (
              <div className="flex items-center gap-4">
                <span className="w-24 text-muted-foreground">Cửa hàng:</span>
                <span className="text-sm">{e.store?.name}</span>
              </div>
            )}
            {e && (
              <div className="flex items-center gap-4">
                <span className="w-24 text-muted-foreground">Chức vụ:</span>
                <span className="text-sm">{e.position?.name}</span>
              </div>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader><CardTitle>Cập nhật thông tin</CardTitle></CardHeader>
          <CardContent>
            <form onSubmit={form.handleSubmit(onSubmit)} className="space-y-4">
              <div className="space-y-2">
                <label className="text-sm font-medium">Họ tên</label>
                <Input {...form.register('name')} />
              </div>
              <div className="space-y-2">
                <label className="text-sm font-medium">Email</label>
                <Input {...form.register('email')} type="email" />
              </div>
              <div className="space-y-2">
                <label className="text-sm font-medium">Số điện thoại</label>
                <Input {...form.register('phone')} />
              </div>
              <div className="space-y-2">
                <label className="text-sm font-medium">Địa chỉ</label>
                <Input {...form.register('address')} />
              </div>
              <Button type="submit">Lưu thay đổi</Button>
            </form>
          </CardContent>
        </Card>
      </div>
    </div>
  );
}