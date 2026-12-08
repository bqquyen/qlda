import { useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';

export interface Position {
  id: number;
  name: string;
  code: string;
  base_salary?: string;
  hourly_rate?: string;
  description: string | null;
  is_active: boolean;
  employee_count: number;
  created_at: string;
  updated_at: string;
}

export interface PositionListResponse {
  data: Position[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
  };
}

export interface UsePositionsParams {
  search?: string;
  is_active?: boolean;
  sort?: string;
  direction?: 'asc' | 'desc';
  per_page?: number;
  page?: number;
}

export function usePositions(params: UsePositionsParams = {}) {
  return useQuery<PositionListResponse, Error>({
    queryKey: ['positions', params],
    queryFn: async () => {
      const response = await api.get('/api/positions', {
        params: {
          search: params.search,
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

export function usePosition(id: number) {
  return useQuery<{ message: string; data: Position }, Error>({
    queryKey: ['position', id],
    queryFn: async () => {
      const response = await api.get(`/api/positions/${id}`);
      return response.data;
    },
    enabled: !!id,
  });
}

export function usePositionMutations() {
  const queryClient = useQueryClient();

  const createPosition = async (data: {
    name: string;
    code: string;
    base_salary: string;
    hourly_rate: string;
    description?: string;
    is_active?: boolean;
  }) => {
    const response = await api.post('/api/positions', data);
    await queryClient.invalidateQueries({ queryKey: ['positions'] });
    return response.data;
  };

  const updatePosition = async (
    id: number,
    data: {
      name?: string;
      code?: string;
      base_salary?: string;
      hourly_rate?: string;
      description?: string;
      is_active?: boolean;
    },
  ) => {
    const response = await api.put(`/api/positions/${id}`, data);
    await queryClient.invalidateQueries({ queryKey: ['positions'] });
    await queryClient.invalidateQueries({ queryKey: ['position', id] });
    return response.data;
  };

  const deletePosition = async (id: number) => {
    const response = await api.delete(`/api/positions/${id}`);
    await queryClient.invalidateQueries({ queryKey: ['positions'] });
    return response.data;
  };

  return { createPosition, updatePosition, deletePosition };
}