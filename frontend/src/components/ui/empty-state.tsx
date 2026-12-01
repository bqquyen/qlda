import * as React from 'react';
import { cn } from '@/lib/utils';

interface EmptyStateProps {
  title: string;
  description?: string;
  action?: React.ReactNode;
  className?: string;
}

export function EmptyState({
  title,
  description,
  action,
  className,
}: EmptyStateProps) {
  return (
    <div className={cn('flex flex-col items-center justify-center py-12 text-center', className)}>
      <div className='h-16 w-16 rounded-full bg-muted flex items-center justify-center mb-4'>
        <svg className='h-8 w-8 text-muted-foreground' fill='none' viewBox='0 0 24 24' stroke='currentColor'>
          <path strokeLinecap='round' strokeLinejoin='round' strokeWidth='1' d='M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z' />
        </svg>
      </div>
      <h2 className='text-lg font-semibold text-foreground'>{title}</h2>
      {description && <p className='text-muted-foreground mt-2'>{description}</p>}
      {action && <div className='mt-6'>{action}</div>}
    </div>
  );
}
