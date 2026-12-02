import { useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';

interface Shift {
  id: number;
  store_id: number;
  position_id: number | null;
  name: string;
  code: string;
  start_time: string;
  end_time: string;
  break_minutes: number;
  is_active: boolean;
  store: { id: number; name: string } | null;
  position: { id: number; name: string } | null;
  created_at: string;
  updated_at: string;
}

interface ShiftListResponse {
  data: Shift[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
  };
}

interface UseShiftsParams {
  search?: string;
  store_id?: number;
  is_active?: boolean;
  sort?: string;
  direction?: 'asc' | 'desc';
  per_page?: number;
  page?: number;
}

export function useShifts(params: UseShiftsParams = {}) {
  return useQuery<ShiftListResponse, Error>({
    queryKey: ['shifts', params],
    queryFn: async () => {
      const response = await api.get('/api/shifts', {
        params: {
          search: params.search,
          store_id: params.store_id,
          is_active: params.is_active,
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

export function useShift(id: number) {
  return useQuery<{ message: string; data: Shift }, Error>({
    queryKey: ['shift', id],
    queryFn: async () => {
      const response = await api.get(`/api/shifts/${id}`);
      return response.data;
    },
    enabled: !!id,
  });
}

export function useShiftMutations() {
  const queryClient = useQueryClient();

  const createShift = async (data: {
    store_id: number;
    position_id?: number;
    name: string;
    code: string;
    start_time: string;
    end_time: string;
    break_minutes?: number;
  }) => {
    const response = await api.post('/api/shifts', data);
    queryClient.invalidateQueries({ queryKey: ['shifts'] });
    return response.data;
  };

  const updateShift = async (id: number, data: {
    name?: string;
    code?: string;
    start_time?: string;
    end_time?: string;
    break_minutes?: number;
    is_active?: boolean;
  }) => {
    const response = await api.put(`/api/shifts/${id}`, data);
    queryClient.invalidateQueries({ queryKey: ['shifts'] });
    queryClient.invalidateQueries({ queryKey: ['shift', id] });
    return response.data;
  };

  const deleteShift = async (id: number) => {
    const response = await api.delete(`/api/shifts/${id}`);
    queryClient.invalidateQueries({ queryKey: ['shifts'] });
    return response.data;
  };

  const activateShift = async (id: number) => {
    const response = await api.post(`/api/shifts/${id}/activate`);
    queryClient.invalidateQueries({ queryKey: ['shifts'] });
    return response.data;
  };

  const deactivateShift = async (id: number) => {
    const response = await api.post(`/api/shifts/${id}/deactivate`);
    queryClient.invalidateQueries({ queryKey: ['shifts'] });
    return response.data;
  };

  return { createShift, updateShift, deleteShift, activateShift, deactivateShift };
}
