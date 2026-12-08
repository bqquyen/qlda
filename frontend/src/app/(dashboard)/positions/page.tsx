'use client';

import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { PageHeader } from '@/components/ui/page-header';
import { Pagination } from '@/components/ui/pagination';
import { RecordForm } from '@/components/ui/record-form';
import { SearchInput } from '@/components/ui/search-input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePositions, usePositionMutations, type Position } from '@/hooks/positions/usePositions';
import { useProfile } from '@/hooks/profile/useProfile';
import { apiError } from '@/lib/api';

export default function PositionsPage() {
  const [editing, setEditing] = useState<Position | null>();
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [error, setError] = useState('');
  const positions = usePositions({ search: search || undefined, page });
  const admin = useProfile().data?.data.role.slug === 'admin';
  const actions = usePositionMutations();

  return (
    <div className="space-y-4">
      <PageHeader title="Quản lý chức vụ" description={admin ? "Danh sách chức vụ và mức lương" : undefined} />
      {admin && editing === undefined && <Button onClick={() => setEditing(null)}>Thêm chức vụ</Button>}
      {admin && editing !== undefined && <RecordForm key={editing?.id ?? 'new'} title={editing ? 'Sửa chức vụ' : 'Thêm chức vụ'}
        close={() => setEditing(undefined)}
        fields={[
          { name: 'name', label: 'Tên chức vụ', required: true, maxLength: 100, value: editing?.name },
          { name: 'code', label: 'Mã chức vụ', required: true, maxLength: 20, value: editing?.code },
          { name: 'base_salary', label: 'Lương cơ bản', required: true, type: 'number', min: 0, value: editing?.base_salary },
          { name: 'hourly_rate', label: 'Lương theo giờ', required: true, type: 'number', min: 0, value: editing?.hourly_rate },
          { name: 'description', label: 'Mô tả', maxLength: 255, value: editing?.description },
          { name: 'is_active', label: 'Hoạt động', type: 'checkbox', value: editing?.is_active ?? true },
        ]}
        save={(form) => {
          const data = {
            name: String(form.get('name')), code: String(form.get('code')), description: String(form.get('description')),
            base_salary: String(form.get('base_salary')), hourly_rate: String(form.get('hourly_rate')),
            is_active: form.has('is_active'),
          };
          return editing ? actions.updatePosition(editing.id, data) : actions.createPosition(data);
        }} />}
      <SearchInput value={search} onChange={(value) => { setSearch(value); setPage(1); }} placeholder="Tìm chức vụ" />
      {positions.isLoading && <p role="status">Đang tải...</p>}
      {(error || positions.isError) && <p role="alert">{error || apiError(positions.error)}</p>}
      {positions.data && <div className="overflow-x-auto rounded-lg border bg-card"><Table>
        <TableHeader><TableRow>
          <TableHead>Chức vụ</TableHead><TableHead>Mã</TableHead>
          {admin && <><TableHead>Lương cơ bản</TableHead><TableHead>Lương theo giờ</TableHead><TableHead>Thao tác</TableHead></>}
        </TableRow></TableHeader>
        <TableBody>
          {positions.data.data.map((position) => <TableRow key={position.id}>
            <TableCell>{position.name}{!position.is_active && <Badge className="ml-2" variant="secondary">Ngừng hoạt động</Badge>}</TableCell><TableCell>{position.code}</TableCell>
            {admin && <>
              <TableCell>{position.base_salary === undefined ? '—' : Number(position.base_salary).toLocaleString('vi-VN')}</TableCell>
              <TableCell>{position.hourly_rate === undefined ? '—' : Number(position.hourly_rate).toLocaleString('vi-VN')}</TableCell>
            </>}
            {admin && <TableCell className="space-x-2">
              <Button size="sm" variant="outline" onClick={() => setEditing(position)}>Sửa</Button>
              <Button size="sm" variant="destructive" onClick={async () => {
                if (!window.confirm('Xóa chức vụ này?')) return;
                setError('');
                try {
                  await actions.deletePosition(position.id);
                  if (positions.data.data.length === 1 && page > 1) setPage(page - 1);
                } catch (error) {
                  setError(apiError(error));
                }
              }}>Xóa</Button>
            </TableCell>}
          </TableRow>)}
          {!positions.data.data.length && <TableRow><TableCell colSpan={admin ? 5 : 2}>Không có chức vụ.</TableCell></TableRow>}
        </TableBody>
      </Table></div>}
      {positions.data && positions.data.meta.last_page > 1 && <Pagination currentPage={page}
        lastPage={positions.data.meta.last_page} onPageChange={setPage} />}
    </div>
  );
}
