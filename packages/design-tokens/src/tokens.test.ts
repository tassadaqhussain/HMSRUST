import { describe, expect, it } from 'vitest';
import { getContrastRatio, HMS_COLORS, meetsWcagAA } from './tokens';

describe('HMS Design Tokens WCAG 2.2 AA Contrast', () => {
  it('verifies primary button white text on #2563EB passes AA', () => {
    expect(getContrastRatio('#FFFFFF', HMS_COLORS.primary)).toBeGreaterThanOrEqual(4.5);
    expect(meetsWcagAA('#FFFFFF', HMS_COLORS.primary)).toBe(true);
  });

  it('verifies textPrimary on surface and background pass AAA', () => {
    expect(getContrastRatio(HMS_COLORS.textPrimary, HMS_COLORS.surface)).toBeGreaterThanOrEqual(7.0);
    expect(getContrastRatio(HMS_COLORS.textPrimary, HMS_COLORS.background)).toBeGreaterThanOrEqual(7.0);
  });

  it('verifies textSecondary on surface passes AA and textSecondaryOnBg on background passes AA', () => {
    expect(meetsWcagAA(HMS_COLORS.textSecondary, HMS_COLORS.surface)).toBe(true);
    expect(meetsWcagAA(HMS_COLORS.textSecondaryOnBg, HMS_COLORS.background)).toBe(true);
  });

  it('verifies semantic status colors meet AA contrast', () => {
    expect(meetsWcagAA('#FFFFFF', HMS_COLORS.success)).toBe(true);
    expect(meetsWcagAA('#FFFFFF', HMS_COLORS.error)).toBe(true);
    expect(meetsWcagAA('#FFFFFF', HMS_COLORS.info)).toBe(true);
    expect(meetsWcagAA('#92400E', HMS_COLORS.warningLight)).toBe(true);
  });
});
