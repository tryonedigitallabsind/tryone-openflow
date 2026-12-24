import { useState } from 'react';
import { api } from './api';
import { Field, go, useAction } from './ui';

export default function Auth({ registration, onDone }) {
  const reset = window.location.pathname.startsWith('/reset-password/') ? window.location.pathname.split('/').pop() : '';
  const [mode, setMode] = useState(reset ? 'reset' : 'login');
  const [form, setForm] = useState({ name: '', email: new URLSearchParams(window.location.search).get('email') || '', password: '' });
  const { run, view } = useAction();
  const input = (name, props) => <input value={form[name]} onChange={(e) => setForm({ ...form, [name]: e.target.value })} required {...props} />;

  const submit = async (e) => {
    e.preventDefault();
    if (mode === 'forgot') return run(() => api('/auth/forgot', { method: 'POST', body: { email: form.email } }), 'If that address has an account, a reset link has been sent.');
    if (mode === 'reset') {
      const ok = await run(() => api('/auth/reset', { method: 'POST', body: { token: reset, email: form.email, password: form.password, password_confirmation: form.password } }));
      if (ok) window.location.assign('/');
      return ok;
    }
    const ok = await run(() => api(`/auth/${mode}`, { method: 'POST', body: form }));
    if (ok) { go('/'); onDone(); }
    return ok;
  };

  const title = { login: 'Sign in', register: 'Create your account', forgot: 'Reset password', reset: 'Choose a new password' }[mode];
  return (
    <main className="auth">
      <form onSubmit={submit} className="card">
        <img src="/logo.webp" alt="Tryone Digital Labs" className="logo" />
        <h1>OpenFlow</h1>
        <p className="muted">Connect. Automate. Simplify.</p>
        <h2>{title}</h2>
        {mode === 'register' && <Field label="Name">{input('name', { autoComplete: 'name' })}</Field>}
        <Field label="Email">{input('email', { type: 'email', autoComplete: 'email' })}</Field>
        {mode !== 'forgot' && <Field label="Password" help={mode !== 'login' ? 'At least 10 characters.' : ''}>{input('password', { type: 'password', minLength: mode === 'login' ? 1 : 10 })}</Field>}
        {view}
        <button className="primary">{title}</button>
        <div className="row links">
          {mode !== 'login' && <button type="button" className="link" onClick={() => setMode('login')}>Sign in instead</button>}
          {mode === 'login' && registration && <button type="button" className="link" onClick={() => setMode('register')}>Create an account</button>}
          {mode === 'login' && <button type="button" className="link" onClick={() => setMode('forgot')}>Forgot password?</button>}
        </div>
      </form>
    </main>
  );
}
