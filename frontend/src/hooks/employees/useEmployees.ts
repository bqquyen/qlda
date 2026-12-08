import { useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';

export interface Employee {
  id: number;
  employee_code: string;
  name: string | null;
  email: string | null;
  phone: string | null;
  address: string | null;
  date_of_birth: string | null;
  hire_date: string | null;
  is_active: boolean;
  pay_basis?: 'hourly' | 'fixed' | null;
  store?: {
    id: number;
    name: string;
  };
  position?: {
    id: number;
    name: string;
    code: string;
  };
  user?: {
    id: number;
    name: string;
    email: string;
    role?: {
      id: number;
      name: string;
      slug: string;
    };
  };
  created_at: string;
  updated_at: string;
}

export interface EmployeeListResponse {
  data: Employee[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
  };
}

export interface UseEmployeesParams {
  search?: string;
  store_id?: number;
  position_id?: number;
  is_active?: boolean;
  sort?: string;
  direction?: 'asc' | 'desc';
  per_page?: number;
  page?: number;
}

export function useEmployees(params: UseEmployeesParams = {}) {
  return useQuery<EmployeeListResponse, Error>({
    queryKey: ['employees', params],
    queryFn: async () => {
      const response = await api.get('/api/employees', {
        params: {
          search: params.search,
          store_id: params.store_id,
          position_id: params.position_id,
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

export function useEmployee(id: number) {
  return useQuery<{ message: string; data: Employee }, Error>({
    queryKey: ['employee', id],
    queryFn: async () => {
      const response = await api.get(`/api/employees/${id}`);
      return response.data;
    },
    enabled: !!id,
  });
}

export function useEmployeeMutations() {
  const queryClient = useQueryClient();

  const createEmployee = async (data: {
    name: string;
    email: string;
    password: string;
    store_id: number;
    position_id: number;
    employee_code: string;
    phone?: string;
    address?: string;
    date_of_birth?: string;
    hire_date?: string;
    pay_basis?: Employee['pay_basis'];
    is_active?: boolean;
    role_id: number;
  }) => {
    const response = await api.post('/api/employees', data);
    await queryClient.invalidateQueries({ queryKey: ['employees'] });
    await queryClient.invalidateQueries({ queryKey: ['dashboard'] });
    return response.data;
  };

  const updateEmployee = async (
    id: number,
    data: {
      name?: string;
      email?: string;
      password?: string;
      store_id?: number;
      position_id?: number;
      employee_code?: string;
      phone?: string;
      address?: string;
      date_of_birth?: string;
      hire_date?: string;
      pay_basis?: Employee['pay_basis'];
      is_active?: boolean;
    },
  ) => {
    const response = await api.put(`/api/employees/${id}`, data);
    await queryClient.invalidateQueries({ queryKey: ['employees'] });
    await queryClient.invalidateQueries({ queryKey: ['employee', id] });
    await queryClient.invalidateQueries({ queryKey: ['dashboard'] });
    return response.data;
  };

  const deleteEmployee = async (id: number) => {
    const response = await api.delete(`/api/employees/${id}`);
    await queryClient.invalidateQueries({ queryKey: ['employees'] });
    await queryClient.invalidateQueries({ queryKey: ['dashboard'] });
    return response.data;
  };

  return { createEmployee, updateEmployee, deleteEmployee };
}