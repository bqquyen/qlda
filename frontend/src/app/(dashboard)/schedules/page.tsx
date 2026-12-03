'use client';

import { useState, type FormEvent } from 'react';
import FullCalendar from '@fullcalendar/react';
import dayGrid from '@fullcalendar/react/daygrid';
import timeGrid from '@fullcalendar/react/timegrid';
import classicTheme from '@fullcalendar/react/themes/classic';
import viLocale from '@fullcalendar/react/locales/vi';
import '@fullcalendar/react/skeleton.css';
import '@fullcalendar/react/themes/classic/theme.css';
import '@fullcalendar/react/themes/classic/palette.css';
import styles from './calendar.module.css';
import { cn } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useEmployees } from '@/hooks/employees/useEmployees';
import { useProfile } from '@/hooks/profile/useProfile';
import { useScheduleMutations, useSchedules, type WorkSchedule } from '@/hooks/schedules/useSchedules';
import { useShifts } from '@/hooks/shifts/useShifts';
import { useStores } from '@/hooks/stores/useStores';
import { apiError } from '@/lib/api';

const selectClass = 'h-10 min-w-0 w-full rounded-md border border-input bg-card px-3 text-sm focus-visible:outline-ring';
const plugins = [dayGrid, timeGrid, classicTheme];

function moveDay(day: string, offset: number) {
  const date = new Date(day + 'T00:00:00Z');
  date.setUTCDate(date.getUTCDate() + offset);
  return date.toISOString().slice(0, 10);
}

export default function SchedulesPage() {
  const profile = useProfile();
  const role = profile.data?.data.role.slug;
  const personal = role === 'employee';
  const [range, setRange] = useState<{ start_date: string; end_date: string }>();
  const [store, setStore] = useState<number>();
  const [employee, setEmployee] = useState<number>();
  const [editing, setEditing] = useState<WorkSchedule | null>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const schedules = useSchedules({ ...range, employee_id: employee, store_id: store }, personal, !!role && !!range);
  const mutations = useScheduleMutations();

  if (profile.isError) return <p role="alert" className="text-sm text-danger">{apiError(profile.error)}</p>;
  if (!role) return <p>Đang tải...</p>;

  const rows = schedules.data?.data ?? [];
  const events = rows.flatMap((row) => {
    if (!row.shift) return [];
    const start = row.shift.start_time.padEnd(8, ':00');
    const end = row.shift.end_time.padEnd(8, ':00');
    const endDate = end < start ? moveDay(row.work_date, 1) : row.work_date;
    return [{
      id: String(row.id),
      title: [row.status === 'cancelled' ? 'Đã hủy' : '', personal ? '' : row.employee?.name, row.shift.name].filter(Boolean).join(' · '),
      start: row.work_date + 'T' + start,
      color: row.status === 'cancelled' ? 'var(--destructive)' : 'var(--success)',
      contrastColor: row.status === 'cancelled' ? 'var(--destructive-foreground)' : 'var(--success-foreground)',
      end: endDate + 'T' + end,
    }];
  });

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const data = {
      employee_id: Number(form.get('employee_id')),
      shift_id: Number(form.get('shift_id')),
      work_date: String(form.get('work_date')),
      status: form.get('status') === 'cancelled' ? 'cancelled' : 'scheduled',
    };
    await run(() => editing ? mutations.updateSchedule(editing.id, data) : mutations.createSchedule(data));
  }

  async function run(action: () => Promise<unknown>) {
    setBusy(true);
    setError('');
    try {
      await action();
      setEditing(undefined);
    } catch (error) {
      setError(apiError(error));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-bold">{personal ? 'Lịch làm việc của tôi' : 'Lịch làm việc'}</h1>
      {!personal && <ScheduleFilters store={store} employee={employee}
        onStore={(id) => { setStore(id); setEmployee(undefined); }}
        onEmployee={(id) => { setEmployee(id); }} />}
      {!personal && editing === undefined && <Button onClick={() => { setError(''); setEditing(null); }}>Phân công ca</Button>}
      {editing !== undefined && <ScheduleForm key={editing?.id ?? 'new'} schedule={editing} store={store}
        busy={busy} save={save} close={() => { setEditing(undefined); setError(''); }}
        cancel={() => {
          if (editing && window.confirm('Hủy lịch làm việc này?')) void run(() => mutations.deleteSchedule(editing.id));
        }} />}
      {error && <p role="alert" className="text-sm text-danger">{error}</p>}
      {schedules.isFetching && <p role="status" className="text-sm text-muted-foreground">Đang tải lịch...</p>}
      {schedules.isError && <p role="alert" className="text-sm text-danger">{apiError(schedules.error)}</p>}
      {schedules.isSuccess && !rows.length && <p>Không có lịch trong khoảng thời gian này.</p>}
      <div className={cn(styles.calendar, "overflow-x-auto rounded-lg border bg-card p-3 md:p-5")}>
        <FullCalendar plugins={plugins} initialView="dayGridMonth" firstDay={1}
          headerToolbarClass={styles.toolbar}
          toolbarTitleClass={styles.title}
          dayHeaderClass={styles.dayHeader}
          headerToolbar={{ start: 'prev,next today', center: 'title', end: 'dayGridMonth,timeGridWeek,timeGridDay' }}
          locale={viLocale}
          datesSet={({ startStr, endStr }) => {
            setRange({ start_date: startStr.slice(0, 10), end_date: moveDay(endStr.slice(0, 10), -1) });
          }}
          eventDisplay="block"
          events={events}
          eventClick={({ event }) => {
            const row = rows.find((item) => String(item.id) === event.id);
            if (!personal && row && !busy && ['scheduled', 'cancelled'].includes(row.status)) {
              setError('');
              setEditing(row);
            }
          }}
        />
      </div>
    </div>
  );
}

