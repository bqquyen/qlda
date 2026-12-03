import { useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';

export interface Store {
  id: number;
  name: string;
  address: string;
  phone: string;
  email: string | null;
  manager_name: string | null;
  is_active: boolean;
  employee_count: number;
  created_at: string;
  updated_at: string;
}

export interface StoreListResponse {
  data: Store[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
  };
}

export interface UseStoresParams {
  search?: string;
  is_active?: boolean;
  sort?: string;
  direction?: 'asc' | 'desc';
  per_page?: number;
  page?: number;
}

export function useStores(params: UseStoresParams = {}) {
  return useQuery<StoreListResponse, Error>({
    queryKey: ['stores', params],
    queryFn: async () => {
      const response = await api.get('/api/stores', {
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

export function useStore(id: number) {
  return useQuery<{ message: string; data: Store }, Error>({
    queryKey: ['store', id],
    queryFn: async () => {
      const response = await api.get(`/api/stores/${id}`);
      return response.data;
    },
    enabled: !!id,
  });
}

export function useStoreMutations() {
  const queryClient = useQueryClient();

  const createStore = async (data: {
    name: string;
    address: string;
    phone: string;
    email?: string;
    manager_name?: string;
    is_active?: boolean;
  }) => {
    const response = await api.post('/api/stores', data);
    await queryClient.invalidateQueries({ queryKey: ['stores'] });
    await queryClient.invalidateQueries({ queryKey: ['dashboard'] });
    return response.data;
  };

  const updateStore = async (
    id: number,
    data: {
      name?: string;
      address?: string;
      phone?: string;
      email?: string;
      manager_name?: string;
      is_active?: boolean;
    },
  ) => {
    const response = await api.put(`/api/stores/${id}`, data);
    await queryClient.invalidateQueries({ queryKey: ['stores'] });
    await queryClient.invalidateQueries({ queryKey: ['store', id] });
    await queryClient.invalidateQueries({ queryKey: ['dashboard'] });
    return response.data;
  };

  const deleteStore = async (id: number) => {
    const response = await api.delete(`/api/stores/${id}`);
    await queryClient.invalidateQueries({ queryKey: ['stores'] });
    await queryClient.invalidateQueries({ queryKey: ['dashboard'] });
    return response.data;
  };

  return { createStore, updateStore, deleteStore };
}