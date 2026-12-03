import Link from 'next/link';
import { EmptyState } from '@/components/ui/empty-state';

export default function AttendancePage() {
  return (
    <div className="space-y-6">
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold">Quản lý chấm công</h1>
          <p className="text-muted-foreground">
            Check-in, check-out và lịch sử chấm công
          </p>
        </div>
        <Link href="/attendance/checkin" className="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary-hover transition-colors">
          Check-in
        </Link>
      </div>
      <EmptyState
        title="Chức năng sẽ được triển khai trong Phase 4"
        description="Chấm công sẽ có check-in/out, lịch sử, tổng số giờ làm, đi muộn, về sớm."
      />
    </div>
  );
}