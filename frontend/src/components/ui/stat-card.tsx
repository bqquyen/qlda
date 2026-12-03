import * as React from 'react';
import { cn } from '@/lib/utils';

interface StatCardProps {
  title: string;
  value: string | number;
  subtitle?: string;
  trend?: { value: string; positive: boolean };
  icon?: React.ReactNode;
  className?: string;
}

export function StatCard({
  title,
  value,
  subtitle,
  trend,
  icon,
  className,
}: StatCardProps) {
  return (
    <div
      className={cn(
        'rounded-lg border border-border bg-card text-card-foreground p-4 xl:p-5',
        className,
      )}
    >
      <div className='flex flex-col space-y-3'>
        <div className='flex items-center justify-between gap-2'>
          <p className='text-sm text-muted-foreground'>{title}</p>
          {icon && <div className='p-2 rounded-md shrink-0 bg-accent text-accent-foreground'>{icon}</div>}
        </div>
        <div className='text-3xl font-semibold tabular-nums text-foreground'>{value}</div>
        {subtitle && <p className='text-sm text-muted-foreground'>{subtitle}</p>}
        {trend && (
          <div className={cn('flex items-center gap-1 text-xs font-medium', trend.positive ? 'text-success-ink' : 'text-danger')}>
            {trend.positive ? '↑' : '↓'} {trend.value}
          </div>
        )}
      </div>
    </div>
  );
}
