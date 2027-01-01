/**
 * Keeps slow, out-of-date responses from replacing newer ones.
 * next() starts a request and returns a check that is true only if nothing newer has been shown.
 * reset() drops every request still in flight (use it when the query changes).
 */
export function latestOnly() {
  let started = 0;
  let shown = 0;
  return {
    next() {
      const id = ++started;
      return () => (id > shown ? ((shown = id), true) : false);
    },
    reset() { shown = started; },
  };
}
