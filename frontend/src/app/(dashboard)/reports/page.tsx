import { EmptyState } from '@/components/ui/empty-state';

export default function ReportsPage() {
  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold">Báo cáo và thống kê</h1>
        <p className="text-muted-foreground">
          Thống kê nhân viên, chấm công, nghỉ phép, ca làm, tiền lương
        </p>
      </div>
      <EmptyState
        title="Chức năng sẽ được triển khai trong Phase 5"
        description="Báo cáo sẽ có lọc theo khoảng thời gian và biểu đồ thống kê."
      />
    </div>
  );
}