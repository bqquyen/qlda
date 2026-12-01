import * as React from 'react';
import Link from 'next/link';

interface PageHeaderProps {
  title: string;
  description?: string;
  actionLink?: {
    href: string;
    label: string;
    icon?: React.ReactNode;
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
        <Link
          href={actionLink.href}
          className="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary/90 transition-colors"
        >
          {actionLink.icon}
          {actionLink.label}
        </Link>
      )}
    </div>
  );
}