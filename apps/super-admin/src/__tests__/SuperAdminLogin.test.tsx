import { describe, expect, it } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { AuthProvider } from '../lib/api';
import { LoginPage } from '../pages/LoginPage';

describe('Super Admin LoginPage', () => {
  it('renders platform control plane login without tenant code field', async () => {
    render(
      <AuthProvider>
        <LoginPage />
      </AuthProvider>
    );

    expect(screen.getByText(/hms platform control plane/i)).toBeInTheDocument();
    expect(screen.queryByLabelText(/hospital code/i)).not.toBeInTheDocument();
    expect(screen.getByLabelText(/platform admin email/i)).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: /sign in to control plane/i }));
    expect(await screen.findByText(/enter a valid email address/i)).toBeInTheDocument();
  });
});
