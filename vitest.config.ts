import { defineConfig } from 'vitest/config'

export default defineConfig({ test: { include: ['frontend-tests/unit/**/*.test.ts'] } })
