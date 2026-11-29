import Link from 'next/link';
import { EmptyState } from '@/components/ui/empty-state';

export default function PositionsPage() {
  return (
    <div className="space-y-6">
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold">Quản lý chức vụ</h1>
          <p className="text-muted-foreground">
            Danh sách chức vụ và mức lương
          </p>
        </div>
        <Link href="/positions/create" className="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary/90 transition-colors">
          Thêm chức vụ
        </Link>
      </div>
      <EmptyState
        title="Chức năng sẽ được triển khai trong Phase 3"
        description="Quản lý chức vụ sẽ có đầy đủ CRUD và mức lương cơ bản/giờ."
      />
    </div>
  );
}