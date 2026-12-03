import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Button } from '@/components/ui/button';
import type { Attendance, AttendanceStatus } from '@/hooks/attendance/useAttendance';

const timezone = 'Asia/Ho_Chi_Minh';

export const statusLabels: Record<AttendanceStatus, string> = {
  not_checked_in: 'Chưa vào ca',
  checked_in: 'Đang làm',
  completed: 'Đã hoàn tất',
  missing_checkout: 'Thiếu giờ ra',
  absent: 'Vắng mặt',
  requires_reconciliation: 'Cần đối soát',
};

export const selectClass = 'h-10 min-w-0 w-full rounded-md border border-input bg-background px-3 text-sm focus-visible:outline-ring';

export function timestamp(value: string | null) {
  if (!value) return '—';
  return new Intl.DateTimeFormat('vi-VN', {
    timeZone: timezone, hour: '2-digit', minute: '2-digit', second: '2-digit',
    day: '2-digit', month: '2-digit', year: 'numeric', hour12: false,
  }).format(new Date(value));
}

export function duration(seconds: number | null) {
  if (seconds === null) return '—';
  const hours = Math.floor(seconds / 3600);
  const minutes = Math.floor(seconds / 60) % 60;
  return [hours ? hours + ' giờ' : '', minutes ? minutes + ' phút' : '', seconds % 60 ? seconds % 60 + ' giây' : '']
    .filter(Boolean).join(' ') || '0 phút';
}

export function Status({ row }: { row: Attendance }) {
  const { status } = row;
  const variant = status === 'completed' || status === 'checked_in' ? 'success'
    : status === 'missing_checkout' || status === 'absent' || status === 'requires_reconciliation' ? 'warning' : 'secondary';

  return (
    <div className="space-y-1">
      <Badge variant={variant}>{statusLabels[status]}</Badge>
      {row.reconciliation_reason === 'approved_leave_overlap' && (
        <p className="text-xs text-muted-foreground">Giờ chấm công thực tế trùng với thời gian nghỉ phép đã duyệt.</p>
      )}
      {row.reconciliation_reason === 'overlapping_intervals' && (
        <p className="text-xs text-muted-foreground">Giờ chấm công thực tế trùng với một lượt chấm công khác.</p>
      )}
    </div>
  );
}

export function Flags({ row }: { row: Attendance }) {
  return (
    <div className="flex flex-wrap gap-1">
      {!!row.late_minutes && <Badge variant="warning">Muộn {row.late_minutes} phút</Badge>}
      {!!row.early_leave_minutes && <Badge variant="warning">Về sớm {row.early_leave_minutes} phút</Badge>}
      {!row.late_minutes && !row.early_leave_minutes && <span className="text-muted-foreground">—</span>}
    </div>
  );
}

export function AttendanceTable({ rows, onReview }: { rows: Attendance[]; onReview?: (id: number) => void }) {
  return (
    <div tabIndex={0} role="region" aria-label="Bảng chấm công" className="overflow-x-auto rounded-lg border bg-card focus-visible:outline-ring">
      <Table className="min-w-175">
        <TableHeader>
          <TableRow>
            {onReview && <TableHead>Nhân viên</TableHead>}
            <TableHead>Ca và cửa hàng</TableHead>
            <TableHead>Giờ dự kiến</TableHead>
            <TableHead>Giờ thực tế</TableHead>
            <TableHead>Thời lượng</TableHead>
            <TableHead>Trạng thái</TableHead>
            {onReview && <TableHead>Thao tác</TableHead>}
          </TableRow>
        </TableHeader>
        <TableBody>
          {rows.map((row) => (
            <TableRow key={row.schedule_id}>
              {onReview && <TableCell><div className="font-medium">{row.employee.name ?? '—'}</div><span className="text-xs text-muted-foreground">{row.employee.code}</span></TableCell>}
              <TableCell><div className="font-medium">{row.shift.name}</div><span className="text-xs text-muted-foreground">{row.store.name}</span></TableCell>
              <TableCell className="whitespace-nowrap">
                <div>{timestamp(row.scheduled_start_at)}</div><div>{timestamp(row.scheduled_end_at)}</div>
              </TableCell>
              <TableCell className="whitespace-nowrap">
                <div>Vào {timestamp(row.check_in_at)}</div><div>Ra {timestamp(row.check_out_at)}</div>
              </TableCell>
              <TableCell className="whitespace-nowrap">{duration(row.actual_work_seconds)}</TableCell>
              <TableCell><div className="space-y-1"><Status row={row} /><Flags row={row} /></div></TableCell>
              {onReview && <TableCell><Button variant="outline" size="sm" onClick={() => onReview(row.schedule_id)}>Xem chi tiết</Button></TableCell>}
            </TableRow>
          ))}
        </TableBody>
      </Table>
    </div>
  );
}
