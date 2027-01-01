import { useCallback, useEffect, useState } from 'react';
import { latestOnly } from './latest';

export function useLoad(loader, deps = []) {
  const [state, set] = useState({ data: null, error: '', loading: true });
  const [order] = useState(latestOnly);
  const reload = useCallback(() => {
    const isNewest = order.next();
    return loader().then(
      (data) => { if (isNewest()) set({ data, error: '', loading: false }); },
      (e) => { if (isNewest()) set((s) => ({ ...s, error: e.message, loading: false })); },
    );
  }, deps); // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { reload(); return () => order.reset(); }, [reload, order]);
  return { ...state, reload };
}

/** Runs an action and shows its error instead of losing it. */
export function useAction() {
  const [error, setError] = useState('');
  const [note, setNote] = useState('');
  const run = async (action, message = '') => {
    setError(''); setNote('');
    try { const r = await action(); setNote(message); return r ?? true; }
    catch (e) { setError(e.message); return false; }
  };
  const view = (error || note) && <p className={error ? 'alert' : 'note'} role={error ? 'alert' : 'status'}>{error || note}</p>;
  return { run, view };
}

export const go = (path) => { window.location.hash = path; };

export function Page({ title, actions, children }) {
  return (<div className="page"><header><h1>{title}</h1><div className="row">{actions}</div></header>{children}</div>);
}

export function State({ state, empty, children }) {
  if (state.loading) return <p className="muted">Loading…</p>;
  if (state.error) return <p className="alert" role="alert">{state.error}</p>;
  if (empty?.when(state.data)) return <p className="empty">{empty.text}</p>;
  return children;
}

export const Badge = ({ status }) => <span className={`badge ${status}`}>{status}</span>;
export const when = (iso) => (iso ? new Date(iso).toLocaleString() : '—');
export const Field = ({ label, help, children }) => (<label className="field"><span>{label}</span>{children}{help && <small>{help}</small>}</label>);
