import { EmptyState } from '@/components/ui/empty-state';

export default function ProfilePage() {
  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold">Hồ sơ cá nhân</h1>
        <p className="text-muted-foreground">
          Thông tin cá nhân và công việc
        </p>
      </div>
      <EmptyState
        title="Chức năng sẽ được triển khai trong Phase 6"
        description="Hồ sơ cá nhân sẽ cho phép xem và chỉnh sửa thông tin nhân viên."
      />
    </div>
  );
}