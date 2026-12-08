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
    const status = error.response?.status;
    if (status === 403) return 'Bạn không có quyền thực hiện thao tác này.';
    if (status === 404) return 'Không tìm thấy dữ liệu yêu cầu.';
    if (status === 419) return 'Phiên đã hết hạn. Hãy tải lại trang và thử lại.';
    if (status && status >= 500) return 'Máy chủ đang gặp sự cố. Hãy thử lại sau.';
    const body = error.response?.data;
    const errors = body?.errors as Record<string, string[]> | undefined;
    return (errors && Object.values(errors).flat()[0]) || body?.message || 'Không thể kết nối đến máy chủ.';
  }
  return 'Không thể hoàn thành yêu cầu.';
}
