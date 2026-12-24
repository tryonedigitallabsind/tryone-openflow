import { useEffect, useRef, useState } from 'react';
import { api } from './api';
import { Badge, Field, Page, State, go, useAction, useLoad, when } from './ui';

export async function newWorkflow() {
  const w = await api('workflows', { method: 'POST', body: { name: 'Untitled workflow', definition: { nodes: [], edges: [] } } });
  go(`/workflows/${w.id}`);
}

const RunRows = ({ runs }) => runs.map((r) => (
  <tr key={r.id}>
    <td><a href={`#/executions/${r.id}`}>#{r.id}</a></td><td>{r.workflow?.name}</td><td><Badge status={r.status} /></td><td>{r.trigger}</td><td>{when(r.created_at)}</td>
  </tr>
));
const runHead = <thead><tr><th>Run</th><th>Workflow</th><th>Status</th><th>Trigger</th><th>Started</th></tr></thead>;

export function Dashboard() {
  const state = useLoad(() => api('dashboard'));
  const { run, view } = useAction();
  const d = state.data;
  const max = d ? Math.max(1, ...d.trend.map((t) => t.success + t.failed)) : 1;
  return (
    <Page title="Dashboard" actions={<button className="primary" onClick={() => run(newWorkflow)}>New workflow</button>}>
      {view}
      <State state={state}>{d && <>
        <div className="stats">
          {[['Workflows', d.workflows.total], ['Active', d.workflows.active], ['Inactive', d.workflows.inactive], ['Executions', d.executions.total],
            ['Successful', d.executions.success], ['Failed', d.executions.failed], ['Running', d.executions.running], ['Waiting', d.executions.waiting]]
            .map(([label, value]) => <div className="card stat" key={label}><span>{label}</span><strong>{value}</strong></div>)}
        </div>
        <section className="card">
          <h2>Last 14 days</h2>
          <div className="chart">
            {d.trend.map((t) => (
              <div key={t.date} className="bar" title={`${t.date}: ${t.success} succeeded, ${t.failed} failed`}>
                <i className="bad" style={{ height: `${(t.failed / max) * 100}%` }} />
                <i className="good" style={{ height: `${(t.success / max) * 100}%` }} />
                <small>{t.date.slice(8)}</small>
              </div>
            ))}
          </div>
          <p className="muted">Green: succeeded. Red: failed. Days are in UTC.</p>
        </section>
        <section className="card">
          <h2>Workflow performance</h2>
          {d.performance.length === 0 ? <p className="empty">No finished runs yet.</p> : (
            <table><thead><tr><th>Workflow</th><th>Runs</th><th>Success rate</th><th>Average time</th></tr></thead><tbody>
              {d.performance.map((p) => <tr key={p.id}><td><a href={`#/workflows/${p.id}`}>{p.name}</a></td><td>{p.runs}</td><td>{Math.round((p.successes / p.runs) * 100)}%</td><td>{Math.round(p.avg_ms || 0)} ms</td></tr>)}
            </tbody></table>)}
        </section>
        <section className="card">
          <h2>Recent activity</h2>
          {d.recent.length === 0 ? <p className="empty">Nothing has run yet. Create a workflow or start from a template.</p> : <table>{runHead}<tbody><RunRows runs={d.recent} /></tbody></table>}
        </section>
      </>}</State>
    </Page>
  );
}

