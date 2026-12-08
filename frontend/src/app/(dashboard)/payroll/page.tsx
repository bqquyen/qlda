'use client';

import { useEffect, useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { ConfirmDialog } from '@/components/ui/confirm-dialog';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Pagination } from '@/components/ui/pagination';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useEmployees } from '@/hooks/employees/useEmployees';
import { useStores } from '@/hooks/stores/useStores';
import { useProfile } from '@/hooks/profile/useProfile';
import { api, apiError } from '@/lib/api';

type Period = { id: number; name: string; start_date: string; end_date: string; status: string };
type Calculation = {
  period_rate: string | null; submitted_period_rate?: string | null; manual_fixed_amount: string | null; compensation_reason: string | null;
  adjustment_reason: string | null; issues: { attendance_id?: number; schedule_id?: number; reason: string }[];
};
type Payslip = {
  id: number; employee_id: number; status: string; payroll_period: Period;
  employee_name: string | null; employee_code: string | null; store_name: string | null; store_id: number | null;
  review_version: string | null; reconciliation_count: number; zero_rate: boolean;
  period_ends_at: string | null; unfinished_until: string | null; confirmation_blocker?: string | null;
  source_changed?: boolean | null; calculation_inputs?: Calculation | null;
  employee?: { employee_code: string; user?: { name: string } };
  actual_work_seconds: number | null; pay_basis: string | null; hourly_rate: string | null;
  base_salary: string; overtime_pay: string; allowances: string; deductions: string; total_salary: string;
  details?: { id: number; description: string; amount: string; type: string }[];
};
type Page<T> = { data: T[]; meta: { last_page: number } };
type Change = { path: string; status: string; label: string; reviewVersion?: string | null };

const statuses: Record<string, string> = {
  draft: 'Nháp', confirmed: 'Đã xác nhận', paid: 'Đã thanh toán',
  open: 'Đang mở', closed: 'Đã đóng', locked: 'Đã khóa',
};
const money = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' });
const hours = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 2 });
const date = (value: string) => value.slice(0, 10).split('-').reverse().join('/');
const periodDates = (period: Period) => `${date(period.start_date)} – ${date(period.end_date)}`;
const selectClass = 'h-10 w-full rounded-md border border-input bg-background px-3 text-sm';
const issues: Record<string, string> = {
  missing_checkout: 'Thiếu giờ ra',
  invalid_timestamps: 'Mốc giờ không hợp lệ',
  overlapping_intervals: 'Giờ thực tế trùng nhau',
  approved_leave_overlap: 'Giờ thực tế trùng kỳ nghỉ đã duyệt',
  unlinked_attendance: 'Chấm công cũ chưa liên kết lịch',
  ineligible_attendance: 'Chấm công chưa đủ điều kiện',
  missing_historical_compensation: 'Thiếu mức lương đã xác minh cho kỳ',
  manual_fixed_review_required: 'Cần xác minh và nhập số lương cố định được duyệt do kỳ không trọn tháng hoặc thiếu bằng chứng mức lương đồng nhất',
  hourly_history_ambiguous: 'Có thay đổi về mức lương giờ hoặc cách tính lương trong kỳ. Cần đối soát trước khi xác nhận.',
  missing_historical_position: 'Chưa xác minh được chức vụ của nhân viên trong kỳ lương.',
  missing_historical_hourly_rate: 'Chưa có bằng chứng về đơn giá giờ áp dụng trong kỳ.',
  missing_historical_pay_basis: 'Chưa xác minh được loại lương của nhân viên trong kỳ.',
  historical_rate_mismatch: 'Mức lương nhập khác với mức đã xác minh trong lịch sử.',
  schedule_attendance_missing: 'Ca có trạng thái chấm công nhưng thiếu bản ghi.',
  payroll_period_open: 'Kỳ lương chưa kết thúc theo giờ Việt Nam.',
  unfinished_scheduled_work: 'Ca chưa hoàn tất hoặc còn thời gian chấm công ra, kể cả ca qua đêm.',
};
function confirmationBlocker(row: Payslip, now: number) {
  if (row.period_ends_at && Date.parse(row.period_ends_at) > now) return 'payroll_period_open';
  if (row.unfinished_until && Date.parse(row.unfinished_until) > now) return 'unfinished_scheduled_work';
  return null;
}

