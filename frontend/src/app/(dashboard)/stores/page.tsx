"use client";

import * as React from 'react';
import { useState } from 'react';
import { useRouter } from 'next/navigation';
import { Plus } from 'lucide-react';
import { useStores, useStoreMutations } from '@/hooks/stores/useStores';
import { useProfile } from '@/hooks/profile/useProfile';
import { apiError } from '@/lib/api';
import { PageHeader } from '@/components/ui/page-header';
import { SearchInput } from '@/components/ui/search-input';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { StatusBadge } from '@/components/ui/status-badge';
import { Pagination } from '@/components/ui/pagination';
import { ConfirmDialog } from '@/components/ui/confirm-dialog';
import { useToast } from '@/hooks/use-toast';
import { Skeleton } from '@/components/ui/skeleton';
import { EmptyState } from '@/components/ui/empty-state';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

export default function StoresPage() {
  const { showToast } = useToast();
  const router = useRouter();
  const profile = useProfile();
  const admin = profile.data?.data.role.slug === 'admin';
  const [search, setSearch] = useState('');
  const [isActiveFilter, setIsActiveFilter] = useState<string | undefined>(undefined);
  const activeFilterBoolean = isActiveFilter === undefined ? undefined : isActiveFilter === 'true';
  const [page, setPage] = useState(1);
  const [selectedStoreId, setSelectedStoreId] = useState<number | null>(null);
  const [confirmOpen, setConfirmOpen] = useState(false);

  const { data, isLoading, isError, error, refetch } = useStores({
    search: search || undefined,
    is_active: activeFilterBoolean,
    page,
    per_page: 15,
  });

  const { deleteStore } = useStoreMutations();

  const handleDelete = async (id: number) => {
    try {
      await deleteStore(id);
      showToast({ title: 'Xóa cửa hàng thành công', variant: 'success' });
      if (data?.data.length === 1 && page > 1) setPage(page - 1);
      else void refetch();
      setConfirmOpen(false);
    } catch (error) {
      const err = error as { response?: { data?: { message: string } } };
      showToast({
        title: err.response?.data?.message || 'Xóa cửa hàng thất bại',
        variant: 'destructive',
      });
    }
  };

  if (isError) return <p role="alert">{apiError(error)}</p>;

  if (isLoading) {
    return (
      <div className="space-y-6">
        <PageHeader title="Quản lý cửa hàng" description="Danh sách và thông tin các cửa hàng A Choén" />
        <div className="flex justify-center py-12">
          <Skeleton className="h-96 w-full" />
        </div>
      </div>
    );
  }

  const stores = data?.data || [];
  const meta = data?.meta || { current_page: 1, last_page: 1, per_page: 15, total: 0 };

  return (
    <div className="space-y-6">
      <PageHeader
        title="Quản lý cửa hàng"
        description="Danh sách và thông tin các cửa hàng A Choén"
        actionLink={admin ? {
            href: '/stores/create',
            label: 'Thêm cửa hàng',
            icon: <Plus className="h-4 w-4" />,
          } : undefined}
      />

      <div className="flex flex-col gap-4">
        <div className="flex flex-col md:flex-row md:items-center gap-4">
          <div className="flex-1 max-w-xl">
            <SearchInput value={search} onChange={(value) => { setSearch(value); setPage(1); }} placeholder="Tìm kiếm tên cửa hàng, địa chỉ, điện thoại..." />
          </div>
          <div className="flex-1 max-w-sm">
            <select
              value={isActiveFilter ?? ''}
              onChange={(e) => {
                const val = e.target.value;
                setPage(1);
                setIsActiveFilter(val === '' ? undefined : val);
              }}
              className="h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
              <option value="">Tất cả trạng thái</option>
              <option value="true">Hoạt động</option>
              <option value="false">Ngừng hoạt động</option>
            </select>
          </div>
        </div>

        <Card>
          <CardHeader>
            <CardTitle>Danh sách cửa hàng</CardTitle>
          </CardHeader>
          <CardContent>
            {stores.length === 0 ? (
              <EmptyState
                title="Không có cửa hàng nào"
                description="Không tìm thấy cửa hàng nào phù hợp với bộ lọc hiện tại."
                action={
                  <Button onClick={() => setSearch('')}>Xóa bộ lọc</Button>
                }
              />
            ) : (
              <div className="overflow-x-auto rounded-md border border-border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>Tên cửa hàng</TableHead>
                      <TableHead>Địa chỉ</TableHead>
                      <TableHead>Điện thoại</TableHead>
                      <TableHead>Quản lý</TableHead>
                      <TableHead>Nhân viên</TableHead>
                      <TableHead>Trạng thái</TableHead>
                      <TableHead className="text-right">Hành động</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {stores.map((store) => (
                      <TableRow key={store.id} className="hover:bg-accent/50">
                        <TableCell className="font-medium">{store.name}</TableCell>
                        <TableCell>{store.address}</TableCell>
                        <TableCell>{store.phone}</TableCell>
                        <TableCell>{store.manager_name}</TableCell>
                        <TableCell>{store.employee_count}</TableCell>
                        <TableCell>
                          <StatusBadge isActive={store.is_active} />
                        </TableCell>
                        <TableCell className="text-right">
                          {admin && <>
                          <Button
                            size="sm"
                            onClick={() => router.push(`/stores/${store.id}/edit`)}
                            className="text-sm"
                          >
                            Sửa
                          </Button>
                          <Button
                            size="sm"
                            variant="destructive"
                            onClick={() => {
                              setSelectedStoreId(store.id);
                              setConfirmOpen(true);
                            }}
                          >
                            Xóa
                          </Button>
                          </>}
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            )}
          </CardContent>
        </Card>

        <Pagination
          currentPage={meta.current_page || 1}
          lastPage={meta.last_page || 1}
          onPageChange={(page) => setPage(page)}
        />
      </div>

      <ConfirmDialog
        open={confirmOpen}
        onOpenChange={setConfirmOpen}
        onConfirm={() => handleDelete(selectedStoreId!)}
        title="Xác nhận xóa cửa hàng"
        description="Bạn có chắc chắn muốn xóa cửa hàng này? Tất cả nhân viên của cửa hàng này sẽ bị ảnh hưởng."
      />
    </div>
  );
}