export function Workflows() {
  const [filter, setFilter] = useState({ q: '', status: '', category: '', tag: '' });
  const query = new URLSearchParams(Object.entries(filter).filter(([, v]) => v)).toString();
  const state = useLoad(() => api('workflows?' + query), [query]);
  const { run, view } = useAction();
  const file = useRef();
  const act = (fn, msg) => run(fn, msg).then(state.reload);
  const importFile = async (e) => {
    const chosen = e.target.files[0];
    if (!chosen) return;
    await act(async () => api('workflows/import', { method: 'POST', body: JSON.parse(await chosen.text()) }), 'Imported as a draft. Choose credentials before activating it.');
    e.target.value = '';
  };
  const set = (key) => (e) => setFilter({ ...filter, [key]: e.target.value });
  return (
    <Page title="Workflows" actions={<>
      <button onClick={() => file.current.click()}>Import JSON</button>
      <input ref={file} type="file" accept="application/json,.json" hidden onChange={importFile} />
      <button className="primary" onClick={() => run(newWorkflow)}>New workflow</button>
    </>}>
      <div className="row filters">
        <input placeholder="Search by name" aria-label="Search by name" value={filter.q} onChange={set('q')} />
        <select aria-label="Status" value={filter.status} onChange={set('status')}><option value="">Draft and active</option><option value="draft">Draft</option><option value="active">Active</option><option value="archived">Archived</option></select>
        <input placeholder="Category" aria-label="Category" value={filter.category} onChange={set('category')} />
        <input placeholder="Tag" aria-label="Tag" value={filter.tag} onChange={set('tag')} />
      </div>
      {view}
      <State state={state} empty={{ when: (d) => d.length === 0, text: 'No workflows found.' }}>
        <table className="card"><thead><tr><th>Name</th><th>Status</th><th>Trigger</th><th>Category / tags</th><th>Updated</th><th>Actions</th></tr></thead><tbody>
          {state.data?.map((w) => (
            <tr key={w.id}>
              <td><a href={`#/workflows/${w.id}`}>{w.name}</a></td><td><Badge status={w.status} /></td><td>{w.trigger?.replace('trigger.', '') || '—'}</td>
              <td>{[w.category, ...(w.tags || [])].filter(Boolean).join(', ')}</td><td>{when(w.updated_at)}</td>
              <td className="row">
                <button onClick={() => act(() => api(`workflows/${w.id}/duplicate`, { method: 'POST' }))}>Duplicate</button>
                <button onClick={() => act(() => api(`workflows/${w.id}/status`, { method: 'POST', body: { status: w.status === 'archived' ? 'draft' : 'archived' } }))}>{w.status === 'archived' ? 'Restore' : 'Archive'}</button>
                <button className="danger" onClick={() => window.confirm(`Delete "${w.name}" and its history?`) && act(() => api(`workflows/${w.id}`, { method: 'DELETE' }))}>Delete</button>
              </td>
            </tr>))}
        </tbody></table>
      </State>
    </Page>
  );
}

export function Templates() {
  const state = useLoad(() => api('templates'));
  const { run, view } = useAction();
  return (
    <Page title="Template gallery">
      {view}
      <State state={state}>
        <div className="grid">
          {state.data?.map((t) => (
            <article className="card" key={t.key}>
              <small className="muted">{t.category} · {t.nodes} nodes</small>
              <h2>{t.name}</h2><p>{t.description}</p><p className="muted">{t.setup}</p>
              <button onClick={() => run(async () => go(`/workflows/${(await api(`templates/${t.key}`, { method: 'POST' })).id}`))}>Use template</button>
            </article>))}
        </div>
      </State>
    </Page>
  );
}

export function Executions() {
  const [status, setStatus] = useState('');
  const [page, setPage] = useState(1);
  const state = useLoad(() => api(`executions?page=${page}&status=${status}`), [page, status]);
  useEffect(() => { const t = setInterval(state.reload, 5000); return () => clearInterval(t); }, [state.reload]);
  return (
    <Page title="Execution history">
      <div className="row filters">
        <select aria-label="Status" value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }}>
          <option value="">All statuses</option>{['pending', 'running', 'waiting', 'success', 'failed', 'cancelled'].map((s) => <option key={s}>{s}</option>)}
        </select>
      </div>
      <State state={state} empty={{ when: (d) => d.data.length === 0, text: 'No executions found.' }}>
        {state.data && <><table className="card">{runHead}<tbody><RunRows runs={state.data.data} /></tbody></table>
          <div className="row"><button disabled={page <= 1} onClick={() => setPage(page - 1)}>Newer</button><span className="muted">Page {state.data.current_page} of {state.data.last_page}</span><button disabled={page >= state.data.last_page} onClick={() => setPage(page + 1)}>Older</button></div></>}
      </State>
    </Page>
  );
}

