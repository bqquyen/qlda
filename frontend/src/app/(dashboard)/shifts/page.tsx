import Link from 'next/link';
import { EmptyState } from '@/components/ui/empty-state';

export default function ShiftsPage() {
  return (
    <div className="space-y-6">
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold">Quản lý ca làm</h1>
          <p className="text-muted-foreground">
            Tạo ca sáng, chiều, tối và phân công nhân viên
          </p>
        </div>
        <Link href="/shifts/create" className="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary/90 transition-colors">
          Thêm ca làm
        </Link>
      </div>
      <EmptyState
        title="Chức năng sẽ được triển khai trong Phase 4"
        description="Quản lý ca làm sẽ có kiểm tra trùng lịch và phân công nhân viên."
      />
    </div>
  );
}