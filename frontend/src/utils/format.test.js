import { describe, expect, it } from 'vitest';
import { formatDate, formatFileSize, formatMoney, fromInputDateTime, toInputDateTime } from './format';
describe('format', () => {
  it('formats amounts in euros from the strings sent by the API', () => {
    expect(formatMoney('2500.50')).toMatch(/2\s500,50\s€/);
    expect(formatMoney('0.00')).toMatch(/0,00\s€/);
  });

  it('shows a dash when there is no value', () => {
    expect(formatMoney(null)).toBe('—');
    expect(formatMoney('')).toBe('—');
    expect(formatDate(null)).toBe('—');
  });

  it('formats dates in French', () => {
    const formatted = formatDate('2026-12-01T12:00:00+00:00');

    expect(formatted).toContain('2026');
    expect(formatted).toContain('déc');
  });

  it('round-trips a datetime-local value without shifting the instant', () => {
    const iso = '2026-12-01T14:30:00+00:00';

    expect(fromInputDateTime(toInputDateTime(iso))).toBe('2026-12-01T14:30:00.000Z');
  });

  it('handles an empty datetime', () => {
    expect(toInputDateTime(null)).toBe('');
    expect(fromInputDateTime('')).toBeNull();
  });

  it('formats file sizes', () => {
    expect(formatFileSize(512)).toBe('512 o');
    expect(formatFileSize(245760)).toBe('240 Ko');
    expect(formatFileSize(10 * 1024 * 1024)).toMatch(/^10\sMo$/);
    expect(formatFileSize(1572864)).toMatch(/^1,5\sMo$/);
  });
});