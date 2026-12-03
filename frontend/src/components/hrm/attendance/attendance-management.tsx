'use client';

import { useRef, useState, type FormEvent } from 'react';
import { isAxiosError } from 'axios';
import { apiError } from '@/lib/api';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { PageHeader } from '@/components/ui/page-header';
import { Skeleton } from '@/components/ui/skeleton';
import {
  useAttendanceActions, useAttendanceDetail, useAttendanceList, useAttendanceStores,
  type Attendance, type AttendanceFilters, type AttendanceStatus,
} from '@/hooks/attendance/useAttendance';
import { AttendanceTable, Status, selectClass, statusLabels, timestamp } from './attendance-display';

const localDate = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Ho_Chi_Minh', year: 'numeric', month: '2-digit', day: '2-digit' });

function dateRange() {
  const today = localDate.format(new Date());
  const start = new Date(today + 'T00:00:00Z');
  start.setUTCDate(start.getUTCDate() - 29);
  return { start_date: start.toISOString().slice(0, 10), end_date: today };
}

export function AttendanceManagement() {
  const [filters, setFilters] = useState<AttendanceFilters>(() => ({ ...dateRange(), page: 1 }));
  const [selected, setSelected] = useState<number | null>(null);
  const [feedback, setFeedback] = useState('');
  const trigger = useRef<HTMLElement | null>(null);
  const query = useAttendanceList(filters);
  const stores = useAttendanceStores();
  const { data } = query;

  function apply(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setFeedback('');
    setFilters({
      start_date: String(form.get('start_date')),
      end_date: String(form.get('end_date')),
      store_id: String(form.get('store_id')) || undefined,
      search: String(form.get('search')).trim() || undefined,
      status: (String(form.get('status')) || undefined) as AttendanceStatus | undefined,
      page: 1,
    });
  }

  return (
    <div className="space-y-5">
      <PageHeader title="Quản lý chấm công" description="Theo dõi giờ vào, giờ ra và rà soát các ca thiếu dữ liệu." />
      <form onSubmit={apply} className="grid items-end gap-3 rounded-lg border bg-card p-4 sm:grid-cols-2 xl:grid-cols-6">
        <label className="grid gap-1 text-sm font-medium">Từ ngày
          <Input type="date" name="start_date" defaultValue={filters.start_date} required />
        </label>
        <label className="grid gap-1 text-sm font-medium">Đến ngày
          <Input type="date" name="end_date" defaultValue={filters.end_date} required />
        </label>
        <label className="grid gap-1 text-sm font-medium">Cửa hàng
          <select name="store_id" className={selectClass} disabled={stores.isPending || stores.isError}>
            <option value="">Tất cả cửa hàng</option>
            {stores.data?.map((store) => <option key={store.id} value={store.id}>{store.name}</option>)}
          </select>
        </label>
        <label className="grid gap-1 text-sm font-medium">Nhân viên
          <Input name="search" placeholder="Họ tên hoặc mã" maxLength={100} />
        </label>
        <label className="grid gap-1 text-sm font-medium">Trạng thái
          <select name="status" className={selectClass}>
            <option value="">Tất cả trạng thái</option>
            {Object.entries(statusLabels).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
          </select>
        </label>
        <Button type="submit">Lọc kết quả</Button>
      </form>
      {stores.isError && <p role="alert" className="text-sm text-danger">Không tải được bộ lọc cửa hàng.</p>}
      {feedback && <p role="status" className="rounded-md bg-success-subtle px-4 py-2 text-sm text-success-ink">{feedback}</p>}
      {query.isPending && <div role="status" aria-label="Đang tải chấm công"><Skeleton className="h-52" /></div>}
      {query.isError && <p role="alert" className="text-danger">{apiError(query.error)}</p>}
      {data && (data.data.length ? (
        <>
          <p className="text-sm text-muted-foreground">{data.meta.total} ca làm</p>
          <AttendanceTable rows={data.data} onReview={(id) => {
            trigger.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            setSelected(id);
          }} />
          <Pagination currentPage={data.meta.current_page} lastPage={data.meta.last_page} onPageChange={(page) => setFilters({ ...filters, page })} />
        </>
      ) : <EmptyState title="Không tìm thấy ca làm" description="Thử đổi ngày hoặc bộ lọc chấm công." />)}
      <Dialog open={selected !== null} onOpenChange={(open) => { if (!open) setSelected(null); }}>
        <DialogContent onCloseAutoFocus={(event) => {
          if (trigger.current?.isConnected) {
            event.preventDefault();
            trigger.current.focus();
          }
        }}>
          <DialogTitle>Chi tiết chấm công</DialogTitle>
          <DialogDescription>Múi giờ Việt Nam (UTC+7).</DialogDescription>
          {selected !== null && <AttendanceDetail id={selected} onSaved={() => {
            setSelected(null);
            setFeedback('Đã lưu điều chỉnh chấm công.');
          }} />}
        </DialogContent>
      </Dialog>
    </div>
  );
}

const localInput = new Intl.DateTimeFormat('sv-SE', {
  timeZone: 'Asia/Ho_Chi_Minh', year: 'numeric', month: '2-digit', day: '2-digit',
  hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23',
});

function inputTimestamp(value: string | null) {
  return value ? localInput.format(new Date(value)).replace(' ', 'T') : '';
}

function apiTimestamp(value: string) {
  return (value.length === 16 ? value + ':00' : value) + '+07:00';
}

function AttendanceDetail({ id, onSaved }: { id: number; onSaved: () => void }) {
  const query = useAttendanceDetail(id);
  const [conflict, setConflict] = useState(false);
  if (query.isPending) return <p role="status">Đang tải chi tiết…</p>;
  if (query.isError) return <p role="alert" className="text-danger">{apiError(query.error)}</p>;
  const { attendance: row, can_correct } = query.data;

  return (
    <div className="space-y-4">
      <div className="space-y-1 text-sm">
        <p className="font-semibold">{row.employee.name} · {row.shift.name}</p>
        <p className="text-muted-foreground">{row.store.name}</p>
        <p>{timestamp(row.scheduled_start_at)} – {timestamp(row.scheduled_end_at)}</p>
        <Status status={row.status} />
      </div>
      {conflict && <p role="alert" className="text-sm text-danger">
        Dữ liệu đã thay đổi. Hãy kiểm tra lại nhân viên, ca và giờ thực tế trước khi lưu.
      </p>}
      {can_correct ? <CorrectionForm key={row.schedule_version + ':' + row.revision} row={row} onSaved={onSaved}
        onConflict={() => setConflict(true)} reload={() => query.refetch()} /> : (
        <p className="text-sm text-muted-foreground">Ca này chưa thể điều chỉnh.</p>
      )}
    </div>
  );
}

function CorrectionForm({ row, onSaved, onConflict, reload }: {
  row: Attendance; onSaved: () => void; onConflict: () => void; reload: () => void;
}) {
  const { correct } = useAttendanceActions();
  const [stale, setStale] = useState(false);
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (stale) return;
    const form = new FormData(event.currentTarget);
    const originalIn = String(form.get('check_in_at'));
    const originalOut = String(form.get('check_out_at'));
    await correct.mutateAsync({
      id: row.schedule_id,
      data: {
        check_in_at: apiTimestamp(originalIn),
        check_out_at: originalOut ? apiTimestamp(originalOut) : null,
        reason: String(form.get('reason')).trim(),
        revision: row.revision,
        schedule_version: row.schedule_version,
      },
    }).then(onSaved, async (error: unknown) => {
      if (isAxiosError(error) && error.response?.status === 409) {
        setStale(true);
        onConflict();
        await reload();
      }
    });
  }

  return (
    <form onSubmit={submit} className="grid gap-3 border-t pt-4">
      <label className="grid gap-1 text-sm font-medium">Giờ vào thực tế
        <Input type="datetime-local" name="check_in_at" defaultValue={inputTimestamp(row.check_in_at)} step={1} required />
      </label>
      <label className="grid gap-1 text-sm font-medium">Giờ ra thực tế
        <Input type="datetime-local" name="check_out_at" defaultValue={inputTimestamp(row.check_out_at)} step={1} />
        <span className="text-xs font-normal text-muted-foreground">Để trống nếu chưa xác minh được giờ ra.</span>
      </label>
      <label className="grid gap-1 text-sm font-medium">Lý do điều chỉnh
        <textarea name="reason" required maxLength={500} rows={3}
          className="rounded-md border border-input bg-background p-2 text-sm focus-visible:outline-ring" />
      </label>
      {correct.isError && (
        <div className="space-y-1">
          <p role="alert" className="text-sm text-danger">{apiError(correct.error)}</p>
          <Button type="button" size="sm" variant="outline" onClick={reload}>Tải lại dữ liệu</Button>
        </div>
      )}
      <Button type="submit" className="justify-self-start" disabled={correct.isPending || stale}>{correct.isPending ? 'Đang lưu…' : 'Lưu điều chỉnh'}</Button>
    </form>
  );
}
