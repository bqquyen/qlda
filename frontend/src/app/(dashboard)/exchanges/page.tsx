import Link from 'next/link';
import { EmptyState } from '@/components/ui/empty-state';

export default function ExchangesPage() {
  return (
    <div className="space-y-6">
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold">Đổi ca làm</h1>
          <p className="text-muted-foreground">
            Gửi yêu cầu đổi ca và phê duyệt
          </p>
        </div>
        <Link href="/exchanges/create" className="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary-hover transition-colors">
          Yêu cầu đổi ca
        </Link>
      </div>
      <EmptyState
        title="Chức năng sẽ được triển khai trong Phase 4"
        description="Đổi ca chỉ cập nhật lịch sau khi được phê duyệt hợp lệ."
      />
    </div>
  );
}