import { useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';

export interface WorkSchedule {
  id: number;
  employee_id: number;
  shift_id: number;
  store_id: number;
  work_date: string;
  check_in_time: string | null;
  check_out_time: string | null;
  status: string;
  notes: string | null;
  employee: { id: number; employee_code: string; name: string | null } | null;
  shift: { id: number; name: string; code: string; start_time: string; end_time: string } | null;
  store: { id: number; name: string } | null;
  created_at: string;
  updated_at: string;
}

interface UseSchedulesParams {
  start_date?: string;
  end_date?: string;
  employee_id?: number;
  store_id?: number;
  shift_id?: number;
  status?: string;
  only_active?: boolean;
  sort?: string;
  direction?: 'asc' | 'desc';
  per_page?: number;
  page?: number;
}

export function useSchedules(params: UseSchedulesParams = {}, personal = false, enabled = true) {
  return useQuery<{ data: WorkSchedule[] }, Error>({
    queryKey: ['schedules', personal, params],
    enabled,
    queryFn: async () => {
      const response = await api.get(personal ? '/api/work-schedules/personal' : '/api/work-schedules', { params: { ...params, calendar: 1 } });
      return response.data;
    },
  });
}

export function useSchedule(id: number) {
  return useQuery<{ message: string; data: WorkSchedule }, Error>({
    queryKey: ['schedule', id],
    queryFn: async () => {
      const response = await api.get(`/api/work-schedules/${id}`);
      return response.data;
    },
    enabled: !!id,
  });
}

export function useScheduleMutations() {
  const queryClient = useQueryClient();

  const createSchedule = async (data: {
    employee_id: number;
    shift_id: number;
    work_date: string;
    status?: string;
  }) => {
    const response = await api.post('/api/work-schedules', data);
    await queryClient.invalidateQueries({ queryKey: ['schedules'] });
    await queryClient.invalidateQueries({ queryKey: ['dashboard'] });
    await queryClient.invalidateQueries({ queryKey: ['reports'] });
    return response.data;
  };

  const updateSchedule = async (id: number, data: {
    employee_id?: number;
    shift_id?: number;
    work_date?: string;
    status?: string;
  }) => {
    const response = await api.put(`/api/work-schedules/${id}`, data);
    await queryClient.invalidateQueries({ queryKey: ['schedules'] });
    await queryClient.invalidateQueries({ queryKey: ['schedule', id] });
    await queryClient.invalidateQueries({ queryKey: ['dashboard'] });
    await queryClient.invalidateQueries({ queryKey: ['reports'] });
    return response.data;
  };

  const deleteSchedule = async (id: number) => {
    const response = await api.delete(`/api/work-schedules/${id}`);
    await queryClient.invalidateQueries({ queryKey: ['schedules'] });
    await queryClient.invalidateQueries({ queryKey: ['dashboard'] });
    await queryClient.invalidateQueries({ queryKey: ['reports'] });
    return response.data;
  };

  const bulkAssign = async (assignments: { employee_id: number; shift_id: number; work_date: string }[]) => {
    const response = await api.post('/api/work-schedules/bulk', { assignments });
    await queryClient.invalidateQueries({ queryKey: ['schedules'] });
    await queryClient.invalidateQueries({ queryKey: ['dashboard'] });
    await queryClient.invalidateQueries({ queryKey: ['reports'] });
    return response.data;
  };

  return { createSchedule, updateSchedule, deleteSchedule, bulkAssign };
}
