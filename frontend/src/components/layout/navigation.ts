import {
  LayoutDashboard, Users, Store, Briefcase, Clock, Calendar, FileCheck,
  CreditCard, BarChart3, Settings, ArrowLeftRight, CalendarOff, User,
} from 'lucide-react';

const groups = [
  { items: [{ name: 'Tổng quan', href: '/dashboard', icon: LayoutDashboard }] },
  {
    label: 'Nhân sự',
    items: [
      { name: 'Nhân viên', href: '/employees', icon: Users, management: true },
      { name: 'Cửa hàng', href: '/stores', icon: Store, management: true },
      { name: 'Chức vụ', href: '/positions', icon: Briefcase, management: true },
      { name: 'Ca làm', href: '/shifts', icon: Clock, management: true },
      { name: 'Lịch làm việc', href: '/schedules', icon: Calendar },
    ],
  },
  {
    label: 'Nghiệp vụ',
    items: [
      { name: 'Chấm công', href: '/attendance', icon: FileCheck },
      { name: 'Nghỉ phép', href: '/leaves', icon: CalendarOff },
      { name: 'Đổi ca', href: '/exchanges', icon: ArrowLeftRight },
      { name: 'Bảng lương', href: '/payroll', icon: CreditCard },
      { name: 'Báo cáo', href: '/reports', icon: BarChart3, management: true },
      { name: 'Cài đặt', href: '/settings', icon: Settings },
    ],
  },
];

export function navigationFor(role?: string) {
  return groups.map(({ label, items }) => ({
    label,
    items: items.filter((item) => (role !== 'employee' || !('management' in item && item.management))
      && (role !== 'manager' || item.href !== '/payroll')).map((item) => ({
      ...item,
      name: role === 'employee' ? ({
        '/schedules': 'Lịch làm việc của tôi',
        '/payroll': 'Phiếu lương của tôi',
      } as Record<string, string>)[item.href] ?? item.name : item.name,
    })),
  })).filter(({ items }) => items.length > 0);
}

export function destinationsFor(role?: string) {
  return [...navigationFor(role).flatMap(({ items }) => items),
    { name: 'Hồ sơ cá nhân', href: '/profile', icon: User }];
}
