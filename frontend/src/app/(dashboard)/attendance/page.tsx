'use client';

import { AttendanceManagement } from '@/components/hrm/attendance/attendance-management';
import { PersonalAttendance } from '@/components/hrm/attendance/personal-attendance';
import { Skeleton } from '@/components/ui/skeleton';
import { useProfile } from '@/hooks/profile/useProfile';
import { apiError } from '@/lib/api';

export default function AttendancePage() {
  const profile = useProfile();
  if (profile.isPending) return <div role="status" aria-label="Đang tải chấm công"><Skeleton className="h-52" /></div>;
  if (profile.isError) return <p role="alert" className="text-danger">{apiError(profile.error)}</p>;

  return profile.data.data.role.slug === 'employee' ? <PersonalAttendance /> : <AttendanceManagement />;
}
