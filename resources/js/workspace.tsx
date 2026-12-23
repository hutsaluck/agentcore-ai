import { Head, Link, router, usePage } from '@inertiajs/react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import {
    Activity, Aperture, ArrowDownRight, ArrowRight, AudioLines, Bot, Building2, Check,
    ChevronRight, CircleDollarSign, Command, FlaskConical, FolderOpen, LayoutDashboard, LogOut,
    Moon, Phone, Plus, Search, ShieldCheck, Sun, Users, Workflow,
} from 'lucide-react'
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react'
import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { api, label, money, shortTime, withOffset } from './api'
import { Button } from './components/Button'
import type { Approval, Call, Case, CaseDetail, Directory, Overview, Step } from './types'

const routes = [
    { id: 'dashboard', name: 'Overview', icon: LayoutDashboard, href: '/' },
    { id: 'cases', name: 'Cases', icon: FolderOpen, href: '/cases' },
    { id: 'agents', name: 'Agent control', icon: Bot, href: '/agents' },
    { id: 'inspector', name: 'Execution inspector', icon: Workflow, href: '/inspector' },
    { id: 'telephony', name: 'Telephony', icon: Phone, href: '/telephony' },
    { id: 'approvals', name: 'Approvals', icon: ShieldCheck, href: '/approvals' },
    { id: 'playground', name: 'AI playground', icon: FlaskConical, href: '/playground' },
    { id: 'members', name: 'Members', icon: Users, href: '/members' },
]
const titles: Record<string, string> = {
    dashboard: 'Operations overview', cases: 'Cases', agents: 'Agent control center', inspector: 'Execution inspector',
    telephony: 'Telephony center', approvals: 'Approvals center', playground: 'AI playground', members: 'Workspace members',
}
const descriptions: Record<string, string> = {
    dashboard: 'Property maintenance cases, agent activity, and approvals across your workspace.',
    cases: 'Review maintenance work and the events that move each case forward.',
    agents: 'Monitor specialist workloads and manage their active cases.',
    inspector: 'Inspect model calls, tool outcomes, and the resulting case transitions.',
    telephony: 'Review call sessions and route active sandbox calls to an operator.',
    approvals: 'Review actions that need a human decision before execution.',
    playground: 'Simulate participant events and follow the decisions they trigger.',
    members: 'Manage access for operators, approvers, and viewers in this workspace.',
}
const statuses = ['new', 'running', 'waiting', 'approval', 'escalated', 'paused', 'closed', 'cancelled']
type WorkspaceProps = { view: string; name: string; canOperate: boolean; canApprove: boolean; provider: string; telephony: string; tenant: string; reverbKey: string | null; userId: number; canManageMembers: boolean }
type Notice = (message: string, error?: boolean) => void
type CasePage = {data: Case[]; next_cursor: string | null; prev_cursor: string | null}

function Badge({ value }: {value: string}) {
    return <span className={`badge badge-${value}`}><span />{label(value)}</span>
}
function Empty({children}: {children: ReactNode}) { return <div className="empty">{children}</div> }
function Loading() { return <div className="skeleton" aria-busy="true" aria-label="Loading data"><i /><i /><i /></div> }
function Failure({error, retry}: {error: Error; retry: () => void}) {
    return <div className="empty" role="alert">{error.message} <Button onClick={retry}>Retry</Button></div>
}
function Panel({title, children, action}: {title: string; children: ReactNode; action?: ReactNode}) {
    return <section className="panel"><div className="panel-heading"><h2>{title}</h2>{action}</div>{children}</section>
}

