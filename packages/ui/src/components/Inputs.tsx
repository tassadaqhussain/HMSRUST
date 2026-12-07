import * as React from 'react';
import { cn } from '../lib/cn';

export const Input = React.forwardRef<HTMLInputElement, React.InputHTMLAttributes<HTMLInputElement>>(
  ({ className, ...props }, ref) => (
    <input
      ref={ref}
      className={cn(
        'h-10 w-full rounded-[6px] border border-[#E2E8F0] bg-white px-3 text-[14px] text-[#0F172A] placeholder:text-[#64748B] focus:border-[var(--hms-primary,#2563EB)] focus:outline-none disabled:bg-[#F8FAFC] disabled:text-[#64748B]',
        className
      )}
      {...props}
    />
  )
);
Input.displayName = 'Input';

export const Textarea = React.forwardRef<HTMLTextAreaElement, React.TextareaHTMLAttributes<HTMLTextAreaElement>>(
  ({ className, ...props }, ref) => (
    <textarea
      ref={ref}
      className={cn(
        'min-h-[96px] w-full rounded-[6px] border border-[#E2E8F0] bg-white px-3 py-2 text-[14px] text-[#0F172A] placeholder:text-[#64748B] focus:border-[var(--hms-primary,#2563EB)] focus:outline-none disabled:bg-[#F8FAFC]',
        className
      )}
      {...props}
    />
  )
);
Textarea.displayName = 'Textarea';

export const SelectNative = React.forwardRef<HTMLSelectElement, React.SelectHTMLAttributes<HTMLSelectElement>>(
  ({ className, children, ...props }, ref) => (
    <select
      ref={ref}
      className={cn(
        'h-10 w-full rounded-[6px] border border-[#E2E8F0] bg-white px-3 text-[14px] text-[#0F172A] focus:border-[var(--hms-primary,#2563EB)] focus:outline-none disabled:bg-[#F8FAFC]',
        className
      )}
      {...props}
    >
      {children}
    </select>
  )
);
SelectNative.displayName = 'SelectNative';

export const Label = React.forwardRef<HTMLLabelElement, React.LabelHTMLAttributes<HTMLLabelElement>>(
  ({ className, ...props }, ref) => (
    <label
      ref={ref}
      className={cn('block text-[13px] font-medium text-[#0F172A]', className)}
      {...props}
    />
  )
);
Label.displayName = 'Label';
