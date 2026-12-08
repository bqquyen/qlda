"use client";

import Link from 'next/link';
import { useQuery } from '@tanstack/react-query';
import { ArrowUpRight, CalendarDays, ClipboardCheck, Clock3, CreditCard, Store, Users } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { ErrorState } from '@/components/ui/error-state';
import { Skeleton } from '@/components/ui/skeleton';
import { StatCard } from '@/components/ui/stat-card';
import { useCurrentAttendance } from '@/hooks/attendance/useAttendance';
import { api, apiError } from '@/lib/api';

const timezone = 'Asia/Ho_Chi_Minh';
const businessDate = new Intl.DateTimeFormat('sv-SE', { timeZone: timezone });
const longDate = new Intl.DateTimeFormat('vi-VN', { timeZone: timezone, dateStyle: 'full' });
const shortDate = (date: string) => date.slice(5).split('-').reverse().join('/');
const payrollStatuses: Record<string, string> = { open: 'Đang mở', closed: 'Đã đóng', locked: 'Đã khóa', confirmed: 'Đã xác nhận', paid: 'Đã thanh toán' };
const requestStatuses: Record<string, string> = {
  pending: 'Chờ xử lý', accepted: 'Đồng nghiệp đã đồng ý', approved: 'Đã duyệt',
  rejected: 'Từ chối', declined: 'Đồng nghiệp từ chối', cancelled: 'Đã hủy',
};

interface DashboardStats {
  role: 'admin' | 'manager' | 'employee';
  name: string;
  store_name: string | null;
  employees?: number;
  stores?: number;
  active?: number;
  inactive?: number;
  schedules: number;
  attendance_completed: number;
  attendance_on_time: number;
  attendance_reconciliation: number;
  attendance_missing_checkout: number;
  leave_pending: number;
  exchange_pending: number;
  upcoming: { id: number; date: string; shift: string; starts_at: string; ends_at: string; overnight: boolean; store: string | null; employee: string | null }[];
  attendance_trend: { date: string; completed: number; on_time: number }[];
  recent_requests: { id: number; kind: 'leave' | 'exchange'; status: string; updated_at: string }[];
  payroll_period?: { name: string; status: string; draft: number; confirmed: number; paid: number } | null;
  latest_payslip?: { name: string; status: string } | null;
}

