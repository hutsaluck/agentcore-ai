import { performance } from 'node:perf_hooks'

const base = new URL(process.env.AGENTCORE_BASE_URL || 'http://localhost:8080')
if (!['localhost', '127.0.0.1'].includes(base.hostname)) {
    throw new Error('The load script is restricted to the local sandbox.')
}

const count = 100
const concurrency = 8
const results = []
let next = 0
const begin = performance.now()
await Promise.all(Array.from({ length: concurrency }, async () => {
    while (next++ < count) {
        const start = performance.now()
        try {
            const response = await fetch(new URL('/ready', base))
            await response.arrayBuffer()
            results.push({ ms: performance.now() - start, ok: response.ok })
        } catch {
            results.push({ ms: performance.now() - start, ok: false })
        }
    }
}))
const elapsedMs = performance.now() - begin
const times = results.map((entry) => entry.ms).sort((a, b) => a - b)
const percentile = (p) => Number(times[Math.ceil(p * times.length) - 1].toFixed(2))
const failed = results.filter((entry) => !entry.ok).length
console.log(JSON.stringify({ path: '/ready', requests: count, concurrency, failed, p50_ms: percentile(.5), p95_ms: percentile(.95), elapsed_ms: Number(elapsedMs.toFixed(2)) }))
process.exitCode = failed ? 1 : 0
