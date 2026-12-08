"use client";

import * as React from 'react';
import { useState } from 'react';
import Link from 'next/link';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { EmployeeForm } from '@/components/hrm/employee-form';
import { Plus } from 'lucide-react';
import { useEmployees, useEmployeeMutations } from '@/hooks/employees/useEmployees';
import { usePositions } from '@/hooks/positions/usePositions';
import { useStores } from '@/hooks/stores/useStores';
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

export default function EmployeesPage() {
  const { showToast } = useToast();
  const profile = useProfile();
  const stores = useStores({ per_page: 100 });
  const positions = usePositions({ per_page: 100 });
  const admin = profile.data?.data.role.slug === 'admin';
  const [search, setSearch] = useState('');
  const [storeFilter, setStoreFilter] = useState<number | undefined>(undefined);
  const [positionFilter, setPositionFilter] = useState<number | undefined>(undefined);
  const [isActiveFilter, setIsActiveFilter] = useState<boolean | undefined>(undefined);
  const [page, setPage] = useState(1);
  const [selectedEmployeeId, setSelectedEmployeeId] = useState<number | null>(null);
  const [confirmOpen, setConfirmOpen] = useState(false);
  const [formId, setFormId] = useState<number | null>(null);
  const formTrigger = React.useRef<HTMLElement | null>(null);

  function openForm(id: number) {
    formTrigger.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    setFormId(id);
  }

  const { data, isLoading, isError, error, refetch } = useEmployees({
    search: search || undefined,
    store_id: storeFilter,
    position_id: positionFilter,
    is_active: isActiveFilter,
    page,
    per_page: 15,
  });

  const { deleteEmployee } = useEmployeeMutations();

  const handleDelete = async (id: number) => {
    try {
      await deleteEmployee(id);
      showToast({ title: 'Xóa nhân viên thành công', variant: 'success' });
      if (data?.data.length === 1 && page > 1) setPage(page - 1);
      else void refetch();
      setConfirmOpen(false);
    } catch (error) {
      showToast({
        title: apiError(error),
        variant: 'destructive',
      });
    }
  };

  if (isError) return <p role="alert">{apiError(error)}</p>;

  if (isLoading) {
    return (
      <div className="space-y-6">
        <PageHeader title="Quản lý nhân viên" description="Danh sách, chi tiết, thêm/sửa/xóa nhân viên" />
        <div className="flex justify-center py-12">
          <Skeleton className="h-96 w-full" />
        </div>
      </div>
    );
  }

  const employees = data?.data || [];
  const meta = data?.meta || { current_page: 1, last_page: 1, per_page: 15, total: 0 };

  const employeeActions = (employee: (typeof employees)[number]) => (
    <div className="flex flex-wrap items-center justify-end gap-2">
      {(admin || employee.user?.role?.slug === 'employee') &&
      <Button asChild size="sm" variant="outline">
        <Link href={`/employees/${employee.id}/edit`} onNavigate={(event) => {
          event.preventDefault();
          openForm(employee.id);
        }} aria-label={`Sửa ${employee.name}`}>Sửa</Link>
      </Button>}
      {admin &&
      <Button
        size="sm"
        variant="destructive"
        aria-label={`Xóa ${employee.name}`}
        onClick={() => {
          setSelectedEmployeeId(employee.id);
          setConfirmOpen(true);
        }}
      >
        Xóa
      </Button>}
    </div>
  );

  return (
    <div className="space-y-6">
      <PageHeader
        title="Quản lý nhân viên"
        description="Danh sách, chi tiết, thêm/sửa/xóa nhân viên"
        actionLink={
          {
            href: '/employees/create',
            label: 'Thêm nhân viên',
            onNavigate: () => openForm(0),
            icon: <Plus className="h-4 w-4" />,
          }
        }
      />

      <div className="flex flex-col gap-4">
        <div className="flex flex-col md:flex-row md:items-center gap-4">
          <div className="flex-1 max-w-xl">
            <SearchInput value={search} onChange={(value) => { setSearch(value); setPage(1); }} placeholder="Tìm kiếm mã nhân viên, họ tên, email, điện thoại..." />
          </div>
          <div className="flex-1 max-w-md">
            <select
              value={storeFilter ?? ''}
              onChange={(e) => { setStoreFilter(e.target.value ? Number(e.target.value) : undefined); setPage(1); }}
              className="h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
              <option value="">Tất cả cửa hàng</option>
              {stores.data?.data.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
            </select>
          </div>
          <div className="flex-1 max-w-md">
            <select
              value={positionFilter ?? ''}
              onChange={(e) => { setPositionFilter(e.target.value ? Number(e.target.value) : undefined); setPage(1); }}
              className="h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
              <option value="">Tất cả chức vụ</option>
              {positions.data?.data.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
            </select>
          </div>
          <div className="flex-1 max-w-sm">
            <select
              value={isActiveFilter ? (isActiveFilter ? 'true' : 'false') : ''}
              onChange={(e) => {
                const val = e.target.value;
                setPage(1);
                setIsActiveFilter(val === '' ? undefined : val === 'true');
              }}
              className="h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
              <option value="">Tất cả trạng thái</option>
              <option value="true">Đang làm</option>
              <option value="false">Đã nghỉ</option>
            </select>
          </div>
        </div>

        <Card>
          <CardHeader>
            <CardTitle>Danh sách nhân viên</CardTitle>
          </CardHeader>
          <CardContent>
            {employees.length === 0 ? (
              <EmptyState
                title="Không có nhân viên nào"
                description="Không tìm thấy nhân viên nào phù hợp với bộ lọc hiện tại."
                action={
                  <Button onClick={() => { setSearch(''); setStoreFilter(undefined); setPositionFilter(undefined); setIsActiveFilter(undefined); setPage(1); }}>Xóa bộ lọc</Button>
                }
              />
            ) : (
              <>
              <ul className="divide-y rounded-md border sm:hidden">
                {employees.map((employee) => (
                  <li key={employee.id} className="space-y-2 p-3">
                    <div className="flex items-start justify-between gap-2">
                      <div className="min-w-0">
                        <p className="break-words font-semibold">{employee.name}</p>
                        <p className="text-sm text-muted-foreground">{employee.employee_code}</p>
                      </div>
                      <StatusBadge isActive={employee.is_active} />
                    </div>
                    <p className="break-words text-sm text-muted-foreground">
                      {[employee.position?.name, employee.store?.name].filter(Boolean).join(' · ')}
                    </p>
                    {employeeActions(employee)}
                  </li>
                ))}
              </ul>
              <div className="hidden overflow-x-auto rounded-md border border-border sm:block">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>Mã nhân viên</TableHead>
                      <TableHead>Họ tên</TableHead>
                      <TableHead>Email</TableHead>
                      <TableHead>Chức vụ</TableHead>
                      <TableHead>Cửa hàng</TableHead>
                      <TableHead>Trạng thái</TableHead>
                      <TableHead className="text-right">Hành động</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {employees.map((employee) => (
                      <TableRow key={employee.id} className="hover:bg-accent/50">
                        <TableCell className="font-medium">{employee.employee_code}</TableCell>
                        <TableCell className="whitespace-nowrap">{employee.name}</TableCell>
                        <TableCell>{employee.email}</TableCell>
                        <TableCell>{employee.position?.name}</TableCell>
                        <TableCell>{employee.store?.name}</TableCell>
                        <TableCell>
                          <StatusBadge isActive={employee.is_active} />
                        </TableCell>
                        <TableCell className="text-right">
                          {employeeActions(employee)}
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
              </>
            )}
          </CardContent>
        </Card>

        <Pagination
          currentPage={meta.current_page || 1}
          lastPage={meta.last_page || 1}
          onPageChange={(page) => setPage(page)}
        />
      </div>

      <Dialog open={formId !== null} onOpenChange={(open) => { if (!open) setFormId(null); }}>
        <DialogContent className="max-w-2xl" aria-describedby={undefined} onCloseAutoFocus={(event) => {
          if (formTrigger.current?.isConnected) {
            event.preventDefault();
            formTrigger.current.focus();
          }
        }}>
          <DialogTitle>{formId ? 'Sửa nhân viên' : 'Thêm nhân viên'}</DialogTitle>
          {formId !== null && <EmployeeForm id={formId} onClose={() => setFormId(null)} />}
        </DialogContent>
      </Dialog>
      <ConfirmDialog
        open={confirmOpen}
        onOpenChange={setConfirmOpen}
        onConfirm={() => handleDelete(selectedEmployeeId!)}
        title="Xác nhận xóa nhân viên"
        description="Bạn có chắc chắn muốn xóa nhân viên này? Dữ liệu sẽ không thể khôi phục."
      />
    </div>
  );
}
