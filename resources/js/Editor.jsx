import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Background, Controls, Handle, MiniMap, Position, ReactFlow, ReactFlowProvider, addEdge, useEdgesState, useNodesState, useReactFlow } from '@xyflow/react';
import '@xyflow/react/dist/style.css';
import { api } from './api';
import { Badge, Field, State, go, useAction, useLoad, when } from './ui';
import { canConnect, nextId, toCanvas, toDefinition } from './graph';

let catalogue = {};

function Step({ id, data, selected }) {
  const node = data.node;
  const type = catalogue[node.type] || { label: node.type, ports: ['main'], category: '' };
  const trigger = node.type.startsWith('trigger.');
  const ports = [...type.ports, ...(node.onError === 'branch' ? ['error'] : [])];
  return (
    <div className={`step ${trigger ? 'is-trigger' : ''} ${selected ? 'selected' : ''}`} data-testid={`node-${id}`}>
      {!trigger && <Handle type="target" position={Position.Left} />}
      <small>{type.category}</small>
      <strong>{node.name || type.label}</strong>
      <div className="ports">
        {ports.map((p) => (
          <div key={p} className={`port ${p}`}>
            {p !== 'main' && <span>{p}</span>}
            <Handle type="source" position={Position.Right} id={p} />
          </div>))}
      </div>
    </div>
  );
}
const nodeTypes = { step: Step };

function Pairs({ value, onChange, label }) {
  const rows = Array.isArray(value) ? value : [];
  const set = (i, key, v) => onChange(rows.map((r, n) => (n === i ? { ...r, [key]: v } : r)));
  return (
    <fieldset><legend>{label}</legend>
      {rows.map((r, i) => <div className="row" key={i}>
        <input aria-label={`${label} name`} placeholder="name" value={r.key || ''} onChange={(e) => set(i, 'key', e.target.value)} />
        <input aria-label={`${label} value`} placeholder="value" value={r.value || ''} onChange={(e) => set(i, 'value', e.target.value)} />
        <button type="button" aria-label="Remove" onClick={() => onChange(rows.filter((_, n) => n !== i))}>×</button>
      </div>)}
      <button type="button" onClick={() => onChange([...rows, { key: '', value: '' }])}>Add</button>
    </fieldset>
  );
}

const OPERATORS = ['equals', 'not_equals', 'contains', 'not_contains', 'greater', 'greater_or_equal', 'less', 'less_or_equal', 'starts_with', 'ends_with', 'is_empty', 'is_not_empty'];

function Rules({ value, onChange, label }) {
  const rows = Array.isArray(value) ? value : [];
  const set = (i, key, v) => onChange(rows.map((r, n) => (n === i ? { ...r, [key]: v } : r)));
  return (
    <fieldset><legend>{label}</legend>
      {rows.map((r, i) => <div className="rule" key={i}>
        <input aria-label="Value" placeholder="{{ input.amount }}" value={r.left || ''} onChange={(e) => set(i, 'left', e.target.value)} />
        <select aria-label="Operator" value={r.operator || 'equals'} onChange={(e) => set(i, 'operator', e.target.value)}>{OPERATORS.map((o) => <option key={o} value={o}>{o.replaceAll('_', ' ')}</option>)}</select>
        <input aria-label="Compare with" placeholder="compare with" value={r.right || ''} onChange={(e) => set(i, 'right', e.target.value)} />
        <button type="button" aria-label="Remove" onClick={() => onChange(rows.filter((_, n) => n !== i))}>×</button>
      </div>)}
      <button type="button" onClick={() => onChange([...rows, { left: '', operator: 'equals', right: '' }])}>Add condition</button>
    </fieldset>
  );
}