export default function Workspace(props: WorkspaceProps) {
    const query = useQueryClient()
    const currentUrl = usePage().url
    const allowedRoutes = routes.filter(({id}) => id !== 'members' || props.canManageMembers)
    const [notice, setNotice] = useState<{message: string; error: boolean}>()
    const [dark, setDark] = useState(() => localStorage.getItem('agentcore-theme') === 'dark')
    const [command, setCommand] = useState('')
    const palette = useRef<HTMLDialogElement>(null)
    const create = useRef<HTMLDialogElement>(null)
    const [mobile, setMobile] = useState(false)
    const [selected, setSelected] = useState(() => new URLSearchParams(location.search).get('case') ?? '')
    const notify: Notice = (message, error = false) => setNotice({ message, error })
    const select = (id: string) => {
        setSelected(id)
        const url = new URL(location.href)
        if (id) url.searchParams.set('case', id)
        else url.searchParams.delete('case')
        history.replaceState(history.state, '', url)
    }

    useEffect(() => { document.documentElement.dataset.theme = dark ? 'dark' : 'light'; localStorage.setItem('agentcore-theme', dark ? 'dark' : 'light') }, [dark])
    useEffect(() => {
        const handle = (event: KeyboardEvent) => {
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault(); setCommand(''); palette.current?.showModal()
            }
        }
        window.addEventListener('keydown', handle)
        return () => window.removeEventListener('keydown', handle)
    }, [])
    useEffect(() => {
        if (!notice) return
        const timer = window.setTimeout(() => setNotice(undefined), 6500)
        return () => window.clearTimeout(timer)
    }, [notice])
    useEffect(() => {
        setSelected(new URLSearchParams(location.search).get('case') ?? '')
        setMobile(false)
    }, [props.view, currentUrl])
    useEffect(() => {
        if (!props.reverbKey) return
        const channel = `tenant.${props.tenant}`
        const host = location.hostname
        const port = Number(location.port || (location.protocol === 'https:' ? 443 : 80))
        const echo = new Echo({
            broadcaster: 'reverb', key: props.reverbKey, Pusher, wsHost: host, wsPort: port,
            wssPort: port, forceTLS: location.protocol === 'https:', enabledTransports: ['ws', 'wss'],
            csrfToken: document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
        })
        echo.private(channel).listen('.App\\Agent\\Infrastructure\\CaseChanged', () => { void query.invalidateQueries() })
        return () => { echo.leave(channel); echo.disconnect() }
    }, [props.reverbKey, props.tenant, query])

    const overview = useQuery({ queryKey: ['overview'], queryFn: () => api<Overview>('/overview'), refetchInterval: 6000, enabled: ['dashboard', 'agents'].includes(props.view) })
    const section = routes.find((route) => route.id === props.view)
    return <>
        <Head title={titles[props.view] ?? 'Workspace'} />
        <a href="#main" className="skip-link">Skip to content</a>
        <div className="shell">
            <aside className={`sidebar ${mobile ? 'sidebar-open' : ''}`}>
                <Link className="brand" href="/"><span className="brand-mark"><Aperture size={21} /></span><strong>AgentCore<span> AI</span></strong></Link>
                <div className="workspace-id"><span className="workspace-icon"><Building2 size={17} /></span><div><strong>Property operations</strong><small>Workspace</small></div></div>
                <nav aria-label="Workspace navigation">
                    {allowedRoutes.map(({ id, name, href, icon: Icon }) => <Link href={href} className={`nav-item ${id === props.view ? 'nav-active' : ''}`} aria-current={id === props.view ? 'page' : undefined} key={id}><Icon size={18} />{name}</Link>)}
                </nav>
                <div className="sidebar-bottom"><div className="mode"><span className="mode-dot" /><div><strong>{props.provider === 'mock' ? 'Sandbox mode' : `${label(props.provider)} connected by configuration`}</strong><small>{props.provider === 'mock' ? 'Simulated model and tools' : 'Model calls are metered'}</small></div></div><div className="profile"><span className="avatar">{props.name.slice(0, 2).toUpperCase()}</span><strong>{props.name}</strong><Button variant="ghost" aria-label="Sign out" title="Sign out" onClick={() => router.post('/logout')}><LogOut size={16} /></Button></div></div>
            </aside>
            <div className="main-shell">
                <header className="topbar">
                    <Button className="mobile-menu" variant="ghost" onClick={() => setMobile(!mobile)} aria-expanded={mobile} aria-label="Toggle navigation"><LayoutDashboard size={18} /></Button>
                    <div className="breadcrumb"><span>Workspace</span><ChevronRight size={13} /><strong>{section?.name}</strong></div>
                    <div className="top-actions"><Button variant="ghost" onClick={() => { setCommand(''); palette.current?.showModal() }} aria-label="Open command palette"><Search size={16} /><span className="search-label">Jump to</span><kbd><Command size={12} /> K</kbd></Button><Button variant="ghost" aria-label={dark ? 'Use light theme' : 'Use dark theme'} onClick={() => setDark(!dark)}>{dark ? <Sun size={18} /> : <Moon size={18} />}</Button></div>
                </header>
                <main id="main" className="main">
                    <div className="page-heading"><div><h1>{titles[props.view]}</h1><p>{descriptions[props.view]}</p></div>{props.canOperate && <Button variant="primary" onClick={() => create.current?.showModal()}><Plus size={17} /> New case</Button>}</div>
                    {['dashboard', 'agents'].includes(props.view) && (overview.isPending ? <Loading /> : overview.error ? <Failure error={overview.error} retry={() => void overview.refetch()} /> : overview.data && (props.view === 'dashboard' ? <Dashboard data={overview.data} /> : <Agents data={overview.data} />))}
                    {['cases', 'inspector', 'playground'].includes(props.view) && <Cases key={props.view} selected={selected} select={select} view={props.view} canOperate={props.canOperate} notify={notify} />}
                    {props.view === 'members' && props.canManageMembers && <Members userId={props.userId} notify={notify} />}
                    {props.view === 'approvals' && <Approvals canApprove={props.canApprove} notify={notify} />}
                    {props.view === 'telephony' && <Telephony sandbox={props.telephony === 'mock' && props.canOperate} notify={notify} />}
                </main>
            </div>
        </div>
        <dialog aria-labelledby="palette-title" ref={palette} className="dialog command-dialog"><div className="dialog-head"><h2 id="palette-title">Jump to</h2><Button variant="ghost" onClick={() => palette.current?.close()}>Close</Button></div><label className="visually-hidden" htmlFor="command-search">Search pages</label><input id="command-search" autoFocus placeholder="Search pages" value={command} onChange={(event) => setCommand(event.target.value)} /><div className="command-results">{allowedRoutes.filter(({name}) => name.toLowerCase().includes(command.toLowerCase())).map(({href, name, id, icon: Icon}) => <Link key={id} href={href} onClick={() => palette.current?.close()}><Icon size={17} />{name}<ArrowRight size={15} /></Link>)}{allowedRoutes.every(({name}) => !name.toLowerCase().includes(command.toLowerCase())) && <Empty>No matching pages.</Empty>}</div></dialog>
        {props.canOperate && <NewCase dialog={create} notify={notify} />}
        <div className="toast-region" role="status" aria-live="polite">{notice && <div className={`toast ${notice.error ? 'toast-error' : ''}`}>{notice.message}</div>}</div>
    </>
}

