import { EmptyState } from '@/components/ui/empty-state';

export default function SettingsPage() {
  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold">Cài đặt hệ thống</h1>
        <p className="text-muted-foreground">
          Cấu hình hệ thống và quản trị
        </p>
      </div>
      <EmptyState
        title="Chức năng sẽ được triển khai trong Phase 3"
        description="Cài đặt sẽ bao gồm quản lý tài khoản và phân quyền."
      />
    </div>
  );
}