import type { ReactNode } from 'react';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

export function Panel({
  title,
  subtitle,
  actions,
  children,
  className = '',
  bodyClassName = '',
  id,
}: {
  title?: string;
  subtitle?: string;
  actions?: ReactNode;
  children: ReactNode;
  className?: string;
  bodyClassName?: string;
  id?: string;
}) {
  return (
    <Card id={id} className={`rounded-lg border border-garis bg-panel shadow-card ${className}`}>
      {(title || actions) && (
        <CardHeader className="flex flex-row items-start justify-between gap-3 space-y-0 border-b border-garis px-5 py-4">
          <div>
            {title && <CardTitle className="font-display text-base font-bold tracking-tight text-tinta">{title}</CardTitle>}
            {subtitle && <CardDescription className="mt-0.5 text-xs text-tinta2">{subtitle}</CardDescription>}
          </div>
          {actions && <div className="flex shrink-0 items-center gap-2">{actions}</div>}
        </CardHeader>
      )}
      <CardContent className={`p-5 ${bodyClassName}`}>{children}</CardContent>
    </Card>
  );
}