import Link from 'next/link';
import { EmptyState } from '@/components/ui/empty-state';

export default function LeavesPage() {
  return (
    <div className="space-y-6">
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold">Quản lý nghỉ phép</h1>
          <p className="text-muted-foreground">
            Yêu cầu nghỉ phép và phê duyệt
          </p>
        </div>
        <Link href="/leaves/create" className="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary-hover transition-colors">
          Yêu cầu nghỉ phép
        </Link>
      </div>
      <EmptyState
        title="Chức năng sẽ được triển khai trong Phase 4"
        description="Nghỉ phép sẽ có quy trình phê duyệt, trạng thái Pending/Approved/Rejected."
      />
    </div>
  );
}