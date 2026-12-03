'use client';

import { useState, type FormEvent } from 'react';
import { isAxiosError } from 'axios';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { api, apiError } from '@/lib/api';
import { useProfile } from '@/hooks/profile/useProfile';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Pagination } from '@/components/ui/pagination';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

const leaveTypes: Record<string, string> = { annual: 'Nghỉ năm', sick: 'Nghỉ ốm', personal: 'Việc riêng', unpaid: 'Không lương', other: 'Khác' };
const statuses: Record<string, string> = {
  pending: 'Đang chờ', accepted: 'Đồng nghiệp đã đồng ý', approved: 'Đã duyệt',
  rejected: 'Từ chối duyệt', declined: 'Đồng nghiệp từ chối', cancelled: 'Đã hủy',
};
const actions: Record<string, string> = { approve: 'Duyệt yêu cầu', reject: 'Từ chối duyệt', accept: 'Đồng ý đổi ca', decline: 'Từ chối đổi ca', cancel: 'Hủy yêu cầu' };
const select = 'h-10 w-full min-w-0 rounded-md border border-input bg-background px-3 text-sm';
const textarea = 'w-full rounded-md border border-input bg-background p-3 text-sm focus-visible:outline-ring';

type Person = { id: number; name: string; code: string };
type Schedule = { id: number; employee_id: number; shift_name: string; work_date: string; start_time: string; end_time: string; status: string };
type Entry = {
  id: number; status: string; reason: string; decision_reason: string | null; reviewer: string | null;
  store_name: string | null; decided_at: string | null; employee?: Person; from_employee?: Person; to_employee?: Person;
  leave_type?: string; start_date?: string; end_date?: string; total_days?: number; direction?: string;
};
type Detail = {
  request: Entry; version: string; preview: Schedule[]; schedule_history: { before?: Schedule[]; after?: Schedule[] };
  can_review: boolean; can_cancel: boolean; can_respond: boolean; requires_admin: boolean;
  audit: { status: string; reason: string | null; actor: string | null; at: string }[];
};
type Slot = Schedule & { employee_name: string; employee_code: string };
const localTime = new Intl.DateTimeFormat('vi-VN', { dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Ho_Chi_Minh' });
const dateLabel = (day?: string) => day?.split('-').reverse().join('/') ?? '—';

function Status({ status }: { status: string }) {
  return <Badge variant={status === 'approved' ? 'success' : status === 'pending' || status === 'accepted' ? 'warning' : 'secondary'}>{statuses[status] ?? '—'}</Badge>;
}

export function WorkforcePage({ leave }: { leave: boolean }) {
  const profile = useProfile();
  if (profile.isPending) return <Skeleton className="h-52" />;
  if (profile.isError) return <p role="alert" className="text-danger">{apiError(profile.error)}</p>;
  return <Requests leave={leave} employee={profile.data.data.role.slug === 'employee'} />;
}

function Requests({ leave, employee }: { leave: boolean; employee: boolean }) {
  const path = leave ? '/api/leave-requests' : '/api/shift-exchange-requests';
  const [filters, setFilters] = useState<{ page: number } & Record<string, string | number>>({ page: 1 });
  const [selected, setSelected] = useState<number>();
  const [create, setCreate] = useState(false);
  const [notice, setNotice] = useState('');
  const query = useQuery({
    queryKey: ['workforce', path, filters],
    queryFn: async () => (await api.get<{ data: Entry[]; meta: { current_page: number; last_page: number } }>(path, { params: filters })).data,
  });
  const stores = useQuery({
    queryKey: ['workforce', path, 'stores'], enabled: !employee,
    queryFn: async () => (await api.get<{ data: { id: number; name: string }[] }>(path + '/stores')).data.data,
  });
  function apply(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = Object.fromEntries([...new FormData(event.currentTarget)].filter(([, value]) => value !== '').map(([key, value]) => [key, String(value)]));
    setFilters({ ...values, page: 1 });
  }

  return (
    <div className="space-y-5">
      <PageHeader title={leave ? employee ? 'Nghỉ phép cá nhân' : 'Quản lý nghỉ phép' : employee ? 'Yêu cầu đổi ca' : 'Quản lý đổi ca'} />
      {employee && <Button onClick={() => setCreate(true)}>{leave ? 'Tạo yêu cầu nghỉ phép' : 'Tạo yêu cầu đổi ca'}</Button>}
      {notice && <p role="status" className="rounded-md bg-success-subtle p-3 text-sm text-success-ink">{notice}</p>}
      <form onSubmit={apply} className="grid items-end gap-3 rounded-lg border bg-card p-4 sm:grid-cols-3 xl:grid-cols-4">
        <label className="grid gap-1 text-sm">Từ ngày<Input type="date" name="start_date" /></label>
        <label className="grid gap-1 text-sm">Đến ngày<Input type="date" name="end_date" /></label>
        <label className="grid gap-1 text-sm">Trạng thái<select className={select} name="status"><option value="">Tất cả trạng thái</option>
          {Object.entries(statuses).filter(([key]) => !leave || !['accepted','declined'].includes(key)).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select></label>
        {leave && <label className="grid gap-1 text-sm">Loại nghỉ<select className={select} name="leave_type"><option value="">Tất cả loại nghỉ</option>
          {Object.entries(leaveTypes).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select></label>}
        {!employee && <>
          <label className="grid gap-1 text-sm">Cửa hàng<select className={select} name="store_id"><option value="">Tất cả cửa hàng</option>
            {stores.data?.map(store => <option key={store.id} value={store.id}>{store.name}</option>)}
          </select></label>
          <label className="grid gap-1 text-sm">Nhân viên<Input name="search" placeholder="Họ tên hoặc mã" /></label>
        </>}
        {employee && !leave && <label className="grid gap-1 text-sm">Hướng yêu cầu<select className={select} name="direction">
          <option value="">Tất cả yêu cầu</option><option value="incoming">Đến</option><option value="outgoing">Đi</option>
        </select></label>}
        <Button type="submit">Lọc kết quả</Button>
      </form>
      {stores.isError && <p role="alert" className="text-danger">{apiError(stores.error)}</p>}
      {query.isPending && <Skeleton className="h-52" />}
      {query.isError && <p role="alert" className="text-danger">{apiError(query.error)}</p>}
      {query.data && (query.data.data.length ? <>
        <div className="overflow-x-auto rounded-lg border bg-card" role="region" aria-label="Danh sách yêu cầu" tabIndex={0}>
          <Table className="min-w-[38rem]">
            <TableHeader><TableRow><TableHead>Yêu cầu</TableHead><TableHead>Cửa hàng</TableHead><TableHead>Trạng thái</TableHead><TableHead>Thao tác</TableHead></TableRow></TableHeader>
            <TableBody>{query.data.data.map(row => <TableRow key={row.id}>
              <TableCell>
                <div className="font-medium">{leave ? leaveTypes[row.leave_type ?? ''] : `${row.from_employee?.name ?? '—'} → ${row.to_employee?.name ?? '—'}`}</div>
                <div className="text-xs text-muted-foreground">{leave ? `${row.employee?.name ?? '—'} · ${dateLabel(row.start_date)} – ${dateLabel(row.end_date)}`
                  : employee ? row.direction === 'incoming' ? 'Yêu cầu đến' : 'Yêu cầu đi' : row.reason}</div>
              </TableCell>
              <TableCell>{row.store_name ?? '—'}</TableCell><TableCell><Status status={row.status} /></TableCell>
              <TableCell><Button size="sm" variant="outline" onClick={() => { setNotice(''); setSelected(row.id); }}>Xem chi tiết</Button></TableCell>
            </TableRow>)}</TableBody>
          </Table>
        </div>
        <Pagination currentPage={query.data.meta.current_page} lastPage={query.data.meta.last_page} onPageChange={page => setFilters({ ...filters, page })} />
      </> : <EmptyState title="Không có yêu cầu" description="Thử thay đổi bộ lọc." />)}
      <Dialog open={create} onOpenChange={setCreate}>
        <DialogContent>
          <DialogTitle>{leave ? 'Tạo yêu cầu nghỉ phép' : 'Tạo yêu cầu đổi ca'}</DialogTitle>
          <DialogDescription>{leave ? 'Chọn ngày nghỉ và nhập lý do để gửi duyệt.' : 'Chọn ca của bạn và ca của đồng nghiệp cùng cửa hàng.'}</DialogDescription>
          {create && <CreateForm path={path} leave={leave} saved={() => { setCreate(false); setNotice('Đã gửi yêu cầu.'); }} />}
        </DialogContent>
      </Dialog>
      <Dialog open={selected !== undefined} onOpenChange={open => { if (!open) setSelected(undefined); }}>
        <DialogContent className="max-w-2xl">
          <DialogTitle>Chi tiết yêu cầu</DialogTitle>
          <DialogDescription>Xem lịch làm việc liên quan và lịch sử xử lý.</DialogDescription>
          {selected !== undefined && <RequestDetail path={path} id={selected} saved={() => setNotice('Đã cập nhật yêu cầu.')} />}
        </DialogContent>
      </Dialog>
    </div>
  );
}

async function refresh(client: ReturnType<typeof useQueryClient>) {
  await Promise.all([
    ...['schedules', 'dashboard', 'attendance'].map(key => client.invalidateQueries({ queryKey: [key] })),
    client.invalidateQueries({ queryKey: ['workforce'], predicate: query => query.queryKey[2] !== 'options' }),
    client.invalidateQueries({ queryKey: ['workforce', '/api/shift-exchange-requests', 'options'], refetchType: 'none' }),
  ]);
}

const reasonSchema = z.object({ reason: z.string().trim().min(1, 'Vui lòng nhập lý do.').max(500, 'Lý do tối đa 500 ký tự.') });

function CreateForm({ path, leave, saved }: { path: string; leave: boolean; saved: () => void }) {
  const client = useQueryClient();
  const [candidatePage, setCandidatePage] = useState(1);
  const [source, setSource] = useState('');
  const form = useForm<z.infer<typeof reasonSchema>>({ resolver: zodResolver(reasonSchema) });
  const options = useQuery({
    queryKey: ['workforce', path, 'options', candidatePage, source], enabled: !leave,
    placeholderData: (previous) => previous,
    retry: (count, error) => !(isAxiosError(error) && error.response?.status === 422) && count < 2,
    queryFn: async () => (await api.get<{ data: { personal: Slot[]; candidates: Slot[]; page: number; last_page: number } }>(path + '/options', { params: { page: candidatePage, source_schedule_id: source || undefined } })).data.data,
  });
  const create = useMutation({ mutationFn: (data: Record<string, string>) => api.post(path, data), onSuccess: async () => { await refresh(client); saved(); } });
  const available = leave || !!(source && !options.isPlaceholderData && options.data?.candidates.length);
  const slotLabel = (slot: Slot) => `${dateLabel(slot.work_date)} · ${slot.shift_name} · ${slot.start_time.slice(0,5)}–${slot.end_time.slice(0,5)}`;

  function submit(event: FormEvent<HTMLFormElement>) {
    const fields = Object.fromEntries([...new FormData(event.currentTarget)].map(([key, value]) => [key, String(value)]));
    void form.handleSubmit(({ reason }) => create.mutate({ ...fields, reason }))(event);
  }
  return (
    <form onSubmit={submit} className="grid gap-3">
      {leave ? <>
        <label className="grid gap-1 text-sm">Loại nghỉ<select className={select} name="leave_type" required>{Object.entries(leaveTypes).map(([key,label]) => <option key={key} value={key}>{label}</option>)}</select></label>
        <div className="grid gap-3 sm:grid-cols-2">
          <label className="grid gap-1 text-sm">Từ ngày<Input type="date" name="start_date" required /></label>
          <label className="grid gap-1 text-sm">Đến ngày<Input type="date" name="end_date" required /></label>
        </div>
      </> : <>
        <label className="grid gap-1 text-sm">Ca của bạn<select className={select} name="work_schedule_id" value={source} onChange={event => { setSource(event.target.value); setCandidatePage(1); }} required>
          <option value="">Chọn ca làm</option>{options.data?.personal.map(slot => <option value={slot.id} key={slot.id}>{slotLabel(slot)}</option>)}
        </select></label>
        <label className="grid gap-1 text-sm">Ca của đồng nghiệp<select className={select} key={source + candidatePage} name="target_schedule_id" required disabled={!source || options.isPlaceholderData}>
          <option value="">Chọn đồng nghiệp và ca</option>{source && !options.isPlaceholderData && options.data?.candidates.map(slot => <option value={slot.id} key={slot.id}>{slot.employee_name} ({slot.employee_code}) · {slotLabel(slot)}</option>)}
        </select></label>
        {options.data && options.data.last_page > 1 && <Pagination currentPage={candidatePage} lastPage={options.data.last_page} onPageChange={setCandidatePage} />}
        {options.isPending && <p role="status">Đang tải lịch…</p>}
        {options.isSuccess && source && !options.isPlaceholderData && !available && <p>Trang này không có ca phù hợp để đổi.</p>}
      </>}
      <label className="grid gap-1 text-sm">Lý do<textarea className={textarea} rows={3} {...form.register('reason')} /></label>
      {form.formState.errors.reason && <p role="alert" className="text-danger">{form.formState.errors.reason.message}</p>}
      {(create.isError || options.isError) && <p role="alert" className="text-danger">{apiError(create.error ?? options.error)}</p>}
      <Button type="submit" disabled={create.isPending || !available}>{create.isPending ? 'Đang gửi…' : 'Gửi yêu cầu'}</Button>
    </form>
  );
}

function ScheduleList({ title, items, row }: { title: string; items: Schedule[]; row: Entry }) {
  if (!items.length) return null;
  return (
    <div>
      <h3 className="mb-2 text-sm font-semibold">{title}</h3>
      <div className="grid gap-2 sm:grid-cols-2">
        {items.map(item => <div key={item.id} className="rounded-md border bg-background p-3 text-sm">
          <p className="font-medium">{[row.employee,row.from_employee,row.to_employee].find(person => person?.id === item.employee_id)?.name} · {item.shift_name}</p>
          <p>{dateLabel(item.work_date)} · {item.start_time.slice(0,5)}–{item.end_time.slice(0,5)}</p>
          {item.status === 'cancelled' && <p className="mt-1 text-muted-foreground">Lịch đã hủy</p>}
        </div>)}
      </div>
    </div>
  );
}

function RequestDetail({ path, id, saved }: { path: string; id: number; saved: () => void }) {
  const query = useQuery({ queryKey: ['workforce',path,id], queryFn: async () => (await api.get<{ data: Detail }>(path+'/'+id)).data.data });
  const [conflict, setConflict] = useState(false);
  if (query.isPending) return <Skeleton className="h-32" />;
  if (query.isError) return <p role="alert" className="text-danger">{apiError(query.error)}</p>;
  const detail = query.data;
  const row = detail.request;
  const allowed = [...(detail.can_review ? ['approve','reject'] : []), ...(detail.can_respond ? ['accept','decline'] : []), ...(detail.can_cancel ? ['cancel'] : [])];
  return (
    <div className="space-y-4">
      <div className="space-y-2 text-sm">
        <Status status={row.status} />
        <p>{row.reason}</p>
        {row.total_days && <p>{row.total_days} ngày · {dateLabel(row.start_date)} – {dateLabel(row.end_date)}</p>}
        {row.decided_at && <p>{row.reviewer ?? '—'} · {localTime.format(new Date(row.decided_at))} · {row.decision_reason ?? '—'}</p>}
      </div>
      <ScheduleList title="Lịch liên quan" items={detail.preview.length ? detail.preview : detail.schedule_history.before ?? []} row={row} />
      <ScheduleList title="Lịch sau khi duyệt" items={detail.schedule_history.after ?? []} row={row} />
      {detail.requires_admin && <p className="text-sm text-muted-foreground">Yêu cầu cần quản trị viên xử lý.</p>}
      {!!detail.audit.length && <div className="space-y-1 border-t pt-3 text-sm">
        <h3 className="font-semibold">Lịch sử xử lý</h3>
        {detail.audit.map((event,index) => <p key={index}>{localTime.format(new Date(event.at))} · {event.actor ?? '—'} · {statuses[event.status]}{event.reason && ` · ${event.reason}`}</p>)}
      </div>}
      {conflict && <p role="alert" className="text-danger">Dữ liệu đã thay đổi. Kiểm tra lại lịch và quyết định trước khi gửi.</p>}
      {!!allowed.length && <DecisionForm key={detail.version} allowed={allowed} path={path} id={id}
        version={detail.version} done={saved} conflict={() => { setConflict(true); void query.refetch(); }} />}
    </div>
  );
}

function DecisionForm({ allowed, path, id, version, done, conflict }: {
  allowed: string[]; path: string; id: number; version: string; done: () => void; conflict: () => void;
}) {
  const [action, setAction] = useState('');
  const [stale, setStale] = useState(false);
  const client = useQueryClient();
  const mutation = useMutation({
    mutationFn: (reason: string) => api.patch(path + '/' + id + '/decision', { action, version, reason: reason.trim() || null }),
    onSuccess: async () => { await refresh(client); done(); },
    onError: error => {
      if (isAxiosError(error) && error.response?.status === 409) {
        setStale(true);
        conflict();
      }
    },
  });
  return (
    <form className="grid gap-2 border-t pt-3" onSubmit={event => {
      event.preventDefault();
      if (!stale) mutation.mutate(String(new FormData(event.currentTarget).get('reason')));
    }}>
      <label className="grid gap-1 text-sm">Quyết định<select value={action} onChange={event => setAction(event.target.value)} className={select} required>
        <option value="">Chọn thao tác</option>{allowed.map(value => <option key={value} value={value}>{actions[value]}</option>)}
      </select></label>
      <label className="grid gap-1 text-sm">Lý do<textarea name="reason" className={textarea} rows={2} maxLength={500}
        required={['approve','reject','decline'].includes(action)} /></label>
      {mutation.isError && !stale && <p role="alert" className="text-danger">{apiError(mutation.error)}</p>}
      <Button type="submit" disabled={!action || stale || mutation.isPending}>Xác nhận</Button>
    </form>
  );
}
