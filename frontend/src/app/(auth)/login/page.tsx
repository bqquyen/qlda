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
import { Mail, Lock, Loader2, Flame } from 'lucide-react';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';

const loginSchema = z.object({
  email: z.string().email('Email không đúng định dạng.'),
  password: z.string().min(1, 'Vui lòng nhập mật khẩu.'),
});

type LoginFormData = z.infer<typeof loginSchema>;

export default function LoginPage() {
  const router = useRouter();
  const { showToast } = useToast();
  const [isLoading, setIsLoading] = React.useState(false);

  const form = useForm<LoginFormData>({
    resolver: zodResolver(loginSchema),
    defaultValues: { email: '', password: '' },
  });

  const onSubmit = async (data: LoginFormData) => {
    setIsLoading(true);
    try {
      await api.get('/sanctum/csrf-cookie');
      const response = await api.post('/api/auth/login', data);
      if (response.data.message === 'Đăng nhập thành công.') {
        showToast({ title: 'Đăng nhập thành công', variant: 'success' });
        router.push('/dashboard');
      }
    } catch (error) {
      const message = error instanceof Error ? error.message : 'Đăng nhập thất bại';
      showToast({
        title: message,
        variant: 'destructive',
      });
    } finally {
      setIsLoading(false);
    }
  };

  return (
    <div className='flex min-h-screen w-full flex-col justify-center bg-background px-4 lg:px-8 xl:px-12'>
      <div className='flex flex-col items-center justify-center min-h-auto w-full flex-1 max-w-2xl'>
        <div className='flex max-w-[570px] flex-col gap-4 px-4 py-10 lg:px-12 lg:py-16'>
          <div className='flex flex-col gap-2'>
            <Card className='flex flex-col items-start justify-start gap-4 border-transparent p-0 shadow-none'>
              <CardHeader className='flex flex-col items-start justify-start gap-1 px-0 pt-0'>
                <div className='flex items-center gap-2'>
                  <Flame className='h-5 w-5 text-primary' />
                  <CardTitle className='text-2xl font-bold leading-none tracking-tight text-foreground'>Chào mừng</CardTitle>
                </div>
                <CardDescription className='text-sm text-muted-foreground'>
                  Đăng nhập vào hệ thống quản lý nhân sự A Choén
                </CardDescription>
              </CardHeader>
              <CardContent className='flex flex-col gap-4 p-6 pt-0'>
                <form onSubmit={form.handleSubmit(onSubmit)} className='grid w-full gap-4'>
                  <div className='grid gap-2'>
                    <div className='relative'>
                      <Mail className='absolute left-3 top-3 h-4 w-4 text-muted-foreground' />
                      <Input
                        id='email'
                        type='email'
                        placeholder='Email'
                        className='pl-10'
                        {...form.register('email')}
                      />
                      {form.formState.errors.email && (
                        <p className='text-sm text-destructive'>{form.formState.errors.email.message}</p>
                      )}
                    </div>
                    <div className='relative'>
                      <Lock className='absolute left-3 top-3 h-4 w-4 text-muted-foreground' />
                      <Input
                        id='password'
                        type='password'
                        placeholder='Mật khẩu'
                        className='pl-10'
                        {...form.register('password')}
                      />
                      {form.formState.errors.password && (
                        <p className='text-sm text-destructive'>{form.formState.errors.password.message}</p>
                      )}
                    </div>
                  </div>
                  <CardFooter className='flex items-center justify-between gap-2 p-0 pt-0'>
                    <Button type='submit' className='w-full bg-primary text-primary-foreground hover:bg-primary-hover' disabled={isLoading}>
                      {isLoading ? <Loader2 className='mr-2 h-4 w-4 animate-spin' /> : null} Đăng nhập
                    </Button>
                  </CardFooter>
                </form>
              </CardContent>
            </Card>
          </div>
          <p className='text-xs text-center text-muted-foreground'>
            {' '}
            Hệ thống quản lý nhân sự nội bộ - A Choén
          </p>
        </div>
      </div>
    </div>
  );
}
