import { describe, expect, it, vi } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { Button } from '../components/Button';
import { StatusBadge, statusToneFromValue } from '../components/StatusBadge';
import { ConfirmDialog } from '../components/Overlays';
import { DataTable } from '../components/DataTable';

describe('@hms/ui components', () => {
  it('renders StatusBadge with explicit text and maps status tones accurately', () => {
    render(<StatusBadge label="Active" tone={statusToneFromValue('active')} />);
    expect(screen.getByText('Active')).toBeInTheDocument();
    expect(statusToneFromValue('suspended')).toBe('error');
    expect(statusToneFromValue('pending')).toBe('warning');
  });

  it('disables Button when loading', () => {
    render(<Button loading>Saving</Button>);
    expect(screen.getByRole('button', { name: /saving/i })).toBeDisabled();
  });

  it('requires justification in ConfirmDialog when requireReason is true', () => {
    const onConfirm = vi.fn();
    render(
      <ConfirmDialog
        open={true}
        onOpenChange={() => {}}
        title="Suspend Hospital"
        description="Suspend access immediately."
        confirmLabel="Suspend"
        requireReason={true}
        onConfirm={onConfirm}
      />
    );
    const confirmBtn = screen.getByRole('button', { name: 'Suspend' });
    expect(confirmBtn).toBeDisabled();
    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'Billing delinquency' } });
    expect(confirmBtn).toBeEnabled();
    fireEvent.click(confirmBtn);
    expect(onConfirm).toHaveBeenCalledWith('Billing delinquency');
  });

  it('renders DataTable rows and pagination summary', () => {
    render(
      <DataTable
        tableId="test-branches"
        data={[
          { id: '1', code: 'MAIN', name: 'Main Campus' },
          { id: '2', code: 'EAST', name: 'Eastside Clinic' },
        ]}
        columns={[
          { accessorKey: 'code', header: 'Code' },
          { accessorKey: 'name', header: 'Branch Name' },
        ]}
        totalCount={2}
        page={1}
        perPage={25}
        onPageChange={() => {}}
      />
    );
    expect(screen.getByText('Main Campus')).toBeInTheDocument();
    expect(screen.getByText('Eastside Clinic')).toBeInTheDocument();
    expect(screen.getByText(/2 total records/i)).toBeInTheDocument();
  });
});
