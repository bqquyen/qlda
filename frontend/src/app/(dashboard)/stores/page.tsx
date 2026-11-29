import Link from 'next/link';
import { EmptyState } from '@/components/ui/empty-state';

export default function StoresPage() {
  return (
    <div className="space-y-6">
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold">Quản lý cửa hàng</h1>
          <p className="text-muted-foreground">
            Danh sách và thông tin các cửa hàng A Choén
          </p>
        </div>
        <Link href="/stores/create" className="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary/90 transition-colors">
          Thêm cửa hàng
        </Link>
      </div>
      <EmptyState
        title="Chức năng sẽ được triển khai trong Phase 3"
        description="Quản lý cửa hàng sẽ có đầy đủ CRUD và danh sách nhân viên thuộc cửa hàng."
      />
    </div>
  );
}