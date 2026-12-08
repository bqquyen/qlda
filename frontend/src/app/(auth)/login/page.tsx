"use client";

import * as React from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useRouter } from 'next/navigation';
import { api, apiError } from '@/lib/api';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useToast } from '@/hooks/use-toast';
import { Mail, Lock, Loader2, Flame, Eye, EyeOff } from 'lucide-react';
import { Card, CardContent, CardHeader } from '@/components/ui/card';

const loginSchema = z.object({
  email: z.string().email('Email không đúng định dạng.'),
  password: z.string().min(1, 'Vui lòng nhập mật khẩu.'),
});

type LoginFormData = z.infer<typeof loginSchema>;

export default function LoginPage() {
  const router = useRouter();
  const { showToast } = useToast();
  const [isLoading, setIsLoading] = React.useState(false);
  const [showPassword, setShowPassword] = React.useState(false);
  const [submitError, setSubmitError] = React.useState('');

  const form = useForm<LoginFormData>({
    resolver: zodResolver(loginSchema),
    defaultValues: { email: '', password: '' },
  });

  const onSubmit = async (data: LoginFormData) => {
    setIsLoading(true);
    setSubmitError('');
    try {
      await api.get('/sanctum/csrf-cookie');
      const response = await api.post('/api/auth/login', data);
      if (response.data.message === 'Đăng nhập thành công.') {
        showToast({ title: 'Đăng nhập thành công', variant: 'success' });
        router.push('/dashboard');
      }
    } catch (error) {
      setSubmitError(apiError(error));
    } finally {
      setIsLoading(false);
    }
  };

  return (
    <main className="grid min-h-dvh bg-background lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
      <div className="flex items-center gap-4 border-b-4 border-primary bg-sidebar px-6 py-7 text-sidebar-foreground lg:flex-col lg:items-start lg:justify-center lg:border-r-4 lg:border-b-0 lg:px-[12%]">
        <span className="grid size-12 shrink-0 place-items-center rounded-lg bg-primary text-primary-foreground lg:size-16">
          <Flame className="size-6 lg:size-8" />
        </span>
        <div>
          <p className="text-2xl font-semibold tracking-tight lg:text-5xl">A Choén HRM</p>
          <p className="mt-1 text-sm text-sidebar-muted lg:mt-4 lg:text-base">Hệ thống quản lý nhân sự nội bộ</p>
        </div>
      </div>
      <div className="grid place-items-center px-4 py-10 sm:p-10">
        <Card className="w-full max-w-md">
          <CardHeader className="p-6 sm:p-8">
            <h1 className="text-3xl font-semibold tracking-tight">Đăng nhập</h1>
            <p className="text-sm text-muted-foreground">Đăng nhập bằng tài khoản A Choén của bạn.</p>
          </CardHeader>
          <CardContent className="px-6 pb-6 sm:px-8 sm:pb-8">
            <form onSubmit={form.handleSubmit(onSubmit)} className="grid gap-5">
              <div className="grid gap-2">
                <label htmlFor="email" className="text-sm font-medium">Email</label>
                <div className="relative">
                  <Mail aria-hidden="true" className="absolute left-3 top-3 size-4 text-muted-foreground" />
                  <Input id="email" type="email" autoComplete="username" className="pl-10"
                    aria-invalid={!!form.formState.errors.email}
                    aria-describedby={form.formState.errors.email ? 'email-error' : undefined}
                    {...form.register('email')} />
                </div>
                {form.formState.errors.email && <p id="email-error" className="text-sm text-danger">{form.formState.errors.email.message}</p>}
              </div>
              <div className="grid gap-2">
                <label htmlFor="password" className="text-sm font-medium">Mật khẩu</label>
                <div className="relative">
                  <Lock aria-hidden="true" className="absolute left-3 top-3 size-4 text-muted-foreground" />
                  <Input id="password" type={showPassword ? "text" : "password"} autoComplete="current-password" className="px-10"
                    aria-invalid={!!form.formState.errors.password}
                    aria-describedby={form.formState.errors.password ? 'password-error' : undefined}
                    {...form.register('password')} />
                  <Button type="button" variant="ghost" size="icon" className="absolute inset-y-0 right-0"
                    aria-label={showPassword ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'}
                    onClick={() => setShowPassword(!showPassword)}>
                    {showPassword ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                  </Button>
                </div>
                {form.formState.errors.password && <p id="password-error" className="text-sm text-danger">{form.formState.errors.password.message}</p>}
              </div>
              {submitError && <p role="alert" className="text-sm text-danger">{submitError}</p>}
              <Button type="submit" className="w-full gap-2" disabled={isLoading}>
                {isLoading && <Loader2 aria-hidden="true" className="size-4 animate-spin" />}
                Đăng nhập
              </Button>
            </form>
          </CardContent>
        </Card>
      </div>
    </main>
  );
}
