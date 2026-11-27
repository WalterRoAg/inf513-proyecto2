import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './tests/e2e',
  workers: 1,
  timeout: 60000,
  use: {
    baseURL: process.env.E2E_FRONTEND || 'http://127.0.0.1:5173',
    channel: process.env.E2E_BROWSER || undefined,
    screenshot: 'off',
    trace: 'off',
  },
})
