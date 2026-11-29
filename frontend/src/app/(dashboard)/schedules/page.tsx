import { EmptyState } from '@/components/ui/empty-state';

export default function SchedulesPage() {
  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold">Lịch làm việc</h1>
        <p className="text-muted-foreground">
          Calendar theo ngày, tuần và tháng, phân công ca làm
        </p>
      </div>
      <EmptyState
        title="Chức năng sẽ được triển khai trong Phase 4"
        description="Lịch làm việc sẽ có FullCalendar, lọc theo cửa hàng và nhân viên."
      />
    </div>
  );
}