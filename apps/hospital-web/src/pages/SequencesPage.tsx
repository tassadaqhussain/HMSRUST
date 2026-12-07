import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Hash, Plus } from 'lucide-react';
import type { NumberingSequence } from '@hms/shared-types';
import { numberingSequenceSchema } from '@hms/validation';
import { Button, DataTable, Drawer, FormField, Input, PageHeader, SelectNative, useToast } from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

type SeqValues = {
  entity_type: string;
  prefix: string;
  suffix?: string;
  padding_length: number;
  reset_policy: 'never' | 'yearly' | 'monthly';
};

export function SequencesPage() {
  const { hasPermission } = useAuth();
  const canManage = hasPermission('hospital.sequences.manage');
  const { pushToast } = useToast();
  const qc = useQueryClient();
  const [drawerOpen, setDrawerOpen] = React.useState(false);

  const query = useQuery({
    queryKey: ['numbering-sequences'],
    queryFn: () => apiClient.hospitalAdmin.numberingSequences(),
  });

  const { register, handleSubmit, reset, formState: { errors } } = useForm<SeqValues>({
    resolver: zodResolver(numberingSequenceSchema),
    defaultValues: { entity_type: 'patient', prefix: 'PT-', suffix: '', padding_length: 6, reset_policy: 'never' },
  });

  const saveMutation = useMutation({
    mutationFn: (v: SeqValues) => apiClient.hospitalAdmin.saveNumberingSequence(v),
    onSuccess: async () => {
      setDrawerOpen(false);
      await qc.invalidateQueries({ queryKey: ['numbering-sequences'] });
      pushToast({ title: 'Numbering sequence saved', tone: 'success' });
    },
    onError: (err) => pushToast({ title: 'Error', description: err instanceof Error ? err.message : 'Failed', tone: 'error' }),
  });

  const nextMutation = useMutation({
    mutationFn: (id: string) => apiClient.hospitalAdmin.generateNextNumber(id),
    onSuccess: async (res) => {
      await qc.invalidateQueries({ queryKey: ['numbering-sequences'] });
      pushToast({ title: `Issued ${res.data.generated_code}`, description: 'Atomic SELECT FOR UPDATE sequence incremented.', tone: 'success' });
    },
  });

  return (
    <div className="space-y-4">
      <PageHeader
        breadcrumbs={[{ label: 'Hospital Admin' }, { label: 'Numbering Sequences' }]}
        title="Operational Numbering Sequences"
        description="Collision-safe atomic counters for patient codes, invoices, encounters, and lab orders."
        actions={
          canManage && (
            <Button onClick={() => { reset(); setDrawerOpen(true); }}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              Configure Sequence
            </Button>
          )
        }
      />

      <DataTable<NumberingSequence>
        tableId="hospital-sequences"
        data={query.data?.data ?? []}
        totalCount={query.data?.data?.length ?? 0}
        isLoading={query.isLoading}
        columns={[
          { accessorKey: 'entity_type', header: 'Entity Type' },
          { accessorKey: 'prefix', header: 'Prefix' },
          {
            accessorKey: 'current_value',
            header: 'Current Counter',
            cell: ({ row }) => <span className="font-mono tabular-nums">{row.original.current_value}</span>,
          },
          {
            accessorKey: 'preview',
            header: 'Next Preview',
            cell: ({ row }) => <span className="font-mono font-semibold text-[#1D4ED8]">{row.original.preview}</span>,
          },
          {
            accessorKey: 'reset_policy',
            header: 'Reset Policy',
            cell: ({ row }) => <span className="capitalize">{row.original.reset_policy}</span>,
          },
          ...(canManage
            ? [
                {
                  id: 'actions',
                  header: 'Test Issue',
                  cell: ({ row }: { row: { original: NumberingSequence } }) => (
                    <Button size="sm" variant="outline" onClick={() => nextMutation.mutate(row.original.id)}>
                      <Hash className="h-3.5 w-3.5" />
                      Issue Next
                    </Button>
                  ),
                },
              ]
            : []),
        ]}
      />

      <Drawer
        open={drawerOpen}
        onOpenChange={setDrawerOpen}
        title="Configure Numbering Sequence"
        footer={
          <>
            <Button variant="outline" onClick={() => setDrawerOpen(false)}>Cancel</Button>
            <Button type="submit" form="seq-form" loading={saveMutation.isPending}>Save Sequence</Button>
          </>
        }
      >
        <form id="seq-form" onSubmit={handleSubmit((v) => saveMutation.mutate(v))} className="space-y-4">
          <FormField label="Entity Type" htmlFor="sq-ent" required error={errors.entity_type?.message}>
            <Input id="sq-ent" placeholder="patient" {...register('entity_type')} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Prefix" htmlFor="sq-pre" required error={errors.prefix?.message}>
              <Input id="sq-pre" placeholder="MGH-PT-" {...register('prefix')} />
            </FormField>
            <FormField label="Suffix" htmlFor="sq-suf" error={errors.suffix?.message}>
              <Input id="sq-suf" {...register('suffix')} />
            </FormField>
          </div>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Zero Padding" htmlFor="sq-pad" required error={errors.padding_length?.message}>
              <Input id="sq-pad" type="number" min={3} max={12} {...register('padding_length')} />
            </FormField>
            <FormField label="Reset Policy" htmlFor="sq-res" required error={errors.reset_policy?.message}>
              <SelectNative id="sq-res" {...register('reset_policy')}>
                <option value="never">Never</option>
                <option value="yearly">Yearly</option>
                <option value="monthly">Monthly</option>
              </SelectNative>
            </FormField>
          </div>
        </form>
      </Drawer>
    </div>
  );
}
