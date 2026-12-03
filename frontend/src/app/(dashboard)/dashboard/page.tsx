"use client";

import Link from 'next/link';
import { useQuery } from '@tanstack/react-query';
import { StatCard } from '@/components/ui/stat-card';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/ui/empty-state';
import { Users, Store, Clock, FileCheck } from 'lucide-react';
import { api, apiError } from '@/lib/api';

interface DashboardStats {
  employees?: number;
  stores?: number;
  active?: number;
  inactive?: number;
  schedules: number;
}

export default function DashboardPage() {
  const date = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Ho_Chi_Minh' }).format(new Date());
  const query = useQuery({
    queryKey: ['dashboard', date],
    queryFn: async () => (await api.get<{ data: DashboardStats }>('/api/dashboard', { params: { date } })).data.data,
  });

  if (query.isPending) return <p role="status">Đang tải...</p>;
  if (query.isError) return <p role="alert">{apiError(query.error)}</p>;
  const data = query.data;
  const stats = [
    { title: 'Tổng số nhân viên', value: data.employees, icon: <Users className="h-5 w-5" /> },
    { title: 'Tổng số cửa hàng', value: data.stores, icon: <Store className="h-5 w-5" /> },
    { title: 'Nhân viên đang hoạt động', value: data.active, icon: <Clock className="h-5 w-5" /> },
    { title: 'Nhân viên ngừng hoạt động', value: data.inactive, icon: <FileCheck className="h-5 w-5" /> },
  ];

  return (
    <div className='space-y-6'>
      <div className='flex flex-col md:flex-row md:items-center justify-between gap-4'>
        <div>
          <h1 className='text-2xl font-bold text-foreground'>Tổng quan</h1>
          <p className='text-muted-foreground'>
            Thống kê tổng quan hệ thống quản lý nhân sự
          </p>
        </div>
        <div className='flex items-center gap-2'>
          <Badge variant='secondary'>Hệ thống hoạt động bình thường</Badge>
        </div>
      </div>

      <div className='grid gap-4 md:grid-cols-2 lg:grid-cols-4'>
        {stats.map(({ title, value, icon }) => value !== undefined && (
          <StatCard key={title} title={title} value={value} icon={icon} />
        ))}
      </div>

      <div className='grid gap-4 md:grid-cols-3 lg:grid-cols-4'>
        <Card className='flex flex-col'>
          <CardHeader>
            <CardTitle className='text-sm font-semibold text-foreground'>Lịch làm việc hôm nay</CardTitle>
            <CardDescription className='text-xs text-muted-foreground'>
              Xem lịch làm việc của hôm nay
            </CardDescription>
          </CardHeader>
          <CardContent className='pt-0'>
            <p>{data.schedules} ca làm</p>
          </CardContent>
          <CardFooter>
            <Link href='/schedules' className='w-full text-sm text-primary hover:underline font-medium'>Xem tất cả</Link>
          </CardFooter>
        </Card>

        <Card className='flex flex-col'>
          <CardHeader>
            <CardTitle className='text-sm font-semibold text-foreground'>Yêu cầu chờ duyệt</CardTitle>
            <CardDescription className='text-xs text-muted-foreground'>
              Nghỉ phép và đổi ca chờ phê duyệt
            </CardDescription>
          </CardHeader>
          <CardContent className='pt-0'>
            <EmptyState title='Không có yêu cầu' description='Tính năng nghỉ phép sẽ được triển khai trong Phase 4' />
          </CardContent>
          <CardFooter>
            <button className='w-full text-sm text-primary hover:underline font-medium'>Xem tất cả</button>
          </CardFooter>
        </Card>

        <Card className='flex flex-col'>
          <CardHeader>
            <CardTitle className='text-sm font-semibold text-foreground'>Chấm công hôm nay</CardTitle>
            <CardDescription className='text-xs text-muted-foreground'>
              Tình trạng chấm công của nhân viên
            </CardDescription>
          </CardHeader>
          <CardContent className='pt-0'>
            <EmptyState title='Chưa có dữ liệu' description='Tính năng chấm công sẽ được triển khai trong Phase 4' />
          </CardContent>
          <CardFooter>
            <button className='w-full text-sm text-primary hover:underline font-medium'>Xem tất cả</button>
          </CardFooter>
        </Card>

        <Card className='flex flex-col'>
          <CardHeader>
            <CardTitle className='text-sm font-semibold text-foreground'>Bảng lương</CardTitle>
            <CardDescription className='text-xs text-muted-foreground'>
              Quản lý bảng lương nhân viên
            </CardDescription>
          </CardHeader>
          <CardContent className='pt-0'>
            <EmptyState title='Chưa có dữ liệu' description='Tính năng bảng lương sẽ được triển khai trong Phase 5' />
          </CardContent>
          <CardFooter>
            <button className='w-full text-sm text-primary hover:underline font-medium'>Xem tất cả</button>
          </CardFooter>
        </Card>
      </div>
    </div>
  );
}
