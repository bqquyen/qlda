import Link from 'next/link';
import { EmptyState } from '@/components/ui/empty-state';

export default function PayrollPage() {
  return (
    <div className="space-y-6">
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold">Quản lý lương</h1>
          <p className="text-muted-foreground">
            Kỳ lương, tổng hợp giờ làm, tính lương
          </p>
        </div>
        <Link href="/payroll/create" className="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary-hover transition-colors">
          Tạo kỳ lương
        </Link>
      </div>
      <EmptyState
        title="Chức năng sẽ được triển khai trong Phase 5"
        description="Bảng lương sẽ có trạng thái Draft, Confirmed, Paid và quy tắc tính lương cấu hình được."
      />
    </div>
  );
}