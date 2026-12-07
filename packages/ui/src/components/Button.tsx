import * as React from 'react';
import { Loader2 } from 'lucide-react';
import { cn } from '../lib/cn';

export interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: 'primary' | 'secondary' | 'outline' | 'ghost' | 'danger';
  size?: 'sm' | 'md' | 'lg';
  loading?: boolean;
}

const variantClasses: Record<NonNullable<ButtonProps['variant']>, string> = {
  primary:
    'bg-[var(--hms-primary,#2563EB)] text-white hover:bg-[var(--hms-primary-hover,#1D4ED8)] border border-transparent shadow-xs',
  secondary:
    'bg-[#475569] text-white hover:bg-[#334155] border border-transparent',
  outline:
    'bg-white text-[#0F172A] border border-[#E2E8F0] hover:bg-[#F8FAFC]',
  ghost:
    'bg-transparent text-[#475569] hover:bg-[#EFF6FF] hover:text-[#1D4ED8] border border-transparent',
  danger:
    'bg-[#DC2626] text-white hover:bg-[#B91C1C] border border-transparent',
};

const sizeClasses: Record<NonNullable<ButtonProps['size']>, string> = {
  sm: 'h-8 px-3 text-[13px]',
  md: 'h-9 px-4 text-[13px]',
  lg: 'h-10 px-5 text-[14px]',
};

export const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(
  ({ className, variant = 'primary', size = 'md', loading = false, disabled, children, type = 'button', ...props }, ref) => (
    <button
      ref={ref}
      type={type}
      disabled={disabled || loading}
      className={cn(
        'inline-flex items-center justify-center gap-2 rounded-[6px] font-medium transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap',
        variantClasses[variant],
        sizeClasses[size],
        className
      )}
      {...props}
    >
      {loading && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />}
      {children}
    </button>
  )
);
Button.displayName = 'Button';