function Dashboard({data}: {data: Overview}) {
    const metrics = [
        {name: 'Active cases', value: data.metrics.active, detail: `${data.metrics.closed} resolved`, icon: FolderOpen},
        {name: 'Tool steps', value: data.metrics.steps, detail: `${data.metrics.success} applied · ${data.metrics.errors} policy or loop stops`, icon: Workflow},
        {name: 'Calls', value: data.metrics.calls, detail: 'Tracked call sessions', icon: AudioLines},
        {name: 'Model spend', value: money(data.metrics.cost), detail: `${data.metrics.tokens.toLocaleString()} tokens · ${data.metrics.latency} ms mean`, icon: CircleDollarSign},
    ]
    const [active, setActive] = useState<number | null>(null)
    const max = Math.max(4, ...data.activity.map((point) => point.count))
    const total = data.activity.reduce((count, point) => count + point.count, 0)
    return <>
        <div className="metrics">{metrics.map(({name, value, detail, icon: Icon}) => <section className="metric" key={name}><div><h2>{name}</h2><span className="metric-icon"><Icon size={18} /></span></div><strong>{value}</strong><small>{detail}</small></section>)}</div>
        <div className="dashboard-grid">
            <Panel title="Case activity" action={<span className="subtle"><Activity size={15} /> Last 7 days</span>}>
                <div className="chart-summary"><strong>{total.toLocaleString()}</strong> <span>recorded events</span></div>
                <div className="chart">
                    <div className="chart-scale" aria-hidden="true"><span>{max}</span><span>{Math.round(max / 2)}</span><span>0</span></div>
                    <div className="chart-body"><div className="chart-gridlines" /><div className="chart-bars">
                        {data.activity.map((point, index) => <button type="button" key={index} className={`chart-column ${index === active ? 'chart-selected' : ''}`} aria-label={`${point.day}: ${point.count} events`} aria-pressed={index === active} onClick={() => setActive(index === active ? null : index)}><span className="bar-area"><span className="bar" style={{ height: point.count ? `${point.count / max * 100}%` : '3px' }} /></span><span className="chart-day">{point.day}</span></button>)}
                    </div></div>
                </div>
                <div className="chart-caption" aria-live="polite">{active === null ? 'Select a day to inspect activity.' : `${data.activity[active].day} · ${data.activity[active].count} events`}</div>
            </Panel>
            <Panel title="Agent workloads" action={<Link className="text-link" href="/agents">View all <ChevronRight size={14}/></Link>}>
                <div className="agents-list">{data.agents.map((agent) => <div className="agent-row" key={agent.name}><span className="agent-icon"><Bot size={16} /></span><div><strong>{label(agent.name)}</strong><small>{agent.cases ? `${agent.cases} assigned` : 'No assigned cases'}</small></div><span className={`work-dot ${agent.cases ? 'working' : ''}`} title={agent.cases ? 'Assigned' : 'Idle'} /></div>)}</div>
            </Panel>
        </div>
        <Panel title="Recent cases" action={<Button asChild variant="ghost" className="text-link"><Link href="/cases">All cases <ArrowRight size={15} /></Link></Button>}>
            <CaseTable rows={data.recent} select={(id) => router.visit(`/cases?case=${id}`)} />
        </Panel>
    </>
}

