"use client";

import * as React from 'react';
import { StatCard } from '@/components/ui/stat-card';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/ui/empty-state';
import { Users, Store, Clock, FileCheck } from 'lucide-react';

interface StatItem {
  title: string;
  value: string | number;
  subtitle?: string;
  icon: React.ReactNode;
  color: string;
}

export default function DashboardPage() {
  const [stats, setStats] = React.useState<StatItem[]>([]);
  const [isLoading, setIsLoading] = React.useState(true);

  React.useEffect(() => {
    const loadStats = async () => {
      try {
        setStats([
          {
            title: 'Tổng số nhân viên',
            value: '0',
            subtitle: 'Chưa có dữ liệu',
            icon: <Users className='h-5 w-5' />,
            color: 'text-primary',
          },
          {
            title: 'Tổng số cửa hàng',
            value: '0',
            subtitle: 'Chưa có dữ liệu',
            icon: <Store className='h-5 w-5' />,
            color: 'text-primary',
          },
          {
            title: 'Nhân viên đang làm việc',
            value: '0',
            subtitle: 'Chưa có dữ liệu',
            icon: <Clock className='h-5 w-5' />,
            color: 'text-primary',
          },
          {
            title: 'Nhân viên nghỉ việc',
            value: '0',
            subtitle: 'Chưa có dữ liệu',
            icon: <FileCheck className='h-5 w-5' />,
            color: 'text-primary',
          },
        ]);
      } catch {
        // Keep empty state
      } finally {
        setIsLoading(false);
      }
    };
    loadStats();
  }, []);

  if (isLoading) {
    return (
      <div className='flex flex-col items-center justify-center py-12'>
        <div className='h-8 w-8 rounded-full bg-primary animate-pulse' />
        <p className='mt-2 text-sm text-muted-foreground'>Đang tải...</p>
      </div>
    );
  }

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
        {stats.map((stat) => (
          <StatCard key={stat.title} {...stat} />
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
            <EmptyState title='Chưa có dữ liệu' description='Tính năng lịch làm việc sẽ được triển khai trong Phase 4' />
          </CardContent>
          <CardFooter>
            <button className='w-full text-sm text-primary hover:underline font-medium'>Xem tất cả</button>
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
