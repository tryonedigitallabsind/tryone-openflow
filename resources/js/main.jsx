import { StrictMode, useCallback, useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { api } from './api';
import Auth from './Auth';
import Editor from './Editor';
import { Credentials, Dashboard, DataStore, Execution, Executions, Settings, Templates, Workflows } from './pages';
import { go } from './ui';
import './style.css';

const LINKS = [['', 'Dashboard'], ['workflows', 'Workflows'], ['templates', 'Templates'], ['executions', 'Executions'], ['credentials', 'Credentials'], ['data', 'Data store'], ['settings', 'Settings']];

function App() {
  const [session, setSession] = useState(null);
  const [error, setError] = useState('');
  const [route, setRoute] = useState(window.location.hash.slice(2));
  const refresh = useCallback(() => api('/auth/state').then(setSession, (e) => setError(e.message)), []);
  useEffect(() => { refresh(); }, [refresh]);
  useEffect(() => {
    const change = () => setRoute(window.location.hash.slice(2));
    window.addEventListener('hashchange', change);
    return () => window.removeEventListener('hashchange', change);
  }, []);

  if (error) return <p className="alert">{error}</p>;
  if (!session) return <p className="muted">Loading…</p>;
  if (!session.user) return <Auth registration={session.registration} onDone={refresh} />;

  const [section, id] = route.split('/');
  const pages = {
    '': <Dashboard />, workflows: id ? <Editor id={id} /> : <Workflows />, templates: <Templates />,
    executions: id ? <Execution id={id} /> : <Executions />, credentials: <Credentials />, data: <DataStore />,
    settings: <Settings session={session} refresh={refresh} />,
  };
  const switchTo = async (workspace) => { await api('switch', { method: 'POST', body: { workspace } }); go('/'); await refresh(); };
  const logout = async () => { await api('/auth/logout', { method: 'POST' }); window.location.assign('/'); };

  return (
    <div className="shell">
      <aside className="nav">
        <a className="brand" href="#/"><img src="/logo.webp" alt="Tryone Digital Labs" /><strong>OpenFlow</strong></a>
        {LINKS.map(([key, label]) => <a key={label} href={`#/${key}`} aria-current={section === key ? 'page' : undefined}>{label}</a>)}
        <span className="spacer" />
        <select aria-label="Workspace" value={session.workspace} onChange={(e) => switchTo(Number(e.target.value))}>{session.workspaces.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}</select>
        {session.role === 'viewer' && <span className="muted">Read only access</span>}
        <button onClick={logout}>Sign out</button>
      </aside>
      <main key={session.workspace}>{pages[section] || <p className="empty">Page not found.</p>}</main>
    </div>
  );
}

createRoot(document.getElementById('root')).render(<StrictMode><App /></StrictMode>);