function Agents({data}: {data: Overview}) {
    return <div className="agent-grid">{data.agents.map((agent) => <Panel key={agent.name} title={label(agent.name)} action={<Badge value={agent.cases ? 'assigned' : 'idle'} />}>
        <div className="panel-content"><div className="agent-amount"><Bot size={22} /><strong>{agent.cases}</strong> active cases</div>
            <details><summary>{agent.tools.length} available tools</summary><div className="tool-tags">{agent.tools.map((tool) => <code key={tool}>{tool}</code>)}</div></details>
            <Link className="text-link" href="/cases?status=running">Manage active cases <ArrowDownRight size={15} /></Link>
        </div>
    </Panel>)}</div>
}

function CaseTable({rows, select}: {rows: Case[]; select: (id: string) => void}) {
    if (rows.length === 0) return <Empty>No cases to display.</Empty>
    return <div className="table-scroll"><table><thead><tr><th scope="col">Case</th><th scope="col">Status</th><th scope="col">Priority</th><th scope="col">Assigned agent</th><th scope="col">Updated</th></tr></thead><tbody>{rows.map((row) => <tr key={row.id}><td><button className="table-link" onClick={() => select(row.id)}>{row.title}</button><small>{label(row.case_type)} · {row.id.slice(0, 8)}</small></td><td><Badge value={row.status} /></td><td><Badge value={row.priority} /></td><td>{label(row.active_agent)}</td><td>{shortTime(row.updated_at)}</td></tr>)}</tbody></table></div>
}

function useAction(notify: Notice) {
    const client = useQueryClient()
    const [busy, setBusy] = useState(false)
    const run = async <T,>(work: () => Promise<T>, message: string) => {
        setBusy(true)
        try { const result = await work(); await client.invalidateQueries(); notify(message); return result }
        catch (error) { notify(error instanceof Error ? error.message : 'Request failed.', true) }
        finally { setBusy(false) }
    }
    return {busy, run}
}

function NewCase({dialog, notify}: {dialog: React.RefObject<HTMLDialogElement | null>; notify: Notice}) {
    const directory = useQuery({queryKey: ['directory'], queryFn: () => api<Directory[]>('/directory')})
    const [customer, setCustomer] = useState('')
    const [property, setProperty] = useState('')
    const action = useAction(notify)
    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault()
        const form = event.currentTarget
        const result = await action.run(() => api<{id: string; created: boolean}>('/cases', Object.fromEntries(new FormData(form))), 'Case is ready.')
        if (!result) return
        form.reset(); setCustomer(''); setProperty(''); dialog.current?.close()
        if (!result.created) notify('Opened the existing case for this property and issue.')
        router.visit(`/cases?case=${result.id}`)
    }
    return <dialog className="dialog" aria-labelledby="new-case-title" ref={dialog}><div className="dialog-head"><h2 id="new-case-title">New maintenance case</h2><Button variant="ghost" onClick={() => dialog.current?.close()}>Close</Button></div>
        <form className="form" onSubmit={(event) => void submit(event)}>
            {directory.error && <Failure error={directory.error} retry={() => void directory.refetch()} />}
            <label>Case title<input name="title" required maxLength={160} placeholder="Heating outage at The Alden" /></label>
            <label>Customer<select name="customer_id" required value={customer} onChange={(event) => {setCustomer(event.target.value); setProperty('')}}><option value="">Select a customer</option>{directory.data?.filter((item) => item.kind === 'customer').map((item) => <option key={item.id} value={item.id}>{item.label}</option>)}</select></label>
            <label>Property<select name="property_id" required value={property} onChange={(event) => setProperty(event.target.value)}><option value="">Select a property</option>{directory.data?.filter((item) => item.customer_id === customer).map((item) => <option key={item.id} value={item.id}>{item.label}</option>)}</select></label>
            <div className="form-row"><label>Issue<select name="case_type"><option value="heating">Heating</option><option value="plumbing">Plumbing</option><option value="electrical">Electrical</option></select></label><label>Priority<select name="priority"><option value="normal">Normal</option><option value="high">High</option></select></label></div>
            <Button type="submit" variant="primary" disabled={action.busy || !property}>Create case</Button>
        </form>
    </dialog>
}

