import * as React from 'react';
import { cn } from '../lib/cn';

export type StatusTone = 'success' | 'warning' | 'error' | 'info' | 'neutral';

const toneClasses: Record<StatusTone, { wrapper: string; dot: string }> = {
  success: {
    wrapper: 'bg-[#DCFCE7] text-[#15803D] border-[#BBF7D0]',
    dot: 'bg-[#15803D]',
  },
  warning: {
    wrapper: 'bg-[#FEF3C7] text-[#92400E] border-[#FDE68A]',
    dot: 'bg-[#B45309]',
  },
  error: {
    wrapper: 'bg-[#FEE2E2] text-[#B91C1C] border-[#FECACA]',
    dot: 'bg-[#DC2626]',
  },
  info: {
    wrapper: 'bg-[#E0F2FE] text-[#0369A1] border-[#BAE6FD]',
    dot: 'bg-[#0369A1]',
  },
  neutral: {
    wrapper: 'bg-[#F1F5F9] text-[#475569] border-[#E2E8F0]',
    dot: 'bg-[#64748B]',
  },
};

export interface StatusBadgeProps {
  label: string;
  tone?: StatusTone;
  className?: string;
}

export function StatusBadge({ label, tone = 'neutral', className }: StatusBadgeProps) {
  const styles = toneClasses[tone];
  return (
    <span
      className={cn(
        'inline-flex items-center gap-1.5 rounded-[4px] border px-2 py-0.5 text-[12px] font-medium leading-tight whitespace-nowrap',
        styles.wrapper,
        className
      )}
    >
      <span className={cn('h-1.5 w-1.5 rounded-full', styles.dot)} aria-hidden="true" />
      <span>{label}</span>
    </span>
  );
}

export function statusToneFromValue(status?: string | null): StatusTone {
  const normalized = (status ?? '').toLowerCase();
  if (['active', 'healthy', 'resolved', 'approved', 'valid', 'true', 'enabled', 'available', 'administered', 'completed', 'cleared', 'online', 'delivered', 'dispensed', 'verified', 'compatible', 'accepted', 'normal'].includes(normalized)) return 'success';
  if (['pending', 'trial', 'waiting_customer', 'in_progress', 'draft', 'warning', 'cleaning', 'held', 'discharge_requested', 'stale', 'in_treatment', 'observation', 'pre_op_ready', 'recovery', 'requested', 'in_labor', 'moderate', 'partially_dispensed', 'sample_collected', 'result_entered', 'reported', 'reserved', 'low', 'high', 'stat'].includes(normalized)) return 'warning';
  if (['suspended', 'locked', 'error', 'critical', 'degraded', 'urgent', 'inactive', 'refused', 'offline', 'cancelled', 'against_medical_advice', 'out_of_service', 'quarantined', 'reaction_reported', 'incompatible', 'rejected', 'discarded', 'expired'].includes(normalized)) return 'error';
  if (['info', 'open', 'closed', 'superseded', 'occupied', 'admitted', 'transferred', 'triaged', 'admitted_to_ipd', 'scheduled', 'in_surgery', 'discharged', 'antenatal', 'signed', 'ordered', 'cross_matched', 'transfusing', 'transfused'].includes(normalized)) return 'info';
  return 'neutral';
}
