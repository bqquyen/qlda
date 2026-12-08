import * as React from 'react';
import Link from 'next/link';
import { Button } from './button';

interface PageHeaderProps {
  title: string;
  description?: string;
  actionLink?: {
    href: string;
    label: string;
    icon?: React.ReactNode;
    onNavigate?: () => void;
  };
}

export function PageHeader({ title, description, actionLink }: PageHeaderProps) {
  return (
    <header className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
      <div>
        <h1 className="text-2xl font-semibold tracking-tight text-foreground">{title}</h1>
        {description && <p className="mt-1 text-sm text-muted-foreground">{description}</p>}
      </div>
      {actionLink && (
        <Button asChild className="gap-2 self-start md:self-auto">
          <Link href={actionLink.href} onNavigate={actionLink.onNavigate
            ? (event) => {
                event.preventDefault();
                actionLink.onNavigate?.();
              }
            : undefined}>
            {actionLink.icon}
            {actionLink.label}
          </Link>
        </Button>
      )}
    </header>
  );
}