export default function DashboardPage() {
  const date = businessDate.format(new Date());
  const query = useQuery({
    queryKey: ['dashboard', date],
    queryFn: async () => (await api.get<{ data: DashboardStats }>('/api/dashboard', { params: { date } })).data.data,
  });

  if (query.isPending) return <div role="status" aria-label="Đang tải tổng quan" className="space-y-4"><Skeleton className="h-36" /><Skeleton className="h-48" /></div>;
  if (query.isError) return <ErrorState description={apiError(query.error)} onRetry={() => void query.refetch()} />;
  const data = query.data;
  const management = data.role !== 'employee';
  const warnings = data.attendance_reconciliation + data.attendance_missing_checkout;

  return (
    <div className="space-y-5 lg:space-y-6">
      <header className="flex flex-wrap items-end justify-between gap-4 rounded-xl border border-sidebar-border bg-sidebar p-5 text-sidebar-foreground sm:p-7">
        <div className="min-w-0 space-y-2">
          <p className="flex items-center gap-2 text-sm text-sidebar-muted"><CalendarDays className="size-4 shrink-0 text-primary" aria-hidden />{longDate.format(new Date(date + 'T05:00:00Z'))}</p>
          <h1 className="break-words text-2xl font-semibold tracking-tight sm:text-3xl">{management ? 'Tổng quan vận hành' : `Xin chào, ${data.name}`}</h1>
          {management && <p className="text-sm text-sidebar-muted">{data.store_name ?? 'Tất cả cửa hàng A Choén'}</p>}
        </div>
        <Button asChild><Link href={management ? '/schedules' : '/attendance'}>{management ? 'Xem lịch làm việc' : 'Mở chấm công'}<ArrowUpRight className="size-4" aria-hidden /></Link></Button>
      </header>

      {!management && <CurrentShift />}
      {management && <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard title="Nhân viên" value={data.employees ?? 0} subtitle={`${data.active ?? 0} đang hoạt động`} icon={<Users className="size-4" aria-hidden />} />
        <StatCard title="Cửa hàng" value={data.stores ?? 0} icon={<Store className="size-4" aria-hidden />} />
        <StatCard title="Ca hôm nay" value={data.schedules} subtitle={`${data.attendance_completed} ca hoàn tất`} icon={<CalendarDays className="size-4" aria-hidden />} />
        <StatCard title="Yêu cầu đang xử lý" value={data.leave_pending + data.exchange_pending} icon={<ClipboardCheck className="size-4" aria-hidden />} />
      </div>}

      {warnings > 0 && <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-warning px-4 py-3 text-sm text-warning-foreground">
        <p><span className="font-semibold">Chấm công trong 7 ngày</span> · {data.attendance_reconciliation} ca cần đối soát, {data.attendance_missing_checkout} ca thiếu giờ ra</p>
        <Link className="font-semibold underline underline-offset-4" href="/attendance">Xem chấm công</Link>
      </div>}

      <div className="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <Card className="min-w-0">
          <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2">
            <CardTitle>{management ? 'Lịch làm việc 7 ngày tới' : 'Ca làm của tôi'}</CardTitle>
            <PanelLink href="/schedules">Mở lịch</PanelLink>
          </CardHeader>
          <CardContent>
            {data.upcoming.length === 0 ? <p className="rounded-md border border-dashed p-4 text-sm text-muted-foreground">Chưa có ca được phân công trong 7 ngày tới.</p> :
              <ul className="divide-y divide-border">
                {data.upcoming.map(shift => <li key={shift.id} className="flex items-start gap-3 py-3 first:pt-0 last:pb-0">
                  <span className="min-w-14 rounded-md bg-accent px-2 py-1.5 text-center text-sm font-semibold tabular-nums text-accent-foreground">{shortDate(shift.date)}</span>
                  <div className="min-w-0">
                    <p className="break-words text-sm font-medium">{shift.shift}{shift.employee && <span className="font-normal text-muted-foreground"> · {shift.employee}</span>}</p>
                    <p className="mt-1 text-sm text-muted-foreground">{shift.starts_at}–{shift.ends_at}{shift.overnight ? ' (+1 ngày)' : ''}{shift.store && ` · ${shift.store}`}</p>
                  </div>
                </li>)}
              </ul>}
          </CardContent>
        </Card>
        <AttendanceTrend days={data.attendance_trend} />
      </div>

      <div className="grid min-w-0 gap-4 lg:grid-cols-2">
        <Card className="min-w-0">
          <CardHeader><CardTitle>Yêu cầu gần đây</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <div className="flex flex-wrap gap-2">
              <Button asChild variant="outline" size="sm"><Link href="/leaves">Nghỉ phép <Badge variant="secondary">{data.leave_pending}</Badge></Link></Button>
              <Button asChild variant="outline" size="sm"><Link href="/exchanges">Đổi ca <Badge variant="secondary">{data.exchange_pending}</Badge></Link></Button>
            </div>
            {data.recent_requests.length === 0 ? <p className="text-sm text-muted-foreground">Chưa có yêu cầu nghỉ phép hoặc đổi ca.</p> :
              <ul className="divide-y divide-border text-sm">
                {data.recent_requests.map(item => <li className="flex items-center justify-between gap-3 py-2 last:pb-0" key={item.kind + item.id}>
                  <Link href={item.kind === 'leave' ? '/leaves' : '/exchanges'} className="min-w-0 hover:underline">{item.kind === 'leave' ? 'Nghỉ phép' : 'Đổi ca'} <span className="text-muted-foreground">· {shortDate(businessDate.format(new Date(item.updated_at)))}</span></Link>
                  <Badge variant={item.status === 'approved' ? 'success' : item.status === 'pending' ? 'warning' : 'secondary'}>{requestStatuses[item.status] ?? item.status}</Badge>
                </li>)}
              </ul>}
          </CardContent>
        </Card>
        {data.role === 'manager' ? <Card><CardHeader><CardTitle>Báo cáo vận hành</CardTitle></CardHeader><CardContent className="space-y-3"><p className="text-sm text-muted-foreground">Xem ca làm, chấm công và nghỉ phép tại cửa hàng của bạn.</p><PanelLink href="/reports">Mở báo cáo</PanelLink></CardContent></Card> :
          <Card>
            <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2"><CardTitle>{management ? 'Kỳ lương gần nhất' : 'Bảng lương của tôi'}</CardTitle><PanelLink href="/payroll">Mở bảng lương</PanelLink></CardHeader>
            <CardContent className="space-y-3">
              {data.payroll_period ? <>
                <p className="flex flex-wrap items-center gap-2 text-sm font-medium">{data.payroll_period.name}<Badge variant="secondary">{payrollStatuses[data.payroll_period.status]}</Badge></p>
                <div className="flex flex-wrap gap-2"><Badge variant="warning">{data.payroll_period.draft} nháp</Badge><Badge variant="info">{data.payroll_period.confirmed} đã xác nhận</Badge><Badge variant="success">{data.payroll_period.paid} đã thanh toán</Badge></div>
              </> : data.latest_payslip ?
                <p className="flex flex-wrap items-center gap-2 text-sm font-medium"><CreditCard className="size-4 shrink-0" aria-hidden />{data.latest_payslip.name}<Badge variant="success">{payrollStatuses[data.latest_payslip.status]}</Badge></p>
                : <p className="text-sm text-muted-foreground">{management ? 'Chưa tạo kỳ lương.' : 'Chưa có bảng lương đã xác nhận.'}</p>}
            </CardContent>
          </Card>}
      </div>
    </div>
  );
}