function Cases({selected, select, view, canOperate, notify}: {selected: string; select: (id: string) => void; view: string; canOperate: boolean; notify: Notice}) {
    const [filter, setFilter] = useState(() => new URLSearchParams(location.search).get('status') ?? '')
    const [board, setBoard] = useState(false)
    const [cursor, setCursor] = useState('')
    const queryString = new URLSearchParams({...filter ? {status: filter} : {}, ...cursor ? {cursor} : {}}).toString()
    const results = useQuery({queryKey: ['cases', filter, cursor], queryFn: () => api<CasePage>(`/cases?${queryString}`), refetchInterval: 5000})
    const detail = useQuery({queryKey: ['case', selected], queryFn: () => api<CaseDetail>(`/cases/${selected}`), enabled: !!selected, refetchInterval: 4000})
    const rows = results.data?.data ?? []
    if (view !== 'cases' && !selected) {
        return <Panel title="Select a case">{results.error ? <Failure error={results.error} retry={() => void results.refetch()} /> : results.isPending ? <Loading /> : <CaseTable rows={rows} select={select} />}</Panel>
    }
    return <>
        {view === 'cases' && !selected && <Panel title="Maintenance cases" action={<div className="filter-tools"><label className="visually-hidden" htmlFor="filter">Filter by status</label><select id="filter" value={filter} onChange={(event) => {setFilter(event.target.value); setCursor('')}}><option value="">All statuses</option>{statuses.map((status) => <option value={status} key={status}>{label(status)}</option>)}</select><Button aria-pressed={board} onClick={() => setBoard(!board)}>{board ? 'Table view' : 'Board view'}</Button></div>}>
            {results.error ? <Failure error={results.error} retry={() => void results.refetch()} /> : results.isPending ? <Loading /> : board ? <div className="kanban">{statuses.filter((status) => !filter || status === filter).map((status) => <div key={status} className="kanban-column"><h3>{label(status)}</h3>{rows.filter((row) => row.status === status).map((row) => <Button key={row.id} onClick={() => select(row.id)}>{row.title}</Button>)}</div>)}</div> : <CaseTable rows={rows} select={select} />}
            {(results.data?.prev_cursor || results.data?.next_cursor) && <div className="pagination"><Button disabled={!results.data.prev_cursor} onClick={() => setCursor(results.data!.prev_cursor!)}>Previous</Button><Button disabled={!results.data.next_cursor} onClick={() => setCursor(results.data!.next_cursor!)}>Next</Button></div>}
        </Panel>}
        {selected && (detail.error ? <Failure error={detail.error} retry={() => void detail.refetch()} /> : detail.data ? <CaseView key={selected} detail={detail.data} view={view} canOperate={canOperate} notify={notify} goBack={() => select('')} /> : <Loading />)}
    </>
}

