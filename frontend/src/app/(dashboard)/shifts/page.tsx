'use client';

import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { PageHeader } from '@/components/ui/page-header';
import { Pagination } from '@/components/ui/pagination';
import { RecordForm } from '@/components/ui/record-form';
import { SearchInput } from '@/components/ui/search-input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePositions } from '@/hooks/positions/usePositions';
import { useShiftMutations, useShifts, type Shift } from '@/hooks/shifts/useShifts';
import { useStores } from '@/hooks/stores/useStores';
import { apiError } from '@/lib/api';

export default function ShiftsPage() {
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [store, setStore] = useState<number>();
  const [active, setActive] = useState<boolean>();
  const [editing, setEditing] = useState<Shift | null>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const shifts = useShifts({ search: search || undefined, store_id: store, is_active: active, page });
  const stores = useStores({ per_page: 100 });
  const positions = usePositions({ per_page: 100 });
  const actions = useShiftMutations();

  async function run(action: () => Promise<unknown>) {
    setBusy(true);
    setError('');
    try {
      await action();
    } catch (error) {
      setError(apiError(error));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-4">
      <PageHeader title="Quản lý ca làm" description="Danh sách ca làm theo cửa hàng" />
      {editing === undefined && <Button onClick={() => setEditing(null)}>Thêm ca làm</Button>}
      {editing !== undefined && <RecordForm key={editing?.id ?? 'new'} title={editing ? 'Sửa ca làm' : 'Thêm ca làm'}
        close={() => setEditing(undefined)}
        fields={[
          { name: 'store_id', label: 'Cửa hàng', required: true, value: editing?.store_id ?? store, options: stores.data?.data ?? [] },
          { name: 'position_id', label: 'Chức vụ', value: editing?.position_id, options: positions.data?.data ?? [] },
          { name: 'name', label: 'Tên ca', required: true, maxLength: 100, value: editing?.name },
          { name: 'code', label: 'Mã ca', required: true, maxLength: 20, value: editing?.code },
          { name: 'start_time', label: 'Giờ bắt đầu', type: 'time', required: true, value: editing?.start_time },
          { name: 'end_time', label: 'Giờ kết thúc', type: 'time', required: true, value: editing?.end_time },
          { name: 'break_minutes', label: 'Nghỉ (phút)', type: 'number', min: 0, value: editing?.break_minutes ?? 0 },
        ]}
        save={(form) => {
          const data = {
            store_id: Number(form.get('store_id')), position_id: Number(form.get('position_id')) || null,
            name: String(form.get('name')), code: String(form.get('code')),
            start_time: String(form.get('start_time')), end_time: String(form.get('end_time')),
            break_minutes: Number(form.get('break_minutes')),
          };
          return editing ? actions.updateShift(editing.id, data) : actions.createShift(data);
        }} />}
      <div className="grid gap-3 sm:grid-cols-3">
        <SearchInput value={search} onChange={(value) => { setSearch(value); setPage(1); }} placeholder="Tìm ca làm" />
        <select className="rounded-md border bg-background px-3" aria-label="Cửa hàng" value={store ?? ''}
          onChange={(event) => { setStore(Number(event.target.value) || undefined); setPage(1); }}>
          <option value="">Tất cả cửa hàng</option>
          {stores.data?.data.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
        </select>
        <select className="rounded-md border bg-background px-3" aria-label="Trạng thái" value={active === undefined ? '' : String(active)}
          onChange={(event) => { setActive(event.target.value ? event.target.value === 'true' : undefined); setPage(1); }}>
          <option value="">Tất cả trạng thái</option><option value="true">Hoạt động</option><option value="false">Ngừng hoạt động</option>
        </select>
      </div>
      {shifts.isLoading && <p role="status">Đang tải...</p>}
      {(error || shifts.isError || stores.isError || positions.isError) && <p role="alert">
        {error || apiError(shifts.error || stores.error || positions.error)}
      </p>}
      {shifts.data && <div className="overflow-x-auto rounded-lg border bg-card"><Table>
        <TableHeader><TableRow>
          <TableHead>Ca làm</TableHead><TableHead>Cửa hàng</TableHead><TableHead>Giờ làm</TableHead><TableHead>Trạng thái</TableHead><TableHead>Thao tác</TableHead>
        </TableRow></TableHeader>
        <TableBody>
          {shifts.data.data.map((shift) => <TableRow key={shift.id}>
            <TableCell>{shift.name} · {shift.code}</TableCell><TableCell>{shift.store?.name}</TableCell>
            <TableCell>{shift.start_time.slice(0, 5)} – {shift.end_time.slice(0, 5)}{shift.end_time < shift.start_time && ' (+1 ngày)'}</TableCell>
            <TableCell><Badge variant={shift.is_active ? 'success' : 'secondary'}>{shift.is_active ? 'Hoạt động' : 'Ngừng hoạt động'}</Badge></TableCell>
            <TableCell className="space-x-2">
              <Button size="sm" variant="outline" disabled={busy} onClick={() => setEditing(shift)}>Sửa</Button>
              <Button size="sm" variant="outline" disabled={busy} onClick={() =>
                void run(() => shift.is_active ? actions.deactivateShift(shift.id) : actions.activateShift(shift.id))}>
                {shift.is_active ? 'Vô hiệu hóa' : 'Kích hoạt'}
              </Button>
              <Button size="sm" variant="destructive" disabled={busy} onClick={() => {
                if (window.confirm('Xóa ca làm này?')) void run(async () => {
                  await actions.deleteShift(shift.id);
                  if (shifts.data.data.length === 1 && page > 1) setPage(page - 1);
                });
              }}>Xóa</Button>
            </TableCell>
          </TableRow>)}
          {!shifts.data.data.length && <TableRow><TableCell colSpan={5}>Không có ca làm.</TableCell></TableRow>}
        </TableBody>
      </Table></div>}
      {shifts.data && shifts.data.meta.last_page > 1 && <Pagination currentPage={page}
        lastPage={shifts.data.meta.last_page} onPageChange={setPage} />}
    </div>
  );
}