function PanelLink({ href, children }: { href: string; children: string }) {
  return <Link href={href} className="inline-flex shrink-0 items-center gap-1 text-sm font-medium text-brand-ink hover:underline underline-offset-4">{children}<ArrowUpRight className="size-4" aria-hidden /></Link>;
}

function AttendanceTrend({ days }: { days: DashboardStats['attendance_trend'] }) {
  const total = days.reduce((sum, day) => sum + day.completed, 0);
  const punctual = days.reduce((sum, day) => sum + day.on_time, 0);
  const max = Math.max(1, ...days.map(day => day.completed));
  return <Card className="min-w-0">
    <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2"><CardTitle>Chấm công 7 ngày qua</CardTitle><PanelLink href="/attendance">Xem chi tiết</PanelLink></CardHeader>
    <CardContent>
      <p className="text-sm text-muted-foreground"><span className="font-semibold text-foreground">{total}</span> ca hoàn tất · <span className="font-semibold text-foreground">{punctual}</span> vào đúng giờ</p>
      {total === 0 ? <p className="mt-4 rounded-md border border-dashed p-4 text-sm text-muted-foreground">Chưa có ca chấm công hoàn tất trong khoảng thời gian này.</p> :
        <ul className="mt-4 grid grid-cols-7 gap-2" aria-label="Số ca hoàn tất theo ngày">
          {days.map(day => <li key={day.date} className="min-w-0 text-center text-xs">
            <span className="sr-only">{shortDate(day.date)}: {day.completed} ca, {day.on_time} vào đúng giờ</span>
            <div aria-hidden className="flex h-20 items-end justify-center rounded-sm bg-muted">
              <div className="w-full rounded-t-sm bg-primary" style={{ height: `${day.completed / max * 100}%` }} />
            </div>
            <span aria-hidden className="mt-1 block tabular-nums text-muted-foreground">{shortDate(day.date)}</span>
          </li>)}
        </ul>}
    </CardContent>
  </Card>;
}

function CurrentShift() {
  const current = useCurrentAttendance();
  const shift = current.data?.attendance;
  const action = current.data?.can_check_out ? 'Chấm công ra' : current.data?.can_check_in ? 'Chấm công vào' : 'Xem chấm công';
  return <Card className="border-brand-ink/25">
    <CardContent className="flex flex-wrap items-center gap-3 py-4 sm:gap-4">
      <span className="rounded-md bg-accent p-2.5 text-accent-foreground"><Clock3 className="size-5" aria-hidden /></span>
      <div className="min-w-0 flex-1">
        <h2 className="break-words font-semibold">{shift?.shift.name ?? 'Ca chấm công'}</h2>
        {current.isPending && <p role="status" className="text-sm text-muted-foreground">Đang tải ca làm…</p>}
        {current.isError && <p role="alert" className="text-sm text-danger">{apiError(current.error)}</p>}
        {current.isSuccess && <p className="text-sm text-muted-foreground">{shift ? `${shortDate(shift.work_date)} · ${shift.store.name ?? 'Ca làm được phân công'}` : 'Chưa có ca được phân công.'}</p>}
      </div>
      <Button asChild variant="outline"><Link href="/attendance">{action}</Link></Button>
    </CardContent>
  </Card>;
}
