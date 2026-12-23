import { Head, useForm } from '@inertiajs/react'
import { Aperture, ArrowRight, Building2 } from 'lucide-react'
import { Button } from './components/Button'

export default function Login({ sandbox }: { sandbox: boolean }) {
    const form = useForm({ email: sandbox ? 'operator@agentcore.test' : '', password: '' })
    return <main className="login-shell">
        <Head title="Sign in" />
        <div className="login-side">
            <div className="brand"><span className="brand-mark"><Aperture size={21} /></span><strong>AgentCore<span> AI</span></strong></div>
            <div className="login-art"><Building2 strokeWidth={1.2} size={72} /><p>Property operations,<br />in one workspace.</p></div>
        </div>
        <div className="login-content">
            <form onSubmit={(event) => { event.preventDefault(); form.post('/login', { onFinish: () => form.reset('password') }) }}>
                <h1>Sign in</h1>
                <p>Access your property operations workspace.</p>
                <label>Email<input autoComplete="username" type="email" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} /></label>
                <label>Password<input autoComplete="current-password" type="password" required value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} aria-describedby={form.errors.email ? 'login-error' : undefined} /></label>
                {form.errors.email && <p id="login-error" className="form-error" role="alert">{form.errors.email}</p>}
                <Button type="submit" variant="primary" disabled={form.processing}>Sign in <ArrowRight size={16} /></Button>
            </form>
        </div>
    </main>
}
