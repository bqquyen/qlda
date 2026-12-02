import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';

interface WorkSchedule {
  id: number;
  employee_id: number;
  shift_id: number;
  store_id: number;
  work_date: string;
  check_in_time: string | null;
  check_out_time: string | null;
  status: string;
  notes: string | null;
  employee: { id: number; employee_code: string; name: string } | null;
  shift: { id: number; name: string; code: string; start_time: string; end_time: string } | null;
  store: { id: number; name: string } | null;
  created_at: string;
  updated_at: string;
}

interface WorkScheduleListResponse {
  data: WorkSchedule[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
  };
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

export function useSchedules(params: UseSchedulesParams = {}) {
  return useQuery<WorkScheduleListResponse, Error>({
    queryKey: ['schedules', params],
    queryFn: async () => {
      const response = await api.get('/api/work-schedules', {
        params: {
          start_date: params.start_date,
          end_date: params.end_date,
          employee_id: params.employee_id,
          store_id: params.store_id,
          shift_id: params.shift_id,
          status: params.status,
          only_active: params.only_active,
          sort: params.sort,
          direction: params.direction,
          per_page: params.per_page,
          page: params.page,
        },
      });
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
    queryClient.invalidateQueries({ queryKey: ['schedules'] });
    return response.data;
  };

  const updateSchedule = async (id: number, data: {
    employee_id?: number;
    shift_id?: number;
    work_date?: string;
    status?: string;
  }) => {
    const response = await api.put(`/api/work-schedules/${id}`, data);
    queryClient.invalidateQueries({ queryKey: ['schedules'] });
    queryClient.invalidateQueries({ queryKey: ['schedule', id] });
    return response.data;
  };

  const deleteSchedule = async (id: number) => {
    const response = await api.delete(`/api/work-schedules/${id}`);
    queryClient.invalidateQueries({ queryKey: ['schedules'] });
    return response.data;
  };

  const bulkAssign = async (assignments: { employee_id: number; shift_id: number; work_date: string }[]) => {
    const response = await api.post('/api/work-schedules/bulk', { assignments });
    queryClient.invalidateQueries({ queryKey: ['schedules'] });
    return response.data;
  };

  return { createSchedule, updateSchedule, deleteSchedule, bulkAssign };
}