function Config({ node, credentials, update, duplicate, remove }) {
  const type = catalogue[node.type];
  const setConfig = (name, value) => update({ ...node, config: { ...node.config, [name]: value } });
  const trigger = node.type.startsWith('trigger.');
  return (
    <aside className="config" aria-label="Node settings">
      <h2>{type.label}</h2>
      {type.help && <p className="muted">{type.help}</p>}
      <Field label="Name"><input value={node.name} placeholder={type.label} onChange={(e) => update({ ...node, name: e.target.value })} /></Field>
      {type.fields.map((f) => {
        const value = node.config[f.name] ?? f.default;
        const props = { value: value ?? '', onChange: (e) => setConfig(f.name, f.type === 'number' ? (e.target.value === '' ? '' : Number(e.target.value)) : e.target.value) };
        const label = f.label + (f.required ? ' *' : '');
        if (f.type === 'keyvalue') return <Pairs key={f.name} label={label} value={value} onChange={(v) => setConfig(f.name, v)} />;
        if (f.type === 'conditions') return <Rules key={f.name} label={label} value={value} onChange={(v) => setConfig(f.name, v)} />;
        if (f.type === 'checkbox') return <label className="check" key={f.name}><input type="checkbox" checked={!!value} onChange={(e) => setConfig(f.name, e.target.checked)} />{f.label}</label>;
        return (
          <Field label={label} help={f.help} key={f.name}>
            {f.type === 'textarea' ? <textarea rows="4" {...props} />
              : f.type === 'select' ? <select {...props}>{f.options.map((o) => <option key={o}>{o}</option>)}</select>
              : f.type === 'credential' ? <select value={value || ''} onChange={(e) => setConfig(f.name, e.target.value ? Number(e.target.value) : '')}><option value="">None</option>{credentials.filter((c) => f.options.includes(c.type)).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select>
              : <input type={f.type} {...props} />}
          </Field>);
      })}
      {!trigger && <>
        <h3>Error handling</h3>
        <Field label="Retries (0–5)"><input type="number" min="0" max="5" value={node.retries} onChange={(e) => update({ ...node, retries: Number(e.target.value) })} /></Field>
        <Field label="Seconds between retries"><input type="number" min="0" max="3600" value={node.retryDelay} onChange={(e) => update({ ...node, retryDelay: Number(e.target.value) })} /></Field>
        <Field label="If it still fails"><select value={node.onError} onChange={(e) => update({ ...node, onError: e.target.value })}><option value="stop">Stop the workflow</option><option value="continue">Continue anyway</option><option value="branch">Follow the error output</option></select></Field>
        <p className="muted">Use <code>{'{{ input.field }}'}</code>, <code>{'{{ trigger.body.name }}'}</code>, <code>{'{{ nodes.ID.field }}'}</code> or <code>{'{{ vars.name }}'}</code>. This node's id: <code>{node.id}</code></p>
      </>}
      <div className="row"><button onClick={duplicate}>Duplicate node</button><button className="danger" onClick={remove}>Delete node</button></div>
    </aside>
  );
}

function Canvas({ workflow, types, credentials, reload }) {
  const initial = useMemo(() => toCanvas(workflow.definition), []); // eslint-disable-line react-hooks/exhaustive-deps
  const [nodes, setNodes, onNodesChange] = useNodesState(initial.nodes);
  const [edges, setEdges, onEdgesChange] = useEdgesState(initial.edges);
  const [meta, setMeta] = useState({ name: workflow.name, description: workflow.description || '', category: workflow.category || '', tags: (workflow.tags || []).join(', ') });
  const [current, setCurrent] = useState(workflow);
  const [problems, setProblems] = useState(null);
  const [panel, setPanel] = useState('');
  const [input, setInput] = useState('{}');
  const [search, setSearch] = useState('');
  const { run, view } = useAction();
  const flow = useReactFlow();
  const wrapper = useRef();

  const definition = toDefinition(nodes, edges);
  const snapshot = JSON.stringify([definition.nodes.map(({ position, ...n }) => [n, position]), definition.edges, meta]);
  const saved = useRef(snapshot);
  const dirty = saved.current !== snapshot;

  useEffect(() => {
    const warn = (e) => { if (dirty) e.preventDefault(); };
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty]);

  const save = useCallback(async () => {
    const w = await api(`workflows/${workflow.id}`, { method: 'PUT', body: { ...meta, tags: meta.tags.split(',').map((t) => t.trim()).filter(Boolean), definition } });
    saved.current = snapshot;
    setCurrent(w);
    return w;
  }, [meta, definition, snapshot, workflow.id]);

  const add = (type, position) => {
    const id = nextId(type, nodes);
    const config = Object.fromEntries(catalogue[type].fields.map((f) => [f.name, f.default]));
    const box = wrapper.current.getBoundingClientRect();
    const last = nodes[nodes.length - 1];
    const at = position || (last ? { x: last.position.x + 250, y: last.position.y } : flow.screenToFlowPosition({ x: box.x + 80, y: box.y + box.height / 3 }));
    setNodes((list) => [...list.map((n) => ({ ...n, selected: false })), { id, type: 'step', position: at, selected: true, data: { node: { id, type, name: '', config, onError: 'stop', retries: 0, retryDelay: 0 } } }]);
    if (!position) setTimeout(() => flow.fitView({ maxZoom: 1, duration: 200 }), 50);
  };
  const selected = nodes.find((n) => n.selected);
  const update = (node) => {
    setNodes((list) => list.map((n) => (n.id === node.id ? { ...n, data: { node } } : n)));
    if (node.onError !== 'branch') setEdges((list) => list.filter((e) => !(e.source === node.id && e.sourceHandle === 'error')));
  };
  const remove = () => {
    setNodes((list) => list.filter((n) => n.id !== selected.id));
    setEdges((list) => list.filter((e) => e.source !== selected.id && e.target !== selected.id));
  };
  const duplicate = () => {
    const id = nextId(selected.data.node.type, nodes);
    setNodes((list) => [...list.map((n) => ({ ...n, selected: false })), { ...selected, id, selected: true, position: { x: selected.position.x + 40, y: selected.position.y + 110 }, data: { node: { ...structuredClone(selected.data.node), id } } }]);
  };

  const validate = () => run(async () => setProblems((await api('workflows/validate', { method: 'POST', body: { definition } })).errors));
  const setStatus = (status) => run(async () => { await save(); setCurrent(await api(`workflows/${workflow.id}/status`, { method: 'POST', body: { status } })); }, status === 'active' ? 'Workflow is active.' : 'Workflow is inactive.');
  const execute = () => run(async () => {
    const data = JSON.parse(input || '{}');
    await save();
    const r = await api(`workflows/${workflow.id}/run`, { method: 'POST', body: { input: data } });
    go(`/executions/${r.execution}`);
  });
  const download = () => run(async () => {
    await save();
    const file = await api(`workflows/${workflow.id}/export`);
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([JSON.stringify(file, null, 2)], { type: 'application/json' }));
    a.download = `${meta.name.replace(/[^\w-]+/g, '-') || 'workflow'}.json`;
    a.click();
    URL.revokeObjectURL(a.href);
  });

  const groups = {};
  types.filter((t) => t.label.toLowerCase().includes(search.toLowerCase())).forEach((t) => (groups[t.category] ||= []).push(t));

  return (
    <div className="editor">
      <div className="toolbar">
        <input className="title" aria-label="Workflow name" value={meta.name} onChange={(e) => setMeta({ ...meta, name: e.target.value })} />
        <Badge status={current.status} />
        <span className="muted">v{current.version}{dirty ? ' · unsaved' : ''}</span>
        <span className="spacer" />
        <button onClick={() => run(save, 'Saved.')}>Save</button>
        <button onClick={validate}>Validate</button>
        <button className="primary" onClick={execute}>Run</button>
        {current.status === 'active' ? <button onClick={() => setStatus('draft')}>Deactivate</button> : <button onClick={() => setStatus('active')}>Activate</button>}
        <button onClick={() => setPanel(panel === 'details' ? '' : 'details')}>Details</button>
        <button onClick={download}>Export</button>
      </div>
      {view}
      {problems && <div className={problems.length ? 'alert' : 'note'} role="status">{problems.length ? <ul>{problems.map((p) => <li key={p}>{p}</li>)}</ul> : 'The workflow is valid.'} <button className="link" onClick={() => setProblems(null)}>Close</button></div>}
      {current.webhook_url && current.trigger === 'trigger.webhook' && <div className="note">Webhook URL: <code>{current.webhook_url}</code>{' '}
        <button onClick={() => run(async () => { const r = await api(`workflows/${workflow.id}/webhook`, { method: 'POST' }); setCurrent({ ...current, webhook_url: r.url }); window.prompt('New secret. Copy it now, it is shown once:', r.secret); })}>New URL and secret</button>
        {current.status !== 'active' && ' (inactive: it will not accept calls)'}</div>}
      {panel === 'details' && <Details meta={meta} setMeta={setMeta} input={input} setInput={setInput} current={current} dirty={dirty} run={run} reload={reload} />}
      <div className="workspace">
        <nav className="palette" aria-label="Add a node">
          <input placeholder="Find a node" aria-label="Find a node" value={search} onChange={(e) => setSearch(e.target.value)} />
          {Object.entries(groups).map(([group, list]) => <div key={group}><h3>{group}</h3>{list.map((t) => (
            <button key={t.type} draggable onDragStart={(e) => e.dataTransfer.setData('openflow/type', t.type)} onClick={() => add(t.type)}>{t.label}</button>))}</div>)}
        </nav>
        <div className="canvas" ref={wrapper} onDragOver={(e) => e.preventDefault()}
          onDrop={(e) => { const type = e.dataTransfer.getData('openflow/type'); if (type) add(type, flow.screenToFlowPosition({ x: e.clientX, y: e.clientY })); }}>
          <ReactFlow nodes={nodes} edges={edges} nodeTypes={nodeTypes} onNodesChange={onNodesChange} onEdgesChange={onEdgesChange}
            isValidConnection={(c) => canConnect(c, nodes, edges)} onConnect={(c) => setEdges((list) => addEdge(c, list))}
            fitView fitViewOptions={{ maxZoom: 1 }} minZoom={0.2} colorMode="dark" deleteKeyCode={['Delete', 'Backspace']}>
            <Background gap={20} /><Controls /><MiniMap pannable zoomable bgColor="#191919" nodeColor="#545454" maskColor="rgba(0,0,0,0.5)" />
          </ReactFlow>
          {nodes.length === 0 && <p className="hint">Add a trigger from the list, then add steps and join them by dragging from a dot to a node. Select a line and press Delete to remove it.</p>}
        </div>
        {selected && <Config node={selected.data.node} credentials={credentials} update={update} duplicate={duplicate} remove={remove} />}
      </div>
    </div>
  );
}

