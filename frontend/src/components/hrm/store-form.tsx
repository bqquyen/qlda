'use client';

import { useRouter } from 'next/navigation';
import { RecordForm } from '@/components/ui/record-form';
import { useStore, useStoreMutations } from '@/hooks/stores/useStores';
import { useProfile } from '@/hooks/profile/useProfile';
import { apiError } from '@/lib/api';

export function StoreForm({ id = 0 }: { id?: number }) {
  const router = useRouter();
  const store = useStore(id);
  const profile = useProfile();
  const actions = useStoreMutations();
  if (store.isError || profile.isError) return <p role="alert">{apiError(store.error || profile.error)}</p>;
  if (store.isLoading || profile.isLoading) return <p>Đang tải...</p>;
  if (profile.data?.data.role.slug !== 'admin') return <p role="alert">Bạn không có quyền quản lý cửa hàng.</p>;
  const row = store.data?.data;

  return <RecordForm title={id ? 'Sửa cửa hàng' : 'Thêm cửa hàng'} close={() => router.push('/stores')}
    fields={[
      { name: 'name', label: 'Tên cửa hàng', required: true, maxLength: 150, value: row?.name },
      { name: 'address', label: 'Địa chỉ', required: true, maxLength: 255, value: row?.address },
      { name: 'phone', label: 'Số điện thoại', required: true, maxLength: 20, value: row?.phone },
      { name: 'email', label: 'Email', type: 'email', maxLength: 150, value: row?.email },
      { name: 'manager_name', label: 'Quản lý', maxLength: 100, value: row?.manager_name },
      { name: 'is_active', label: 'Hoạt động', type: 'checkbox', value: row?.is_active ?? true },
    ]}
    save={(form) => {
      const data = {
        name: String(form.get('name')), address: String(form.get('address')), phone: String(form.get('phone')),
        email: String(form.get('email')), manager_name: String(form.get('manager_name')), is_active: form.has('is_active'),
      };
      return id ? actions.updateStore(id, data) : actions.createStore(data);
    }} />;
}
