export type Case = {
    id: string; title: string; case_type: string; status: string; priority: string; active_agent: string;
    version: number; created_at: string; updated_at: string;
}
export type Agent = {name: string; cases: number; tools: string[]}
export type Overview = {
    metrics: {active: number; closed: number; steps: number; calls: number; tokens: number; cost: number; latency: number; errors: number; success: number}
    activity: {day: string; count: number}[]; recent: Case[]; agents: Agent[]; statuses: Record<string, number>
}
export type Approval = {id: string; case_id: string; tool: string; status: string; title: string; expires_at: string; arguments: {starts_at?: string}}
export type Call = {id: string; case_id: string | null; provider: string; status: string; route: string; created_at: string}
export type Directory = {id: string; kind: string; label: string; customer_id: string | null}
export type Step = {work_id: string; agent: string; tool: string; outcome: string; result: object; latency_ms: number; tokens: number; cost_micros: number; provider: string; created_at: string}
export type CaseDetail = {
    case: Case; state: {
        objectives: string[]; contractor_id?: string; appointment?: string; pending_actions: {agent: string; objective: string}[];
        participants: Record<string, string>; observations: Record<string, {outcome?: string; starts_at?: string}>;
    };
    events: {version: number; kind: string; data: object; created_at: string}[];
    steps: Step[];
    messages: {actor: string; created_at: string; text: string}[];
    deliveries: {kind: string; status: string; created_at: string}[];
    communications: {kind: string; recipient: string; status: string; created_at: string}[];
}
