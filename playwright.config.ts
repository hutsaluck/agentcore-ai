import { defineConfig, devices } from '@playwright/test'

export default defineConfig({
    testDir: './frontend-tests/e2e',
    fullyParallel: false,
    workers: 1,
    use: {
        baseURL: process.env.AGENTCORE_BASE_URL || 'http://localhost:8080',
        trace: 'retain-on-failure',
        launchOptions: process.env.AGENTCORE_CHROMIUM ? { executablePath: process.env.AGENTCORE_CHROMIUM } : {},
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
})
