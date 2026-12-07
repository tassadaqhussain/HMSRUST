import * as React from 'react';
import { ChevronRight } from 'lucide-react';
import { cn } from '../lib/cn';

export interface BreadcrumbItem {
  label: string;
  href?: string;
  onClick?: () => void;
}

export interface PageHeaderProps {
  title: string;
  description?: string;
  breadcrumbs?: BreadcrumbItem[];
  actions?: React.ReactNode;
  className?: string;
}

export function PageHeader({ title, description, breadcrumbs, actions, className }: PageHeaderProps) {
  return (
    <div className={cn('mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between', className)}>
      <div className="min-w-0">
        {breadcrumbs && breadcrumbs.length > 0 && (
          <nav aria-label="Breadcrumb" className="mb-1 flex flex-wrap items-center gap-1 text-[12px] text-[#475569]">
            {breadcrumbs.map((crumb, idx) => (
              <React.Fragment key={`${crumb.label}-${idx}`}>
                {idx > 0 && <ChevronRight className="h-3.5 w-3.5 text-[#94A3B8]" aria-hidden="true" />}
                {crumb.onClick ? (
                  <button type="button" onClick={crumb.onClick} className="hover:text-[#0F172A] cursor-pointer">
                    {crumb.label}
                  </button>
                ) : (
                  <span className={idx === breadcrumbs.length - 1 ? 'font-medium text-[#0F172A]' : ''}>{crumb.label}</span>
                )}
              </React.Fragment>
            ))}
          </nav>
        )}
        <h1 className="text-[24px] font-semibold tracking-[-0.015em] text-[#0F172A] leading-tight">{title}</h1>
        {description && <p className="mt-1 text-[14px] text-[#475569]">{description}</p>}
      </div>
      {actions && <div className="flex flex-wrap items-center gap-2 shrink-0">{actions}</div>}
    </div>
  );
}

export interface MetricCardProps {
  label: string;
  value: string | number;
  hint?: string;
  icon?: React.ReactNode;
}

export function MetricCard({ label, value, hint, icon }: MetricCardProps) {
  return (
    <div className="rounded-[8px] border border-[#E2E8F0] bg-white p-4">
      <div className="flex items-start justify-between gap-2">
        <span className="text-[13px] font-medium text-[#64748B]">{label}</span>
        {icon && <span className="text-[#475569]" aria-hidden="true">{icon}</span>}
      </div>
      <div className="mt-2 text-[24px] font-semibold text-[#0F172A] tabular-nums leading-none">{value}</div>
      {hint && <div className="mt-2 text-[12px] text-[#64748B]">{hint}</div>}
    </div>
  );
}