function CaseView({detail, view, canOperate, notify, goBack}: {detail: CaseDetail; view: string; canOperate: boolean; notify: Notice; goBack: () => void}) {
    const action = useAction(notify)
    const row = detail.case
    return <div className="stack">
        <Panel title={row.title} action={<Button onClick={goBack}>All cases</Button>}>
            <div className="case-meta"><Badge value={row.status} /><Badge value={row.priority} /><span>{label(row.active_agent)} agent</span><span>Version {row.version}</span>{detail.state.appointment && <span>Appointment {shortTime(detail.state.appointment)}</span>}</div>
            <div className="panel-content case-objective"><div><strong>Current objectives</strong><ul>{detail.state.objectives.map((objective) => <li key={objective}>{objective}</li>)}{detail.state.pending_actions.map((item) => <li key={item.agent}>{label(item.agent)} · {item.objective}</li>)}</ul></div>
            {canOperate && !['closed', 'cancelled'].includes(row.status) && <div className="action-row">
                {row.status !== 'paused' && <Button disabled={action.busy} onClick={() => void action.run(() => api(`/cases/${row.id}/control`, { action: 'pause', version: row.version }), 'Case paused.')}>Pause</Button>}
                {['paused', 'escalated'].includes(row.status) && <Button disabled={action.busy} onClick={() => void action.run(() => api(`/cases/${row.id}/control`, { action: 'resume', version: row.version }), 'Case resumed.')}>Resume</Button>}
                <Button variant="danger" disabled={action.busy} onClick={() => { if (window.confirm('Cancel this case and release its appointment?')) void action.run(() => api(`/cases/${row.id}/control`, { action: 'stop', version: row.version }), 'Case cancelled.') }}>Stop</Button>
            </div>}</div>
            <div className="case-links"><Link className="text-link" href={`/inspector?case=${row.id}`}>Execution inspector <ArrowRight size={14} /></Link><Link className="text-link" href={`/playground?case=${row.id}`}>Playground <ArrowRight size={14} /></Link>{row.status === 'approval' && <Link className="text-link" href="/approvals">Pending approval <ArrowRight size={14} /></Link>}</div>
        </Panel>
        {view === 'playground' && canOperate && !['closed', 'cancelled'].includes(row.status) && <Signal detail={detail} notify={notify} />}
        <div className="dashboard-grid detail-grid">
            <Panel title={view === 'inspector' ? 'Execution trace' : 'Case timeline'}>
                {view === 'inspector' ? <Execution steps={detail.steps} /> : detail.events.length ? <div className="timeline">{detail.events.map((entry) => <div key={entry.version}><span className="timeline-dot"/><div><strong>{label(entry.kind)}</strong><small>Version {entry.version} · {shortTime(entry.created_at)}</small><details><summary>Event data</summary><pre>{JSON.stringify(entry.data, null, 2)}</pre></details></div></div>)}</div> : <Empty>No events have been recorded.</Empty>}
            </Panel>
            <div className="stack">
                <Panel title="Case participants"><div className="panel-content observations">{Object.entries(detail.state.participants).map(([kind, id]) => <div key={kind}><strong>{label(kind)}</strong><small>{id.slice(0, 8)}</small></div>)}</div></Panel>
                <Panel title="Communications">{!detail.messages.length && !detail.communications.length && !detail.deliveries.length ? <Empty>No communications recorded.</Empty> : <div className="panel-content observations">{detail.deliveries.map((item, index) => <div key={`delivery-${index}`}><strong>{label(item.kind)}</strong><small>Twilio · {label(item.status)}</small></div>)}{detail.communications.map((item, index) => <div key={index}><strong>{label(item.kind)}</strong><small>{label(item.recipient)} · {label(item.status)}</small></div>)}{detail.messages.map((message, index) => <div key={index}><strong>{label(message.actor)}</strong><p>{message.text}</p><small>{shortTime(message.created_at)}</small></div>)}</div>}</Panel>
            </div>
        </div>
    </div>
}

function Execution({steps}: {steps: Step[]}) {
    if (!steps.length) return <Empty>No completed model decisions yet.</Empty>
    return <div className="execution">{steps.map((step) => <details key={step.work_id}><summary><div><strong>{step.tool}</strong><small>{label(step.agent)} · {step.provider}</small></div><Badge value={step.outcome}/></summary><dl><div><dt>Latency</dt><dd>{step.latency_ms} ms</dd></div><div><dt>Tokens</dt><dd>{step.tokens}</dd></div><div><dt>Estimated cost</dt><dd>{money(step.cost_micros)}</dd></div><div><dt>Work ID</dt><dd>{step.work_id}</dd></div></dl><pre>{JSON.stringify(step.result, null, 2)}</pre></details>)}</div>
}