const duration = (seconds: number | null) => seconds === null ? '—' : `${hours.format(seconds / 3600)} giờ`;

export default function PayrollPage() {
  const profile = useProfile();
  if (profile.isPending) return <p role="status">Đang tải…</p>;
  if (profile.isError) return <p role="alert">{apiError(profile.error)}</p>;
  const role = profile.data.data.role.slug;
  if (role === 'manager') return <p role="alert">Bạn không có quyền truy cập bảng lương.</p>;
  return <Payroll role={role} />;
}

function Payroll({ role }: { role: string }) {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    const timer = window.setInterval(() => setNow(Date.now()), 1000);
    return () => window.clearInterval(timer);
  }, []);
  const management = role === 'admin';
  const cache = useQueryClient();
  const [periodPage, setPeriodPage] = useState(1);
  const [periodId, setPeriodId] = useState<number>();
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState<number>();
  const [create, setCreate] = useState(false);
  const [draft, setDraft] = useState<{ period: Period; row?: Payslip }>();
  const [change, setChange] = useState<Change>();
  const [notice, setNotice] = useState('');

  const periods = useQuery({
    queryKey: ['payroll-periods', periodPage],
    queryFn: async () => (await api.get<Page<Period>>('/api/payroll-periods', { params: { page: periodPage } })).data,
    enabled: management,
  });
  const period = periods.data?.data.find((item) => item.id === periodId);
  const slips = useQuery({
    queryKey: ['payrolls', periodId, page],
    queryFn: async () => (await api.get<Page<Payslip>>('/api/payrolls', { params: { page, payroll_period_id: periodId } })).data,
  });
  const detail = useQuery({
    queryKey: ['payrolls', 'detail', selected],
    queryFn: async () => (await api.get<{ data: Payslip }>(`/api/payrolls/${selected}`)).data.data,
    enabled: selected !== undefined,
  });
  const refresh = async (message: string) => {
    setNotice(message);
    await Promise.all(['payrolls', 'payroll-periods', 'reports', 'dashboard'].map((key) => cache.invalidateQueries({ queryKey: [key] })));
  };
  const createPeriod = useMutation({
    mutationFn: (payload: object) => api.post<{ data: Period }>('/api/payroll-periods', payload),
    onSuccess: async () => {
      setCreate(false);
      setPeriodPage(1);
      setPeriodId(undefined);
      setPage(1);
      await refresh('Đã tạo kỳ lương.');
    },
  });
  const generate = useMutation({
    mutationFn: (payload: object) => api.post('/api/payrolls', payload),
    onSuccess: async () => { setDraft(undefined); await refresh('Đã lưu bảng lương nháp.'); },
  });
  const transition = useMutation({
    mutationFn: (action: Change) => api.patch(action.path, { status: action.status, review_version: action.reviewVersion ?? undefined }),
    onSuccess: () => refresh('Đã cập nhật trạng thái.'),
  });

  function submitPeriod(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    createPeriod.mutate(Object.fromEntries(new FormData(event.currentTarget)));
  }

  return (
    <div className="space-y-6">
      <PageHeader title={management ? 'Quản lý lương' : 'Bảng lương của tôi'} />
      <p role="status" className="sr-only">{notice}</p>
      {management && <Card>
        <CardHeader><CardTitle>Kỳ lương</CardTitle></CardHeader>
        <CardContent className="space-y-4">
          {role === 'admin' && <Button onClick={() => { createPeriod.reset(); setCreate(true); }}>Tạo kỳ lương</Button>}
          {periods.isPending && <p role="status">Đang tải kỳ lương…</p>}
          {periods.isError && <p role="alert">{apiError(periods.error)}</p>}
          {periods.data && <>
            <div className="max-w-xl space-y-1">
              <label htmlFor="payroll-period">Kỳ lương</label>
              <select id="payroll-period" className={selectClass} value={periodId ?? ''} onChange={(event) => {
                setPeriodId(Number(event.target.value) || undefined);
                setPage(1);
              }}>
                <option value="">Tất cả kỳ lương</option>
                {periods.data.data.map((item) => <option key={item.id} value={item.id}>{item.name} ({periodDates(item)}) · {statuses[item.status]}</option>)}
              </select>
            </div>
            {periods.data.meta.last_page > 1 && <Pagination currentPage={periodPage} lastPage={periods.data.meta.last_page}
              onPageChange={(next) => { setPeriodPage(next); setPeriodId(undefined); setPage(1); }} />}
          </>}
          {period && <div className="flex flex-wrap gap-2">
            {period.status === 'open' && <Button onClick={() => { generate.reset(); setDraft({ period }); }}>Tính lương nhân viên</Button>}
            {role === 'admin' && period.status !== 'locked' && <Button variant="outline" disabled={transition.isPending}
              onClick={() => setChange({
                path: `/api/payroll-periods/${period.id}`,
                status: period.status === 'open' ? 'closed' : 'locked',
                label: period.status === 'open' ? 'Đóng kỳ lương' : 'Khóa kỳ lương',
              })}>{period.status === 'open' ? 'Đóng kỳ lương' : 'Khóa kỳ lương'}</Button>}
          </div>}
        </CardContent>
      </Card>}
      {transition.isError && <p role="alert">{apiError(transition.error)}</p>}
      {slips.isPending && <p role="status">Đang tải bảng lương…</p>}
      {slips.isError && <p role="alert">{apiError(slips.error)}</p>}
      {slips.data && (slips.data.data.length === 0 ? <EmptyState title="Chưa có bảng lương" /> :
        <Card><CardContent className="space-y-4 pt-4">
          {management ? <div className="overflow-x-auto">
            <Table>
              <TableHeader><TableRow>
                <TableHead>Nhân viên</TableHead>
                <TableHead>Kỳ lương</TableHead><TableHead>Giờ thực tế</TableHead><TableHead>Thực nhận</TableHead>
                <TableHead>Trạng thái</TableHead><TableHead>Thao tác</TableHead>
              </TableRow></TableHeader>
              <TableBody>{slips.data.data.map((row) => <TableRow key={row.id}>
                <TableCell>{row.employee_name ?? row.employee?.user?.name ?? row.employee?.employee_code ?? '—'}</TableCell>
                <TableCell>{row.payroll_period.name}<p className="text-xs text-muted-foreground">{periodDates(row.payroll_period)}</p></TableCell>
                <TableCell>{duration(row.actual_work_seconds)}</TableCell>
                <TableCell>{row.reconciliation_count ? 'Chờ đối soát' : row.status === 'draft' && confirmationBlocker(row, now) ? 'Chưa thể xác nhận' : money.format(Number(row.total_salary))}</TableCell>
                <TableCell>
                  <Badge variant={row.status === 'paid' ? 'success' : 'secondary'}>{statuses[row.status]}</Badge>
                  {confirmationBlocker(row, now) && <p className="text-sm text-muted-foreground">{issues[confirmationBlocker(row, now)!]}</p>}
                  {!!row.reconciliation_count && <p className="text-sm text-muted-foreground">Cần đối soát</p>}
                  {row.zero_rate && <p className="text-sm text-muted-foreground">Mức lương 0 ₫</p>}
                </TableCell>
                <TableCell><div className="flex flex-wrap gap-2">
                  <Button size="sm" variant="outline" onClick={() => setSelected(row.id)}>Chi tiết</Button>
                  {row.status === 'draft' && row.payroll_period.status === 'open' && <Button size="sm" variant="outline"
                    onClick={() => { generate.reset(); setDraft({ period: row.payroll_period, row }); }}>Tính lại</Button>}
                  {row.status !== 'paid' && row.payroll_period.status !== 'locked' && <Button size="sm"
                    disabled={transition.isPending || (row.status === 'draft' && (!row.review_version || row.reconciliation_count > 0 || Boolean(confirmationBlocker(row, now))))} onClick={() => setChange({
                      reviewVersion: row.review_version,
                      path: `/api/payrolls/${row.id}`, status: row.status === 'draft' ? 'confirmed' : 'paid',
                      label: row.status === 'draft' ? 'Xác nhận bảng lương' : 'Ghi nhận đã thanh toán',
                    })}>{row.status === 'draft' ? 'Xác nhận' : 'Ghi đã thanh toán'}</Button>}
                </div></TableCell>
              </TableRow>)}</TableBody>
            </Table>
          </div> : <ul className="divide-y divide-border">
            {slips.data.data.map((row) => <li key={row.id} className="space-y-3 py-4 first:pt-0 last:pb-0">
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                  <h2 className="break-words font-semibold">{row.payroll_period.name}</h2>
                  <p className="text-sm text-muted-foreground">{periodDates(row.payroll_period)}</p>
                </div>
                <Badge variant={row.status === 'paid' ? 'success' : 'secondary'}>{statuses[row.status]}</Badge>
              </div>
              <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm">{duration(row.actual_work_seconds)} · <span className="font-medium">{money.format(Number(row.total_salary))}</span></p>
                <Button size="sm" variant="outline" onClick={() => setSelected(row.id)}>Chi tiết</Button>
              </div>
            </li>)}
          </ul>}
          {slips.data.meta.last_page > 1 && <Pagination currentPage={page} lastPage={slips.data.meta.last_page} onPageChange={setPage} />}
        </CardContent></Card>
      )}
      <Dialog open={create} onOpenChange={setCreate}>
        <DialogContent>
          <DialogTitle>Tạo kỳ lương</DialogTitle>
          <DialogDescription>Ngày bắt đầu và kết thúc đều được tính trong kỳ.</DialogDescription>
          <form onSubmit={submitPeriod} className="space-y-3">
            <label className="block">Tên kỳ <Input name="name" maxLength={100} required /></label>
            <label className="block">Từ ngày <Input name="start_date" type="date" required /></label>
            <label className="block">Đến ngày <Input name="end_date" type="date" required /></label>
            {createPeriod.isError && <p role="alert">{apiError(createPeriod.error)}</p>}
            <Button disabled={createPeriod.isPending}>Tạo kỳ lương</Button>
          </form>
        </DialogContent>
      </Dialog>
      <Dialog open={Boolean(draft)} onOpenChange={(open) => { if (!open) setDraft(undefined); }}>
        {draft && <DialogContent>
          <DialogTitle>{draft.row ? 'Tính lại bảng lương' : 'Tính lương nhân viên'}</DialogTitle>
          <DialogDescription>{draft.period.name} · {periodDates(draft.period)}</DialogDescription>
          <DraftForm period={draft.period} row={draft.row} pending={generate.isPending} error={generate.error}
            onSubmit={(data) => generate.mutate(data)} />
        </DialogContent>}
      </Dialog>
      <Dialog open={selected !== undefined} onOpenChange={(open) => { if (!open) setSelected(undefined); }}>
        <DialogContent className={!management && detail.data ? "payslip-print" : undefined}>
          <DialogTitle>Chi tiết bảng lương</DialogTitle>
          <DialogDescription>{detail.data?.payroll_period.name ?? 'Thông tin kỳ lương'}</DialogDescription>
          {detail.isPending && <p role="status">Đang tải…</p>}
          {detail.isError && <p role="alert">{apiError(detail.error)}</p>}
          {detail.data && <SlipDetails row={detail.data} />}
          <div className="flex flex-wrap justify-end gap-2 print:hidden">
            {!management && detail.data && <Button variant="outline" onClick={() => window.print()}>In phiếu lương</Button>}
            <Button variant="outline" onClick={() => setSelected(undefined)}>Đóng</Button>
          </div>
        </DialogContent>
      </Dialog>
      <ConfirmDialog open={Boolean(change)} onOpenChange={(open) => { if (!open) setChange(undefined); }}
        title={change?.label} description="Kiểm tra thông tin trước khi chuyển trạng thái." confirmLabel="Xác nhận"
        onConfirm={() => { if (change) transition.mutate(change); }} />
    </div>
  );
}

