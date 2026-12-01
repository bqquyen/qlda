import { useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';

export interface ProfileUser {
  id: number;
  name: string;
  email: string;
  role: {
    id: number;
    name: string;
    slug: string;
  };
  employee?: {
    id: number;
    employee_code: string;
    phone: string | null;
    address: string | null;
    date_of_birth: string | null;
    hire_date: string | null;
    is_active: boolean;
    store: {
      id: number;
      name: string;
    };
    position: {
      id: number;
      name: string;
      code: string;
    };
  };
}

export interface ProfileResponse {
  message: string;
  data: ProfileUser;
}

export function useProfile() {
  return useQuery<ProfileResponse, Error>({
    queryKey: ['profile'],
    queryFn: async () => {
      const response = await api.get('/api/profile');
      return response.data;
    },
  });
}

export function useProfileMutations() {
  const queryClient = useQueryClient();

  const updateProfile = async (data: {
    name: string;
    email: string;
    phone?: string;
    address?: string;
    date_of_birth?: string;
  }) => {
    const response = await api.put('/api/profile', data);
    queryClient.invalidateQueries({ queryKey: ['profile'] });
    return response.data;
  };

  const changePassword = async (data: {
    current_password: string;
    password: string;
    password_confirmation: string;
  }) => {
    const response = await api.post('/api/profile/change-password', data);
    return response.data;
  };

  return { updateProfile, changePassword };
}