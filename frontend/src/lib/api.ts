import axios from 'axios';

const API_URL = (process.env.NEXT_PUBLIC_API_URL || 'http://localhost:8000/api').replace(/\/api\/?$/, '').replace(/\/$/, '');

export const api = axios.create({
  baseURL: API_URL,
  withCredentials: true,
  withXSRFToken: true,
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
  },
});

api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401) {
      if (typeof window !== 'undefined') {
        window.dispatchEvent(new Event('auth:unauthorized'));
      }
    }
    return Promise.reject(error);
  },
);

export type { AxiosError } from 'axios';
export function apiError(error: unknown): string {
  if (axios.isAxiosError(error)) {
    const body = error.response?.data;
    const errors = body?.errors as Record<string, string[]> | undefined;
    return (errors && Object.values(errors).flat()[0]) || body?.message || 'Không thể kết nối đến máy chủ.';
  }
  return 'Không thể hoàn thành yêu cầu.';
}