export function Execution({ id }) {
  const state = useLoad(() => api(`executions/${id}`), [id]);
  const { run, view } = useAction();
  const r = state.data;
  const live = r && ['pending', 'running', 'waiting'].includes(r.status);
  useEffect(() => { if (!live) return; const t = setInterval(state.reload, 2000); return () => clearInterval(t); }, [live, state.reload]);
  const post = (path) => run(() => api(`executions/${id}/${path}`, { method: 'POST' }));
  return (
    <Page title={`Execution #${id}`} actions={r && <>
      {live && <button className="danger" onClick={() => post('cancel').then(state.reload)}>Cancel</button>}
      {r.status === 'failed' && <button onClick={() => post('resume').then(state.reload)}>Retry from failed step</button>}
      {!live && <button onClick={async () => { const n = await post('rerun'); if (n) go(`/executions/${n.execution}`); }}>Run again</button>}
      {r.workflow && <button onClick={() => go(`/workflows/${r.workflow.id}`)}>Open workflow</button>}
    </>}>
      {view}
      <State state={state}>{r && <>
        <div className="card">
          <p><Badge status={r.status} /> <strong>{r.workflow?.name}</strong> · version {r.workflow_version} · {r.trigger} trigger</p>
          <p className="muted">Created {when(r.created_at)} · Finished {when(r.finished_at)} · {r.duration_ms ?? 0} ms · {r.retries} retries{r.resume_at && ` · resumes ${when(r.resume_at)}`}</p>
          {r.error && <p className="alert">{r.error}</p>}
          <details><summary>Trigger input</summary><pre>{JSON.stringify(r.input, null, 2)}</pre></details>
        </div>
        {r.nodes.map((n) => (
          <details className="card step-log" key={n.id} open={n.status === 'failed'}>
            <summary><Badge status={n.status} /> {n.node_name} <span className="muted">{n.type}{n.attempt > 1 ? ` · attempt ${n.attempt}` : ''}</span></summary>
            {n.error && <p className="alert">{n.error}</p>}
            <div className="split"><div><h3>Input</h3><pre>{JSON.stringify(n.input, null, 2)}</pre></div><div><h3>Output</h3><pre>{JSON.stringify(n.output, null, 2)}</pre></div></div>
          </details>))}
      </>}</State>
    </Page>
  );
}

const CREDENTIALS = {
  bearer: ['Bearer token', [['token', 'Token', 'password']]],
  basic: ['Username and password', [['username', 'Username'], ['password', 'Password', 'password']]],
  header: ['Custom header', [['header', 'Header name'], ['value', 'Value', 'password']]],
  smtp: ['SMTP mail server', [['host', 'Host'], ['port', 'Port (25, 465, 587, 2525)', 'number'], ['username', 'Username'], ['password', 'Password', 'password'], ['from', 'From address', 'email']]],
};

