import * as React from 'react';
import { cn } from '@/lib/utils';

interface StatusBadgeProps {
  isActive: boolean;
  className?: string;
}

export function StatusBadge({ isActive, className }: StatusBadgeProps) {
  return (
    <span
      className={cn(
        'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold transition-colors',
        isActive
          ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200'
          : 'bg-muted text-muted-foreground dark:bg-muted/50 dark:text-muted',
        className,
      )}
    >
      {isActive ? 'Đang làm' : 'Đã nghỉ'}
    </span>
  );
}