function Signal({detail, notify}: {detail: CaseDetail; notify: Notice}) {
    const [kind, setKind] = useState('customer_detail')
    const [outcome, setOutcome] = useState('')
    const action = useAction(notify)
    const outcomes: Record<string, string[]> = {contractor_reply: ['accepted', 'declined', 'no_response'], work_report: ['completed', 'incomplete'], customer_confirmation: ['confirmed', 'disputed']}
    const contractor = ['contractor_reply', 'work_report'].includes(kind)
    const needsSlot = kind === 'customer_reschedule' || (kind === 'contractor_reply' && outcome === 'accepted')
    const canPickTime = needsSlot || kind === 'customer_detail'
    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault()
        const form = event.currentTarget
        const values = new FormData(form)
        const time = String(values.get('starts_at') ?? '')
        const result = await action.run(() => api(`/cases/${detail.case.id}/events`, {
            kind, key: crypto.randomUUID(), outcome: outcome || null,
            contractor_id: contractor ? detail.state.contractor_id : undefined,
            starts_at: time ? withOffset(time) : undefined, message: String(values.get('message') ?? ''),
        }), 'Participant event recorded.')
        if (result) form.reset()
    }
    return <Panel title="Simulate a participant event">
        <form className="panel-content form" onSubmit={(event) => void submit(event)}>
            <div className="form-row"><label>Event<select value={kind} onChange={(event) => {setKind(event.target.value); setOutcome('')}}>{['customer_detail', 'contractor_reply', 'customer_reschedule', 'work_report', 'customer_confirmation', 'safety_escalation'].map((item) => <option key={item} value={item}>{label(item)}</option>)}</select></label>
            {outcomes[kind] && <label>Outcome<select required value={outcome} onChange={(event) => setOutcome(event.target.value)}><option value="">Select outcome</option>{outcomes[kind].map((item) => <option key={item} value={item}>{label(item)}</option>)}</select></label>}
            {canPickTime && <label>Proposed time<input name="starts_at" type="datetime-local" required={needsSlot} /></label>}</div>
            <label>Message<textarea name="message" maxLength={1000} placeholder="Optional context from the participant" /></label>
            {contractor && !detail.state.contractor_id && <small>No contractor has been assigned yet.</small>}
            <Button type="submit" variant="primary" disabled={action.busy || (contractor && !detail.state.contractor_id)}>Send event <ArrowRight size={16}/></Button>
        </form>
    </Panel>
}

function Approvals({canApprove, notify}: {canApprove: boolean; notify: Notice}) {
    const result = useQuery({queryKey: ['approvals'], queryFn: () => api<Approval[]>('/approvals'), refetchInterval: 5000})
    const action = useAction(notify)
    return <Panel title="Approval requests">
        {result.isPending ? <Loading /> : result.error ? <Failure error={result.error} retry={() => void result.refetch()} /> : !result.data?.length ? <Empty>No approval requests yet.</Empty> : <div className="approval-list">{result.data.map((item) => {
            const expired = item.status === 'pending' && new Date(item.expires_at.replace(' ', 'T') + 'Z') <= new Date()
            return <div className="approval" key={item.id}><span className="metric-icon"><ShieldCheck size={18}/></span>
                <div><Link className="table-link" href={`/cases?case=${item.case_id}`}>{item.title}</Link><p>{label(item.tool)} · {item.arguments.starts_at ? shortTime(item.arguments.starts_at) : 'Case review'}</p><small>Expires {shortTime(item.expires_at)}</small></div>
                <Badge value={expired ? 'expired' : item.status} />
                {canApprove && item.status === 'pending' && !expired && <div className="action-row">{['approve', 'reject'].map((choice) => <Button variant={choice === 'approve' ? 'primary' : 'danger'} key={choice} disabled={action.busy} onClick={() => void action.run(() => api(`/cases/${item.case_id}/approvals/${item.id}`, { action: choice }), 'Decision recorded.')}>{choice === 'approve' && <Check size={15} />}{label(choice)}</Button>)}</div>}
            </div>
        })}</div>}
    </Panel>
}

