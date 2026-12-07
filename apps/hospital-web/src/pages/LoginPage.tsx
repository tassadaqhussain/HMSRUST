import * as React from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Building2, KeyRound, ShieldCheck } from 'lucide-react';
import { hospitalLoginSchema } from '@hms/validation';
import { ApiClientError } from '@hms/api-client';
import { Alert, Button, Card, CardContent, FormField, Input } from '@hms/ui';
import { apiClient, useAuth } from '../lib/api';

type LoginValues = {
  tenant_code: string;
  email: string;
  password: string;
  otp?: string;
};

export function LoginPage() {
  const { setSession } = useAuth();
  const [serverError, setServerError] = React.useState<string | null>(null);
  const [needsOtp, setNeedsOtp] = React.useState(false);
  const [mode, setMode] = React.useState<'login' | 'forgot' | 'reset'>('login');
  const [resetMessage, setResetMessage] = React.useState<string | null>(null);
  const [forgotForm, setForgotForm] = React.useState({ tenant_code: 'MGH', email: '', token: '', password: '', password_confirmation: '' });

  const {
    register,
    handleSubmit,
    setValue,
    formState: { errors, isSubmitting },
  } = useForm<LoginValues>({
    resolver: zodResolver(hospitalLoginSchema),
    defaultValues: { tenant_code: 'MGH', email: '', password: '', otp: '' },
  });

  const onSubmit = async (values: LoginValues) => {
    setServerError(null);
    try {
      const res = await apiClient.auth.login({
        tenant_code: values.tenant_code.trim().toUpperCase(),
        email: values.email.trim(),
        password: values.password,
        otp: values.otp?.trim() ? values.otp.trim() : undefined,
        device_name: 'Hospital Web Portal',
      });
      if (res.data.user.user_type === 'platform_admin') {
        setServerError('Platform administrators must sign in via the Super Admin console.');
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

  const handleForgot = async (e: React.FormEvent) => {
    e.preventDefault();
    setServerError(null);
    setResetMessage(null);
    try {
      const res = await apiClient.auth.forgotPassword({
        tenant_code: forgotForm.tenant_code,
        email: forgotForm.email,
      });
      setResetMessage(
        res.data.dev_reset_token
          ? `${res.data.message} Dev token: ${res.data.dev_reset_token}`
          : res.data.message
      );
      if (res.data.dev_reset_token) {
        setForgotForm((f) => ({ ...f, token: res.data.dev_reset_token || '' }));
        setMode('reset');
      }
    } catch (err) {
      setServerError(err instanceof Error ? err.message : 'Unable to submit password reset request.');
    }
  };

  const handleReset = async (e: React.FormEvent) => {
    e.preventDefault();
    setServerError(null);
    try {
      await apiClient.auth.resetPassword({
        tenant_code: forgotForm.tenant_code,
        email: forgotForm.email,
        token: forgotForm.token,
        password: forgotForm.password,
        password_confirmation: forgotForm.password_confirmation,
      });
      setResetMessage('Password updated. You can now sign in.');
      setMode('login');
    } catch (err) {
      setServerError(err instanceof Error ? err.message : 'Password reset failed.');
    }
  };

  return (
    <div className="min-h-screen bg-[#F6F8FB] flex flex-col justify-center px-4 py-10">
      <div className="mx-auto w-full max-w-md space-y-5">
        <div className="flex items-center gap-3">
          <div className="flex h-10 w-10 items-center justify-center rounded-[8px] bg-[#2563EB] text-white">
            <Building2 className="h-5 w-5" aria-hidden="true" />
          </div>
          <div>
            <h1 className="text-[22px] font-semibold tracking-[-0.015em] text-[#0F172A]">
              Enterprise HMS
            </h1>
            <p className="text-[13px] text-[#475569]">Hospital Operations & Administration Portal</p>
          </div>
        </div>

        <Card>
          <CardContent className="p-6 space-y-4">
            {serverError && <Alert variant="error">{serverError}</Alert>}
            {resetMessage && <Alert variant="success">{resetMessage}</Alert>}

            {mode === 'login' && (
              <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
                <FormField label="Hospital Code" htmlFor="tenant_code" required error={errors.tenant_code?.message}>
                  <Input id="tenant_code" placeholder="e.g. MGH" {...register('tenant_code')} />
                </FormField>

                <FormField label="Work Email" htmlFor="email" required error={errors.email?.message}>
                  <Input id="email" type="email" autoComplete="email" placeholder="name@hospital.org" {...register('email')} />
                </FormField>

                <FormField label="Password" htmlFor="password" required error={errors.password?.message}>
                  <Input id="password" type="password" autoComplete="current-password" {...register('password')} />
                </FormField>

                {needsOtp ? (
                  <FormField
                    label="6-Digit Authenticator Code"
                    htmlFor="otp"
                    required
                    error={errors.otp?.message}
                    helperText="Enter the TOTP code from your authenticator app."
                  >
                    <Input id="otp" inputMode="numeric" maxLength={6} placeholder="123456" {...register('otp')} />
                  </FormField>
                ) : (
                  <button
                    type="button"
                    onClick={() => setNeedsOtp(true)}
                    className="inline-flex items-center gap-1.5 text-[12px] font-medium text-[#2563EB] hover:underline cursor-pointer"
                  >
                    <KeyRound className="h-3.5 w-3.5" aria-hidden="true" />
                    I have 2-factor authentication (OTP) enabled
                  </button>
                )}

                <Button type="submit" className="w-full" size="lg" loading={isSubmitting}>
                  Sign in to Hospital Workspace
                </Button>

                <div className="flex items-center justify-between pt-1 text-[12px]">
                  <button
                    type="button"
                    onClick={() => setMode('forgot')}
                    className="text-[#475569] hover:text-[#0F172A] hover:underline cursor-pointer"
                  >
                    Forgot password?
                  </button>
                  {import.meta.env.DEV && (
                    <button
                      type="button"
                      onClick={() => {
                        setValue('tenant_code', 'MGH');
                        setValue('email', 'admin@meridian.test');
                        setValue('password', 'HospitalAdmin#2026!');
                      }}
                      className="text-[#2563EB] font-medium hover:underline cursor-pointer"
                    >
                      Fill MGH Synthetic Admin
                    </button>
                  )}
                </div>
              </form>
            )}

            {mode === 'forgot' && (
              <form onSubmit={handleForgot} className="space-y-4">
                <FormField label="Hospital Code" htmlFor="fp-tenant" required>
                  <Input
                    id="fp-tenant"
                    value={forgotForm.tenant_code}
                    onChange={(e) => setForgotForm((f) => ({ ...f, tenant_code: e.target.value }))}
                  />
                </FormField>
                <FormField label="Account Email" htmlFor="fp-email" required>
                  <Input
                    id="fp-email"
                    type="email"
                    value={forgotForm.email}
                    onChange={(e) => setForgotForm((f) => ({ ...f, email: e.target.value }))}
                  />
                </FormField>
                <div className="flex gap-2">
                  <Button type="button" variant="outline" onClick={() => setMode('login')}>
                    Back
                  </Button>
                  <Button type="submit" className="flex-1">
                    Request Reset Token
                  </Button>
                </div>
              </form>
            )}

            {mode === 'reset' && (
              <form onSubmit={handleReset} className="space-y-4">
                <FormField label="Reset Token" htmlFor="rp-token" required>
                  <Input
                    id="rp-token"
                    value={forgotForm.token}
                    onChange={(e) => setForgotForm((f) => ({ ...f, token: e.target.value }))}
                  />
                </FormField>
                <FormField label="New Password" htmlFor="rp-pass" required>
                  <Input
                    id="rp-pass"
                    type="password"
                    value={forgotForm.password}
                    onChange={(e) => setForgotForm((f) => ({ ...f, password: e.target.value }))}
                  />
                </FormField>
                <FormField label="Confirm Password" htmlFor="rp-confirm" required>
                  <Input
                    id="rp-confirm"
                    type="password"
                    value={forgotForm.password_confirmation}
                    onChange={(e) => setForgotForm((f) => ({ ...f, password_confirmation: e.target.value }))}
                  />
                </FormField>
                <div className="flex gap-2">
                  <Button type="button" variant="outline" onClick={() => setMode('login')}>
                    Cancel
                  </Button>
                  <Button type="submit" className="flex-1">
                    Update Password
                  </Button>
                </div>
              </form>
            )}
          </CardContent>
        </Card>

        <div className="flex items-center justify-center gap-2 text-[12px] text-[#475569]">
          <ShieldCheck className="h-4 w-4 text-[#15803D]" aria-hidden="true" />
          <span>Tenant-isolated session with PostgreSQL Row-Level Security</span>
        </div>
      </div>
    </div>
  );
}