export function Credentials() {
  const state = useLoad(() => api('credentials'));
  const { run, view } = useAction();
  const blank = { name: '', type: 'bearer', data: {} };
  const [form, setForm] = useState(blank);
  const save = async (e) => {
    e.preventDefault();
    const ok = await run(() => api(form.id ? `credentials/${form.id}` : 'credentials', { method: form.id ? 'PUT' : 'POST', body: form }), 'Saved. The secret is encrypted and will not be shown again.');
    if (ok) { setForm(blank); state.reload(); }
  };
  return (
    <Page title="Credentials and integrations">
      <p className="muted">Built in: HTTP APIs, incoming webhooks, SMTP email, local files (per workspace), application events and the data store. Other services work through their HTTP API.</p>
      {view}
      <form className="card" onSubmit={save}>
        <h2>{form.id ? 'Replace credential' : 'Add credential'}</h2>
        <Field label="Name"><input required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} /></Field>
        <Field label="Type"><select value={form.type} onChange={(e) => setForm({ ...form, type: e.target.value, data: {} })}>{Object.entries(CREDENTIALS).map(([k, [label]]) => <option value={k} key={k}>{label}</option>)}</select></Field>
        {CREDENTIALS[form.type][1].map(([key, label, type = 'text']) => (
          <Field label={label} key={key}><input type={type} autoComplete="new-password" value={form.data[key] || ''} onChange={(e) => setForm({ ...form, data: { ...form.data, [key]: e.target.value } })} /></Field>))}
        <div className="row"><button className="primary">Save credential</button>{form.id && <button type="button" onClick={() => setForm(blank)}>Cancel</button>}</div>
      </form>
      <State state={state} empty={{ when: (d) => d.length === 0, text: 'No credentials yet.' }}>
        <table className="card"><thead><tr><th>Name</th><th>Type</th><th>Added</th><th>Actions</th></tr></thead><tbody>
          {state.data?.map((c) => <tr key={c.id}><td>{c.name}</td><td>{CREDENTIALS[c.type][0]}</td><td>{when(c.created_at)}</td><td className="row">
            <button onClick={() => setForm({ id: c.id, name: c.name, type: c.type, data: {} })}>Replace</button>
            <button className="danger" onClick={() => window.confirm(`Delete "${c.name}"?`) && run(() => api(`credentials/${c.id}`, { method: 'DELETE' })).then(state.reload)}>Delete</button>
          </td></tr>)}
        </tbody></table>
      </State>
    </Page>
  );
}

export function DataStore() {
  const [collection, setCollection] = useState('');
  const state = useLoad(() => api(`records?collection=${encodeURIComponent(collection)}`), [collection]);
  const { run, view } = useAction();
  const [form, setForm] = useState({ collection: 'leads', data: '{\n  "name": "Asha"\n}' });
  const add = async (e) => {
    e.preventDefault();
    if (await run(async () => api('records', { method: 'POST', body: { collection: form.collection, data: JSON.parse(form.data) } }), 'Record added.')) state.reload();
  };
  return (
    <Page title="Data store">
      <p className="muted">A small built-in database for your workflows. A new record can start a workflow.</p>
      {view}
      <form className="card" onSubmit={add}>
        <Field label="Collection"><input required value={form.collection} onChange={(e) => setForm({ ...form, collection: e.target.value })} /></Field>
        <Field label="Data (JSON object)"><textarea rows="4" value={form.data} onChange={(e) => setForm({ ...form, data: e.target.value })} /></Field>
        <button>Add record</button>
      </form>
      <div className="row filters"><input placeholder="Filter by collection" aria-label="Filter by collection" value={collection} onChange={(e) => setCollection(e.target.value)} /></div>
      <State state={state} empty={{ when: (d) => d.data.length === 0, text: 'No records.' }}>
        <table className="card"><thead><tr><th>Collection</th><th>Data</th><th>Added</th><th /></tr></thead><tbody>
          {state.data?.data.map((r) => <tr key={r.id}><td>{r.collection}</td><td><code>{JSON.stringify(r.data)}</code></td><td>{when(r.created_at)}</td><td><button className="danger" onClick={() => run(() => api(`records/${r.id}`, { method: 'DELETE' })).then(state.reload)}>Delete</button></td></tr>)}
        </tbody></table>
      </State>
    </Page>
  );
}