function Telephony({sandbox, notify}: {sandbox: boolean; notify: Notice}) {
    const calls = useQuery({queryKey: ['calls'], queryFn: () => api<Call[]>('/calls'), refetchInterval: 5000})
    const entries = useQuery({queryKey: ['calls-case-list'], queryFn: () => api<CasePage>('/cases'), enabled: sandbox})
    const action = useAction(notify)
    const [caseId, setCaseId] = useState('')
    return <div className="stack">{sandbox && <Panel title="Sandbox call">
        <form className="panel-content call-form" onSubmit={(event) => {event.preventDefault(); void action.run(() => api('/calls/simulate', { case_id: caseId, key: crypto.randomUUID() }), 'Sandbox call started.')}}>
            <label>Linked case<select required value={caseId} onChange={(event) => setCaseId(event.target.value)}><option value="">Select a case</option>{entries.data?.data.map((row) => <option value={row.id} key={row.id}>{row.title}</option>)}</select></label>
            <Button type="submit" variant="primary" disabled={!caseId || action.busy}><Phone size={15} /> Simulate inbound call</Button>
        </form>
    </Panel>}
    <Panel title="Call sessions">{calls.error ? <Failure error={calls.error} retry={() => void calls.refetch()} /> : calls.isPending ? <Loading /> : !calls.data?.length ? <Empty>No calls have been recorded.</Empty> : <div className="table-scroll"><table><thead><tr><th scope="col">Session</th><th scope="col">Provider</th><th scope="col">Status</th><th scope="col">Route</th><th scope="col">Started</th><th scope="col">Action</th></tr></thead><tbody>{calls.data.map((call) => <tr key={call.id}><td>{call.case_id ? <Link className="table-link" href={`/cases?case=${call.case_id}`}>{call.id.slice(0, 8)}</Link> : call.id.slice(0, 8)}</td><td>{label(call.provider)}</td><td><Badge value={call.status} /></td><td>{label(call.route)}</td><td>{shortTime(call.created_at)}</td><td>{sandbox && call.status === 'active' && <Button disabled={action.busy} onClick={() => void action.run(() => api(`/calls/${call.id}/handoff`, {}), 'Call routed to an operator.')}>Transfer</Button>}</td></tr>)}</tbody></table></div>}</Panel></div>
}

type Member = { id: number; name: string; email: string; role: string; disabled_at: string | null }
type MemberLog = { id: number; actor_id: number; subject_id: number; kind: string; role: string; created_at: string }
const memberRoles = ['viewer', 'operator', 'approver', 'admin']

function Members({ userId, notify }: {userId: number; notify: Notice}) {
    const result = useQuery({ queryKey: ['members'], queryFn: () => api<{ members: Member[]; events: MemberLog[] }>('/members') })
    const action = useAction(notify)
    return <div className="stack">
        <Panel title="Add member"><form className="panel-content form" onSubmit={async (event) => {
            event.preventDefault()
            const form = event.currentTarget
            if (await action.run(() => api('/members', Object.fromEntries(new FormData(form))), 'Member created.')) form.reset()
        }}><div className="form-row">
            <label>Name<input name="name" maxLength={120} required /></label>
            <label>Email<input name="email" type="email" required /></label>
            <label>Initial password<input name="password" type="password" minLength={16} maxLength={72} autoComplete="new-password" required /></label>
            <label>Role<select name="role">{memberRoles.map((role) => <option key={role} value={role}>{label(role)}</option>)}</select></label>
        </div><Button type="submit" variant="primary" disabled={action.busy}>Add member</Button></form></Panel>
        <Panel title="Workspace access">{result.error ? <Failure error={result.error} retry={() => void result.refetch()} /> : result.isPending ? <Loading /> : <div className="table-scroll">
            <table><thead><tr><th scope="col">Member</th><th scope="col">Role</th><th scope="col">Access</th></tr></thead><tbody>
            {result.data?.members.map((member) => <tr key={member.id}><td><strong>{member.name}</strong><small>{member.email}</small></td><td>{member.id === userId ? label(member.role) : <select aria-label={`Role for ${member.name}`} disabled={action.busy} value={member.role} onChange={(event) => {
                const role = event.target.value
                void action.run(() => api(`/members/${member.id}`, { role, disabled: !!member.disabled_at }), 'Member role updated.')
            }}>{memberRoles.map((role) => <option key={role} value={role}>{label(role)}</option>)}</select>}</td><td>{member.id === userId ? <Badge value="active" /> : <Button disabled={action.busy} onClick={() => {
                const disable = !member.disabled_at
                if (disable && !window.confirm(`Disable workspace access for ${member.name}?`)) return
                void action.run(() => api(`/members/${member.id}`, { role: member.role, disabled: disable }), 'Member access updated.')
            }}>{member.disabled_at ? 'Enable' : 'Disable'}</Button>}</td></tr>)}
            </tbody></table>
        </div>}</Panel>
        <Panel title="Access history">{!result.data?.events.length ? <Empty>No changes to workspace access.</Empty> : <div className="panel-content observations">{result.data.events.map((entry) => <div key={entry.id}><strong>{label(entry.kind)} · {label(entry.role)}</strong><small>Member #{entry.subject_id} · {shortTime(entry.created_at)}</small></div>)}</div>}</Panel>
    </div>
}
