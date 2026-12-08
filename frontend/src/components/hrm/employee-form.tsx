'use client';

import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'next/navigation';
import { RecordForm } from '@/components/ui/record-form';
import { useEmployee, useEmployeeMutations } from '@/hooks/employees/useEmployees';
import { usePositions } from '@/hooks/positions/usePositions';
import { useProfile } from '@/hooks/profile/useProfile';
import { useStores } from '@/hooks/stores/useStores';
import { api, apiError } from '@/lib/api';

export function EmployeeForm({ id = 0, onClose }: { id?: number; onClose?: () => void }) {
  const router = useRouter();
  const employee = useEmployee(id);
  const profile = useProfile();
  const stores = useStores({ per_page: 100 });
  const positions = usePositions({ per_page: 100 });
  const roles = useQuery({
    queryKey: ['employee-roles'],
    queryFn: async () => (await api.get<{ data: { id: number; name: string }[] }>('/api/employees/roles')).data.data,
    enabled: !id,
  });
  const actions = useEmployeeMutations();
  const close = onClose ?? (() => router.push('/employees'));
  const error = employee.error || stores.error || positions.error || roles.error || profile.error;
  if (error) return <p role="alert">{apiError(error)}</p>;
  if (employee.isLoading || stores.isLoading || positions.isLoading || roles.isLoading || profile.isLoading) return <p>Đang tải...</p>;

  const row = employee.data?.data;
  const manager = profile.data?.data.role.slug === 'manager';
  const managerStore = profile.data?.data.employee?.store.id;
  const fields = [
    { name: 'name', label: 'Họ tên', required: true, maxLength: 100, value: row?.name },
    { name: 'email', label: 'Email', type: 'email', required: true, maxLength: 150, value: row?.email },
    ...(!id ? [
      { name: 'password', label: 'Mật khẩu', type: 'password', required: true },
      { name: 'role_id', label: 'Vai trò', required: true, value: manager ? roles.data?.[0]?.id : undefined, options: roles.data ?? [] },
    ] : []),
    ...(!manager ? [
      { name: 'store_id', label: 'Cửa hàng', required: true, value: row?.store?.id, options: stores.data?.data ?? [] },
      { name: 'pay_basis', label: 'Cách tính lương', value: row?.pay_basis, options: [
        { id: 'hourly', name: 'Theo giờ' }, { id: 'fixed', name: 'Cố định theo tháng' },
      ] },
    ] : []),
    { name: 'position_id', label: 'Chức vụ', required: true, value: row?.position?.id, options: positions.data?.data ?? [] },
    { name: 'employee_code', label: 'Mã nhân viên', required: true, maxLength: 20, value: row?.employee_code },
    { name: 'phone', label: 'Số điện thoại', maxLength: 20, value: row?.phone },
    { name: 'address', label: 'Địa chỉ', maxLength: 255, value: row?.address },
    { name: 'date_of_birth', label: 'Ngày sinh', type: 'date', value: row?.date_of_birth?.slice(0, 10) },
    { name: 'hire_date', label: 'Ngày vào làm', type: 'date', value: row?.hire_date?.slice(0, 10) },
    { name: 'is_active', label: 'Hoạt động', type: 'checkbox', value: row?.is_active ?? true },
  ];

  return <RecordForm title={onClose ? undefined : id ? 'Sửa nhân viên' : 'Thêm nhân viên'} fields={fields} close={close} save={(form) => {
    const basis = form.get('pay_basis');
    const payBasis: 'hourly' | 'fixed' | null = basis === 'hourly' || basis === 'fixed' ? basis : null;
    const data = {
      ...(!manager ? { pay_basis: payBasis } : {}),
      name: String(form.get('name')), email: String(form.get('email')),
      position_id: Number(form.get('position_id')), employee_code: String(form.get('employee_code')),
      phone: String(form.get('phone')), address: String(form.get('address')),
      date_of_birth: String(form.get('date_of_birth')), hire_date: String(form.get('hire_date')),
      is_active: form.has('is_active'),
    };
    const storeId = manager ? managerStore : Number(form.get('store_id'));
    return id ? actions.updateEmployee(id, { ...data, store_id: manager ? undefined : storeId })
      : actions.createEmployee({ ...data, store_id: storeId ?? 0, password: String(form.get('password')), role_id: Number(form.get('role_id')) });
  }} />;
}
