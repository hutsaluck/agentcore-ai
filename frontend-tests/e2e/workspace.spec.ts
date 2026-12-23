import { expect, test, type Page } from '@playwright/test'
import { readFileSync } from 'node:fs'

async function signIn(page: Page) {
    const password = process.env.DEMO_PASSWORD || readFileSync('.env', 'utf8').match(/^DEMO_PASSWORD=(.+)$/m)?.[1]
    if (!password) throw new Error('DEMO_PASSWORD is required for browser tests.')
    await page.goto('/login')
    await page.getByLabel('Email').fill('operator@agentcore.test')
    await page.getByLabel('Password').fill(password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page.getByRole('heading', { name: 'Operations overview' })).toBeVisible()
    await expect(page.getByRole('heading', { name: 'Case activity' })).toBeVisible()
}

test('desktop dashboard, keyboard navigation, case creation, sandbox call and transfer', async ({ page }, info) => {
    let subscribed = false
    page.on('websocket', (socket) => {
        socket.on('framereceived', (frame) => {
            if (String(frame.payload).includes('pusher_internal:subscription_succeeded')) subscribed = true
        })
    })
    await signIn(page)
    await page.screenshot({ path: info.outputPath('workspace-desktop.png'), fullPage: true })
    await expect.poll(() => subscribed).toBe(true)
    await page.keyboard.press('Tab')
    await expect(page.getByRole('link', { name: 'Skip to content' })).toBeFocused()
    await page.getByRole('button', { name: 'Use dark theme' }).click()
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
    await page.screenshot({ path: info.outputPath('workspace-dark.png'), fullPage: true })
    await page.getByRole('button', { name: 'Use light theme' }).click()
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'light')
    await page.keyboard.press('Control+k')
    await expect(page.getByRole('dialog', { name: 'Jump to' })).toBeVisible()
    await page.getByLabel('Search pages').fill('inspector')
    await page.getByRole('link', { name: 'Execution inspector' }).last().click()
    await expect(page.getByRole('heading', { name: 'Execution inspector' })).toBeVisible()
    await page.getByRole('button', { name: 'New case' }).click()
    const modal = page.getByRole('dialog', {name: 'New maintenance case'})
    await modal.getByLabel('Case title').fill('Sandbox plumbing request')
    await modal.getByLabel('Customer').selectOption({ label: 'Riley Morgan' })
    await modal.getByLabel('Property').selectOption({ label: 'The Alden · Unit 204' })
    await modal.getByLabel('Issue').selectOption('plumbing')
    await modal.getByRole('button', { name: 'Create case' }).click()
    await expect(page.getByRole('heading', { name: 'Sandbox plumbing request' })).toBeVisible()
    await page.getByRole('link', {name: 'Telephony', exact: true}).click()
    await page.getByLabel('Linked case').selectOption({ label: 'Sandbox plumbing request' })
    await page.getByRole('button', { name: 'Simulate inbound call' }).click()
    await expect(page.getByRole('status')).toContainText('Sandbox call started')
    await page.getByRole('button', { name: 'Transfer', exact: true }).first().click()
    await expect(page.getByRole('status')).toContainText('Call routed to an operator')
    await expect(page.getByRole('cell', { name: 'Transferred' }).first()).toBeVisible()
})

test('mobile workspace keeps navigation available and stays within the viewport', async ({ page }, info) => {
    await page.setViewportSize({ width: 390, height: 844 })
    await signIn(page)
    await page.screenshot({ path: info.outputPath('workspace-mobile.png'), fullPage: true })
    const dimensions = await page.evaluate(() => ({ client: document.documentElement.clientWidth, scroll: document.documentElement.scrollWidth }))
    expect(dimensions.scroll).toBeLessThanOrEqual(dimensions.client)
    const nav = page.getByRole('button', {name: 'Toggle navigation'})
    await nav.click()
    await expect(nav).toHaveAttribute('aria-expanded', 'true')
    await page.getByRole('link', {name: 'Approvals', exact: true}).click()
    await expect(page.getByRole('heading', {name: 'Approvals center'})).toBeVisible()
    await expect(nav).toHaveAttribute('aria-expanded', 'false')
})
