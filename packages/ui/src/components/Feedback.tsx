import * as React from 'react';
import { AlertCircle, RefreshCw } from 'lucide-react';
import { cn } from '../lib/cn';
import { Label } from './Inputs';
import { Button } from './Button';

export interface FormFieldProps {
  label: string;
  htmlFor?: string;
  required?: boolean;
  error?: string;
  helperText?: string;
  children: React.ReactNode;
  className?: string;
}

export function FormField({ label, htmlFor, required, error, helperText, children, className }: FormFieldProps) {
  return (
    <div className={cn('space-y-1.5', className)}>
      <Label htmlFor={htmlFor}>
        {label}
        {required && (
          <span className="ml-0.5 text-[#DC2626]" aria-hidden="true">
            *
          </span>
        )}
      </Label>
      {children}
      {error ? (
        <p role="alert" className="text-[12px] font-medium text-[#DC2626]">
          {error}
        </p>
      ) : helperText ? (
        <p className="text-[12px] text-[#64748B]">{helperText}</p>
      ) : null}
    </div>
  );
}

export function Alert({
  variant = 'info',
  title,
  children,
  className,
}: {
  variant?: 'info' | 'warning' | 'error' | 'success';
  title?: string;
  children: React.ReactNode;
  className?: string;
}) {
  const styles = {
    info: 'border-[#BAE6FD] bg-[#E0F2FE] text-[#0369A1]',
    warning: 'border-[#FDE68A] bg-[#FEF3C7] text-[#92400E]',
    error: 'border-[#FECACA] bg-[#FEE2E2] text-[#B91C1C]',
    success: 'border-[#BBF7D0] bg-[#DCFCE7] text-[#15803D]',
  }[variant];

  return (
    <div role="status" className={cn('rounded-[6px] border px-3.5 py-2.5 text-[13px]', styles, className)}>
      {title && <div className="font-semibold mb-0.5">{title}</div>}
      <div>{children}</div>
    </div>
  );
}

export function Skeleton({ className }: { className?: string }) {
  return <div className={cn('animate-pulse rounded-[6px] bg-[#E2E8F0]', className)} />;
}

export function EmptyState({
  title,
  description,
  action,
  icon,
}: {
  title: string;
  description: string;
  action?: React.ReactNode;
  icon?: React.ReactNode;
}) {
  return (
    <div className="flex flex-col items-center justify-center rounded-[8px] border border-dashed border-[#CBD5E1] bg-white px-6 py-10 text-center">
      {icon && <div className="mb-3 text-[#64748B]">{icon}</div>}
      <h3 className="text-[15px] font-semibold text-[#0F172A]">{title}</h3>
      <p className="mt-1 max-w-md text-[13px] text-[#64748B]">{description}</p>
      {action && <div className="mt-4">{action}</div>}
    </div>
  );
}

export function ErrorState({
  title = 'Unable to load records',
  message,
  onRetry,
}: {
  title?: string;
  message: string;
  onRetry?: () => void;
}) {
  return (
    <div role="alert" className="flex flex-col items-center justify-center rounded-[8px] border border-[#FECACA] bg-[#FEF2F2] px-6 py-8 text-center">
      <AlertCircle className="mb-2 h-6 w-6 text-[#DC2626]" aria-hidden="true" />
      <h3 className="text-[15px] font-semibold text-[#991B1B]">{title}</h3>
      <p className="mt-1 max-w-md text-[13px] text-[#B91C1C]">{message}</p>
      {onRetry && (
        <Button variant="outline" size="sm" onClick={onRetry} className="mt-4">
          <RefreshCw className="h-3.5 w-3.5" />
          Retry
        </Button>
      )}
    </div>
  );
}
