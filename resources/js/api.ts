export async function api<T>(path: string, data?: unknown): Promise<T> {
    const method = data === undefined ? 'GET' : 'POST'
    const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
    const response = await fetch('/api/v1' + path, {
        method,
        redirect: 'error',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', ...(method === 'POST' ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf } : {}) },
        body: method === 'POST' ? JSON.stringify(data) : undefined,
    })
    if (!response.ok) {
        if (response.status === 401) throw new Error('Your session expired. Sign in again.')
        if (response.status === 419) throw new Error('Your session changed. Reload and try again.')
        const problem = await response.json().catch(() => ({}))
        throw new Error(Object.values<string[]>(problem.errors ?? {}).flat()[0] ?? problem.message ?? 'The request could not be completed.')
    }
    return response.json()
}

export const label = (value: string) => value.replace(/([a-z])([A-Z])/g, '$1 $2').replace(/[_.]/g, ' ').replace(/^./, (initial) => initial.toUpperCase())
export const money = (micros: number) => new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD', maximumFractionDigits: 4 }).format(micros / 1_000_000)
export const shortTime = (value: string) => new Date(value.replace(' ', 'T') + (/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/.test(value) ? 'Z' : '')).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' })
export const withOffset = (value: string) => new Date(value).toISOString().replace('.000Z', '+00:00')