function ScheduleFilters({ store, employee, onStore, onEmployee }: {
  store?: number;
  employee?: number;
  onStore: (id?: number) => void;
  onEmployee: (id?: number) => void;
}) {
  const stores = useStores({ per_page: 100 });
  const [search, setSearch] = useState('');
  const employees = useEmployees({ store_id: store, search: search || undefined, per_page: 100 });
  return (
    <div className="grid gap-3 md:grid-cols-3">
      <select className={selectClass} aria-label="Cửa hàng" value={store ?? ''}
        onChange={(event) => onStore(Number(event.target.value) || undefined)}>
        <option value="">Tất cả cửa hàng</option>
        {stores.data?.data.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
      </select>
      <Input aria-label="Tìm nhân viên" placeholder="Tìm nhân viên" value={search} onChange={(event) => setSearch(event.target.value)} />
      <select className={selectClass} aria-label="Nhân viên" value={employee ?? ''}
        onChange={(event) => onEmployee(Number(event.target.value) || undefined)}>
        <option value="">Tất cả nhân viên</option>
        {employees.data?.data.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
      </select>
      {(stores.isError || employees.isError) && <p role="alert" className="text-sm text-danger">{apiError(stores.error || employees.error)}</p>}
    </div>
  );
}

function ScheduleForm({ schedule, store, busy, save, cancel, close }: {
  schedule: WorkSchedule | null;
  store?: number;
  busy: boolean;
  save: (event: FormEvent<HTMLFormElement>) => void;
  cancel: () => void;
  close: () => void;
}) {
  const [employeeId, setEmployeeId] = useState(schedule?.employee_id ?? 0);
  const [search, setSearch] = useState('');
  const employees = useEmployees({ store_id: schedule?.store_id ?? store, is_active: true, search: search || undefined, per_page: 100 });
  const selected = employees.data?.data.find((item) => item.id === employeeId);
  const storeId = selected?.store?.id ?? (employeeId === schedule?.employee_id ? schedule.store_id : undefined);
  const shifts = useShifts({ store_id: storeId, is_active: true, per_page: 100 });
  return (
    <form onSubmit={save} className="space-y-3 rounded-lg border bg-card p-4">
      <h2 className="font-semibold">{schedule ? 'Cập nhật phân công' : 'Phân công ca'}</h2>
      <Input aria-label="Tìm nhân viên để phân công" placeholder="Tìm nhân viên" value={search} onChange={(event) => setSearch(event.target.value)} />
      <select className={selectClass} required aria-label="Nhân viên được phân công" name="employee_id"
        value={employeeId || ''} onChange={(event) => setEmployeeId(Number(event.target.value))}>
        <option value="">Chọn nhân viên</option>
        {schedule && !employees.data?.data.some((item) => item.id === schedule.employee_id) &&
          <option value={schedule.employee_id}>{schedule.employee?.name ?? schedule.employee_id}</option>}
        {employees.data?.data.map((item) => <option key={item.id} value={item.id}>{item.name} · {item.employee_code}</option>)}
      </select>
      <select key={employeeId} className={selectClass} required aria-label="Ca làm" name="shift_id" disabled={!storeId}
        defaultValue={employeeId === schedule?.employee_id ? schedule.shift_id : ''}>
        <option value="">Chọn ca làm</option>
        {schedule?.shift && employeeId === schedule.employee_id && !shifts.data?.data.some((item) => item.id === schedule.shift_id) &&
          <option value={schedule.shift_id}>{schedule.shift.name}</option>}
        {shifts.data?.data.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
      </select>
      <Input required type="date" name="work_date" aria-label="Ngày làm việc" defaultValue={schedule?.work_date} />
      {schedule && <select className={selectClass} aria-label="Trạng thái" name="status" defaultValue={schedule.status}>
        <option value="scheduled">Đã phân công</option><option value="cancelled">Đã hủy</option>
      </select>}
      {(employees.isError || shifts.isError) && <p role="alert" className="text-sm text-danger">{apiError(employees.error || shifts.error)}</p>}
      <div className="flex flex-wrap gap-2">
        <Button disabled={busy || !storeId} type="submit">Lưu</Button>
        <Button disabled={busy} type="button" variant="outline" onClick={close}>Đóng</Button>
        {schedule?.status === 'scheduled' && <Button disabled={busy} type="button" variant="destructive" onClick={cancel}>Hủy lịch</Button>}
      </div>
    </form>
  );
}
