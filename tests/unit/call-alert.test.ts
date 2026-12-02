import { describe, expect, it } from 'vitest';
import { shouldAlert } from '../../resources/js/lib/call-alert';
import type { CallAlert } from '../../resources/js/types';

const call = (id: number, age = 5): CallAlert => ({
  id,
  trigger: 'called',
  message: 'Nomor A-001 dipanggil.',
  action: null,
  age,
});

describe('shouldAlert', () => {
  it('rings for a new, fresh call', () => {
    expect(shouldAlert(call(7), 6)).toBe(true);
  });

  it('stays quiet for a call already heard', () => {
    expect(shouldAlert(call(7), 7)).toBe(false);
  });

  it('stays quiet for an old call when the page is opened later', () => {
    expect(shouldAlert(call(8, 600), 7)).toBe(false);
  });

  it('stays quiet without a call', () => {
    expect(shouldAlert(null, 0)).toBe(false);
  });
});
