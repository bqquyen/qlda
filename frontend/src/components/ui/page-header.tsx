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
    <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{title}</h1>
        {description && <p className="text-muted-foreground">{description}</p>}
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
    </div>
  );
}