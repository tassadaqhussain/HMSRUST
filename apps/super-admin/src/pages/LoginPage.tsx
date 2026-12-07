import * as React from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { KeyRound, Shield } from 'lucide-react';
import { platformLoginSchema } from '@hms/validation';
import { ApiClientError } from '@hms/api-client';
import { Alert, Button, Card, CardContent, FormField, Input } from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

type PlatformLoginValues = { email: string; password: string; otp?: string };

export function LoginPage() {
  const { setSession } = useAuth();
  const [serverError, setServerError] = React.useState<string | null>(null);
  const [needsOtp, setNeedsOtp] = React.useState(false);

  const {
    register,
    handleSubmit,
    setValue,
    formState: { errors, isSubmitting },
  } = useForm<PlatformLoginValues>({
    resolver: zodResolver(platformLoginSchema),
    defaultValues: { email: '', password: '', otp: '' },
  });

  const onSubmit = async (values: PlatformLoginValues) => {
    setServerError(null);
    try {
      const res = await apiClient.auth.login({
        tenant_code: null,
        email: values.email.trim(),
        password: values.password,
        otp: values.otp?.trim() ? values.otp.trim() : undefined,
        device_name: 'Platform Super Admin Console',
      });
      if (res.data.user.user_type !== 'platform_admin') {
        setServerError('This console is restricted to authorized Platform Administrators.');
        return;
      }
      setSession(res.data.token, res.data.user);
    } catch (err) {
      if (err instanceof ApiClientError) {
        if (err.details?.otp) setNeedsOtp(true);
        setServerError(err.message);
      } else {
        setServerError('Unable to reach HMS API server.');
      }
    }
  };

  return (
    <div className="min-h-screen bg-[#F6F8FB] flex flex-col justify-center px-4 py-10">
      <div className="mx-auto w-full max-w-md space-y-5">
        <div className="flex items-center gap-3">
          <div className="flex h-10 w-10 items-center justify-center rounded-[8px] bg-[#0F172A] text-white">
            <Shield className="h-5 w-5" aria-hidden="true" />
          </div>
          <div>
            <h1 className="text-[22px] font-semibold tracking-[-0.015em] text-[#0F172A]">
              HMS Platform Control Plane
            </h1>
            <p className="text-[13px] text-[#475569]">Super Admin Tenancy & Licensing Console</p>
          </div>
        </div>

        <Card>
          <CardContent className="p-6 space-y-4">
            {serverError && <Alert variant="error">{serverError}</Alert>}

            <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
              <FormField label="Platform Admin Email" htmlFor="sa-email" required error={errors.email?.message}>
                <Input id="sa-email" type="email" autoComplete="email" {...register('email')} />
              </FormField>

              <FormField label="Password" htmlFor="sa-password" required error={errors.password?.message}>
                <Input id="sa-password" type="password" autoComplete="current-password" {...register('password')} />
              </FormField>

              {needsOtp ? (
                <FormField label="6-Digit Authenticator Code" htmlFor="sa-otp" required error={errors.otp?.message}>
                  <Input id="sa-otp" inputMode="numeric" maxLength={6} {...register('otp')} />
                </FormField>
              ) : (
                <button
                  type="button"
                  onClick={() => setNeedsOtp(true)}
                  className="inline-flex items-center gap-1.5 text-[12px] font-medium text-[#2563EB] hover:underline cursor-pointer"
                >
                  <KeyRound className="h-3.5 w-3.5" aria-hidden="true" />
                  Enter 2-factor authentication code
                </button>
              )}

              <Button type="submit" className="w-full" size="lg" loading={isSubmitting}>
                Sign in to Control Plane
              </Button>

              {import.meta.env.DEV && (
                <div className="pt-1 text-right">
                  <button
                    type="button"
                    onClick={() => {
                      setValue('email', 'platform.admin@hms-platform.test');
                      setValue('password', 'PlatformAdmin#2026!');
                    }}
                    className="text-[12px] font-medium text-[#2563EB] hover:underline cursor-pointer"
                  >
                    Fill Synthetic Super Admin
                  </button>
                </div>
              )}
            </form>
          </CardContent>
        </Card>

        <Alert variant="info">
          Platform Administrators have zero unrestricted access to tenant clinical patient medical records.
        </Alert>
      </div>
    </div>
  );
}
