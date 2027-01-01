import { describe, expect, it } from 'vitest';
import { latestOnly } from './latest';

describe('latestOnly', () => {
  it('ignores an older response that arrives late', () => {
    const order = latestOnly();
    const first = order.next();
    const second = order.next();
    expect(second()).toBe(true);
    expect(first()).toBe(false);
  });

  it('still shows responses that arrive in order while polling', () => {
    const order = latestOnly();
    const first = order.next();
    const second = order.next();
    expect(first()).toBe(true);
    expect(second()).toBe(true);
  });

  it('drops requests in flight after a reset', () => {
    const order = latestOnly();
    const old = order.next();
    order.reset();
    expect(old()).toBe(false);
    expect(order.next()()).toBe(true);
  });
});
