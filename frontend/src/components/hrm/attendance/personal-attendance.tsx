'use client';

import { useState, type FormEvent } from 'react';
import { Clock, LogIn, LogOut, Store } from 'lucide-react';
import { apiError } from '@/lib/api';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Pagination } from '@/components/ui/pagination';
import { Skeleton } from '@/components/ui/skeleton';
import { useAttendanceActions, useAttendanceList, useCurrentAttendance, type AttendanceFilters } from '@/hooks/attendance/useAttendance';
import { AttendanceTable, duration, Flags, Status, timestamp } from './attendance-display';

const actions = {
  'check-in': 'Chấm công vào',
  'check-out': 'Chấm công ra',
};

export function PersonalAttendance() {
  const current = useCurrentAttendance();
  const [historyFilters, setHistoryFilters] = useState<AttendanceFilters>({ page: 1 });
  const history = useAttendanceList(historyFilters);
  const { punch } = useAttendanceActions();
  const [confirmation, setConfirmation] = useState<{ id: number; action: keyof typeof actions } | null>(null);
  const [notice, setNotice] = useState('');
  const row = current.data?.attendance;

  function filterHistory(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setHistoryFilters({
      start_date: String(form.get('start_date')),
      end_date: String(form.get('end_date')),
      page: 1,
    });
  }

  function confirm() {
    if (!confirmation || punch.isPending) return;
    punch.mutate(confirmation, {
      onSuccess: ({ data }) => {
        setNotice(data.data.reconciliation_reason === 'approved_leave_overlap'
          ? 'Đã ghi nhận giờ ra. Lượt chấm công cần đối soát vì trùng thời gian nghỉ phép đã duyệt.'
          : actions[confirmation.action] + ' thành công.');
        setConfirmation(null);
      },
    });
  }

  return (
    <div className="space-y-5">
      <PageHeader title="Chấm công cá nhân" description="Xem ca được phân công và ghi nhận giờ vào, giờ ra." />
      {current.isPending && <div role="status" aria-label="Đang tải ca làm"><Skeleton className="h-60" /></div>}
      {current.isError && <p role="alert" className="text-danger">{apiError(current.error)}</p>}
      {notice && <p role="status" className="rounded-md bg-success-subtle px-4 py-2 text-sm text-success-ink">{notice}</p>}
      {current.isSuccess && (row ? (
        <Card>
          <CardHeader>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2 className="text-xl font-semibold">{row.shift.name}</h2>
              <Status row={row} />
            </div>
            <p className="flex items-center gap-2 text-sm text-muted-foreground"><Store className="size-4" />{row.store.name}</p>
          </CardHeader>
          <CardContent className="space-y-4">
            <dl className="grid gap-3 rounded-md border bg-background p-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
              {[
                ['Ca dự kiến', timestamp(row.scheduled_start_at) + ' – ' + timestamp(row.scheduled_end_at)],
                ['Giờ vào thực tế', timestamp(row.check_in_at)],
                ['Giờ ra thực tế', timestamp(row.check_out_at)],
                ['Thời lượng thực tế', duration(row.actual_work_seconds)],
              ].map(([label, value]) => <div key={label}><dt className="text-muted-foreground">{label}</dt><dd className="mt-1 font-medium">{value}</dd></div>)}
            </dl>
            {!!(row.late_minutes || row.early_leave_minutes) && <Flags row={row} />}
            <p className="flex items-center gap-2 text-sm text-muted-foreground">
              <Clock className="size-4 shrink-0" /> Giờ máy chủ tại Việt Nam {timestamp(current.data.server_time)}
            </p>
            {row.status === 'not_checked_in' && current.data.check_in_opens_at && (
              <p className="text-sm text-muted-foreground">Cửa sổ vào ca từ {timestamp(current.data.check_in_opens_at)} đến {timestamp(row.scheduled_end_at)}.</p>
            )}
            {row.status === 'checked_in' && current.data.check_out_closes_at && (
              <p className="text-sm text-muted-foreground">Hạn chấm công ra {timestamp(current.data.check_out_closes_at)}.</p>
            )}
            <div className="grid gap-2 sm:flex sm:flex-wrap">
              {(['check-in', 'check-out'] as const).map((action) => (
                <Button key={action} type="button" className="min-h-11 justify-center gap-2 sm:min-h-9"
                  variant={action === 'check-in' ? 'default' : 'outline'}
                  disabled={punch.isPending || (action === 'check-in' ? !current.data.can_check_in : !current.data.can_check_out)}
                  onClick={() => { punch.reset(); setNotice(''); setConfirmation({ id: row.schedule_id, action }); }}>
                  {action === 'check-in' ? <LogIn className="size-4" /> : <LogOut className="size-4" />}
                  {actions[action]}
                </Button>
              ))}
            </div>
          </CardContent>
        </Card>
      ) : <EmptyState title="Chưa có ca được phân công" description="Ca làm sắp tới sẽ xuất hiện tại đây." />)}
      <section className="space-y-3">
        <h2 className="text-lg font-semibold">Lịch sử chấm công</h2>
        <form onSubmit={filterHistory} onReset={() => setHistoryFilters({ page: 1 })}
          className="grid items-end gap-3 rounded-lg border bg-card p-4 sm:grid-cols-[1fr_1fr_auto]">
          <label className="grid gap-1 text-sm font-medium">Từ ngày
            <Input name="start_date" type="date" required />
          </label>
          <label className="grid gap-1 text-sm font-medium">Đến ngày
            <Input name="end_date" type="date" required />
          </label>
          <div className="flex flex-wrap gap-2">
            <Button type="submit" variant="outline">Lọc lịch sử</Button>
            {historyFilters.start_date && <Button type="reset" variant="ghost">30 ngày gần nhất</Button>}
          </div>
        </form>
        {history.isPending && <div role="status" aria-label="Đang tải lịch sử"><Skeleton className="h-32" /></div>}
        {history.isError && <p role="alert" className="text-danger">{apiError(history.error)}</p>}
        {history.data && (history.data.data.length ? (
          <>
            <div className="hidden sm:block"><AttendanceTable rows={history.data.data} /></div>
            <div className="space-y-3 sm:hidden">
              {history.data.data.map((item) => (
                <article key={item.schedule_id} className="space-y-2 rounded-lg border bg-card p-4 text-sm">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <h3 className="font-semibold">{item.shift.name}</h3><Status row={item} />
                  </div>
                  <p className="text-muted-foreground">{item.store.name}</p>
                  <p>{timestamp(item.scheduled_start_at)} – {timestamp(item.scheduled_end_at)}</p>
                  <p>Vào {timestamp(item.check_in_at)} · Ra {timestamp(item.check_out_at)}</p>
                  <p>Thời lượng {duration(item.actual_work_seconds)}</p>
                  {!!(item.late_minutes || item.early_leave_minutes) && <Flags row={item} />}
                </article>
              ))}
            </div>
            <Pagination currentPage={history.data.meta.current_page} lastPage={history.data.meta.last_page} onPageChange={(page) => setHistoryFilters({ ...historyFilters, page })} />
          </>
        ) : <EmptyState title="Chưa có lịch sử chấm công" description="Lịch sử 30 ngày gần nhất sẽ xuất hiện tại đây." />)}
      </section>
      <Dialog open={confirmation !== null} onOpenChange={(open) => { if (!open && !punch.isPending) setConfirmation(null); }}>
        <DialogContent>
          <DialogTitle>{confirmation ? actions[confirmation.action] : 'Xác nhận chấm công'}</DialogTitle>
          <DialogDescription>Hệ thống sẽ ghi nhận giờ hiện tại của máy chủ.</DialogDescription>
          {punch.isError && <p role="alert" className="text-danger">{apiError(punch.error)}</p>}
          <DialogFooter className="gap-2">
            <Button variant="outline" disabled={punch.isPending} onClick={() => setConfirmation(null)}>Hủy</Button>
            <Button disabled={punch.isPending} onClick={confirm}>{punch.isPending ? 'Đang ghi nhận…' : 'Xác nhận'}</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