type DraftProps = { period: Period; row?: Payslip; pending: boolean; error: Error | null; onSubmit: (values: object) => void };

function DraftForm(props: DraftProps) {
  const detail = useQuery({
    queryKey: ['payrolls', 'detail', props.row?.id],
    queryFn: async () => (await api.get<{ data: Payslip }>(`/api/payrolls/${props.row?.id}`)).data.data,
    enabled: Boolean(props.row),
  });
  if (props.row && detail.isPending) return <p role="status">Đang tải…</p>;
  if (detail.isError) return <p role="alert">{apiError(detail.error)}</p>;
  return <DraftFields {...props} row={detail.data ?? props.row} />;
}

function DraftFields({ period, row, pending, error, onSubmit }: DraftProps) {
  const [search, setSearch] = useState('');
  const [employeeId, setEmployeeId] = useState('');
  const [basis, setBasis] = useState(row?.pay_basis ?? 'hourly');
  const [storeSearch, setStoreSearch] = useState('');
  const [storeId, setStoreId] = useState(row?.store_id ? String(row.store_id) : '');
  const stores = useStores({ search: storeSearch, per_page: 100 });
  const saved = row?.calculation_inputs;
  return <form className="space-y-3" onSubmit={(event) => {
    event.preventDefault();
    const values = Object.fromEntries(new FormData(event.currentTarget));
    for (const field of ['period_rate', 'manual_fixed_amount', 'compensation_reason', 'adjustment_reason']) {
      if (values[field] === '') delete values[field];
    }
    onSubmit({ ...values, payroll_period_id: period.id, payroll_store_id: storeId, employee_id: row?.employee_id ?? employeeId });
  }}>
    {row ? <p>{row.employee?.user?.name ?? row.employee?.employee_code}</p> : <>
      <label className="block">Tìm theo tên hoặc mã nhân viên <Input value={search} onChange={(event) => {
        setSearch(event.target.value);
        setEmployeeId('');
      }} /></label>
      <EmployeePicker search={search} value={employeeId} onChange={setEmployeeId} />
    </>}
    <label className="block">Tìm cửa hàng <Input value={storeSearch} onChange={(event) => setStoreSearch(event.target.value)} /></label>
    <div>
      <label htmlFor="payroll-store">Cửa hàng được xác minh cho kỳ</label>
      <select id="payroll-store" className={selectClass} value={storeId} required onChange={(event) => setStoreId(event.target.value)}>
        <option value="">Chọn cửa hàng</option>
        {row?.store_id && !stores.data?.data.some((item) => item.id === row.store_id) &&
          <option value={row.store_id}>{row.store_name}</option>}
        {stores.data?.data.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
      </select>
      {stores.isError && <p role="alert">{apiError(stores.error)}</p>}
    </div>
    <div>
      <label htmlFor="pay-basis">Cách tính lương</label>
      <select id="pay-basis" name="pay_basis" className={selectClass} value={basis} onChange={(event) => setBasis(event.target.value)}>
        <option value="hourly">Theo giờ · Giờ hợp lệ × đơn giá</option>
        <option value="fixed">Cố định · Lương tháng đã xác minh</option>
      </select>
    </div>
    <label className="block">{basis === 'hourly' ? 'Đơn giá đã xác minh (₫/giờ)' : 'Lương tháng đã xác minh (₫)'}
      <Input key={basis} name="period_rate" type="number" min={0} max={999999999999999} step={1}
        defaultValue={basis === row?.pay_basis ? (saved?.submitted_period_rate === undefined ? saved?.period_rate : saved.submitted_period_rate) ?? '' : ''} />
    </label>
    {basis === 'fixed' && <label className="block">Số lương cố định được duyệt riêng (₫)
      <Input name="manual_fixed_amount" type="number" min={0} max={999999999999999} step={1} defaultValue={saved?.manual_fixed_amount ?? ''} />
    </label>}
    <label className="block">Căn cứ xác minh mức lương và cửa hàng cho kỳ
      <Input name="compensation_reason" maxLength={1000} defaultValue={saved?.compensation_reason ?? ''} />
    </label>
    <label className="block">Phụ cấp (₫) <Input name="allowances" type="number" min={0} step={1} required defaultValue={row?.allowances ?? 0} /></label>
    <label className="block">Khấu trừ (₫) <Input name="deductions" type="number" min={0} step={1} required defaultValue={row?.deductions ?? 0} /></label>
    <label className="block">Lý do phụ cấp hoặc khấu trừ
      <Input name="adjustment_reason" maxLength={1000} defaultValue={saved?.adjustment_reason ?? ''} />
    </label>
    {error && <p role="alert">{apiError(error)}</p>}
    <Button disabled={pending || !storeId || (!row && !employeeId)}>Lưu bảng lương nháp</Button>
  </form>;
}

function EmployeePicker({ search, value, onChange }: { search: string; value: string; onChange: (id: string) => void }) {
  const employees = useEmployees({ search, per_page: 100, sort: 'name' });
  if (employees.isError) return <p role="alert">{apiError(employees.error)}</p>;
  return <div>
    <label htmlFor="payroll-employee">Nhân viên</label>
    <select id="payroll-employee" className={selectClass} value={value} required onChange={(event) => onChange(event.target.value)}>
      <option value="">{employees.isPending ? 'Đang tải…' : 'Chọn nhân viên'}</option>
      {employees.data?.data.map((employee) => <option key={employee.id} value={employee.id}>
        {employee.employee_code} · {employee.name}
      </option>)}
    </select>
    {(employees.data?.meta.total ?? 0) > 100 && <span className="text-sm text-muted-foreground">Nhập tên hoặc mã để thu hẹp kết quả.</span>}
  </div>;
}

function SlipDetails({ row }: { row: Payslip }) {
  const values = [
    ['Trạng thái', statuses[row.status]],
    ['Cửa hàng', row.store_name ?? '—'],
    ['Giờ thực tế đủ điều kiện', duration(row.actual_work_seconds)],
    ['Cách tính', row.pay_basis === 'hourly' ? 'Theo giờ' : row.pay_basis === 'fixed' ? 'Cố định' : '—'],
    ...(row.hourly_rate === null ? [] : [['Đơn giá giờ', money.format(Number(row.hourly_rate))]]),
    ['Lương', row.reconciliation_count ? 'Chờ đối soát' : row.confirmation_blocker ? 'Chưa thể xác nhận' : money.format(Number(row.base_salary))],
    ...(Number(row.overtime_pay) ? [['Tiền tăng ca', money.format(Number(row.overtime_pay))]] : []),
    ['Phụ cấp', money.format(Number(row.allowances))],
    ['Khấu trừ', money.format(Number(row.deductions))],
    ['Thực nhận', row.reconciliation_count ? 'Chờ đối soát' : row.confirmation_blocker ? 'Chưa thể xác nhận' : money.format(Number(row.total_salary))],
  ];
  return <div className="space-y-3">
    {row.confirmation_blocker && <p role="status">{issues[row.confirmation_blocker]}</p>}
    {row.source_changed && <p role="alert">Dữ liệu nguồn đã thay đổi từ lần tính lương. Kiểm tra lại thông tin.</p>}
    {row.source_changed === null && <p>Không có bản chụp nguồn để đối chiếu bảng lương cũ.</p>}
    {row.zero_rate && <p>Mức lương đã xác minh là 0 ₫.</p>}
    {!!row.calculation_inputs?.issues.length && <ul aria-label="Nội dung cần đối soát" className="list-disc pl-5">
      {row.calculation_inputs.issues.map((issue, index) => <li key={index}>
        {issues[issue.reason] ?? issue.reason}{issue.attendance_id ? ` (lượt #${issue.attendance_id})` : issue.schedule_id ? ` (ca #${issue.schedule_id})` : ''}
      </li>)}
    </ul>}
    <dl className="space-y-2">{values.map(([label, value]) => <div key={label} className="flex justify-between gap-4">
      <dt>{label}</dt><dd className="font-medium">{value}</dd>
    </div>)}</dl>
    {!!row.details?.length && <ul className="space-y-1 border-t pt-3">{row.details.map((item) => <li key={item.id} className="flex justify-between gap-4">
      <span>{item.description}</span><span>{item.type === 'deduction' ? '−' : '+'}{money.format(Number(item.amount))}</span>
    </li>)}</ul>}
  </div>;
}
