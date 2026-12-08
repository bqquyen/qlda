import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { api } from '@/lib/api';

export type AttendanceStatus = 'not_checked_in' | 'checked_in' | 'completed' | 'missing_checkout' | 'absent' | 'requires_reconciliation';

export interface Attendance {
  id: number | null;
  schedule_id: number;
  work_date: string;
  employee: { id: number; code: string | null; name: string | null };
  store: { id: number; name: string | null };
  shift: { id: number; name: string };
  scheduled_start_at: string;
  scheduled_end_at: string;
  scheduled_work_seconds: number;
  check_in_at: string | null;
  check_out_at: string | null;
  actual_work_seconds: number | null;
  late_minutes: number | null;
  early_leave_minutes: number | null;
  status: AttendanceStatus;
  reconciliation_reason: 'invalid_timestamps' | 'overlapping_intervals' | 'approved_leave_overlap' | null;
  payroll_eligible: boolean;
  schedule_version: string;
  revision: number;
}

interface CurrentAttendance {
  server_time: string;
  attendance: Attendance | null;
  can_check_in: boolean;
  can_check_out: boolean;
  check_in_opens_at: string | null;
  check_out_closes_at: string | null;
}

export interface AttendanceFilters {
  start_date?: string;
  end_date?: string;
  store_id?: string;
  search?: string;
  status?: AttendanceStatus;
  page: number;
}

interface Correction {
  schedule_version: string;
  revision: number;
  reason: string;
  check_in_at: string;
  check_out_at: string | null;
}

const root = '/api/attendances';

export function useAttendanceList(filters: AttendanceFilters) {
  return useQuery({
    queryKey: ['attendance', 'list', filters],
    queryFn: async () => (await api.get<{
      data: Attendance[];
      meta: { current_page: number; last_page: number; total: number };
    }>(root, { params: filters })).data,
  });
}

export function useAttendanceStores() {
  return useQuery({
    queryKey: ['attendance', 'stores'],
    queryFn: async () => (await api.get<{ data: { id: number; name: string }[] }>(root + '/stores')).data.data,
  });
}

export function useCurrentAttendance() {
  return useQuery({
    queryKey: ['attendance', 'current'],
    queryFn: async () => (await api.get<{ data: CurrentAttendance }>(root + '/current')).data.data,
    refetchInterval: 30000,
  });
}

export function useAttendanceDetail(id: number) {
  return useQuery({
    queryKey: ['attendance', 'detail', id],
    queryFn: async () => (await api.get<{ data: { attendance: Attendance; can_correct: boolean } }>(root + '/schedules/' + id)).data.data,
  });
}

export function useAttendanceActions() {
  const client = useQueryClient();
  const refresh = async () => {
    await Promise.all([
      client.invalidateQueries({ queryKey: ['attendance'] }),
      client.invalidateQueries({ queryKey: ['schedules'] }),
      client.invalidateQueries({ queryKey: ['dashboard'] }),
      client.invalidateQueries({ queryKey: ['reports'] }),
    ]);
  };

  const punch = useMutation({
    mutationFn: ({ id, action }: { id: number; action: 'check-in' | 'check-out' }) =>
      api.post<{ data: Attendance }>(root + '/schedules/' + id + '/' + action),
    onSuccess: refresh,
    onError: () => client.invalidateQueries({ queryKey: ['attendance'] }),
  });

  const correct = useMutation({
    mutationFn: ({ id, data }: { id: number; data: Correction }) =>
      api.patch(root + '/schedules/' + id + '/correction', data),
    onSuccess: refresh,
    onError: (error) => {
      if (isAxiosError(error) && error.response?.status === 409) {
        return client.invalidateQueries({ queryKey: ['attendance', 'list'] });
      }
    },
  });

  return { punch, correct };
}