export function Settings({ session, refresh }) {
  const { run, view } = useAction();
  const admin = session.role === 'admin';
  const ws = useLoad(() => api('workspace'), [session.workspace]);
  const tokens = useLoad(() => api('tokens'), [session.workspace]);
  const audit = useLoad(() => (admin ? api('audit') : Promise.resolve([])), [session.workspace]);
  const [profile, setProfile] = useState({ name: session.user.name, email: session.user.email, current: '' });
  const [pass, setPass] = useState({ current: '', password: '' });
  const [member, setMember] = useState({ email: '', role: 'member' });
  const [token, setToken] = useState({ name: '', value: '' });
  const [space, setSpace] = useState('');
  const bind = (obj, set, key) => ({ value: obj[key], onChange: (e) => set({ ...obj, [key]: e.target.value }) });
  const submit = (fn) => (e) => { e.preventDefault(); fn(); };
  return (
    <Page title="Settings">
      {view}
      <div className="grid two">
        <form className="card" onSubmit={submit(() => run(() => api('profile', { method: 'PUT', body: profile }), 'Profile saved.').then((ok) => ok && refresh()))}>
          <h2>Profile</h2>
          <Field label="Name"><input required {...bind(profile, setProfile, 'name')} /></Field>
          <Field label="Email"><input type="email" required {...bind(profile, setProfile, 'email')} /></Field>
          <Field label="Current password"><input type="password" required {...bind(profile, setProfile, 'current')} /></Field>
          <button>Save profile</button>
        </form>
        <form className="card" onSubmit={submit(() => run(() => api('password', { method: 'PUT', body: pass }), 'Password changed.'))}>
          <h2>Password</h2>
          <Field label="Current password"><input type="password" required {...bind(pass, setPass, 'current')} /></Field>
          <Field label="New password" help="At least 10 characters."><input type="password" required minLength="10" {...bind(pass, setPass, 'password')} /></Field>
          <button>Change password</button>
        </form>
      </div>
      <section className="card">
        <h2>Workspace: {ws.data?.name}</h2>
        <table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th /></tr></thead><tbody>
          {ws.data?.members.map((m) => <tr key={m.id}><td>{m.name}</td><td>{m.email}</td><td>{m.role === 'viewer' ? 'Read only' : m.role}</td>
            <td>{admin && <button className="danger" onClick={() => run(() => api(`members/${m.id}`, { method: 'DELETE' })).then(ws.reload)}>Remove</button>}</td></tr>)}
        </tbody></table>
        {admin && <form className="row" onSubmit={submit(() => run(() => api('members', { method: 'POST', body: member }), 'Member saved.').then(ws.reload))}>
          <input type="email" required placeholder="Email of a registered user" aria-label="Member email" {...bind(member, setMember, 'email')} />
          <select aria-label="Role" {...bind(member, setMember, 'role')}><option value="admin">Admin</option><option value="member">Member</option><option value="viewer">Read only</option></select>
          <button>Add or change</button>
        </form>}
        <form className="row" onSubmit={submit(() => run(() => api('workspaces', { method: 'POST', body: { name: space } })).then((ok) => { if (ok) { setSpace(''); refresh(); } }))}>
          <input required placeholder="New workspace name" aria-label="New workspace name" value={space} onChange={(e) => setSpace(e.target.value)} /><button>Create workspace</button>
        </form>
      </section>
      <section className="card">
        <h2>API tokens</h2>
        <p className="muted">Use as <code>Authorization: Bearer …</code> on <code>/api/v1</code>. A token acts for you in this workspace.</p>
        <form className="row" onSubmit={submit(async () => { const r = await run(() => api('tokens', { method: 'POST', body: { name: token.name } })); if (r) { setToken({ name: '', value: r.token }); tokens.reload(); } })}>
          <input required placeholder="Token name" aria-label="Token name" value={token.name} onChange={(e) => setToken({ ...token, name: e.target.value })} /><button>Create token</button>
        </form>
        {token.value && <p className="note">Copy it now, it is shown once: <code>{token.value}</code></p>}
        <ul className="plain">{tokens.data?.map((t) => <li key={t.id}>{t.name} <span className="muted">last used {when(t.last_used_at)}</span> <button className="danger" onClick={() => run(() => api(`tokens/${t.id}`, { method: 'DELETE' })).then(tokens.reload)}>Revoke</button></li>)}</ul>
      </section>
      {admin && <section className="card">
        <h2>Audit log</h2>
        <table><thead><tr><th>When</th><th>Action</th><th>Detail</th></tr></thead><tbody>{audit.data?.slice(0, 50).map((a) => <tr key={a.id}><td>{when(a.created_at)}</td><td>{a.action}</td><td>{a.detail}</td></tr>)}</tbody></table>
      </section>}
    </Page>
  );
}