function Details({ meta, setMeta, input, setInput, current, dirty, run, reload }) {
  const versions = useLoad(() => api(`workflows/${current.id}/versions`), [current.version]);
  const logs = useLoad(() => api(`workflows/${current.id}/webhook-logs`), [current.id]);
  const bind = (key) => ({ value: meta[key], onChange: (e) => setMeta({ ...meta, [key]: e.target.value }) });
  return (
    <div className="card details">
      <div><Field label="Description"><textarea rows="2" {...bind('description')} /></Field><Field label="Category"><input {...bind('category')} /></Field><Field label="Tags (comma separated)"><input {...bind('tags')} /></Field></div>
      <div><Field label="Input for a manual run (JSON)"><textarea rows="6" value={input} onChange={(e) => setInput(e.target.value)} /></Field></div>
      <div><h3>Version history</h3><ul className="plain scroll">{versions.data?.map((v) => <li key={v.id}>v{v.version} <span className="muted">{when(v.created_at)}</span>{v.version !== current.version && <button disabled={dirty} onClick={() => run(async () => { await api(`workflows/${current.id}/versions/${v.version}`, { method: 'POST' }); await reload(); }, 'Version restored.')}>Restore</button>}</li>)}</ul></div>
      {logs.data?.length > 0 && <div><h3>Webhook requests</h3><ul className="plain scroll">{logs.data.map((l) => <li key={l.id}>{l.method} {l.status} <span className="muted">{l.ip} · {l.message}</span></li>)}</ul></div>}
    </div>
  );
}

export default function Editor({ id }) {
  const [revision, setRevision] = useState(0);
  const state = useLoad(async () => {
    const [workflow, types, credentials] = await Promise.all([api(`workflows/${id}`), api('nodes'), api('credentials')]);
    catalogue = Object.fromEntries(types.map((t) => [t.type, t]));
    return { workflow, types, credentials, revision };
  }, [id, revision]);
  return (
    <State state={state}>
      {state.data && <ReactFlowProvider key={`${state.data.workflow.id}-${state.data.revision}`}><Canvas {...state.data} reload={() => setRevision((r) => r + 1)} /></ReactFlowProvider>}
    </State>
  );
}
