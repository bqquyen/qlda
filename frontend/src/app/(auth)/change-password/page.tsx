"use client";

import * as React from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useRouter } from 'next/navigation';
import { api } from '@/lib/api';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useToast } from '@/hooks/use-toast';
import { Lock, ArrowLeft, Loader2 } from 'lucide-react';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';

const schema = z.object({
  current_password: z.string().min(1, 'Vui lòng nhập mật khẩu hiện tại.'),
  password: z.string().min(8, 'Mật khẩu mới phải có ít nhất 8 ký tự.'),
  password_confirmation: z.string(),
}).refine((data) => data.password === data.password_confirmation, {
  message: 'Xác nhận mật khẩu mới không khớp.',
  path: ['password_confirmation'],
});

type FormData = z.infer<typeof schema>;

export default function ChangePasswordPage() {
  const router = useRouter();
  const { showToast } = useToast();
  const [isLoading, setIsLoading] = React.useState(false);

  const form = useForm<FormData>({
    resolver: zodResolver(schema),
    defaultValues: { current_password: '', password: '', password_confirmation: '' },
  });

  const onSubmit = async (data: FormData) => {
    setIsLoading(true);
    try {
      await api.post('/api/auth/change-password', {
        current_password: data.current_password,
        password: data.password,
        password_confirmation: data.password_confirmation,
      });
      showToast({ title: 'Đổi mật khẩu thành công', variant: 'success' });
      router.push('/dashboard');
    } catch (error) {
      const message = error instanceof Error ? error.message : 'Đổi mật khẩu thất bại';
      showToast({
        title: message,
        variant: 'destructive',
      });
    } finally {
      setIsLoading(false);
    }
  };

  return (
    <div className="flex min-h-screen w-full flex-col justify-center bg-background px-4">
      <div className="flex flex-col items-center justify-center min-h-auto w-full flex-1 max-w-xl">
        <div className="flex max-w-[570px] flex-col gap-4 px-4 py-10">
          <div className="flex flex-col gap-2">
            <Card className="flex flex-col items-start justify-start gap-4 border-transparent p-0 shadow-none">
              <CardHeader className="flex flex-col items-start justify-start gap-1 px-0 pt-0">
                <CardTitle className="text-xl font-bold leading-none tracking-tight">Đổi mật khẩu</CardTitle>
                <CardDescription className="text-sm">
                  Cập nhật mật khẩu tài khoản của bạn
                </CardDescription>
              </CardHeader>
              <CardContent className="flex flex-col gap-4 p-6 pt-0">
                <form onSubmit={form.handleSubmit(onSubmit)} className="grid w-full gap-4">
                  <div className="grid gap-2">
                    <div className="relative">
                      <Lock className="absolute left-3 top-3 h-4 w-4 text-muted-foreground" />
                      <Input
                        id="current_password"
                        type="password"
                        placeholder="Mật khẩu hiện tại"
                        className="pl-10"
                        {...form.register('current_password')}
                      />
                      {form.formState.errors.current_password && (
                        <p className="text-sm text-destructive">{form.formState.errors.current_password.message}</p>
                      )}
                    </div>
                    <div className="relative">
                      <Lock className="absolute left-3 top-3 h-4 w-4 text-muted-foreground" />
                      <Input
                        id="password"
                        type="password"
                        placeholder="Mật khẩu mới"
                        className="pl-10"
                        {...form.register('password')}
                      />
                      {form.formState.errors.password && (
                        <p className="text-sm text-destructive">{form.formState.errors.password.message}</p>
                      )}
                    </div>
                    <div className="relative">
                      <Lock className="absolute left-3 top-3 h-4 w-4 text-muted-foreground" />
                      <Input
                        id="password_confirmation"
                        type="password"
                        placeholder="Xác nhận mật khẩu mới"
                        className="pl-10"
                        {...form.register('password_confirmation')}
                      />
                      {form.formState.errors.password_confirmation && (
                        <p className="text-sm text-destructive">{form.formState.errors.password_confirmation.message}</p>
                      )}
                    </div>
                  </div>
                  <CardFooter className="flex items-center justify-between gap-2 p-0 pt-0">
                    <Button type="button" onClick={() => router.back()} className="flex-1">
                      <ArrowLeft className="mr-2 h-4 w-4" />
                      Quay lại
                    </Button>
                    <Button type="submit" className="flex-1" disabled={isLoading}>
                      {isLoading ? <Loader2 className="mr-2 h-4 w-4 animate-spin" /> : null} Lưu thay đổi
                    </Button>
                  </CardFooter>
                </form>
              </CardContent>
            </Card>
          </div>
        </div>
      </div>
    </div>
  );
}