'use client';

import { useState, type FormEvent } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Bar, BarChart, CartesianGrid, Legend, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { api, apiError } from '@/lib/api';

type Report = {
  employees: number; active_employees: number;
  leaves: Record<string, number>;
  payroll: { confirmed: string; paid: string } | null;
  series: { date: string; scheduled: number; completed: number; on_time: number }[];
};
const money = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' });
const tooltipStyle = { background: 'var(--card)', color: 'var(--card-foreground)', borderColor: 'var(--border)' };
const shortDate = (day: string) => day.slice(5).split('-').reverse().join('/');

export default function ReportsPage() {
  const today = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Ho_Chi_Minh' }).format(new Date());
  const [range, setRange] = useState({ start_date: `${today.slice(0, 7)}-01`, end_date: today });
  const report = useQuery({
    queryKey: ['reports', range],
    queryFn: async () => (await api.get<{ data: Report }>('/api/reports/stats', { params: range })).data.data,
  });
  const data = report.data;
  const payrollTotals = data?.payroll && [
    { status: 'Đã xác nhận', amount: Number(data.payroll.confirmed) },
    { status: 'Đã thanh toán', amount: Number(data.payroll.paid) },
  ];

  function applyRange(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setRange({ start_date: String(form.get('start_date')), end_date: String(form.get('end_date')) });
  }

  return <div className="space-y-6">
    <PageHeader title="Báo cáo và thống kê" />
    <form className="flex flex-wrap items-end gap-3" onSubmit={applyRange}>
      <label>Từ ngày <Input type="date" name="start_date" defaultValue={range.start_date} required /></label>
      <label>Đến ngày <Input type="date" name="end_date" defaultValue={range.end_date} required /></label>
      <Button>Lọc báo cáo</Button>
    </form>
    {report.isPending && <p role="status">Đang tải báo cáo…</p>}
    {report.isError && <p role="alert">{apiError(report.error)}</p>}
    {data && <>
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <Card><CardHeader><CardTitle>Nhân sự hiện tại</CardTitle></CardHeader><CardContent>
          <p>{data.employees} nhân viên</p><p>{data.active_employees} đang hoạt động</p>
        </CardContent></Card>
        <Card><CardHeader><CardTitle>Yêu cầu nghỉ phép trong khoảng lọc</CardTitle></CardHeader><CardContent>
          <p>{data.leaves.approved ?? 0} đã duyệt</p><p>{data.leaves.pending ?? 0} đang chờ</p>
          <p>{data.leaves.rejected ?? 0} từ chối · {data.leaves.cancelled ?? 0} đã hủy</p>
        </CardContent></Card>
        {data.payroll && <Card><CardHeader><CardTitle>Lương của các kỳ giao với khoảng lọc</CardTitle></CardHeader><CardContent>
          <p>Đã xác nhận: {money.format(BigInt(data.payroll.confirmed))}</p>
          <p>Đã thanh toán: {money.format(BigInt(data.payroll.paid))}</p>
        </CardContent></Card>}
      </div>
      <Card>
        <CardHeader><CardTitle>Ca làm và chấm công theo ngày</CardTitle></CardHeader>
        <CardContent>
          <p className="mb-4 text-sm text-muted-foreground">
            {data.series.reduce((sum, day) => sum + day.scheduled, 0)} ca đã xếp ·{' '}
            {data.series.reduce((sum, day) => sum + day.completed, 0)} ca hoàn tất ·{' '}
            {data.series.reduce((sum, day) => sum + day.on_time, 0)} ca hoàn tất và vào đúng giờ
          </p>
          <div className="h-72 min-w-0">
            <ResponsiveContainer width="100%" height="100%">
              <LineChart data={data.series} accessibilityLayer margin={{ top: 8, right: 16, left: -20, bottom: 0 }}>
                <CartesianGrid stroke="var(--border)" strokeDasharray="4 4" />
                <XAxis dataKey="date" tickFormatter={shortDate} minTickGap={20} />
                <YAxis allowDecimals={false} />
                <Tooltip labelFormatter={(label) => shortDate(String(label))}
                  contentStyle={tooltipStyle} />
                <Legend />
                <Line isAnimationActive={false} dataKey="scheduled" name="Ca đã xếp" stroke="var(--brand-ink)" strokeWidth={2} />
                <Line isAnimationActive={false} dataKey="completed" name="Ca hoàn tất" stroke="var(--muted-foreground)" strokeDasharray="5 3" strokeWidth={2} />
                <Line isAnimationActive={false} dataKey="on_time" name="Vào đúng giờ" stroke="var(--primary)" strokeDasharray="2 3" strokeWidth={2} />
              </LineChart>
            </ResponsiveContainer>
          </div>
        </CardContent>
      </Card>
      {payrollTotals && <Card>
        <CardHeader><CardTitle>Lương theo trạng thái</CardTitle></CardHeader>
        <CardContent>
          <div className="h-64 min-w-0">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={payrollTotals} accessibilityLayer margin={{ top: 8, right: 16, left: 12, bottom: 0 }}>
                <CartesianGrid vertical={false} stroke="var(--border)" strokeDasharray="4 4" />
                <XAxis dataKey="status" />
                <YAxis width={80} tickFormatter={(value) => new Intl.NumberFormat('vi-VN', { notation: 'compact' }).format(value)} />
                <Tooltip contentStyle={tooltipStyle} formatter={(value) => money.format(Number(value))} />
                <Bar isAnimationActive={false} dataKey="amount" name="Tổng lương" fill="var(--brand-ink)" />
              </BarChart>
            </ResponsiveContainer>
          </div>
        </CardContent>
      </Card>}
    </>}
  </div>;
}
