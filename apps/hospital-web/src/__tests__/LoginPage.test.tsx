import { describe, expect, it } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { AuthProvider } from '../lib/api';
import { LoginPage } from '../pages/LoginPage';

describe('Hospital Web LoginPage', () => {
  it('renders hospital code, email, password fields and validates empty submit', async () => {
    render(
      <AuthProvider>
        <LoginPage />
      </AuthProvider>
    );

    expect(screen.getByLabelText(/hospital code/i)).toBeInTheDocument();
    expect(screen.getByLabelText(/work email/i)).toBeInTheDocument();
    expect(screen.getByLabelText(/password/i)).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: /sign in to hospital workspace/i }));
    expect(await screen.findByText(/enter a valid email address/i)).toBeInTheDocument();
  });
});
