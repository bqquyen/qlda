import * as React from 'react';
import { cn } from '@/lib/utils';

interface ErrorStateProps {
  title?: string;
  description?: string;
  onRetry?: () => void;
  className?: string;
}

export function ErrorState({
  title = 'Có lỗi xảy ra',
  description,
  onRetry,
  className,
}: ErrorStateProps) {
  return (
    <div className={cn('flex flex-col items-center justify-center py-12 text-center', className)}>
      <div className='h-16 w-16 rounded-full bg-destructive/10 flex items-center justify-center mb-4'>
        <svg className='h-8 w-8 text-destructive' fill='none' viewBox='0 0 24 24' stroke='currentColor'>
          <path strokeLinecap='round' strokeLinejoin='round' strokeWidth='1' d='M6 18L18 6M6 6l12 12' />
        </svg>
      </div>
      <h2 className='text-lg font-semibold text-foreground'>{title}</h2>
      {description && <p className='text-muted-foreground mt-2'>{description}</p>}
      {onRetry && (
        <button
          onClick={onRetry}
          className='mt-6 inline-flex items-center gap-2 rounded-md border border-input bg-background px-4 py-2 text-sm font-medium text-foreground hover:bg-accent transition-colors'
        >
          <svg className='h-4 w-4' fill='none' viewBox='0 0 24 24' stroke='currentColor'>
            <path strokeLinecap='round' strokeLinejoin='round' strokeWidth='1' d='M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15' />
          </svg>
          Thử lại
        </button>
      )}
    </div>
  );
}
