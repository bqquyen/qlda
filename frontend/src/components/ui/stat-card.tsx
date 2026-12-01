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
        'rounded-xl border border-card bg-card text-card-foreground shadow-sm p-6',
        className,
      )}
    >
      <div className='flex flex-col space-y-2'>
        <div className='flex items-center justify-between'>
          <p className='text-sm text-muted-foreground'>{title}</p>
          {icon && <div className='p-2 rounded-md bg-primary/10 text-primary'>{icon}</div>}
        </div>
        <div className='text-2xl font-semibold text-foreground'>{value}</div>
        {subtitle && <p className='text-sm text-muted-foreground'>{subtitle}</p>}
        {trend && (
          <div className={cn('flex items-center gap-1 text-xs font-medium', trend.positive ? 'text-emerald-600 dark:text-emerald-400' : 'text-destructive')}>
            {trend.positive ? '↑' : '↓'} {trend.value}
          </div>
        )}
      </div>
    </div>
  );
}
