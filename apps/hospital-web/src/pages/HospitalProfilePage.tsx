import * as React from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { hospitalProfileSchema } from '@hms/validation';
import { applyTenantBrandingTokens, getContrastRatio, meetsWcagAA } from '@hms/design-tokens';
import {
  Alert,
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  ErrorState,
  FormField,
  Input,
  PageHeader,
  Skeleton,
  useToast,
} from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

type ProfileFormValues = {
  name: string;
  legal_name?: string;
  contact_email?: string;
  contact_phone?: string;
  timezone: string;
  currency: string;
  locale: string;
  primary_color: string;
  hospital_short_name?: string;
};

export function HospitalProfilePage() {
  const { refreshUser } = useAuth();
  const { pushToast } = useToast();
  const qc = useQueryClient();

  const query = useQuery({
    queryKey: ['hospital-profile'],
    queryFn: () => apiClient.hospitalAdmin.getProfile(),
  });

  const {
    register,
    handleSubmit,
    watch,
    reset,
    formState: { errors },
  } = useForm<ProfileFormValues>({
    resolver: zodResolver(hospitalProfileSchema),
    defaultValues: {
      name: '',
      legal_name: '',
      contact_email: '',
      contact_phone: '',
      timezone: 'UTC',
      currency: 'USD',
      locale: 'en',
      primary_color: '#2563EB',
      hospital_short_name: '',
    },
  });

  React.useEffect(() => {
    const t = query.data?.data;
    if (t) {
      reset({
        name: t.name,
        legal_name: t.legal_name || '',
        contact_email: t.contact_email || '',
        contact_phone: t.contact_phone || '',
        timezone: t.timezone,
        currency: t.currency,
        locale: t.locale,
        primary_color: t.branding?.primary || '#2563EB',
        hospital_short_name: t.branding?.hospitalShortName || '',
      });
    }
  }, [query.data, reset]);

  const mutation = useMutation({
    mutationFn: (values: ProfileFormValues) =>
      apiClient.hospitalAdmin.updateProfile({
        name: values.name,
        legal_name: values.legal_name || null,
        contact_email: values.contact_email || null,
        contact_phone: values.contact_phone || null,
        timezone: values.timezone,
        currency: values.currency.toUpperCase(),
        locale: values.locale,
        branding: {
          primary: values.primary_color,
          primaryHover: values.primary_color,
          hospitalShortName: values.hospital_short_name || values.name,
        },
      }),
    onSuccess: async (res) => {
      applyTenantBrandingTokens(res.data.branding);
      await qc.invalidateQueries({ queryKey: ['hospital-profile'] });
      await refreshUser();
      pushToast({ title: 'Hospital profile saved', tone: 'success' });
    },
    onError: (err) => {
      pushToast({ title: 'Update failed', description: err instanceof Error ? err.message : 'Error', tone: 'error' });
    },
  });

  const primaryColor = watch('primary_color') || '#2563EB';
  const contrast = getContrastRatio('#FFFFFF', primaryColor);
  const passesAA = meetsWcagAA('#FFFFFF', primaryColor);

  if (query.isLoading) return <Skeleton className="h-96 w-full" />;
  if (query.isError) return <ErrorState message="Unable to load hospital profile." onRetry={() => void query.refetch()} />;

  return (
    <div className="space-y-6">
      <PageHeader
        breadcrumbs={[{ label: 'Hospital Admin' }, { label: 'Profile & Branding' }]}
        title="Hospital Profile & Branding"
        description="Configure legal identity, regional defaults, and WCAG-verified tenant branding tokens."
      />

      <form onSubmit={handleSubmit((v) => mutation.mutate(v))} className="grid gap-6 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>Organization & Regional Settings</CardTitle>
          </CardHeader>
          <CardContent className="space-y-4">
            <FormField label="Hospital Display Name" htmlFor="hp-name" required error={errors.name?.message}>
              <Input id="hp-name" {...register('name')} />
            </FormField>
            <FormField label="Legal Entity Name" htmlFor="hp-legal" error={errors.legal_name?.message}>
              <Input id="hp-legal" {...register('legal_name')} />
            </FormField>
            <div className="grid gap-4 sm:grid-cols-2">
              <FormField label="Operations Email" htmlFor="hp-email" error={errors.contact_email?.message}>
                <Input id="hp-email" type="email" {...register('contact_email')} />
              </FormField>
              <FormField label="Phone" htmlFor="hp-phone" error={errors.contact_phone?.message}>
                <Input id="hp-phone" {...register('contact_phone')} />
              </FormField>
            </div>
            <div className="grid gap-4 sm:grid-cols-3">
              <FormField label="Timezone" htmlFor="hp-tz" required error={errors.timezone?.message}>
                <Input id="hp-tz" {...register('timezone')} />
              </FormField>
              <FormField label="Currency (ISO)" htmlFor="hp-curr" required error={errors.currency?.message}>
                <Input id="hp-curr" maxLength={3} {...register('currency')} />
              </FormField>
              <FormField label="Locale" htmlFor="hp-loc" required error={errors.locale?.message}>
                <Input id="hp-loc" {...register('locale')} />
              </FormField>
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Tenant Branding & Contrast Verification</CardTitle>
          </CardHeader>
          <CardContent className="space-y-4">
            <FormField label="Short Brand Label" htmlFor="hp-short" error={errors.hospital_short_name?.message}>
              <Input id="hp-short" placeholder="e.g. Meridian General" {...register('hospital_short_name')} />
            </FormField>
            <FormField label="Primary Brand Color (Hex)" htmlFor="hp-color" required error={errors.primary_color?.message}>
              <div className="flex items-center gap-3">
                <Input id="hp-color" className="font-mono" {...register('primary_color')} />
                <div
                  className="h-10 w-16 shrink-0 rounded-[6px] border border-[#E2E8F0] flex items-center justify-center text-[12px] font-medium text-white"
                  style={{ backgroundColor: /^#[0-9A-Fa-f]{6}$/.test(primaryColor) ? primaryColor : '#2563EB' }}
                >
                  Aa
                </div>
              </div>
            </FormField>

            <Alert variant={passesAA ? 'success' : 'warning'} title={`White-on-Primary Contrast: ${contrast}:1`}>
              {passesAA
                ? 'Meets WCAG 2.2 AA (>= 4.5:1) for primary buttons and active indicators.'
                : 'Contrast is below 4.5:1. Choose a darker shade so button labels remain legible.'}
            </Alert>

            <div className="pt-2 flex justify-end">
              <Button type="submit" loading={mutation.isPending}>
                Save Hospital Settings
              </Button>
            </div>
          </CardContent>
        </Card>
      </form>
    </div>
  );
}
